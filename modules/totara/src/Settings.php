<?php

namespace SimpleSAML\Module\totara;

/**
 * IdP settings picked on the admin settings page.
 *
 * Saved as JSON next to the service provider list in the metadata storage
 * directory, so they last as long as that volume. Only values that differ from
 * the default are saved.
 *
 * Read on every request by metadata/saml20-idp-hosted.php and
 * metadata/saml20-sp-remote.php, by the totara:ResponseSettings authproc filter and
 * by the key transport hook in patches/totara-key-transport.php. Keys set in
 * custom-saml20-idp-hosted.php win over all of these.
 */
class Settings
{
    protected const FILE = 'idp-settings.json';

    public const CUSTOM_FILE = '/var/www/custom-saml20-idp-hosted.php';

    /** Environment variables that set these before they moved to the settings page. */
    public const OLD_ENV_VARS = ['CERTIFICATES', 'ENCRYPTION', 'SIGNATURE_VALIDATION'];

    protected const NAMEID_FORMATS = [
        'transient' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
        'persistent' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
        'email' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
        'unspecified' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified',
    ];

    protected static ?array $saved = null;
    protected static ?array $custom = null;

    /**
     * Every setting, in page order.
     *
     * 'options' is value => label for a select, or null for a number of
     * seconds. 'group' heads the page section.
     *
     * @return array
     */
    public static function definitions(): array {
        return [
            'certificates' => [
                'group' => 'Certificates',
                'label' => 'Signing certificates',
                'help' => 'Changes the IdP metadata. Refresh the IdP metadata in the service provider after changing this.',
                'default' => 'default',
                'options' => [
                    'default' => 'default: server.crt',
                    'rollover' => 'rollover: lists new_server.crt then server.crt, signs with server.crt',
                    'new' => 'new: new_server.crt',
                    'expired' => 'expired: expired_server.crt',
                ],
            ],
            'signing' => [
                'group' => 'Signing',
                'label' => 'What is signed',
                'help' => 'Default signs both, but leaves the assertion unsigned for a service provider whose metadata has WantAssertionsSigned="false". The others ignore that attribute.',
                'default' => 'default',
                'options' => [
                    'default' => 'Default',
                    'both' => 'Response and assertion',
                    'response' => 'Response only',
                    'assertion' => 'Assertion only',
                    'none' => 'Nothing',
                ],
            ],
            'signature_algorithm' => [
                'group' => 'Signing',
                'label' => 'Signature algorithm',
                'help' => 'Used for responses, assertions and logout messages. Match uses the algorithm the service provider signed its AuthnRequest with, then the one on its metadata signature, then rsa-sha256. Logout messages use rsa-sha256 with Match.',
                'default' => 'rsa-sha256',
                'options' => [
                    'match' => 'Match the service provider',
                    'rsa-sha1' => 'rsa-sha1',
                    'rsa-sha256' => 'rsa-sha256',
                    'rsa-sha384' => 'rsa-sha384',
                    'rsa-sha512' => 'rsa-sha512',
                ],
            ],
            'signature_validation' => [
                'group' => 'Signing',
                'label' => 'Check signatures on logout messages',
                'help' => 'AuthnRequests follow AuthnRequestsSigned in the service provider\'s metadata in every mode. Required also publishes WantAuthnRequestsSigned="true" in the IdP metadata.',
                'default' => 'off',
                'options' => [
                    'off' => 'Off: never checked',
                    'on' => 'On: checked when signed, unsigned still accepted',
                    'required' => 'Required: must be signed and valid',
                ],
            ],
            'encryption' => [
                'group' => 'Encryption',
                'label' => 'Encrypt assertions',
                'help' => 'The service provider\'s metadata must include an encryption certificate.',
                'default' => 'off',
                'options' => ['off' => 'Off', 'on' => 'On'],
            ],
            'encryption_optional' => [
                'group' => 'Encryption',
                'label' => 'Service provider without an encryption certificate',
                'help' => 'Only matters with assertion encryption on.',
                'default' => 'fail',
                'options' => [
                    'fail' => 'Fail the login',
                    'unencrypted' => 'Send the assertion unencrypted',
                ],
            ],
            'key_transport' => [
                'group' => 'Encryption',
                'label' => 'Key transport',
                'help' => 'rsa-oaep presets are named digest/MGF1 hash.',
                'default' => 'stock',
                'options' => [
                    'stock' => 'stock (rsa-oaep-mgf1p, aes128-cbc)',
                    'rsa-oaep-sha256-sha256' => 'rsa-oaep sha256/sha256',
                    'rsa-oaep-sha256-sha1' => 'rsa-oaep sha256/sha1',
                    'rsa-oaep-sha1-sha1' => 'rsa-oaep sha1/sha1',
                    'rsa-oaep-sha512-sha512' => 'rsa-oaep sha512/sha512',
                    'rsa-1_5' => 'rsa-1_5',
                ],
            ],
            'key_transport_block' => [
                'group' => 'Encryption',
                'label' => 'Block cipher',
                'help' => 'Ignored by stock, which always uses aes128-cbc.',
                'default' => 'aes256-gcm',
                'options' => [
                    'aes128-cbc' => 'aes128-cbc',
                    'aes256-cbc' => 'aes256-cbc',
                    'aes128-gcm' => 'aes128-gcm',
                    'aes256-gcm' => 'aes256-gcm',
                ],
            ],
            'nameid_encryption' => [
                'group' => 'Encryption',
                'label' => 'Encrypt the NameID',
                'help' => 'Separate from assertion encryption, and also used in logout requests.',
                'default' => 'off',
                'options' => ['off' => 'Off', 'on' => 'On'],
            ],
            'nameid_format' => [
                'group' => 'Assertion',
                'label' => 'NameID format',
                'help' => 'Default sends what the AuthnRequest or the service provider\'s metadata asks for. transient, persistent, emailAddress and unspecified get a value, any other format falls back to transient. The others ignore both, and are also what the IdP metadata advertises. persistent is a hash of uid, emailAddress uses email or mail, unspecified uses uid or username.',
                'default' => 'default',
                'options' => [
                    'default' => 'Default',
                    'transient' => 'transient',
                    'persistent' => 'persistent',
                    'email' => 'emailAddress',
                    'unspecified' => 'unspecified',
                ],
            ],
            'attribute_name_format' => [
                'group' => 'Assertion',
                'label' => 'Attribute NameFormat',
                'help' => '',
                'default' => 'uri',
                'options' => [
                    'uri' => 'uri',
                    'basic' => 'basic',
                    'unspecified' => 'unspecified',
                ],
            ],
            'assertion_lifetime' => [
                'group' => 'Assertion',
                'label' => 'Assertion lifetime (seconds)',
                'help' => 'Sets NotOnOrAfter. Use a small value to test expiry and clock skew.',
                'default' => 300,
                'options' => null,
            ],
        ];
    }

