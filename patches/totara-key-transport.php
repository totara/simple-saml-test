<?php
/**
 * Configurable key transport for the SimpleSAMLphp test IdP.
 *
 * SimpleSAMLphp hardcodes rsa-oaep-mgf1p key transport (SAML2/IdP/SAML2.php)
 * and AES-128-CBC block encryption (saml2/EncryptedAssertion.php), and the
 * bundled xmlseclibs can only do SHA-1 OAEP. None of that is configurable, so
 * this file re-wraps the content encryption key after the fact using phpseclib
 * and rewrites the algorithm declarations to match.
 *
 * Copied into the vendored saml2 library at build time and called from the hook
 * added by patches/key-transport.patch. It does nothing unless the admin
 * settings page or the mounted IdP config asks for it - see "Key Transport
 * Algorithms" in the README.
 */

function totara_key_transport_config(): array {
    $defaults = [
        // 'stock'    - leave SimpleSAMLphp alone (rsa-oaep-mgf1p + aes128-cbc)
        // 'rsa-oaep' - xmlenc11#rsa-oaep with a configurable digest and MGF1 hash
        // 'rsa-1_5'  - xmlenc#rsa-1_5, RSA PKCS#1 v1.5 with no digest or MGF
        'mode'   => 'stock',
        'block'  => 'aes256-gcm', // aes128-cbc | aes256-cbc | aes128-gcm | aes256-gcm
        'digest' => 'sha256',     // OAEP digest
        'mgf'    => 'sha256',     // MGF1 hash
    ];

    $config = $defaults;
    $config['source'] = 'default';

    // The key transport picked on the admin settings page, or on the page of
    // the service provider this response is for. The module class is only
    // there when SimpleSAMLphp's autoloader is, so a bare CLI script skips
    // this.
    if (class_exists(\SimpleSAML\Module\totara\Settings::class)) {
        $settings = \SimpleSAML\Module\totara\Settings::class;
        $sp = $settings::current_sp();
        $overrides = $sp === null ? [] : $settings::sp_saved($sp);
        $saved = $settings::saved();
        if (isset($overrides['key_transport']) || isset($overrides['key_transport_block'])) {
            $config = ['source' => 'service provider'] + $settings::key_transport($sp) + $config;
        } elseif (isset($saved['key_transport']) || isset($saved['key_transport_block'])) {
            $config = ['source' => 'saved'] + $settings::key_transport() + $config;
        }
    }

    // The mounted config wins over the settings page.
    $file = totara_key_transport_file_config();
    if ($file !== null) {
        $config = ['source' => 'file'] + $file + $config;
    }

    return $config;
}

/** The key transport settings from the mounted config, or null when none are set. */
function totara_key_transport_file_config(): ?array {
    // Preferred source: the 'key_transport' key of the mounted IdP config, so
    // the setting lives with the rest of the local IdP configuration and
    // survives the container being recreated.
    foreach (['/var/www/custom-saml20-idp-hosted.php', '/var/www/key-transport.php'] as $path) {
        if (!is_file($path)) {
            continue;
        }
        $custom = include $path;
        if (!is_array($custom)) {
            continue;
        }
        if (isset($custom['key_transport']) && is_array($custom['key_transport'])) {
            return $custom['key_transport'];
        }
        if (isset($custom['mode'])) {
            return $custom;
        }
    }

    return null;
}

function totara_key_transport_autoload(): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    spl_autoload_register(static function (string $class): void {
        foreach ([
            'phpseclib3\\' => '/var/www/html/vendor/phpseclib/phpseclib/phpseclib/',
            'ParagonIE\\ConstantTime\\' => '/var/www/html/vendor/paragonie/constant_time_encoding/src/',
        ] as $prefix => $base) {
            if (str_starts_with($class, $prefix)) {
                $file = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
                return;
            }
        }
    });
}

/** Map an xmlenc block-cipher shorthand to its URI and key size. */
function totara_key_transport_block_algorithm(string $name): array {
    return match ($name) {
        'aes128-cbc' => ['http://www.w3.org/2001/04/xmlenc#aes128-cbc', 16],
        'aes256-cbc' => ['http://www.w3.org/2001/04/xmlenc#aes256-cbc', 32],
        'aes128-gcm' => ['http://www.w3.org/2009/xmlenc11#aes128-gcm', 16],
        'aes256-gcm' => ['http://www.w3.org/2009/xmlenc11#aes256-gcm', 32],
        default      => throw new \Exception('key_transport: unsupported block algorithm ' . $name),
    };
}

