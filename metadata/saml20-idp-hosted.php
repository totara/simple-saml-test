<?php

/**
 * SAML 2.0 IdP configuration for SimpleSAMLphp.
 *
 * See: https://simplesamlphp.org/docs/stable/simplesamlphp-reference-idp-hosted
 */

use SimpleSAML\Module\totara\Settings;

/*
 * Certificates, signing, encryption and the rest picked on the admin settings page, see
 * modules/totara/src/Settings.php. Values from custom-saml20-idp-hosted.php still win over these.
 */
$settings = Settings::idp_metadata();
$extra = Settings::custom();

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
], $settings, $extra);
