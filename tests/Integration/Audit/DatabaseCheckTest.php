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

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditHistory;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DatabaseRetentionCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DatabaseStateCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseReader;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseReport;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseRetention;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseRules;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseState;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeCache;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use PHPUnit\Framework\TestCase;

/**
 * Issues #607 et #613 : état de la base et conservation des journaux dans un vrai GLPI. Les réglages
 * et actions d'origine sont remis à la fin ; les écarts de structure sont simulés dans l'état lu,
 * sauf pour une table témoin créée puis supprimée.
 *
 * @phpstan-import-type State from DatabaseReader
 */
final class DatabaseCheckTest extends TestCase
{
    private const WITNESS = 'glpi_plugin_configurationglpiauto_test607';

    private const TASKS = ['PurgeLogs', 'logs', 'purgesessionhistory', 'queuednotificationclean', 'queuedwebhookclean'];

    /** @var array<string, mixed> */
    private array $core = [];

    /** @var array<string, mixed> */
    private array $settings = [];

    /** @var list<array<string, mixed>> */
    private array $tasks = [];

    protected function setUp(): void
    {
        global $DB;

        $keys = array_merge(array_keys(DatabaseRules::PURGE_SETTINGS), ['login_history_retention_days']);
        $this->core = \Config::getConfigurationValues('core', $keys);
        $this->settings = array_intersect_key(Config::getConfig()->fields, DatabaseReport::SETTINGS + ['audit_database_exceptions' => 0, 'audit_eol_enabled' => 0]);
        $this->tasks = iterator_to_array($DB->request(['FROM' => CronTask::getTable(), 'WHERE' => ['name' => self::TASKS]]), false);
        // Base saine : purges actives et à l'heure, durées dans la fourchette conseillée.
        $healthy = ['state' => 1, 'mode' => 2, 'lastrun' => date('Y-m-d H:i:s'), 'hourmin' => 0, 'hourmax' => 24, 'param' => 400];
        if ($DB->fieldExists(CronTask::getTable(), 'next_run')) {
            $healthy['next_run'] = null;
        }
        $DB->update(CronTask::getTable(), $healthy, ['name' => self::TASKS]);
        \Config::setConfigurationValues('core', array_map(static fn (): int => 24, array_diff_key($this->core, ['login_history_retention_days' => 0])));
        if (isset($this->core['login_history_retention_days'])) {
            \Config::setConfigurationValues('core', ['login_history_retention_days' => 400]);
        }
        $this->save([]);
        DatabaseReader::remember(null);
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->dropTable(self::WITNESS, true);
        $DB->delete(AuditHistory::TABLE, ['source' => 'test607']);
        $DB->delete(EndOfLifeCache::TABLE, ['product' => 'mariadb', 'cycles' => ['LIKE', '%cga607%']]);
        foreach ($this->tasks as $row) {
            $DB->update(CronTask::getTable(), array_diff_key($row, ['id' => 0]), ['id' => $row['id']]);
        }
        \Config::setConfigurationValues('core', $this->core);
        $DB->update(Config::getTable(), $this->settings, ['id' => Config::getConfig()->getID()]);
        DatabaseReader::remember(null);
    }

    /** @param array<string, mixed> $post */
    private function save(array $post): void
    {
        $defaults = array_map(static fn (array $setting): int => $setting[0], DatabaseReport::SETTINGS);
        ConfigSettings::save($post + ['save_database' => 1, 'audit_database_exceptions' => []] + $defaults, []);
    }

    /** @param array<string, mixed> $values */
    private function setTask(string $name, array $values): void
    {
        global $DB;

        $DB->update(CronTask::getTable(), $values, ['name' => $name]);
    }

    /**
     * État sain, avec les écarts demandés.
     *
     * @param array<string, mixed> $values
     */
    private function simulate(array $values = []): void
    {
        /** @var State $state */
        $state = $values + [
            'server'     => ['server' => 'MySQL', 'version' => '9.7.1', 'supported' => true],
            'tables'     => [$this->table('glpi_configs', 16384)],
            'migrations' => array_fill_keys(array_keys(DatabaseRules::MIGRATIONS), []),
            'primary'    => ['glpi_configs'],
            'counters'   => [['table' => 'glpi_configs', 'type' => 'int', 'unsigned' => true]],
        ];
        DatabaseReader::remember($state);
    }

