<?php

namespace SimpleSAML\Module\totara\Auth\Process;

use SimpleSAML\Auth\ProcessingFilter;
use SimpleSAML\Module\saml\Auth\Process\AttributeNameID;
use SimpleSAML\Module\saml\Auth\Process\PersistentNameID;
use SimpleSAML\Module\saml\Auth\Process\TransientNameID;
use SimpleSAML\Module\totara\Settings;

/**
 * Makes sure there is a NameID value for the format the IdP will send.
 *
 * SimpleSAMLphp sends the format from the AuthnRequest, then the one in the
 * service provider's metadata, but only when it finds a value for it in the
 * state, and otherwise falls back to transient. Nothing makes a value for
 * unspecified or emailAddress by itself, so without this a service provider
 * asking for those always gets transient.
 *
 * With a format picked on the admin settings page, that format is forced.
 * Otherwise the requested one gets a value. Runs before core:AttributeMap so
 * the attribute names are the ones in authsources.
 */
class NameIDFormat extends ProcessingFilter
{
    /**
     * @param array $state
     * @return void
     */
    public function process(array &$state): void {
        $forced = Settings::nameid_format();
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
