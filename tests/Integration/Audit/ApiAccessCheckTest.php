<?php

/**
 * -------------------------------------------------------------------------
 * Configuration GLPI Auto plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/Configuration-glpi-auto
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Audit;

use APIClient;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Audit\Api\ApiAccess;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReport;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\ApiAccessCheck;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\Console\CliReport;
use GlpiPlugin\Configurationglpiauto\NotificationTargetConfig;
use GLPIKey;
use Log;
use NotificationEventMailing;
use OAuthClient;
use PHPUnit\Framework\TestCase;
use Profile_User;
use User;

/**
 * Issue #612 : accès par API dans un vrai GLPI. Clients, comptes et jetons fictifs ; les réglages et
 * les données d'origine sont remis à la fin.
 */
final class ApiAccessCheckTest extends TestCase
{
    /** Valeur témoin : ne doit ressortir nulle part, ni en clair, ni chiffrée, ni en partie. */
    private const WITNESS = 'cga612WITNESStoken0123456789abcdefABCDEF';

    private const CORE_KEYS = ['enable_api', 'enable_hlapi', 'enable_api_login_credentials', 'enable_api_login_external_token', 'purge_all'];

    /** @var array<string, mixed> */
    private array $core = [];

    private int $days = 90;

    /** @var list<int> clients d'API réels, désactivés le temps du test */
    private array $realClients = [];

    /** @var list<array{class-string<\CommonDBTM>, int}> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->core = \Config::getConfigurationValues('core', self::CORE_KEYS);
        $this->days = ApiAccess::days();
        \Config::setConfigurationValues('core', [
            'enable_api' => 1, 'enable_hlapi' => 1, 'enable_api_login_credentials' => 0, 'enable_api_login_external_token' => 1, 'purge_all' => 0,
        ]);
        foreach ((new APIClient())->find(['is_active' => 1]) as $row) {
            $this->realClients[] = (int) $row['id'];
        }
        $this->setActive($this->realClients, 0);
        $this->setDays(90);
    }

    protected function tearDown(): void
    {
        global $DB;

        foreach (array_reverse($this->created) as [$class, $id]) {
            (new $class())->delete(['id' => $id], true);
        }
        $DB->delete('glpi_oauth_access_tokens', ['identifier' => ['LIKE', 'cga612%']]);
        $this->setActive($this->realClients, 1);
        $this->setDays($this->days);
        \Config::setConfigurationValues('core', $this->core);
    }

    /** @param list<int> $ids */
    private function setActive(array $ids, int $active): void
    {
        global $DB;

        if ($ids !== []) {
            $DB->update(APIClient::getTable(), ['is_active' => $active], ['id' => $ids]);
        }
    }

    private function setDays(int $days): void
    {
        ConfigSettings::save(['save_api_access' => 1, 'audit_api_days' => $days], []);
    }

    /**
     * @template T of \CommonDBTM
     * @param class-string<T>      $class
     * @param array<string, mixed> $input
     */
    private function add(string $class, array $input): int
    {
        $id = (int) (new $class())->add($input);
        $this->assertGreaterThan(0, $id);
        $this->created[] = [$class, $id];

        return $id;
    }

    /** @param array<string, mixed> $input */
    private function addClient(array $input, int $changedDaysAgo = 0): int
    {
        global $DB;

        $id = $this->add(APIClient::class, $input + [
            'name' => 'CGA 612 client', 'is_active' => 1, 'entities_id' => 0, 'is_recursive' => 1,
            'ipv4_range_start' => '192.0.2.10', 'ipv4_range_end' => '192.0.2.20', 'ipv6' => '::1', 'app_token' => self::WITNESS,
        ]);
        $DB->update(APIClient::getTable(), ['date_mod' => date('Y-m-d H:i:s', time() - $changedDaysAgo * 86400)], ['id' => $id]);

        return $id;
    }

    private function addUser(string $name, bool $withTokens): int
    {
        global $DB;

        $id = $this->add(User::class, ['name' => $name, 'is_active' => 1, 'authtype' => 1]);
        if ($withTokens) {
            $token = (new GLPIKey())->encrypt(self::WITNESS);
            $DB->update(User::getTable(), ['api_token' => $token, 'personal_token' => $token], ['id' => $id]);
        }

        return $id;
    }

    private function grant(int $usersId, int $profilesId): void
    {
        $this->assertGreaterThan(0, (int) (new Profile_User())->add(['users_id' => $usersId, 'profiles_id' => $profilesId, 'entities_id' => 0, 'is_recursive' => 1]));
    }

    /** @return array<string, string> */
    private function statuses(): array
    {
        return array_column(ApiAccess::view()['rows'], 'status', 'key');
    }