    /** @return array{name: string, rows: ?int, size: ?int, next: ?int} */
    private function table(string $name, ?int $size, ?int $next = 10, ?int $rows = 1200): array
    {
        return ['name' => $name, 'rows' => $rows, 'size' => $size, 'next' => $next];
    }

    /** @return array<string, array<string, mixed>> */
    private function rows(): array
    {
        return array_column(array_merge(DatabaseState::rows(), DatabaseRetention::rows()), null, 'key');
    }

    /** @return array<string, string> */
    private function statuses(): array
    {
        return array_map(static fn (array $row): string => (string) $row['status'], $this->rows());
    }

    public function testTheRealDatabaseIsReadWithoutError(): void
    {
        $state = DatabaseReader::state();
        $this->assertNotNull($state['server']);
        $this->assertNotNull($state['tables']);
        $this->assertNotNull($state['counters']);
        $this->assertContains('glpi_logs', array_column($state['tables'], 'name'));
        $this->assertContains('glpi_logs', (array) $state['primary']);
        $this->assertNotContains(null, $state['migrations']);
        $this->assertGreaterThan(0, DatabaseRetention::currentSize());
        // Un GLPI neuf n'a rien à migrer dans ses propres tables.
        foreach ($state['migrations'] as $key => $tables) {
            $core = array_filter((array) $tables, static fn (string $table): bool => !str_starts_with($table, 'glpi_plugin_'));
            $this->assertSame([], array_values($core), $key);
        }
        $this->assertSame(array_merge(DatabaseRules::STATE_KEYS, DatabaseRules::RETENTION_KEYS), array_keys($this->rows()));
    }

    public function testAnOldTableIsFoundWithTheCoreQueries(): void
    {
        global $DB;

        $DB->doQuery('CREATE TABLE `' . self::WITNESS . '` (`users_id` int NOT NULL, `day` datetime NULL, `name` varchar(20)) ENGINE=MyISAM ROW_FORMAT=FIXED DEFAULT CHARSET=latin1');
        DatabaseReader::remember(null);
        $state = DatabaseReader::state();

        foreach (['db_innodb', 'db_timestamps', 'db_utf8mb4', 'db_unsigned'] as $key) {
            $this->assertContains(self::WITNESS, (array) $state['migrations'][$key], $key);
        }
        $this->assertNotContains(self::WITNESS, (array) $state['primary']);
        // Table de plugin seulement : information, pas un défaut de GLPI.
        $this->assertSame('info', $this->statuses()['db_innodb']);
        $this->assertStringContainsString(self::WITNESS, (string) $this->rows()['db_primary_key']['value']);
    }

    public function testAHealthyInstanceHasNoFinding(): void
    {
        $this->simulate();

        $this->assertSame(['ok'], array_values(array_unique($this->statuses())));
        $this->assertSame([], (new DatabaseStateCheck())->analyze());
        $this->assertSame([], (new DatabaseRetentionCheck())->analyze());
    }

    public function testEachPendingMigrationGivesItsCommand(): void
    {
        $this->simulate(['migrations' => array_fill_keys(array_keys(DatabaseRules::MIGRATIONS), ['glpi_plugin_x_a', 'glpi_logs'])]);
        $rows = $this->rows();

        foreach (DatabaseRules::MIGRATIONS as $key => $command) {
            $this->assertSame('warning', $rows[$key]['status'], $key);
            $this->assertStringContainsString('php bin/console ' . $command, $rows[$key]['advice']);
            $this->assertStringStartsWith('glpi_logs', $rows[$key]['value'], 'core tables first');
            $this->assertContains(DatabaseState::DOC_URL, $rows[$key]['links']);
        }
        $this->assertCount(count(DatabaseRules::MIGRATIONS), (new DatabaseStateCheck())->analyze());
    }

    public function testServerVersionAndSupport(): void
    {
        $this->simulate(['server' => ['server' => 'MariaDB', 'version' => '10.5.4', 'supported' => false]]);
        $this->assertSame('critical', $this->statuses()['db_version']);
        $this->assertSame('unverifiable', $this->statuses()['db_support']);

        $this->simulate(['server' => ['server' => 'MySQL', 'version' => '8.0.36', 'supported' => true]]);
        $this->assertSame('ok', $this->statuses()['db_version']);
        $this->assertSame('warning', $this->statuses()['db_support']);
        $this->assertContains(DatabaseRules::SUPPORT_URLS['MySQL'], $this->rows()['db_support']['links']);
        $this->assertSame(['mysql'], DatabaseState::endOfLifeProducts());
    }

