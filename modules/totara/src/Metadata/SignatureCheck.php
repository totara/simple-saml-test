<?php

namespace SimpleSAML\Module\totara\Metadata;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Checks the signature on a service provider's metadata.
 *
 * There is no trust anchor here, so "valid" only means the metadata is signed
 * by a signing certificate it lists itself. That is what Totara's "Sign
 * metadata" setting produces, so it is enough to see that it works.
 */
class SignatureCheck
{
    protected const NS_MD = 'urn:oasis:names:tc:SAML:2.0:metadata';
    protected const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';

    /**
     * @param string $xml The metadata as downloaded.
     * @param string $entity_id
     * @param array $sp_metadata The entity as SAMLParser::getMetadata20SP() gives it.
     * @return array signed (bool), valid (bool|null), algorithm (string|null), error (string|null)
     */
    public static function check(string $xml, string $entity_id, array $sp_metadata): array {
        $result = ['signed' => false, 'valid' => null, 'algorithm' => null, 'error' => null];

        $doc = new DOMDocument();
        if (!@$doc->loadXML($xml, LIBXML_NONET)) {
            $result['error'] = 'Could not read the metadata XML.';
            return $result;
        }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('md', self::NS_MD);
        $xpath->registerNamespace('ds', self::NS_DS);

        $entity = null;
        foreach ($xpath->query('//md:EntityDescriptor') as $candidate) {
            if ($candidate instanceof DOMElement && $candidate->getAttribute('entityID') === $entity_id) {
                $entity = $candidate;
                break;
            }
        }
        if ($entity === null) {
            $result['error'] = 'Entity not found in the metadata XML.';
            return $result;
        }

        // The signature can be on the EntityDescriptor or on an
        // EntitiesDescriptor around it. The nearest one wins.
        $signed = null;
        $signature = null;
        for ($node = $entity; $node instanceof DOMElement; $node = $node->parentNode) {
            $signature = $xpath->query('./ds:Signature', $node)->item(0);
            if ($signature instanceof DOMElement) {
                $signed = $node;
                break;
            }
        }
        if ($signed === null) {
            return $result;
        }

        $result['signed'] = true;
        $method = $xpath->query('./ds:SignedInfo/ds:SignatureMethod', $signature)->item(0);
        $result['algorithm'] = $method instanceof DOMElement ? $method->getAttribute('Algorithm') : null;

        $certificates = [];
        foreach ($sp_metadata['keys'] ?? [] as $key) {
            if (!empty($key['signing']) && !empty($key['X509Certificate'])) {
                $certificates[] = $key['X509Certificate'];
            }
        }
        if (!$certificates) {
            $result['valid'] = false;
            $result['error'] = 'Signed, but the metadata lists no signing certificate to check it with.';
            return $result;
        }

        try {
            $dsig = new XMLSecurityDSig();
            $dsig->idKeys[] = 'ID';
            $dsig->sigNode = $signature;
            $dsig->canonicalizeSignedInfo();
            if (!$dsig->validateReference()) {
                throw new \Exception('The reference does not match.');
            }
            if (!in_array($signed, $dsig->getValidatedNodes() ?? [], true)) {
                throw new \Exception('The signature does not cover the signed element.');
            }
        } catch (\Exception $e) {
            $result['valid'] = false;
            $result['error'] = $e->getMessage();
            return $result;
        }

        foreach ($certificates as $certificate) {
            $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split($certificate, 64) . "-----END CERTIFICATE-----\n";
            try {
                $key = new XMLSecurityKey($result['algorithm'], ['type' => 'public']);
                $key->loadKey($pem, false, true);
                if ($dsig->verify($key) === 1) {
                    $result['valid'] = true;
                    return $result;
                }
            } catch (\Exception $e) {
                $result['error'] = $e->getMessage();
            }
        }
        $result['valid'] = false;
        $result['error'] ??= 'Not signed by any signing certificate in the metadata.';
        return $result;
    }
}