    /** @return array<string, string> noms affichés => adresse */
    private function links(string $key): array
    {
        return array_column(ApiAccess::view()['rows'], 'links', 'key')[$key];
    }

    public function testDisabledApiIsNotApplicable(): void
    {
        $this->addClient(['ipv4_range_start' => '', 'ipv4_range_end' => '', 'ipv6' => '', 'app_token' => '']);
        \Config::setConfigurationValues('core', ['enable_api' => 0, 'enable_hlapi' => 0]);
        $statuses = $this->statuses();

        $this->assertSame('ok', $statuses['legacy_usage']);
        foreach (['client_address', 'client_token', 'login_password', 'oauth_scope', 'oauth_usage'] as $key) {
            $this->assertSame('na', $statuses[$key], $key);
        }
    }

    public function testClientOpenToEveryAddressWithoutATokenIsCritical(): void
    {
        $this->addClient(['name' => 'CGA 612 open', 'ipv4_range_start' => '', 'ipv4_range_end' => '', 'ipv6' => '', 'app_token' => '']);
        \Config::setConfigurationValues('core', ['enable_api_login_credentials' => 1]);
        $statuses = $this->statuses();

        // La fiche enregistre un jeton vide sous forme chiffrée : la colonne remplie ne prouve rien.
        $this->assertSame(56, strlen((new GLPIKey())->encrypt('')));
        $this->assertSame('critical', $statuses['client_address']);
        $this->assertSame('warning', $statuses['client_token']);
        $this->assertSame('warning', $statuses['login_password']);
        $this->assertSame('unverifiable', $statuses['legacy_usage'], 'GLPI records nothing about this client');
        $this->assertArrayHasKey('CGA 612 open', $this->links('client_address'));
        $this->assertSame('critical', AuditControlCatalog::evaluate()['statuses']['api_access']);
    }

    public function testRestrictedClientIsCompliant(): void
    {
        $this->addClient([]);
        $statuses = $this->statuses();

        $this->assertSame('ok', $statuses['client_address']);
        $this->assertSame('ok', $statuses['client_token']);
        $this->assertSame('ok', $statuses['login_password']);
    }

