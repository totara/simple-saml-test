<?php

namespace SimpleSAML\Module\totara;

use SimpleSAML\Auth\State;
use SimpleSAML\Module\core\Auth\UserPassBase;
use SimpleSAML\XHTML\TemplateControllerInterface;
use Twig\Environment;

/**
 * Theme controller for the totara:simple theme.
 *
 * Gives the login page override (themes/simple/core/loginuserpass.twig) the
 * key transport presets and the session's current choice.
 */
class ThemeController implements TemplateControllerInterface
{
    /**
     * @param Environment $twig
     * @return void
     */
    public function setUpTwig(Environment &$twig): void {
    }

    /**
     * @param array $data
     * @return void
     */
    public function display(array &$data): void {
        // Only a login for a service provider runs authproc.idp, which saves
        // the choice. The admin login does not, so it gets no picker.
        // Since 2.3 the login controller passes formURL rather than AuthState,
        // so read the state id from the request on the core login page only.
        if (!isset($data['formURL']) || !str_contains($data['formURL'], 'core/loginuserpass?')) {
            return;
        }
        $state_id = $_GET['AuthState'] ?? null;
        if (!is_string($state_id) || $state_id === '') {
            return;
        }
        $state = State::loadState($state_id, UserPassBase::STAGEID, true);
        if (!isset($state['SPMetadata'])) {
            return;
        }

        $data['key_transport_field'] = KeyTransport::FIELD;
        $data['key_transport_options'] = KeyTransport::options();
        $data['key_transport_selected'] = KeyTransport::selected();
    }
}
