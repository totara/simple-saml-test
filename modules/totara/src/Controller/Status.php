<?php

namespace SimpleSAML\Module\totara\Controller;

use SimpleSAML\Auth\Simple;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module;
use SimpleSAML\Module\totara\Settings;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;

/**
 * Front page of the test IdP: what it will send right now. Public, read only.
 * The settings are changed on the admin settings page.
 */
class Status {
    /** @var Configuration */
    protected Configuration $config;

    public function __construct() {
        $this->config = Configuration::getInstance();
    }

    /**
     * @param Request $request
     * @return Template
     */
    public function main(Request $request): Template {
        $handler = MetaDataStorageHandler::getMetadataHandler();
        $entity_id = $handler->getMetaDataCurrentEntityID('saml20-idp-hosted');
        $idp = $handler->getMetaDataConfig($entity_id, 'saml20-idp-hosted');

        $sp_overrides = [];
        foreach (array_keys(Settings::sp_all()) as $sp_entity_id) {
            $sp_overrides[$sp_entity_id] = Settings::describe_overrides($sp_entity_id);
        }

        $t = new Template($this->config, 'totara:status.twig');
        $t->data = [
            'pageid' => 'totara_status',
            'settings' => Settings::describe(),
            'sp_overrides' => $sp_overrides,
            'encryption' => $idp->getOptionalBoolean('assertion.encryption', false),
            'key_transport' => Settings::effective_key_transport(),
            'old_env_vars' => Settings::old_env_vars(),
            'entity_id' => $entity_id,
            'sp_count' => count($handler->getList('saml20-sp-remote')),
            'logged_in' => (new Simple($idp->getString('auth')))->isAuthenticated(),
            'is_admin' => (new Utils\Auth())->isAdmin(),
            'settings_url' => Module::getModuleURL('totara/settings'),
            'admin_url' => Module::getModuleURL('admin/'),
            'metadata_url' => Module::getModuleURL('totara/metadata'),
            'idp_metadata_url' => Module::getModuleURL('saml/idp/metadata'),
            'idp_logout' => Module::getModuleURL('saml/idp/singleLogout', ['ReturnTo' => Module::getModuleURL('totara/')]),
        ];

        return $t;
    }
}