    public function testAShortSeriesUsesTheEndOfLifeCacheOnlyWhenEnabled(): void
    {
        global $DB;

        if (isset(EndOfLifeCache::all()['mariadb'])) {
            $this->markTestSkipped('real mariadb dates already in the cache');
        }
        $soon = date('Y-m-d', time() + 10 * 86400);
        EndOfLifeCache::store('mariadb', [
            ['cycle' => '11.5', 'codename' => 'cga607', 'eol' => '2024-11-21', 'latest' => ''],
            ['cycle' => '11.7', 'codename' => 'cga607', 'eol' => $soon, 'latest' => ''],
        ]);
        $server = static fn (string $version): array => ['server' => ['server' => 'MariaDB', 'version' => $version, 'supported' => true]];
        $id = Config::getConfig()->getID();

        $DB->update(Config::getTable(), ['audit_eol_enabled' => 0], ['id' => $id]);
        $this->simulate($server('11.5.2'));
        $this->assertSame('unverifiable', $this->statuses()['db_support']);

        $DB->update(Config::getTable(), ['audit_eol_enabled' => 1], ['id' => $id]);
        $this->assertSame('warning', $this->statuses()['db_support']);
        $this->simulate($server('11.7.2'));
        $this->assertSame('info', $this->statuses()['db_support']);
    }

    public function testMissingPrimaryKeyAndNearlyFullCounter(): void
    {
        $this->simulate([
            'tables'   => [$this->table('glpi_configs', 1), $this->table('glpi_logs', 1, 4000000000)],
            'counters' => [['table' => 'glpi_logs', 'type' => 'int', 'unsigned' => true]],
        ]);
        $rows = $this->rows();
        $this->assertSame('warning', $rows['db_primary_key']['status']);
        $this->assertSame('glpi_logs', $rows['db_primary_key']['value']);
        $this->assertSame('warning', $rows['db_auto_increment']['status']);
        $this->assertStringContainsString('93', $rows['db_auto_increment']['value']);

        $this->save(['audit_db_autoincrement' => 0]);
        $this->assertSame('na', $this->statuses()['db_auto_increment']);
    }

    public function testWithoutRightsNothingIsDeclaredCompliant(): void
    {
        $this->simulate([
            'server' => null, 'tables' => null, 'primary' => null, 'counters' => null,
            'migrations' => array_fill_keys(array_keys(DatabaseRules::MIGRATIONS), null),
        ]);
        $statuses = $this->statuses();
        foreach (array_merge(DatabaseRules::STATE_KEYS, ['db_big_tables', 'db_size']) as $key) {
            $this->assertSame('unverifiable', $statuses[$key], $key);
        }
        $findings = (new DatabaseStateCheck())->analyze();
        $this->assertCount(1, $findings);
        $this->assertTrue($findings[0]->unverifiable);
        $this->assertSame(AuditFinding::SEVERITY_INFO, $findings[0]->severity);
        $this->assertNull(DatabaseRetention::currentSize());
        $this->assertSame([], DatabaseState::endOfLifeProducts());
    }

    public function testARefusedQueryIsUnverifiableInsteadOfAnError(): void
    {
        $refused = $this->getMockBuilder(\DBmysql::class)->disableOriginalConstructor()->onlyMethods(['request', 'doQuery'])->getMock();
        $refused->method('request')->willThrowException(new \RuntimeException('denied'));
        $refused->method('doQuery')->willThrowException(new \RuntimeException('denied'));
        $state = (new DatabaseReader($refused))->read();

        $this->assertNull($state['server']);
        $this->assertNull($state['tables']);
        $this->assertNull($state['primary']);
        $this->assertSame([null], array_values(array_unique($state['migrations'])));
    }

    public function testShortAndLongRetentions(): void
    {
        $this->simulate();
        \Config::setConfigurationValues('core', ['purge_deleteitem' => 3, 'purge_adddevice' => -1, 'purge_updatedevice' => 2, 'purge_createitem' => 72]);
        $this->setTask('logs', ['param' => 30]);
        $rows = $this->rows();

        $this->assertSame('warning', $rows['db_retention_short']['status']);
        $this->assertCount(2, $rows['db_retention_short']['links'], 'history settings and the events task');
        $this->assertSame('warning', $rows['db_retention_long']['status']);

        // Purge arrêtée : rien n'est effacé, mais l'arrêt est signalé.
        $this->setTask('logs', ['state' => 0]);
        $this->setTask('PurgeLogs', ['state' => 0]);
        $statuses = $this->statuses();
        $this->assertSame('ok', $statuses['db_retention_short']);
        $this->assertSame('warning', $statuses['db_purge_tasks']);

        $this->save(['audit_retention_min' => 0, 'audit_retention_min_other' => 0, 'audit_retention_max' => 0]);
        $statuses = $this->statuses();
        $this->assertSame('na', $statuses['db_retention_short']);
        $this->assertSame('na', $statuses['db_retention_long']);
    }