/**
 * Rewrite the <xenc:EncryptedKey> inside an <xenc:EncryptedData> element so the
 * content encryption key is wrapped with RSA-OAEP using a configurable digest
 * and MGF1 hash, or with RSA PKCS#1 v1.5 for mode 'rsa-1_5', and the
 * declarations say so.
 *
 * @param \DOMElement $encryptedData
 * @param string      $cek        raw content encryption key bytes
 * @param string      $publicPem  SP public certificate/key in PEM form
 */
function totara_key_transport_rewrap_key(\DOMElement $encryptedData, string $cek, string $publicPem, array $config): void {
    totara_key_transport_autoload();

    $xencNs   = 'http://www.w3.org/2001/04/xmlenc#';
    $xenc11Ns = 'http://www.w3.org/2009/xmlenc11#';

    $doc   = $encryptedData->ownerDocument;
    $xpath = new \DOMXPath($doc);
    $xpath->registerNamespace('xenc', $xencNs);

    $encKeyList = $xpath->query('.//xenc:EncryptedKey', $encryptedData);
    if ($encKeyList->length === 0) {
        throw new \Exception('key_transport: no EncryptedKey to rewrite');
    }
    /** @var \DOMElement $encKey */
    $encKey = $encKeyList->item(0);

    $pkcs1 = $config['mode'] === 'rsa-1_5';

    // Re-wrap the CEK with the requested padding and OAEP parameters.
    $rsa = \phpseclib3\Crypt\PublicKeyLoader::load($publicPem);
    if ($pkcs1) {
        $rsa = $rsa->withPadding(\phpseclib3\Crypt\RSA::ENCRYPTION_PKCS1);
    } else {
        $rsa = $rsa->withPadding(\phpseclib3\Crypt\RSA::ENCRYPTION_OAEP)
            ->withHash($config['digest'])
            ->withMGFHash($config['mgf']);
    }
    $wrapped = $rsa->encrypt($cek);

    // Replace the ciphertext.
    $cipherValue = $xpath->query('.//xenc:CipherData/xenc:CipherValue', $encKey)->item(0);
    if (!$cipherValue instanceof \DOMElement) {
        throw new \Exception('key_transport: no CipherValue in EncryptedKey');
    }
    $cipherValue->nodeValue = base64_encode($wrapped);

    // Replace the EncryptionMethod with xmlenc#rsa-1_5, which takes no
    // parameters, or xmlenc11#rsa-oaep plus its parameters.
    $oldMethod = $xpath->query('./xenc:EncryptionMethod', $encKey)->item(0);
    $newMethod = $doc->createElementNS($xencNs, 'xenc:EncryptionMethod');
    $newMethod->setAttribute('Algorithm', $pkcs1 ? $xencNs . 'rsa-1_5' : $xenc11Ns . 'rsa-oaep');

    if (!$pkcs1) {
        totara_key_transport_add_oaep_params($newMethod, $config);
    }

    if ($oldMethod instanceof \DOMElement) {
        $encKey->replaceChild($newMethod, $oldMethod);
    } else {
        $encKey->insertBefore($newMethod, $encKey->firstChild);
    }
}

/** Add the <ds:DigestMethod> and <xenc11:MGF> children of an rsa-oaep EncryptionMethod. */
function totara_key_transport_add_oaep_params(\DOMElement $method, array $config): void {
    $xenc11Ns = 'http://www.w3.org/2009/xmlenc11#';
    $dsNs     = 'http://www.w3.org/2000/09/xmldsig#';
    $doc      = $method->ownerDocument;

    $digestUri = match ($config['digest']) {
        'sha1'   => 'http://www.w3.org/2000/09/xmldsig#sha1',
        'sha256' => 'http://www.w3.org/2001/04/xmlenc#sha256',
        'sha384' => 'http://www.w3.org/2001/04/xmldsig-more#sha384',
        'sha512' => 'http://www.w3.org/2001/04/xmlenc#sha512',
        default  => throw new \Exception('key_transport: unsupported digest ' . $config['digest']),
    };
    $digest = $doc->createElementNS($dsNs, 'ds:DigestMethod');
    $digest->setAttribute('Algorithm', $digestUri);
    $method->appendChild($digest);

    $mgf = $doc->createElementNS($xenc11Ns, 'xenc11:MGF');
    $mgf->setAttribute('Algorithm', $xenc11Ns . 'mgf1' . $config['mgf']);
    $method->appendChild($mgf);
}
