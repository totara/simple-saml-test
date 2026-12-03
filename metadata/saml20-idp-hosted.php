<?php

/**
 * SAML 2.0 IdP configuration for SimpleSAMLphp.
 *
 * See: https://simplesamlphp.org/docs/stable/simplesamlphp-reference-idp-hosted
 */


$extra = [];
if (file_exists('/var/www/custom-saml20-idp-hosted.php')) {
    $extra = include('/var/www/custom-saml20-idp-hosted.php');
    if (!is_array($extra)) {
        $extra = [];
    }
}

/*
 * Signing keys, picked with the CERTIFICATES environment variable. Paths are relative to the cert
 * directory. Values from custom-saml20-idp-hosted.php still win over these.
 */
$certificates_mode = getenv('CERTIFICATES') ?: 'default';
$certificates = match ($certificates_mode) {
    'default' => [
        'privatekey' => 'server.pem',
        'certificate' => 'server.crt',
    ],
    // Mid-rollover: the metadata lists new_server.crt first and server.crt second, and the IdP
    // signs with server.crt. An SP that only checks the first certificate will reject it.
    'rollover' => [
        'privatekey' => 'server.pem',
        'certificate' => 'server.crt',
        'new_privatekey' => 'new_server.pem',
        'new_certificate' => 'new_server.crt',
    ],
    'new' => [
        'privatekey' => 'new_server.pem',
        'certificate' => 'new_server.crt',
    ],
    'expired' => [
        'privatekey' => 'expired_server.pem',
        'certificate' => 'expired_server.crt',
    ],
    default => throw new \Exception(
        "Unknown CERTIFICATES value '{$certificates_mode}'. Use default, rollover, new or expired."
    ),
};

/*
 * Assertion encryption, picked with the ENCRYPTION environment variable. A service provider's metadata can still turn
 * it on or off for that provider, and custom-saml20-idp-hosted.php still wins over this.
 */
$encryption_mode = getenv('ENCRYPTION') ?: 'off';
$encryption = match ($encryption_mode) {
    'on' => ['assertion.encryption' => true],
    'off' => ['assertion.encryption' => false],
    default => throw new \Exception("Unknown ENCRYPTION value '{$encryption_mode}'. Use on or off."),
};

/*
 * Checking the signatures on messages from service providers, picked with the SIGNATURE_VALIDATION environment variable.
 * custom-saml20-idp-hosted.php still wins over this.
 *
 * off: logout messages are never checked.
 * on: logout messages are checked when they carry a signature. Unsigned ones are still accepted.
 * required: logout messages must be signed, and the signature must be valid.
 *
 * AuthnRequests follow AuthnRequestsSigned in the service provider's metadata in every mode, because SimpleSAMLphp turns
 * it into validate.authnrequest on the service provider and that wins over these values. validate.authnrequest here only
 * matters for a service provider whose metadata leaves the attribute out.
 */
$signature_validation_mode = getenv('SIGNATURE_VALIDATION') ?: 'off';
$signature_validation = match ($signature_validation_mode) {
    'off' => [
        'validate.logout' => false,
        'redirect.validate' => false,
    ],
    'on' => [
        'redirect.validate' => false,
    ],
    'required' => [
        'validate.logout' => true,
        'validate.authnrequest' => true,
        'redirect.validate' => true,
    ],
    default => throw new \Exception(
        "Unknown SIGNATURE_VALIDATION value '{$signature_validation_mode}'. Use off, on or required."
    ),
};

$metadata['urn:x-simplesaml:idp-' . getenv('LISTEN_PORT')] = array_merge([
    /*
     * The hostname of the server (VHOST) that will use this SAML entity.
     *
     * Can be '__DEFAULT__', to use this entry by default.
     */
    'host' => '__DEFAULT__',

    /*
     * Authentication source to use. Must be one that is configured in
     * 'config/authsources.php'.
     */
    'auth' => 'example-userpass',

    'redirect.sign' => true,

    /* Uncomment the following to use the uri NameFormat on attributes. */
    //
    // 'attributes.NameFormat' => 'urn:oasis:names:tc:SAML:2.0:attrname-format:uri',
    //
    // 'authproc' => array(
    //    1 => array(
    //        'class' => 'saml:TransientNameID',
    //    ),
    //     2 => array(
    //         'class' => 'saml:PersistentNameID',
    //         'attribute' => 'eduPersonPrincipalName',
    //     ),
    //     3 => array(
    //         'class' => 'saml:AttributeNameID',
    //         'attribute' => 'mail',
    //         'Format' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:emailAddress',
    //     ),
    // ),
    //
    // 'NameIDFormat' => [
    //     'urn:oasis:names:tc:SAML:2.0:nameid-format:transient ',
    //     'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent ',
    //     'urn:oasis:names:tc:SAML:2.0:nameid-format:emailAddress ',
    // ],

    /*
     * Uncomment the following to specify the registration information in the
     * exported metadata. Refer to:
     * http://docs.oasis-open.org/security/saml/Post2.0/saml-metadata-rpi/v1.0/cs01/saml-metadata-rpi-v1.0-cs01.html
     * for more information.
     */
    /*
    'RegistrationInfo' => [
        'authority' => 'urn:mace:example.org',
        'instant' => '2008-01-17T11:28:03Z',
        'policies' => [
            'en' => 'http://example.org/policy',
            'es' => 'http://example.org/politica',
        ],
    ],
    */
], $certificates, $encryption, $signature_validation, $extra);
