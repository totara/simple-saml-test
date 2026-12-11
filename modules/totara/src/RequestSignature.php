<?php

namespace SimpleSAML\Module\totara;

use DOMDocument;
use DOMXPath;

/**
 * The signature algorithm a service provider signed its AuthnRequest with.
 *
 * SimpleSAMLphp checks the signature but does not keep the algorithm, so it is
 * read from the SSO request itself and put in the login state under
 * STATE_KEY. That happens in totara:UserPass when the login page is shown, or
 * in totara:ResponseSettings when the user is already logged in, since in both
 * cases that code runs while the SSO request is being handled.
 *
 * The last algorithm seen per service provider is also kept in
 * sp-observed.json, to show on its settings page.
 */
class RequestSignature
{
    public const STATE_KEY = 'totara:AuthnRequestSigAlg';

    protected const FILE = 'sp-observed.json';

    /**
     * @return string|null The algorithm of the AuthnRequest in this request, or null when it is unsigned or there is none.
     */
    public static function from_request(): ?string {
        // HTTP-Redirect: the signature is on the query string.
        if (isset($_GET['SAMLRequest'])) {
            return isset($_GET['SigAlg']) && is_string($_GET['SigAlg']) ? $_GET['SigAlg'] : null;
        }

        // HTTP-POST: the signature is in the message.
        if (isset($_POST['SAMLRequest']) && is_string($_POST['SAMLRequest'])) {
            $xml = base64_decode($_POST['SAMLRequest'], true);
            $doc = new DOMDocument();
            if ($xml === false || !@$doc->loadXML($xml, LIBXML_NONET)) {
                return null;
            }
            $xpath = new DOMXPath($doc);
            $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
            $method = $xpath->query('/*/ds:Signature/ds:SignedInfo/ds:SignatureMethod/@Algorithm')->item(0);
            return $method?->nodeValue;
        }

        return null;
    }

    /**
     * @return bool Whether this request carries an AuthnRequest.
     */
    public static function in_request(): bool {
        return isset($_GET['SAMLRequest']) || isset($_POST['SAMLRequest']);
    }

    /**
     * Put the algorithm of this request's AuthnRequest in the state, once, and
     * remember it for the service provider.
     *
     * @param array $state
     * @return void
     */
    public static function record(array &$state): void {
        if (array_key_exists(self::STATE_KEY, $state) || !self::in_request()) {
            return;
        }
        $state[self::STATE_KEY] = self::from_request();

        $entity_id = $state['SPMetadata']['entityid'] ?? null;
        if (is_string($entity_id)) {
            $observed = self::observed();
            $observed[$entity_id] = ['algorithm' => $state[self::STATE_KEY], 'at' => time()];
            self::write($observed);
        }
    }

    /**
     * @return array entity ID => algorithm (null when unsigned) and at (time)
     */
    public static function observed(): array {
        $path = self::path();
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        return is_array($data) ? $data : [];
    }

    /**
     * Forget a service provider, when it is deleted.
     *
     * @param string $entity_id
     * @return void
     */
    public static function forget(string $entity_id): void {
        $observed = self::observed();
        if (isset($observed[$entity_id])) {
            unset($observed[$entity_id]);
            self::write($observed);
        }
    }

    protected static function path(): string {
        $dir = getenv('SIMPLESAMLPHP_METADATA_STORAGE_DIR') ?: '/tmp';
        return rtrim($dir, '/') . '/' . self::FILE;
    }

    protected static function write(array $observed): void {
        $path = self::path();
        $tmp = $path . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($observed, JSON_PRETTY_PRINT));
        rename($tmp, $path);
    }
}
