<?php

namespace SimpleSAML\Module\totara\Auth\Process;

use SimpleSAML\Auth\ProcessingFilter;
use SimpleSAML\Module\saml\Auth\Process\AttributeNameID;
use SimpleSAML\Module\saml\Auth\Process\PersistentNameID;
use SimpleSAML\Module\saml\Auth\Process\TransientNameID;
use SimpleSAML\Module\totara\Metadata\Manager;
use SimpleSAML\Module\totara\RequestSignature;
use SimpleSAML\Module\totara\Settings;

/**
 * Applies the settings that depend on the login rather than only on the
 * service provider's metadata, by changing the state SimpleSAMLphp builds the
 * response from.
 *
 * NameID: SimpleSAMLphp sends the format from the AuthnRequest, then the one in
 * the service provider's metadata, but only when it finds a value for it in the
 * state, and otherwise falls back to transient. Nothing makes a value for
 * unspecified or emailAddress by itself, so without this a service provider
 * asking for those always gets transient. With a format picked on the admin
 * settings page, that format is forced. Otherwise the requested one gets a
 * value.
 *
 * Signature algorithm: with "match", the response is signed with the
 * algorithm the service provider signed its AuthnRequest with, then the one on
 * its metadata signature.
 *
 * Runs before core:AttributeMap so the attribute names are the ones in
 * authsources.
 */
class ResponseSettings extends ProcessingFilter
{
    /**
     * @param array $state
     * @return void
     */
    public function process(array &$state): void {
        // Already logged in at the IdP: this runs in the SSO request itself.
        RequestSignature::record($state);

        // The response is built in this same request, after this filter. The
        // key transport hook reads this to use the service provider's
        // overrides.
        Settings::for_sp($state['SPMetadata']['entityid'] ?? null);

        $this->nameid($state);
        $this->signature_algorithm($state);
    }

    /**
     * @param array $state
     * @return void
     */
    protected function nameid(array &$state): void {
        $forced = Settings::nameid_format($state['SPMetadata']['entityid'] ?? null);
        if ($forced !== null) {
            $this->generate($forced, $state);
            // A user without the attribute gets no value, and SimpleSAMLphp
            // then falls back to transient and logs a notice.
            $state['saml:NameIDFormat'] = $forced;
            return;
        }

        // The same order SimpleSAMLphp uses to pick the format.
        $requested = $state['saml:NameIDFormat'] ?? null;
        if ($requested === null) {
            $metadata = $state['SPMetadata']['NameIDFormat'] ?? null;
            $requested = is_array($metadata) ? (reset($metadata) ?: null) : $metadata;
        }
        if (is_string($requested) && !isset($state['saml:NameID'][$requested])) {
            $this->generate($requested, $state);
        }
    }

    /**
     * @param array $state
     * @return void
     */
    protected function signature_algorithm(array &$state): void {
        $entity_id = $state['SPMetadata']['entityid'] ?? null;
        if (Settings::value('signature_algorithm', $entity_id) !== 'match' || isset(Settings::custom()['signature.algorithm'])) {
            return;
        }

        $algorithm = $state[RequestSignature::STATE_KEY] ?? null;
        if ($algorithm === null && $entity_id !== null) {
            $sp = Manager::make()->find_entity($entity_id);
            $algorithm = $sp['entity']['signature']['algorithm'] ?? null;
        }
        // sendResponse() reads the service provider's config from the state,
        // and its signature.algorithm wins over the IdP's. Set rsa-sha256
        // when there is nothing to match, so a fixed global value does not
        // apply to a service provider set to match.
        $state['SPMetadata']['signature.algorithm'] = is_string($algorithm) ? $algorithm : 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    }

    /**
     * Add a value for the format to $state['saml:NameID'], when it is one we
     * can make a value for.
     *
     * @param string $format
     * @param array $state
     * @return void
     */
    protected function generate(string $format, array &$state): void {
        $config = match ($format) {
            'urn:oasis:names:tc:SAML:2.0:nameid-format:transient' => [TransientNameID::class, []],
            'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent' => [PersistentNameID::class, ['identifyingAttribute' => 'uid']],
            'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress' => [AttributeNameID::class, ['Format' => $format, 'identifyingAttributes' => ['email', 'mail']]],
            'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified' => [AttributeNameID::class, ['Format' => $format, 'identifyingAttributes' => ['uid', 'username']]],
            default => null,
        };
        if ($config === null) {
            return;
        }
        [$class, $options] = $config;
        (new $class($options, null))->process($state);
    }
}
