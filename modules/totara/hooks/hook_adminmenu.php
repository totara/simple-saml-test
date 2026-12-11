<?php

use SimpleSAML\Module;
use SimpleSAML\XHTML\Template;

/**
 * Hook to add the IdP settings and Manage Service Providers pages to the admin menu.
 *
 * @param Template &$template
 * @return void
 */
function totara_hook_adminmenu(Template &$template): void
{
    $new_menu = [];
    $inserted = false;
    foreach ($template->data['menu'] as $i => $link) {
        if (!$inserted && $i === 'logout') {
            $new_menu += totara_admin_menu_links();
            $inserted = true;
        }

        $new_menu[$i] = $link;
    }

    if (!$inserted) {
        $new_menu += totara_admin_menu_links();
    }

    $template->data['menu'] = $new_menu;
}

/**
 * @return array The totara admin pages, as admin menu entries.
 */
function totara_admin_menu_links(): array
{
    return [
        'tidp_settings' => [
            'url' => Module::getModuleURL('totara/settings'),
            'name' => '{totara:link_settings}',
        ],
        'tmanage_metadata' => [
            'url' => Module::getModuleURL('totara/metadata'),
            'name' => '{totara:link_manage_metadata}',
        ],
    ];
}