    /** Un seul réglage hors du commun à la fois : le résultat vient bien de celui-ci. */
    #[\PHPUnit\Framework\Attributes\DataProvider('singleRetentions')]
    public function testEachRetentionIsComparedToItsOwnMinimum(string $name, int $months, string $short, string $long): void
    {
        $this->simulate();
        \Config::setConfigurationValues('core', [
            'purge_deleteitem' => 24, 'purge_adddevice' => 24, 'purge_updatedevice' => 24, 'purge_createitem' => 24, $name => $months,
        ]);
        $statuses = $this->statuses();
        $this->assertSame($short, $statuses['db_retention_short']);
        $this->assertSame($long, $statuses['db_retention_long']);
    }

    /** @return array<string, array{string, int, string, string}> */
    public static function singleRetentions(): array
    {
        return [
            'all compliant'                 => ['purge_deleteitem', 24, 'ok', 'ok'],
            'security record too short'     => ['purge_deleteitem', 3, 'warning', 'ok'],
            'purged at once'                => ['purge_adddevice', -1, 'warning', 'ok'],
            'other record, short but valid' => ['purge_updatedevice', 2, 'ok', 'ok'],
            'kept too long'                 => ['purge_createitem', 72, 'ok', 'warning'],
        ];
    }

    public function testLoginHistoryOfGlpi12(): void
    {
        if (!isset($this->core['login_history_retention_days'])) {
            $this->markTestSkipped('GLPI 12 only');
        }
        $this->simulate();
        \Config::setConfigurationValues('core', ['login_history_retention_days' => 90]);
        $row = $this->rows()['db_retention_short'];
        $this->assertSame('warning', $row['status']);
        $this->assertStringContainsString('DataAndPrivacyConfig%241', implode('', $row['links']));

        // 0 jour : déjà signalé par le contrôle des sessions.
        \Config::setConfigurationValues('core', ['login_history_retention_days' => 0]);
        $this->assertSame('ok', $this->statuses()['db_retention_short']);
    }

    public function testAPurgeThatIsLateIsReported(): void
    {
        $this->simulate();
        $this->setTask('PurgeLogs', ['lastrun' => date('Y-m-d H:i:s', time() - 60 * 86400)]);
        $this->assertSame('warning', $this->statuses()['db_purge_tasks']);

        // Tout est conservé : l'arrêt de la purge n'est plus un défaut.
        \Config::setConfigurationValues('core', array_map(static fn (): int => 0, DatabaseRules::PURGE_SETTINGS));
        $this->setTask('PurgeLogs', ['state' => 0]);
        $this->assertSame('ok', $this->statuses()['db_purge_tasks']);
    }

    public function testBigLogTablesWithoutPurgeAreReported(): void
    {
        $big = 2 * 1024 * 1048576;
        $names = [
            'glpi_logs', 'glpi_events', 'glpi_crontasklogs', 'glpi_queuednotifications', 'glpi_queuedwebhooks',
            'glpi_refusedequipments', 'glpi_users_sessionhistories', 'glpi_notimportedemails',
        ];
        $tables = array_map(fn (string $name): array => $this->table($name, $big, 10, null), $names);
        $this->simulate(['tables' => array_merge([$this->table('glpi_configs', 1), $this->table('glpi_tickets', 2 * $big)], $tables), 'primary' => array_merge(['glpi_configs', 'glpi_tickets'], $names)]);
        // Purges actives : seuls les courriels refusés, que GLPI ne purge jamais (et l'historique des
        // connexions, propre à GLPI 12), restent sans limite.
        $row = $this->rows()['db_big_tables'];
        $this->assertSame('warning', $row['status']);
        $this->assertStringContainsString('glpi_tickets', $row['value']);
        $this->assertStringNotContainsString('glpi_events', $row['description']);
        $this->assertContains(\NotImportedEmail::getSearchURL(), $row['links']);

        foreach (self::TASKS as $task) {
            $this->setTask($task, ['state' => 0]);
        }
        $description = $this->rows()['db_big_tables']['description'];
        foreach ($names as $name) {
            $this->assertStringContainsString($name, $description);
        }
        $this->assertStringNotContainsString('glpi_tickets', $description, 'not a log table');

        $this->save(['audit_db_big_table' => 0]);
        $this->assertSame('na', $this->statuses()['db_big_tables']);
        $this->save(['audit_db_big_table' => 4096]);
        $this->assertSame('ok', $this->statuses()['db_big_tables']);
    }