    protected static function path(): string {
        $dir = getenv('SIMPLESAMLPHP_METADATA_STORAGE_DIR') ?: '/tmp';
        return rtrim($dir, '/') . '/' . self::FILE;
    }

    /**
     * @return array Saved values, defaults left out.
     */
    public static function saved(): array {
        if (self::$saved === null) {
            $path = self::path();
            $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            self::$saved = [];
            foreach (is_array($data) ? $data : [] as $key => $value) {
                if (self::valid($key, $value)) {
                    self::$saved[$key] = $value;
                }
            }
        }
        return self::$saved;
    }

    /**
     * @param string $key
     * @return string|int The saved value, or the default.
     */
    public static function value(string $key): string|int {
        return self::saved()[$key] ?? self::definitions()[$key]['default'];
    }

    protected static function valid(string $key, mixed $value): bool {
        $definition = self::definitions()[$key] ?? null;
        if ($definition === null) {
            return false;
        }
        if ($definition['options'] === null) {
            return is_int($value) && $value > 0;
        }
        return is_string($value) && isset($definition['options'][$value]);
    }

    /**
     * Save every setting from a posted form. A value equal to the default is
     * removed rather than saved.
     *
     * @param array $input key => posted string
     * @return array key => error message for values that were not saved
     */
    public static function save(array $input): array {
        $errors = [];
        $saved = self::saved();
        foreach (self::definitions() as $key => $definition) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $value = trim((string) $input[$key]);
            if ($definition['options'] === null) {
                if ($value === '') {
                    $value = $definition['default'];
                } elseif (ctype_digit($value)) {
                    $value = (int) $value;
                }
            }
            if (!self::valid($key, $value)) {
                $errors[$key] = $definition['options'] === null ? 'Must be a whole number of seconds above 0.' : 'Unknown value.';
                continue;
            }
            if ($value === $definition['default']) {
                unset($saved[$key]);
            } else {
                $saved[$key] = $value;
            }
        }
        self::write($saved);
        return $errors;
    }

    /** Remove every saved setting. */
    public static function reset(): void {
        self::write([]);
    }

    protected static function write(array $saved): void {
        $path = self::path();
        $tmp = $path . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($saved, JSON_PRETTY_PRINT));
        rename($tmp, $path);
        self::$saved = $saved;
    }

    /**
     * @return array The array returned by custom-saml20-idp-hosted.php, or an empty one.
     */
    public static function custom(): array {
        if (self::$custom === null) {
            $custom = is_file(self::CUSTOM_FILE) ? include self::CUSTOM_FILE : [];
            self::$custom = is_array($custom) ? $custom : [];
        }
        return self::$custom;
    }

    /**
     * IdP metadata keys for a setting's current value.
     *
     * @param string $key
     * @return array
     */
    public static function metadata(string $key): array {
        $value = self::value($key);
        return match ($key) {
            'certificates' => match ($value) {
                'default' => ['privatekey' => 'server.pem', 'certificate' => 'server.crt'],
                'rollover' => [
                    'privatekey' => 'server.pem',
                    'certificate' => 'server.crt',
                    'new_privatekey' => 'new_server.pem',
                    'new_certificate' => 'new_server.crt',
                ],
                'new' => ['privatekey' => 'new_server.pem', 'certificate' => 'new_server.crt'],
                'expired' => ['privatekey' => 'expired_server.pem', 'certificate' => 'expired_server.crt'],
            },
            'signing' => match ($value) {
                'default' => [],
                'both' => ['saml20.sign.response' => true, 'saml20.sign.assertion' => true],
                'response' => ['saml20.sign.response' => true, 'saml20.sign.assertion' => false],
                'assertion' => ['saml20.sign.response' => false, 'saml20.sign.assertion' => true],
                'none' => ['saml20.sign.response' => false, 'saml20.sign.assertion' => false],
            },
            // match is applied per login by totara:ResponseSettings.
            'signature_algorithm' => $value === 'match' ? [] : ['signature.algorithm' => match ($value) {
                'rsa-sha1' => 'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
                'rsa-sha256' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
                'rsa-sha384' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha384',
                'rsa-sha512' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512',
            }],
            // AuthnRequests follow AuthnRequestsSigned in the service provider's
            // metadata, which SimpleSAMLphp turns into validate.authnrequest on
            // the service provider, so validate.authnrequest here only matters
            // for one whose metadata leaves the attribute out.
            'signature_validation' => match ($value) {
                'off' => ['validate.logout' => false, 'redirect.validate' => false],
                'on' => ['redirect.validate' => false],
                'required' => ['validate.logout' => true, 'validate.authnrequest' => true, 'redirect.validate' => true],
            },
            'encryption' => ['assertion.encryption' => $value === 'on'],
            'encryption_optional' => ['encryption.optional' => $value === 'unencrypted'],
            'nameid_encryption' => ['nameid.encryption' => $value === 'on'],
            'attribute_name_format' => ['attributes.NameFormat' => match ($value) {
                'uri' => 'urn:oasis:names:tc:SAML:2.0:attrname-format:uri',
                'basic' => 'urn:oasis:names:tc:SAML:2.0:attrname-format:basic',
                'unspecified' => 'urn:oasis:names:tc:SAML:2.0:attrname-format:unspecified',
            }],
            'assertion_lifetime' => ['assertion.lifetime' => $value],
            // Only what the IdP metadata advertises. The totara:ResponseSettings
            // filter decides what is sent.
            'nameid_format' => isset(self::NAMEID_FORMATS[$value]) ? ['NameIDFormat' => self::NAMEID_FORMATS[$value]] : [],
            default => [],
        };
    }

    /**
     * Keys for saml20-idp-hosted.php. custom-saml20-idp-hosted.php is merged
     * after these there, so it still wins.
     *
     * @return array
     */
    public static function idp_metadata(): array {
        $metadata = [];
        foreach (array_keys(self::definitions()) as $key) {
            $metadata = array_merge($metadata, self::metadata($key));
        }
        return $metadata;
    }

    /**
     * Keys for every service provider in saml20-sp-remote.php.
     *
     * For these SimpleSAMLphp reads the service provider's metadata before the
     * IdP's, and the parsed metadata can carry saml20.sign.assertion (from
     * WantAssertionsSigned), so setting them on the IdP alone is not enough.
     * Only saved settings are applied, and a key set in
     * custom-saml20-idp-hosted.php is left to that file.
     *
     * @return array
     */
    public static function sp_metadata(): array {
        $metadata = [];
        foreach (['signing', 'signature_algorithm', 'nameid_encryption', 'attribute_name_format', 'assertion_lifetime'] as $key) {
            if (isset(self::saved()[$key])) {
                $metadata = array_merge($metadata, self::metadata($key));
            }
        }
        return array_diff_key($metadata, self::custom());
    }

    /**
     * @return string|null The NameID format URI to force, or null to leave it to the request and metadata.
     */
    public static function nameid_format(): ?string {
        return self::NAMEID_FORMATS[self::value('nameid_format')] ?? null;
    }

    /**
     * Key transport for patches/totara-key-transport.php.
     *
     * @return array mode, block, and digest and mgf for rsa-oaep
     */
    public static function key_transport(): array {
        $config = match (self::value('key_transport')) {
            'stock' => ['mode' => 'stock'],
            'rsa-oaep-sha256-sha256' => ['mode' => 'rsa-oaep', 'digest' => 'sha256', 'mgf' => 'sha256'],
            'rsa-oaep-sha256-sha1' => ['mode' => 'rsa-oaep', 'digest' => 'sha256', 'mgf' => 'sha1'],
            'rsa-oaep-sha1-sha1' => ['mode' => 'rsa-oaep', 'digest' => 'sha1', 'mgf' => 'sha1'],
            'rsa-oaep-sha512-sha512' => ['mode' => 'rsa-oaep', 'digest' => 'sha512', 'mgf' => 'sha512'],
            'rsa-1_5' => ['mode' => 'rsa-1_5'],
        };
        $config['block'] = self::value('key_transport_block');
        return $config;
    }

    /**
     * What will go on the wire for the next encrypted assertion, after the
     * mounted config is applied.
     *
     * @return array mode, block, digest, mgf and source (default, saved or file)
     */
    public static function effective_key_transport(): array {
        require_once '/var/www/html/vendor/simplesamlphp/saml2-legacy/src/SAML2/totara-key-transport.php';
        $config = totara_key_transport_config();
        return match ($config['mode']) {
            // Fixed by SimpleSAMLphp, whatever the config says.
            'stock' => ['mode' => 'stock (xmlenc#rsa-oaep-mgf1p)', 'block' => 'aes128-cbc', 'digest' => 'sha1', 'mgf' => 'sha1', 'source' => $config['source']],
            'rsa-1_5' => ['mode' => 'rsa-1_5 (xmlenc#rsa-1_5)', 'block' => $config['block'], 'digest' => 'none', 'mgf' => 'none', 'source' => $config['source']],
            // Any other mode in the mounted file is treated as rsa-oaep.
            default => ['mode' => 'rsa-oaep (xmlenc11#rsa-oaep)', 'block' => $config['block'], 'digest' => $config['digest'], 'mgf' => $config['mgf'], 'source' => $config['source']],
        };
    }

    /**
     * Metadata keys a setting maps to that custom-saml20-idp-hosted.php sets,
     * so the page can say the setting is overridden.
     *
     * @param string $key
     * @return array
     */
    public static function overridden_by_custom(string $key): array {
        $custom = self::custom();
        if (in_array($key, ['key_transport', 'key_transport_block'], true)) {
            return isset($custom['key_transport']) ? ['key_transport'] : [];
        }
        if ($key === 'nameid_format') {
            // custom-saml20-idp-hosted.php can only change what the metadata
            // advertises, the filter still decides what is sent.
            return [];
        }
        return array_keys(array_intersect_key(self::metadata($key), $custom));
    }

    /**
     * Settings that change the IdP metadata, by what they change there. A
     * service provider has to refresh the IdP metadata after one changes.
     *
     * @return array label => value as published
     */
    public static function published(): array {
        return [
            'signing certificates' => self::value('certificates'),
            // SimpleSAMLphp publishes validate.authnrequest, which only
            // 'required' sets, as WantAuthnRequestsSigned.
            'WantAuthnRequestsSigned' => self::value('signature_validation') === 'required' ? 'true' : 'false',
            'NameIDFormat' => self::nameid_format() ?? self::NAMEID_FORMATS['transient'],
        ];
    }

    /**
     * Every setting with its current value, grouped for the settings pages.
     *
     * @return array group => key => label, help, value, value_label, options, default_label, source, overridden
     */
    public static function describe(): array {
        $groups = [];
        foreach (self::definitions() as $key => $definition) {
            $value = self::value($key);
            $options = $definition['options'];
            $overridden = self::overridden_by_custom($key);
            $groups[$definition['group']][$key] = [
                'label' => $definition['label'],
                'help' => $definition['help'],
                'value' => $value,
                'value_label' => $options === null ? (string) $value : $options[$value],
                'options' => $options,
                'default_label' => $options === null ? (string) $definition['default'] : $options[$definition['default']],
                'source' => $overridden ? 'custom-saml20-idp-hosted.php' : (isset(self::saved()[$key]) ? 'saved' : 'default'),
                'overridden' => $overridden,
            ];
        }
        return $groups;
    }

    /**
     * @return array Names of the old environment variables that are still set.
     */
    public static function old_env_vars(): array {
        return array_values(array_filter(self::OLD_ENV_VARS, static fn(string $name) => getenv($name) !== false));
    }
}
