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
                $before = Settings::published();
                Settings::reset();
                $this->redirect('reset', array_keys(array_diff_assoc(Settings::published(), $before)));
            }

            $before = Settings::published();
            $errors = Settings::save($request->request->all());
            if (!$errors) {
                $changed = array_keys(array_diff_assoc(Settings::published(), $before));
                $this->redirect($changed ? 'saved-metadata' : 'saved', $changed);
            }
        }

        $t = new Template($this->config, 'totara:admin_settings.twig');
        $t->data = [
            'pageid' => 'totara_admin_settings',
            'settings' => Settings::describe(),
            'errors' => $errors,
            'posted' => $errors ? $request->request->all() : [],
            'result' => (string) $request->query->get('result', ''),
            'metadata_changed' => array_values(array_intersect(array_keys(Settings::published()), explode(',', (string) $request->query->get('changed', '')))),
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
     * @param array $changed What changed in the IdP metadata, see Settings::published().
     * @return never
     */
    protected function redirect(string $result, array $changed = []): never {
        $params = ['result' => $result];
        if ($changed) {
            $params['changed'] = implode(',', $changed);
        }
        (new Utils\HTTP())->redirectTrustedURL(Module::getModuleURL('totara/settings', $params));
        exit;
    }
}