    public function testSizeTrendBetweenTwoAudits(): void
    {
        global $DB;

        $DB->insert(AuditHistory::TABLE, [
            'date_creation' => date('Y-m-d H:i:s', strtotime('yesterday noon')), 'source' => 'test607',
            'score' => 50, 'statuses' => '{}', 'database_size' => 1048576,
        ]);
        $this->assertSame(1048576, AuditHistory::previousSize()['size'] ?? null);
        $this->simulate(['tables' => [$this->table('glpi_configs', 2 * 1048576)]]);
        $this->assertStringContainsString('+100', $this->rows()['db_size']['value']);
        $this->assertStringContainsString('-50', (string) DatabaseRetention::trendText(1000, 500));
        $this->assertStringStartsWith('+', (string) DatabaseRetention::trendText(0, 500));
        $this->assertNull(DatabaseRetention::trendText(null, 500));

        $run = static fn (int $id, string $date, ?int $size): array => [
            'id' => $id, 'date' => $date, 'date_label' => $date, 'score' => 50, 'level' => 'warning', 'source' => 'test607', 'statuses' => [], 'database_size' => $size,
        ];
        $comparison = AuditHistory::comparison([$run(1, '2026-01-01', 1000), $run(2, '2026-02-01', 1500)], 2, 1);
        $this->assertStringContainsString('+50', (string) ($comparison['database_trend'] ?? ''));
    }

    public function testAJustifiedExceptionAndBoundedSettings(): void
    {
        $this->simulate(['migrations' => ['db_innodb' => ['glpi_logs']] + array_fill_keys(array_keys(DatabaseRules::MIGRATIONS), [])]);
        $this->save(['audit_db_autoincrement' => 999, 'audit_database_exceptions' => ['db_innodb' => 'Migration <b>prévue</b>', 'unknown' => 'x']]);

        $this->assertSame(100, DatabaseReport::setting('audit_db_autoincrement'));
        $this->assertSame(['db_innodb' => 'Migration prévue'], DatabaseReport::exceptions());
        $this->assertSame('info', $this->statuses()['db_innodb']);
    }

    public function testSectionAndSettingsRender(): void
    {
        $this->simulate(['tables' => null]);
        $twig = TemplateRenderer::getInstance();
        $html = $twig->render('@configurationglpiauto/audit/_database.html.twig', ['database' => DatabaseReport::view()]);
        foreach (array_merge(DatabaseRules::STATE_KEYS, DatabaseRules::RETENTION_KEYS) as $key) {
            $this->assertStringContainsString('data-control="' . $key . '"', $html);
        }

        $settings = $twig->render('@configurationglpiauto/audit/_database_settings.html.twig', [
            'action' => '#', 'can_edit' => true, 'disabled' => '', 'database' => DatabaseReport::settingsView(),
        ]);
        foreach (array_keys(DatabaseReport::SETTINGS) as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $settings);
        }
        $this->assertStringContainsString('name="save_database"', $settings);
        $this->assertTrue(ConfigSettings::isSettingsPost(['save_database' => 1]));
    }

    public function testChecksAreRegisteredAndNeverFixed(): void
    {
        $weights = [AuditControlCatalog::WEIGHT_OPERATIONS, AuditControlCatalog::WEIGHT_DATA];
        foreach ([new DatabaseStateCheck(), new DatabaseRetentionCheck()] as $i => $check) {
            $this->assertContains($check::class, AuditService::getRegisteredChecks());
            $this->assertSame($weights[$i], AuditControlCatalog::weight($check->getKey()));
            $this->assertNotSame($check->getKey(), AuditControlCatalog::label($check->getKey()));
            $this->assertFalse($check->canFix());
            try {
                $check->fix();
                $this->fail('a read-only check must refuse to fix');
            } catch (\LogicException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
}
