<?php

namespace SimpleSAML\Module\totara\Auth\Process;

use SimpleSAML\Auth\ProcessingFilter;
use SimpleSAML\Module\saml\Auth\Process\AttributeNameID;
use SimpleSAML\Module\saml\Auth\Process\PersistentNameID;
use SimpleSAML\Module\saml\Auth\Process\TransientNameID;
use SimpleSAML\Module\totara\Settings;

/**
 * Forces the NameID format picked on the admin settings page.
 *
 * SimpleSAMLphp sends the format from the AuthnRequest, then the one in the
 * service provider's metadata, and only sends a value it finds in the state.
 * So this sets the format in the state and generates the value for it. Runs
 * before core:AttributeMap so the attribute names are the ones in authsources.
 */
class NameIDFormat extends ProcessingFilter
{
    /**
     * @param array $state
     * @return void
     */
    public function process(array &$state): void {
        $format = Settings::nameid_format();
        if ($format === null) {
            return;
        }

        [$class, $options] = match ($format) {
            'urn:oasis:names:tc:SAML:2.0:nameid-format:transient' => [TransientNameID::class, []],
            'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent' => [PersistentNameID::class, ['identifyingAttribute' => 'uid']],
            'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress' => [AttributeNameID::class, ['Format' => $format, 'identifyingAttributes' => ['email', 'mail']]],
            'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified' => [AttributeNameID::class, ['Format' => $format, 'identifyingAttributes' => ['uid', 'username']]],
        };
        $generator = new $class($options, null);
        $generator->process($state);

        // A user without the attribute gets no value, and SimpleSAMLphp then
        // falls back to transient and logs a notice.
        $state['saml:NameIDFormat'] = $format;
    }
}
