<?php

namespace SimpleSAML\Module\totara\Controller;

use SimpleSAML\Configuration;
use SimpleSAML\Error\NotFound;
use SimpleSAML\Locale\Translate;
use SimpleSAML\Module;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\totara\Metadata\Manager;
use SimpleSAML\Module\totara\RequestSignature;
use SimpleSAML\Module\totara\Settings;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;

/**
 * Admin page for one service provider: what the IdP read from its metadata,
 * and its overrides of the global settings.
 */
class ServiceProvider {
    /** @var Configuration */
    protected Configuration $config;

    /** @var Manager */
    protected Manager $metadata_manager;

    /** @var Menu */
    protected Menu $menu;

    public function __construct() {
        $this->config = Configuration::getInstance();
        $this->metadata_manager = Manager::make();
        $this->menu = new Menu();
    }

    /**
     * @param Request $request
     * @return Template
     */
    public function main(Request $request): Template {
        (new Utils\Auth())->requireAdmin();

        $entity_id = (string) $request->query->get('entity', '');
        $sp = $this->metadata_manager->find_entity($entity_id);
        if ($sp === null) {
            throw new NotFound('No service provider with entity ID ' . $entity_id);
        }

        $errors = [];
        if ($request->isMethod('post')) {
            if ($request->request->has('reset')) {
                Settings::reset_sp($entity_id);
                $this->redirect($entity_id, 'reset');
            }
            $errors = Settings::save_sp($entity_id, $request->request->all());
            if (!$errors) {
                $this->redirect($entity_id, 'saved');
            }
        }

        $t = new Template($this->config, 'totara:service_provider.twig');
        $t->data = [
            'pageid' => 'totara_service_provider',
            'entity_id' => $entity_id,
            'name' => $sp['entity']['name'],
            'url' => $sp['url'],
            'fetched' => date('Y-m-d H:i:s T', $sp['fetched']),
            'read' => $this->read($sp['metadata']),
            'signature' => $this->signature($sp['entity']['signature'] ?? null),
            'observed' => $this->observed(RequestSignature::observed()[$entity_id] ?? null),
            'settings' => Settings::describe_sp($entity_id),
            'override_count' => count(Settings::sp_saved($entity_id)),
            'key_transport' => Settings::effective_key_transport($entity_id),
            'errors' => $errors,
            'posted' => $errors ? $request->request->all() : [],
            'result' => (string) $request->query->get('result', ''),
            'global_settings_url' => Module::getModuleURL('totara/settings'),
            'refresh_url' => Module::getModuleURL('totara/metadata/refresh/' . $sp['key']),
            'view_url' => Module::getModuleURL('admin/federation/show', ['entityid' => $entity_id, 'set' => 'saml20-sp-remote']),
            'idp_login' => Module::getModuleURL('saml/idp/singleSignOnService', ['spentityid' => $entity_id]),
            'metadata_url' => Module::getModuleURL('totara/metadata'),
        ];

        $this->menu->addOption('logout', (new Utils\Auth())->getAdminLogoutURL(), Translate::noop('Log out'));
        return $this->menu->insert($t);
    }

    /**
     * Back to the page with a GET, so a reload does not post again.
     *
     * @param string $entity_id
     * @param string $result
     * @return never
     */
    protected function redirect(string $entity_id, string $result): never {
        (new Utils\HTTP())->redirectTrustedURL(Module::getModuleURL('totara/sp', ['entity' => $entity_id, 'result' => $result]));
        exit;
    }

    /**
     * The values in the service provider's metadata that change what the IdP does.
     *
     * @param array $metadata As SAMLParser::getMetadata20SP() gives it.
     * @return array label => [value, what the IdP does with it]
     */
    protected function read(array $metadata): array {
        $bool = static fn(string $key) => array_key_exists($key, $metadata) ? ($metadata[$key] ? 'true' : 'false') : 'not set';
        $nameid = $metadata['NameIDFormat'] ?? null;

        $read = [
            'WantAssertionsSigned' => [$bool('saml20.sign.assertion'), 'With "What is signed" on Default, false leaves the assertion unsigned.'],
            'AuthnRequestsSigned' => [$bool('validate.authnrequest'), 'true means every AuthnRequest must carry a valid signature, false means they are never checked.'],
            'NameIDFormat' => [is_array($nameid) ? implode(', ', $nameid) : ($nameid ?? 'not set'), 'With "NameID format" on Default, used when the AuthnRequest names no format.'],
        ];

        foreach ($metadata['keys'] ?? [] as $i => $key) {
            $uses = array_keys(array_filter(['signing' => $key['signing'] ?? false, 'encryption' => $key['encryption'] ?? false]));
            $read['Certificate ' . ($i + 1) . ' (' . implode(', ', $uses) . ')'] = [$this->describe_certificate($key['X509Certificate'] ?? ''), ''];
        }

        return $read;
    }

    protected function describe_certificate(string $base64): string {
        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split($base64, 64) . "-----END CERTIFICATE-----\n";
        $parsed = @openssl_x509_parse($pem);
        if (!$parsed) {
            return 'Could not read the certificate';
        }
        $subject = $parsed['subject']['CN'] ?? $parsed['name'] ?? '';
        $expires = date('Y-m-d', $parsed['validTo_time_t']);
        return trim($subject . ', expires ' . $expires . ($parsed['validTo_time_t'] < time() ? ' (expired)' : ''), ', ');
    }

    /**
     * @param array|null $signature As Metadata\SignatureCheck::check() gives it, or null for an entry fetched before it.
     * @return array status and detail
     */
    protected function signature(?array $signature): array {
        if ($signature === null) {
            return ['status' => 'Unknown', 'detail' => 'Fetched before the IdP checked metadata signatures. Refresh it to see.'];
        }
        if (!$signature['signed']) {
            return ['status' => 'Unsigned', 'detail' => ''];
        }
        $algorithm = self::short_algorithm($signature['algorithm']);
        if ($signature['valid']) {
            return ['status' => 'Signed, valid', 'detail' => $algorithm . '. Signed by a signing certificate the metadata lists itself. There is no trust anchor, so this does not say who signed it.'];
        }
        return ['status' => 'Signed, invalid', 'detail' => $algorithm . '. ' . ($signature['error'] ?? '')];
    }

    /**
     * @param array|null $observed As RequestSignature::observed() gives it for one service provider.
     * @return array|null
     */
    protected function observed(?array $observed): ?array {
        if ($observed === null) {
            return null;
        }
        return [
            'signed' => $observed['algorithm'] !== null,
            'algorithm' => $observed['algorithm'] === null ? null : self::short_algorithm($observed['algorithm']),
            'at' => date('Y-m-d H:i:s T', $observed['at']),
        ];
    }

    public static function short_algorithm(?string $uri): string {
        if ($uri === null || $uri === '') {
            return 'unknown algorithm';
        }
        $pos = strrpos($uri, '#');
        return $pos === false ? $uri : substr($uri, $pos + 1);
    }
}