    public function testUsageComesFromTheHistoryOfTheClient(): void
    {
        global $DB;

        $id = $this->addClient(['dolog_method' => APIClient::DOLOG_HISTORICAL], 200);
        $this->assertSame('warning', $this->statuses()['legacy_usage']);
        $this->assertSame([$id => 'CGA 612 client'], ApiAccess::view()['unused']);

        // Même écriture que le cœur (API::logEndpointUsage()).
        Log::history($id, 'APIClient', [0, '', "Enpoint 'initSession' called by 192.0.2.10"], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        $this->assertSame('ok', $this->statuses()['legacy_usage']);
        $this->assertSame([], ApiAccess::view()['unused']);
        $this->assertFalse(ApiAccess::disableUnusedClient($id), 'the proof is read again when acting');

        $DB->update(Log::getTable(), ['date_mod' => date('Y-m-d H:i:s', time() - 150 * 86400)], ['itemtype' => 'APIClient', 'items_id' => $id]);
        $this->assertSame('warning', $this->statuses()['legacy_usage']);
        $this->assertSame([], ApiAccess::view()['unused'], 'a client that was used is never offered');

        $this->setDays(0);
        $this->assertSame('na', $this->statuses()['legacy_usage']);
    }

    public function testOnlyAProvenUnusedClientIsDisabled(): void
    {
        $unused = $this->addClient(['name' => 'CGA 612 unused', 'dolog_method' => APIClient::DOLOG_HISTORICAL], 200);
        $unknown = $this->addClient(['name' => 'CGA 612 unknown'], 200);

        $this->assertFalse(ApiAccess::disableUnusedClient($unknown));
        $this->assertTrue(ApiAccess::disableUnusedClient($unused));
        $this->assertFalse(ApiAccess::disableUnusedClient(0));

        $client = new APIClient();
        $this->assertTrue($client->getFromDB($unused));
        $this->assertSame(0, (int) $client->fields['is_active']);
        $this->assertSame(self::WITNESS, (new GLPIKey())->decrypt($client->fields['app_token']), 'nothing else changes');
        $this->assertTrue($client->getFromDB($unknown));
        $this->assertSame(1, (int) $client->fields['is_active']);
    }

    public function testDisablingNeedsTheRightToUpdateTheConfiguration(): void
    {
        $id = $this->addClient(['dolog_method' => APIClient::DOLOG_HISTORICAL], 200);
        $rights = $_SESSION['glpiactiveprofile']['config'];
        $_SESSION['glpiactiveprofile']['config'] = READ;
        try {
            $this->assertSame([], ApiAccess::view()['unused']);
            $this->assertFalse(ApiAccess::disableUnusedClient($id));
        } finally {
            $_SESSION['glpiactiveprofile']['config'] = $rights;
        }
    }

    public function testTokensOfAdministrationAndDisabledAccounts(): void
    {
        $admin = $this->addUser('cga612-admin', true);
        $this->grant($admin, 4);
        $plain = $this->addUser('cga612-plain', true);
        $this->grant($plain, 1);
        $tokenless = $this->addUser('cga612-tokenless', false);
        $this->grant($tokenless, 4);
        $left = $this->addUser('cga612-left', true);
        $this->assertTrue((new User())->update(['id' => $left, 'is_active' => 0]));

        $state = ApiAccess::collect();
        foreach (['admin_api', 'admin_remote'] as $list) {
            $names = array_column($state[$list], 'name');
            $this->assertContains('cga612-admin', $names);
            $this->assertNotContains('cga612-plain', $names);
            $this->assertNotContains('cga612-tokenless', $names);
            $this->assertNotContains('cga612-left', $names);
        }
        $disabled = array_column($state['disabled'], 'name');
        $this->assertContains('cga612-left', $disabled);
        $this->assertNotContains('cga612-admin', $disabled);

        $this->assertSame('warning', $this->statuses()['admin_api_token']);
        \Config::setConfigurationValues('core', ['enable_api' => 0]);
        $this->assertSame('info', $this->statuses()['admin_api_token'], 'tokens refused while the API is off');
    }

    public function testNamesOfUnreadableAccountsAreOnlyCounted(): void
    {
        $this->grant($this->addUser('cga612-hidden', true), 4);
        $rights = $_SESSION['glpiactiveprofile']['user'];
        $_SESSION['glpiactiveprofile']['user'] = 0;
        try {
            $rows = array_column(ApiAccess::view()['rows'], null, 'key');
            $this->assertSame('warning', $rows['admin_api_token']['status']);
            $this->assertSame([], $rows['admin_api_token']['links']);
            $this->assertStringNotContainsString('cga612-hidden', (string) json_encode($rows));
        } finally {
            $_SESSION['glpiactiveprofile']['user'] = $rights;
        }
    }

    public function testOauthClients(): void
    {
        global $DB;

        $known = countElementsInTable('glpi_oauthclients');
        $id = $this->add(OAuthClient::class, ['name' => 'CGA 612 OAuth', 'grants' => ['password'], 'scopes' => ['api']]);
        $client = array_column(ApiAccess::collect()['oauth'], null, 'id')[$id];
        $this->assertSame(['api'], $client['scopes']);
        $this->assertSame(['password'], $client['grants']);
        $this->assertFalse($client['restricted']);
        $this->assertNull($client['last_token']);
        $this->assertSame('warning', $this->statuses()['oauth_scope']);

        $oauth = new OAuthClient();
        $this->assertTrue($oauth->getFromDB($id));
        $DB->insert('glpi_oauth_access_tokens', [
            'identifier' => 'cga612' . self::WITNESS, 'client' => $oauth->fields['identifier'], 'date_expiration' => date('Y-m-d H:i:s', time() + 1800),
        ] + ($DB->fieldExists('glpi_oauth_access_tokens', 'uuid') ? ['uuid' => 'cga612-uuid'] : []));
        $client = array_column(ApiAccess::collect()['oauth'], null, 'id')[$id];
        $this->assertNotNull($client['last_token']);
        if ($known === 0) {
            $this->assertSame('ok', $this->statuses()['oauth_usage']);
        }
        $this->assertStringNotContainsString($oauth->fields['identifier'], (string) json_encode(ApiAccess::view()));
    }

    /**
     * Le jeton témoin est posé partout où GLPI en garde un, puis cherché dans tout ce qui sort de
     * l'audit : données, page, JSON de la console, rapport par courriel et journaux.
     */
    public function testNoTokenEverLeavesTheDatabase(): void
    {
        global $DB;

        $before = $this->logSizes();
        $clientId = $this->addClient(['name' => 'CGA 612 witness', 'dolog_method' => APIClient::DOLOG_HISTORICAL], 200);
        $admin = $this->addUser('cga612-admin', true);
        $this->grant($admin, 4);
        $left = $this->addUser('cga612-left', true);
        $this->assertTrue((new User())->update(['id' => $left, 'is_active' => 0]));
        $oauthId = $this->add(OAuthClient::class, ['name' => 'CGA 612 OAuth', 'grants' => ['password'], 'scopes' => ['api']]);
        $this->assertTrue((new OAuthClient())->update(['id' => $oauthId, 'secret' => self::WITNESS, 'redirect_uri' => []]));

        $needles = [self::WITNESS, substr(self::WITNESS, 0, 10), substr(self::WITNESS, -10)];
        foreach (
            [
                [APIClient::getTable(), $clientId, 'app_token'], [User::getTable(), $admin, 'api_token'], [User::getTable(), $admin, 'personal_token'],
                [User::getTable(), $left, 'api_token'], ['glpi_oauthclients', $oauthId, 'secret'],
            ] as [$table, $id, $column]
        ) {
            $stored = (string) $DB->request(['SELECT' => [$column], 'FROM' => $table, 'WHERE' => ['id' => $id]])->current()[$column];
            $this->assertSame(self::WITNESS, (new GLPIKey())->decrypt($stored), "$table.$column holds the witness");
            $needles[] = $stored;
        }

        $findings = (new ApiAccessCheck())->analyze();
        $report = AuditReport::build(['api_access'], $findings);
        $target = new NotificationTargetConfig(0, AuditReportCron::EVENT, Config::getConfig());
        $target->setEvent(NotificationEventMailing::class);
        $target->addDataForTemplate(AuditReportCron::EVENT, ['check_keys' => ['api_access']]);
        $this->assertTrue(ApiAccess::disableUnusedClient($clientId));

        $outputs = [
            'state'        => json_encode(ApiAccess::collect()),
            'page'         => $this->render(),
            'console JSON' => json_encode(CliReport::findings($findings)),
            'report'       => json_encode([$report, $target->data]),
            'history'      => json_encode(iterator_to_array($DB->request(['SELECT' => ['old_value', 'new_value'], 'FROM' => Log::getTable(), 'WHERE' => ['itemtype' => 'APIClient', 'items_id' => $clientId]]), false)),
            'log files'    => $this->newLogs($before),
        ];
        $this->assertStringContainsString('cga612-admin', $outputs['page'], 'the account itself is shown');
        foreach ($outputs as $where => $text) {
            $text = str_replace('\\/', '/', (string) $text);
            foreach ($needles as $needle) {
                $this->assertStringNotContainsString($needle, $text, $where);
            }
        }
    }

    private function render(): string
    {
        return TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_api_access.html.twig', [
            'api_access' => ApiAccess::view(), 'can_fix' => true, 'csrf_token' => 'cga612',
        ]);
    }

    /** @return array<string, int> */
    private function logSizes(): array
    {
        clearstatcache();
        $sizes = [];
        foreach (glob(constant('GLPI_LOG_DIR') . '/*.log') ?: [] as $file) {
            $sizes[$file] = (int) filesize($file);
        }

        return $sizes;
    }

    /** @param array<string, int> $before */
    private function newLogs(array $before): string
    {
        $text = '';
        foreach (array_keys($this->logSizes()) as $file) {
            $text .= (string) file_get_contents($file, false, null, $before[$file] ?? 0);
        }

        return $text;
    }

    public function testSectionShowsEveryControlEscapesNamesAndAsksForConfirmation(): void
    {
        $id = $this->addClient(['name' => '<script>cga612</script>', 'dolog_method' => APIClient::DOLOG_HISTORICAL, 'ipv6' => ''], 200);
        $html = $this->render();

        foreach (ApiAccess::KEYS as $key) {
            $this->assertStringContainsString('data-control="' . $key . '"', $html);
        }
        $this->assertStringNotContainsString('<script>cga612', $html);
        $this->assertStringContainsString('name="disable_api_client" value="' . $id . '"', $html);
        $this->assertStringContainsString('return confirm(', $html);
        $this->assertStringContainsString('name="_glpi_csrf_token"', $html);
    }

    public function testCheckIsRegisteredWithASecurityWeightAndNeverFixedInBulk(): void
    {
        $check = new ApiAccessCheck();

        $this->assertContains(ApiAccessCheck::class, AuditService::getRegisteredChecks());
        $this->assertSame(AuditControlCatalog::WEIGHT_SECURITY, AuditControlCatalog::weight('api_access'));
        $this->assertFalse($check->canFix());
        foreach ($check->analyze() as $finding) {
            $this->assertInstanceOf(AuditFinding::class, $finding);
            $this->assertFalse($finding->fixable);
        }
        $this->expectException(\LogicException::class);
        $check->fix();
    }

    public function testDelayIsBounded(): void
    {
        $this->setDays(99999);
        $this->assertSame(3650, ApiAccess::days());
        $this->setDays(-1);
        $this->assertSame(0, ApiAccess::days());
    }
}
