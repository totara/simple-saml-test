<?php

namespace SimpleSAML\Module\totara\Controller;

use SimpleSAML\Configuration;
use SimpleSAML\Locale\Translate;
use SimpleSAML\Module;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\totara\Settings;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;

/**
 * Admin page for the IdP settings. Saved to the metadata storage volume, see
 * \SimpleSAML\Module\totara\Settings.
 */
class AdminSettings {
    /** @var Configuration */
    protected Configuration $config;

    /** @var Menu */
    protected Menu $menu;

    public function __construct() {
        $this->config = Configuration::getInstance();
        $this->menu = new Menu();
    }

    /**
     * @param Request $request
     * @return Template
     */
    public function main(Request $request): Template {
        (new Utils\Auth())->requireAdmin();

        $errors = [];
        if ($request->isMethod('post')) {
            if ($request->request->has('reset')) {
                Settings::reset();
                $this->redirect('reset');
            }

            $before = Settings::value('certificates');
            $errors = Settings::save($request->request->all());
            if (!$errors) {
                $this->redirect(Settings::value('certificates') !== $before ? 'saved-certificates' : 'saved');
            }
        }

        $t = new Template($this->config, 'totara:admin_settings.twig');
        $t->data = [
            'pageid' => 'totara_admin_settings',
            'settings' => Settings::describe(),
            'errors' => $errors,
            'posted' => $errors ? $request->request->all() : [],
            'result' => (string) $request->query->get('result', ''),
            'old_env_vars' => Settings::old_env_vars(),
            'status_url' => Module::getModuleURL('totara/'),
            'metadata_url' => Module::getModuleURL('totara/metadata'),
            'idp_metadata_url' => Module::getModuleURL('saml/idp/metadata'),
        ];

        $this->menu->addOption('logout', (new Utils\Auth())->getAdminLogoutURL(), Translate::noop('Log out'));
        return $this->menu->insert($t);
    }

    /**
     * Back to the page with a GET, so a reload does not post again.
     *
     * @param string $result
     * @return never
     */
    protected function redirect(string $result): never {
        (new Utils\HTTP())->redirectTrustedURL(Module::getModuleURL('totara/settings', ['result' => $result]));
        exit;
    }
}
