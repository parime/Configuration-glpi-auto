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

declare(strict_types=1);

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use Config;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Plugin\Hooks;
use GLPIKey;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusLog;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusSettings;
use GlpiPlugin\Configurationglpiauto\Audit\AuditHistory;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeCache;
use GlpiPlugin\Configurationglpiauto\Console\BackupCreateCommand;
use GlpiPlugin\Configurationglpiauto\Console\BackupListCommand;
use GlpiPlugin\Configurationglpiauto\Console\BackupRestoreCommand;
use GlpiPlugin\Configurationglpiauto\Console\BackupRollbackCommand;
use GlpiPlugin\Configurationglpiauto\Install\Backup;
use GlpiPlugin\Configurationglpiauto\Install\BackupException;
use GlpiPlugin\Configurationglpiauto\Install\BackupFile;
use GlpiPlugin\Configurationglpiauto\Install\BackupPage;
use GlpiPlugin\Configurationglpiauto\Install\BackupRestore;
use GlpiPlugin\Configurationglpiauto\Install\Installer;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardCron;
use GlpiPlugin\Configurationglpiauto\Profile;
use GlpiPlugin\Configurationglpiauto\StaffMovement;
use PHPUnit\Framework\TestCase;
use Plugin;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Composant commun « Sauvegarde » (modèle de plugin #37, ici #572) dans un vrai GLPI : export d'une
 * table du plugin, des réglages et des droits, secrets jamais en clair, copie avant migration
 * jamais écrasée, restauration et sa simulation, refus, commandes console, puis aller-retour
 * complet sur de vraies tables du plugin (réglages de l'assistant, types de carburant).
 *
 * Sans transaction (CREATE et DROP TABLE la valident) : la table de test, les réglages et les
 * fichiers écrits sont retirés après chaque test. Vérifications sur les données et les codes de
 * sortie, jamais sur les libellés.
 */
final class BackupTest extends TestCase
{
    private const TABLE   = 'glpi_plugin_configurationglpiauto_backuptests';
    private const CONTEXT = 'plugin:configurationglpiauto';
    private const KEY     = 'integration-test-signing-key';

    private string $dir;

    /** @var array<string, string> */
    private array $config = [];

    /** @var array<string, string> version des données enregistrée par le composant (#46) */
    private array $dataVersion = [];

    /** @var array<string, mixed> */
    private array $hooks = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB, $PLUGIN_HOOKS;

        $this->dir = sys_get_temp_dir() . '/configurationglpiauto-backup-' . bin2hex(random_bytes(4));
        $this->config = Config::getConfigurationValues(self::CONTEXT);
        $this->dataVersion = Config::getConfigurationValues(Backup::dataVersionContext('configurationglpiauto'));
        $this->hooks = $PLUGIN_HOOKS;
        $PLUGIN_HOOKS[Hooks::SECURED_FIELDS]['configurationglpiauto'] = [self::TABLE . '.password'];
        $PLUGIN_HOOKS[Hooks::SECURED_CONFIGS]['configurationglpiauto'] = ['smtp_password'];

        $DB->dropTable(self::TABLE, true);
        $DB->doQuery('CREATE TABLE `' . self::TABLE . '` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `name` varchar(255) DEFAULT NULL,
            `password` text,
            `api_token` varchar(255) DEFAULT NULL,
            `secrets` text,
            `payload` blob,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $DB->clearSchemaCache();
        Config::deleteConfigurationValues(self::CONTEXT, array_keys($this->config));
    }

    protected function tearDown(): void
    {
        global $DB, $PLUGIN_HOOKS;

        $DB->dropTable(self::TABLE, true);
        $DB->clearSchemaCache();
        Config::deleteConfigurationValues(self::CONTEXT, array_keys(Config::getConfigurationValues(self::CONTEXT)));
        if ($this->config !== []) {
            Config::setConfigurationValues(self::CONTEXT, $this->config);
        }
        $context = Backup::dataVersionContext('configurationglpiauto');
        Config::deleteConfigurationValues($context, array_keys(Config::getConfigurationValues($context)));
        if ($this->dataVersion !== []) {
            Config::setConfigurationValues($context, $this->dataVersion);
        }
        $PLUGIN_HOOKS = $this->hooks;
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function backup(string $version = PLUGIN_CONFIGURATIONGLPIAUTO_VERSION): Backup
    {
        return new Backup(
            'configurationglpiauto',
            $version,
            [self::TABLE],
            [self::CONTEXT],
            Backup::RIGHTS,
            $this->dir,
            self::KEY,
            [self::TABLE . '.secrets'],
        );
    }

    private function seed(): void
    {
        global $DB;

        $glpikey = new GLPIKey();
        $DB->insert(self::TABLE, [
            'name'      => 'Ada Example',
            'password'  => $glpikey->encrypt('S3cret-pass'),
            'api_token' => 'valeur-en-clair',
            'secrets'   => 'nom-sans-secret',
            'payload'   => "\xff\x00bin",
        ]);
        $DB->insert(self::TABLE, [
            'name'      => 'Eve Example',
            'password'  => null,
            'api_token' => null,
            'secrets'   => null,
            'payload'   => null,
        ]);
        Config::setConfigurationValues(self::CONTEXT, [
            'example_label' => 'Atelier fictif',
            'smtp_password' => 'Smtp-S3cret',
            'webhook_token' => 'clear-webhook-token',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private static function rows(): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request(['FROM' => self::TABLE, 'ORDER' => 'id'])));
    }

    private function content(string $name): string
    {
        return (string) gzdecode((string) file_get_contents($this->dir . '/' . $name));
    }

    public function testComponentDeclaresTheRightsOfThePlugin(): void
    {
        $this->assertSame([Profile::RIGHT_PROFILE, Profile::RIGHT_CONFIG], Backup::RIGHTS);
        $this->assertSame(Installer::TABLES, Backup::TABLES);
        foreach ([EndOfLifeCache::TABLE, AuditHistory::TABLE, LoginGuard::ATTEMPTS_TABLE, LoginGuard::BLOCKS_TABLE, AntivirusLog::TABLE] as $table) {
            $this->assertContains($table, Backup::TABLES);
        }
        $this->assertSame([AntivirusSettings::CONTEXT], Backup::CONFIG_CONTEXTS);
        $this->assertSame([StaffMovement::CONTEXT], Backup::CONFIG_CONTEXTS);
        $this->assertSame(Backup::NOT_SECRET_COLUMNS, Backup::forPlugin()->notSecretColumns);
        $this->assertStringEndsWith('/_plugins/configurationglpiauto/backups', Backup::forPlugin()->directory);
        $this->assertSame(PLUGIN_CONFIGURATIONGLPIAUTO_VERSION, Backup::forPlugin()->version);
    }

    /**
     * Toutes les tables du plugin présentes en base sont déclarées (une table ajoutée par une future
     * version sans être déclarée serait perdue), et aucune colonne au nom de secret n'est retirée
     * sans raison : chacune est chiffrée par la clé GLPI ou déclarée sans secret.
     */
    public function testEveryPluginTableAndColumnIsSaved(): void
    {
        global $DB;

        $installed = [];
        foreach ($DB->listTables('glpi_plugin_configurationglpiauto_%') as $row) {
            $installed[] = (string) array_values($row)[0];
        }
        $installed = array_values(array_diff($installed, [self::TABLE]));
        sort($installed);
        $declared = Backup::TABLES;
        sort($declared);
        $this->assertSame($declared, $installed);

        $secured = (new GLPIKey())->getFields();
        foreach (Backup::TABLES as $table) {
            foreach (array_keys($DB->listFields($table, false)) as $column) {
                $name = $table . '.' . $column;
                if (Backup::isSecretName((string) $column)) {
                    $this->assertTrue(
                        in_array($name, Backup::NOT_SECRET_COLUMNS, true) || in_array($name, $secured, true),
                        $name,
                    );
                }
            }
        }
    }

    public function testBackupContainsDataButNoSecretInClear(): void
    {
        $this->seed();
        $backup = $this->backup();
        $this->assertTrue($backup->hasData());

        $name = $backup->create(Backup::REASON_MANUAL);
        $content = $this->content($name);
        $plan = (new BackupRestore($backup))->plan($name);

        $this->assertStringContainsString('Ada Example', $content);
        $this->assertStringContainsString('Atelier fictif', $content);
        // Encrypted by the GLPI key: kept, still encrypted.
        $this->assertStringNotContainsString('S3cret-pass', $content);
        $this->assertStringNotContainsString('Smtp-S3cret', $content);
        $this->assertStringContainsString((string) self::rows()[0]['password'], $content);
        // Nom de secret déclaré sans secret (NOT_SECRET_COLUMNS) : copié.
        $this->assertStringContainsString('nom-sans-secret', $content);
        // Secret names not declared as encrypted: never copied.
        $this->assertStringNotContainsString('valeur-en-clair', $content);
        $this->assertStringNotContainsString('clear-webhook-token', $content);
        $this->assertStringNotContainsString('webhook_token', $content);

        $this->assertSame(['backup' => 2, 'current' => 2], $plan['tables'][self::TABLE]);
        $this->assertSame(2, $plan['config']);
        $this->assertGreaterThan(0, $plan['rights']);
        $this->assertSame(Backup::STATE_KEEP, $plan['state']);
        $this->assertSame($name, $backup->list()[0]['name']);
    }

    public function testRestorePutsBackStructureDataAndSettings(): void
    {
        global $DB;

        $this->seed();
        $backup = $this->backup();
        $name = $backup->create(Backup::REASON_MANUAL);
        $before = self::rows();

        $DB->delete(self::TABLE, ['name' => 'Eve Example']);
        $DB->doQuery('ALTER TABLE `' . self::TABLE . '` DROP COLUMN `payload`');
        $DB->clearSchemaCache();
        Config::setConfigurationValues(self::CONTEXT, ['example_label' => 'Changed', 'extra' => '1']);

        $result = (new BackupRestore($backup))->restore($name);

        $after = self::rows();
        $this->assertNotNull($result['safety']);
        $this->assertFileExists($this->dir . '/' . $result['safety']);
        $this->assertCount(2, $after);
        $this->assertSame($before[0]['name'], $after[0]['name']);
        $this->assertSame($before[0]['password'], $after[0]['password']);
        $this->assertSame("\xff\x00bin", $after[0]['payload']);
        $this->assertSame('nom-sans-secret', $after[0]['secrets']);
        // The clear secret was not saved: it is not restored either.
        $this->assertNull($after[0]['api_token']);
        // Data version recorded for the next copy before migration (#46).
        $this->assertSame(PLUGIN_CONFIGURATIONGLPIAUTO_VERSION, $backup->dataVersion());
        $config = Config::getConfigurationValues(self::CONTEXT);
        $this->assertSame('Atelier fictif', $config['example_label']);
        // Stored encrypted again (not twice): the GLPI key gives the original value back.
        $this->assertSame('Smtp-S3cret', (new GLPIKey())->decrypt($config['smtp_password']));
        $this->assertArrayNotHasKey('extra', $config);
        $this->assertArrayNotHasKey('webhook_token', $config);
        $this->assertTrue(Plugin::isPluginActive('configurationglpiauto'));
    }

    public function testCopyBeforeMigrationIsMadeOnceAndNeverOverwritten(): void
    {
        global $DB;

        $backup = $this->backup('9.9.9');
        $DB->doQuery('TRUNCATE TABLE `' . self::TABLE . '`');
        $this->assertFalse($backup->hasData());
        $copy = $backup->beforeMigration();
        $this->assertNull($copy);

        $this->seed();
        $name = 'pre-update-9.9.9.jsonl.gz';
        $copy = $backup->beforeMigration('9.9.8');
        $this->assertSame($name, $copy);
        $first = $this->content($name);
        // Header: version of the data it holds, and the target version apart (#46).
        $this->assertSame('9.9.8', $backup->list()[0]['version']);
        $this->assertSame('9.9.9', $backup->list()[0]['target']);
        $header = (new BackupRestore($backup))->plan($name)['header'];
        $this->assertSame(['9.9.8', '9.9.9'], [$header['version'], $header['target']]);
        // Settings tab: data version shown, target version in the reason.
        $row = BackupPage::view($backup)['backups'][0];
        $this->assertSame('9.9.8', $row['version']);
        $this->assertStringContainsString('9.9.9', $row['reason_label']);

        // Failed migration, data changed, installation run again: the first copy stays.
        $DB->update(self::TABLE, ['name' => 'Half migrated'], ['name' => 'Ada Example']);
        $again = $backup->beforeMigration('9.9.9');
        $this->assertSame($name, $again);
        $this->assertSame($first, $this->content($name));
        $this->assertSame($name, $backup->latestPreUpdate());

        // Without a given version: the one recorded by the component.
        $backup->recordDataVersion('9.9.7');
        $this->assertSame('9.9.7', $backup->dataVersion());
        $next = $this->backup('9.9.10');
        $copy = $next->beforeMigration();
        $this->assertSame('pre-update-9.9.10.jsonl.gz', $copy);
        $this->assertSame('9.9.7', (new BackupRestore($next))->plan((string) $copy)['header']['version']);
    }

    public function testRestoreOfOlderDataMarksThePluginToBeUpdated(): void
    {
        $this->seed();
        $name = $this->backup('0.0.1')->create(Backup::REASON_UNINSTALL);
        $plugin = new Plugin();
        $plugin->getFromDBbyDir('configurationglpiauto');
        $state = (int) $plugin->fields['state'];

        try {
            $result = (new BackupRestore($this->backup()))->restore($name);
            $plugin->getFromDBbyDir('configurationglpiauto');

            $this->assertSame(Backup::STATE_UPDATE, $result['plan']['state']);
            $this->assertSame(Plugin::NOTUPDATED, (int) $plugin->fields['state']);
            // The next copy before migration will carry the version of the restored data (#46).
            $this->assertSame('0.0.1', $this->backup()->dataVersion());
        } finally {
            $plugin->update(['id' => $plugin->getID(), 'state' => $state]);
        }
    }

    public function testRestoreRefusesNewerDataForeignTablesAndTamperedFiles(): void
    {
        $this->seed();
        $newer = $this->backup('99.0.0')->create(Backup::REASON_MANUAL);
        $restore = new BackupRestore($this->backup());
        $this->assertSame(Backup::STATE_REFUSE, $restore->plan($newer)['state']);
        $this->assertBackupRefused(fn () => $restore->restore($newer));

        // Correctly signed, but with a table the plugin did not declare or another statement.
        foreach (
            [
                ['type' => 'table', 'table' => 'glpi_users', 'create' => 'CREATE TABLE `glpi_users` (`id` int)'],
                ['type' => 'table', 'table' => self::TABLE, 'create' => 'CREATE TABLE `glpi_users` (`id` int)'],
                ['type' => 'row', 'table' => 'glpi_users', 'values' => ['id' => 1]],
                ['type' => 'unknown'],
            ] as $i => $record
        ) {
            $file = BackupFile::create($this->dir, "manual-forged-$i.jsonl.gz", self::KEY, [
                'plugin'  => 'configurationglpiauto',
                'version' => PLUGIN_CONFIGURATIONGLPIAUTO_VERSION,
                'reason'  => 'manual',
            ]);
            $file->write($record);
            $file->close();
            $this->assertBackupRefused(fn () => $restore->plan("manual-forged-$i.jsonl.gz"));
        }

        $other = BackupFile::create($this->dir, 'manual-other.jsonl.gz', self::KEY, ['plugin' => 'otherplugin']);
        $other->close();
        $this->assertBackupRefused(fn () => $restore->plan('manual-other.jsonl.gz'));

        $signedElsewhere = new Backup(
            'configurationglpiauto',
            PLUGIN_CONFIGURATIONGLPIAUTO_VERSION,
            [self::TABLE],
            [self::CONTEXT],
            [],
            $this->dir,
            'other-instance-key',
        );
        $this->assertBackupRefused(fn () => (new BackupRestore($signedElsewhere))->plan($newer));
        $this->assertBackupRefused(fn () => $restore->plan('../../config/glpicrypt.key'));
        $this->assertSame('Ada Example', self::rows()[0]['name']);
    }

    public function testCommands(): void
    {
        $this->seed();
        $backup = $this->backup();

        $rollback = new CommandTester(new BackupRollbackCommand($backup));
        $this->assertSame(Command::FAILURE, $rollback->execute([]));

        $create = new CommandTester(new BackupCreateCommand($backup));
        $this->assertSame(Command::SUCCESS, $create->execute([]));
        $name = $backup->list()[0]['name'];
        $this->assertStringContainsString($name, $create->getDisplay());

        $list = new CommandTester(new BackupListCommand($backup));
        $this->assertSame(Command::SUCCESS, $list->execute([]));
        $this->assertStringContainsString($name, $list->getDisplay());

        global $DB;
        $DB->delete(self::TABLE, ['name' => 'Eve Example']);

        $restore = new CommandTester(new BackupRestoreCommand($backup));
        $this->assertSame(Command::SUCCESS, $restore->execute(['file' => $name]));
        $this->assertCount(1, self::rows(), 'Simulation must not write');
        $this->assertSame(Command::SUCCESS, $restore->execute(['file' => $name, '--apply' => true]));
        $this->assertCount(2, self::rows());
        $this->assertSame(Command::FAILURE, $restore->execute(['file' => 'missing.jsonl.gz']));

        $backup->beforeMigration();
        $this->assertSame(Command::SUCCESS, $rollback->execute([]));
        $this->assertStringContainsString('pre-update-', $rollback->getDisplay());

        $empty = new Backup('configurationglpiauto', '1.0.0', [], [], [], $this->dir . '/empty', self::KEY);
        $this->assertSame(Command::SUCCESS, (new CommandTester(new BackupListCommand($empty)))->execute([]));
        $unwritable = new Backup('configurationglpiauto', '1.0.0', [], [], [], '/proc/configurationglpiauto/backups', self::KEY);
        $this->assertSame(Command::FAILURE, (new CommandTester(new BackupCreateCommand($unwritable)))->execute([]));
    }

    /**
     * Hooks of hook.php with the real backup directory: copy before migration on install, and
     * refusal of the install and of the uninstall, before any deletion, when the backup fails.
     */
    public function testHooksSaveBeforeMigrationAndRefuseWithoutBackup(): void
    {
        if (function_exists('posix_getuid') && posix_getuid() === 0) {
            $this->markTestSkipped('root ignores directory permissions');
        }
        require_once dirname(__DIR__, 2) . '/hook.php';
        Config::setConfigurationValues(self::CONTEXT, ['example_label' => 'Atelier fictif']);
        $backup = Backup::forPlugin();
        $copy = $backup->directory . '/' . Backup::fileName(Backup::REASON_PRE_UPDATE, $backup->version, time());
        $existed = is_file($copy);

        try {
            $this->assertTrue(plugin_configurationglpiauto_install());
            $this->assertFileExists($copy);
            // End of the install: data in the version of the code (#46).
            $this->assertSame(PLUGIN_CONFIGURATIONGLPIAUTO_VERSION, $backup->dataVersion());

            if (!$existed) {
                rename($copy, $this->dir . '.moved');
            }
            chmod($backup->directory, 0500);
            if (!$existed) {
                // Without the copy, the install must refuse to migrate.
                $this->assertFalse(plugin_configurationglpiauto_install());
            }
            CronTask::unregister('configurationglpiauto');
            try {
                plugin_configurationglpiauto_uninstall();
                $this->fail('Uninstall went on without backup');
            } catch (BackupException) {
                $this->assertSame('Atelier fictif', Config::getConfigurationValues(self::CONTEXT)['example_label']);
                $this->assertGreaterThan(0, countElementsInTable('glpi_profilerights', ['name' => Profile::RIGHT_CONFIG]));
                // Tâches automatiques retirées par le cœur avant l'appel : réenregistrées.
                $this->assertGreaterThan(0, countElementsInTable('glpi_crontasks', [
                    'itemtype' => LoginGuardCron::class,
                    'name'     => LoginGuardCron::TASK_NAME,
                ]));
            }
        } finally {
            chmod($backup->directory, 0700);
            if (!$existed) {
                @unlink($copy);
                @unlink($this->dir . '.moved');
            }
            unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        }
    }

    /**
     * Aller-retour complet sur de vraies tables du plugin, comme après une désinstallation : les
     * réglages de l'assistant (dont la case « réinitialisation du mot de passe », au nom de secret
     * déclaré sans secret) et un type de carburant reviennent après modification et suppression.
     */
    public function testRealTablesRoundTripKeepsSettings(): void
    {
        global $DB, $PLUGIN_HOOKS;

        // Déclarations réelles du plugin, pas celles de setUp().
        $PLUGIN_HOOKS = $this->hooks;
        $configs = 'glpi_plugin_configurationglpiauto_configs';
        $fuels = 'glpi_plugin_configurationglpiauto_fueltypes';
        $this->assertContains($configs . '.loginguard_password_reset', Backup::NOT_SECRET_COLUMNS);
        // Deux tables réelles seulement : la restauration les recrée, autant limiter la durée.
        $backup = new Backup(
            'configurationglpiauto',
            PLUGIN_CONFIGURATIONGLPIAUTO_VERSION,
            [$configs, $fuels],
            Backup::CONFIG_CONTEXTS,
            Backup::RIGHTS,
            $this->dir,
            self::KEY,
            Backup::NOT_SECRET_COLUMNS,
        );
        $configsBefore = array_values(iterator_to_array($DB->request(['FROM' => $configs, 'ORDER' => 'id'])));
        $this->assertNotSame([], $configsBefore);
        $DB->update($configs, ['loginguard_password_reset' => 0], ['id' => $configsBefore[0]['id']]);
        $label = 'Carburant fictif sauvegarde ' . bin2hex(random_bytes(4));
        $DB->insert($fuels, ['name' => $label]);
        $fuelId = (int) $DB->insertId();

        try {
            $name = $backup->create(Backup::REASON_UNINSTALL);
            $this->assertStringContainsString($label, $this->content($name));
            $this->assertStringContainsString('loginguard_password_reset', $this->content($name));

            $DB->update($configs, ['loginguard_password_reset' => 1], ['id' => $configsBefore[0]['id']]);
            $DB->delete($fuels, ['id' => $fuelId]);
            (new BackupRestore($backup))->restore($name);

            $config = $DB->request(['FROM' => $configs, 'WHERE' => ['id' => $configsBefore[0]['id']]])->current();
            $fuel = $DB->request(['FROM' => $fuels, 'WHERE' => ['id' => $fuelId]])->current();
            $this->assertIsArray($config);
            $this->assertIsArray($fuel);
            $this->assertSame(0, (int) $config['loginguard_password_reset']);
            $this->assertSame($label, $fuel['name']);
            $this->assertSame(count($configsBefore), countElementsInTable($configs));
        } finally {
            $DB->update(
                $configs,
                ['loginguard_password_reset' => $configsBefore[0]['loginguard_password_reset']],
                ['id' => $configsBefore[0]['id']],
            );
            $DB->delete($fuels, ['id' => $fuelId]);
        }
    }

    /**
     * Onglet « Sauvegardes » de la page du plugin : contenu décrit, fichiers listés avec leur
     * contrôle d'intégrité (fichier signé par une autre clé signalé), aucun formulaire ni lien de
     * téléchargement, liste réservée au droit de modifier la configuration de GLPI.
     */
    public function testSettingsTabDescribesContentAndChecksIntegrity(): void
    {
        $this->seed();
        $backup = $this->backup();
        $name = $backup->create(Backup::REASON_MANUAL);
        $forged = BackupFile::create($this->dir, 'manual-20000101-000000.jsonl.gz', 'other-instance-key', [
            'plugin'  => 'configurationglpiauto',
            'version' => PLUGIN_CONFIGURATIONGLPIAUTO_VERSION,
            'reason'  => Backup::REASON_MANUAL,
            'created' => '2000-01-01T00:00:00+00:00',
        ]);
        $forged->close();

        $view = BackupPage::view($backup);
        $this->assertTrue($view['can_list']);
        $this->assertSame($this->dir, $view['directory']);
        $this->assertSame([['table' => self::TABLE, 'label' => self::TABLE, 'rows' => 2]], $view['tables']);
        $this->assertSame(countElementsInTable('glpi_configs', ['context' => self::CONTEXT]), $view['config']);
        $this->assertGreaterThan(0, $view['rights']);
        $integrity = array_column($view['backups'], 'integrity', 'name');
        $this->assertSame(['ok', 'invalid'], [$integrity[$name], $integrity['manual-20000101-000000.jsonl.gz']]);
        $this->assertSame('ok', $view['backups'][0]['reason_kind']);
        $this->assertSame('warning', BackupPage::reasonKind(Backup::REASON_UNINSTALL));
        $this->assertNotSame(BackupPage::reasonLabel('other'), BackupPage::reasonLabel(Backup::REASON_PRE_UPDATE));
        $this->assertStringContainsString('9.9.9', BackupPage::reasonLabel(Backup::REASON_PRE_UPDATE, '9.9.9'));

        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/_backup_settings.html.twig', ['backup' => $view]);
        $this->assertStringContainsString($name, $html);
        $this->assertStringContainsString('plugins:configurationglpiauto:backup:restore', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('href="' . $this->dir, $html);
        $this->assertDoesNotMatchRegularExpression('/href="[^"]*' . preg_quote($name, '/') . '/', $html);

        // Sans le droit de modifier la configuration de GLPI : ni fichiers ni chemin du serveur.
        $profile = $_SESSION['glpiactiveprofile']['config'];
        $_SESSION['glpiactiveprofile']['config'] = READ;
        try {
            $restricted = BackupPage::view($backup);
            $this->assertFalse($restricted['can_list']);
            $this->assertSame([], $restricted['backups']);
            $this->assertStringNotContainsString($this->dir, (string) $restricted['directory']);
            $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/_backup_settings.html.twig', ['backup' => $restricted]);
            $this->assertStringNotContainsString($name, $html);
        } finally {
            $_SESSION['glpiactiveprofile']['config'] = $profile;
        }
    }

    private function assertBackupRefused(callable $action): void
    {
        try {
            $action();
            $this->fail('Backup accepted');
        } catch (BackupException) {
            $this->addToAssertionCount(1);
        }
    }
}
