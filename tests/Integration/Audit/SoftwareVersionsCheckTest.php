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

use Config as CoreConfig;
use CronTask;
use CronTaskLog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\SoftwareVersionsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\SoftwareVersions;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use PHPUnit\Framework\TestCase;
use Plugin;

/**
 * Issue #582 : contrôle « Versions de GLPI et des plugins ». Toutes les données sont celles que le
 * cœur stocke lui-même (valeur `found_new_version`, tâche `checkupdate` et son journal, colonne
 * `highest_available_version` des plugins) : le test les écrit avec des valeurs fictives puis les
 * restaure. Les constats sont repérés par leurs liens, leur gravité ou les noms fictifs des
 * plugins, jamais par leur texte traduit.
 */
final class SoftwareVersionsCheckTest extends TestCase
{
    private const PREFIX = 'cgafictif582';

    private string $foundNewVersion = '';

    /** @var array<string, mixed> */
    private array $task = [];

    private mixed $registrationKey = null;

    private int $gap = SoftwareVersions::DEFAULT_GAP;

    /** @var list<int> */
    private array $logIds = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;

        $this->foundNewVersion = (string) (CoreConfig::getConfigurationValues('core', ['found_new_version'])['found_new_version'] ?? '');
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName('CronTask', 'checkupdate'), 'tâche native du cœur');
        $this->task = $task->fields;
        $this->registrationKey = $CFG_GLPI['glpinetwork_registration_key'] ?? null;
        $this->gap = (int) (Config::getConfig()->fields['audit_versions_gap'] ?? SoftwareVersions::DEFAULT_GAP);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI, $DB;

        CoreConfig::setConfigurationValues('core', ['found_new_version' => $this->foundNewVersion]);
        $DB->update(CronTask::getTable(), [
            'state'   => $this->task['state'],
            'lastrun' => $this->task['lastrun'],
        ], ['id' => $this->task['id']]);
        foreach ($this->logIds as $id) {
            $DB->delete(CronTaskLog::getTable(), ['id' => $id]);
        }
        $DB->delete(Plugin::getTable(), ['directory' => ['LIKE', self::PREFIX . '%']]);
        $CFG_GLPI['glpinetwork_registration_key'] = $this->registrationKey;
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'audit_versions_gap' => $this->gap]);
    }

    /**
     * @param (\Closure(string): array<string, mixed>)|null $pluginInfo
     * @return list<AuditFinding>
     */
    private static function analyze(?\Closure $pluginInfo = null): array
    {
        return (new SoftwareVersionsCheck($pluginInfo ?? static fn (string $directory): array => []))->analyze();
    }

    /**
     * @param list<AuditFinding> $findings
     * @return list<AuditFinding>
     */
    private static function withLink(array $findings, string $url): array
    {
        return array_values(array_filter($findings, static fn (AuditFinding $f): bool => in_array($url, $f->links, true)));
    }

    /**
     * @param list<AuditFinding> $findings
     * @return list<AuditFinding>
     */
    private static function citing(array $findings, string $name): array
    {
        return array_values(array_filter($findings, static fn (AuditFinding $f): bool => str_contains($f->description, $name)));
    }

    private function scheduleTask(?string $logContent, int $logState = CronTaskLog::STATE_RUN, int $ageSeconds = 3600): void
    {
        global $DB;

        $lastRun = date('Y-m-d H:i:s', time() - $ageSeconds);
        $DB->update(CronTask::getTable(), ['state' => CronTask::STATE_WAITING, 'lastrun' => $lastRun], ['id' => $this->task['id']]);
        if ($logContent !== null) {
            $DB->insert(CronTaskLog::getTable(), [
                'crontasks_id'    => $this->task['id'],
                'crontasklogs_id' => 0,
                'date'            => $lastRun,
                'state'           => $logState,
                'elapsed'         => 0,
                'volume'          => 0,
                'content'         => $logContent,
            ]);
            $this->logIds[] = (int) $DB->insertId();
        }
    }

    private function plugin(string $suffix, int $state, string $version, ?string $highest = null): string
    {
        global $DB;

        $name = 'Plugin fictif ' . $suffix;
        $DB->insert(Plugin::getTable(), [
            'directory'                 => self::PREFIX . $suffix,
            'name'                      => $name,
            'version'                   => $version,
            'state'                     => $state,
            'highest_available_version' => $highest,
        ]);

        return $name;
    }

    private static function glpiPlus(int $patches): string
    {
        $parts = array_map('intval', explode('.', SoftwareVersions::normalize(GLPI_VERSION))) + [0, 0, 0];

        return sprintf('%d.%d.%d', $parts[0], $parts[1], $parts[2] + $patches);
    }

    public function testTheCheckIsRegisteredWeightedAndLabelled(): void
    {
        $this->assertContains(SoftwareVersionsCheck::class, AuditService::getRegisteredChecks());
        $this->assertSame(AuditControlCatalog::WEIGHT_SECURITY, AuditControlCatalog::weight(SoftwareVersionsCheck::KEY));
        $this->assertNotSame(SoftwareVersionsCheck::KEY, AuditControlCatalog::label(SoftwareVersionsCheck::KEY));
        $check = new SoftwareVersionsCheck();
        $this->assertFalse($check->canFix(), 'aucune mise à jour lancée par le plugin');
        $this->assertNotSame('', $check->getDomain());
        $check->fix();
    }

    public function testAMinorDelayOfGlpiIsAWarningAndALargeOneIsCritical(): void
    {
        CoreConfig::setConfigurationValues('core', ['found_new_version' => self::glpiPlus(1)]);
        $findings = self::withLink(self::analyze(), SoftwareVersionsCheck::UPDATE_DOC_URL);
        $this->assertCount(1, $findings);
        $this->assertSame(AuditFinding::SEVERITY_WARNING, $findings[0]->severity);
        $this->assertSame(SoftwareVersionsCheck::KEY, $findings[0]->checkKey);
        $this->assertFalse($findings[0]->fixable);

        CoreConfig::setConfigurationValues('core', ['found_new_version' => self::glpiPlus(SoftwareVersions::DEFAULT_GAP)]);
        $findings = self::withLink(self::analyze(), SoftwareVersionsCheck::UPDATE_DOC_URL);
        $this->assertSame(AuditFinding::SEVERITY_CRITICAL, $findings[0]->severity);
    }

    public function testAnUpToDateGlpiRaisesNothing(): void
    {
        // Valeur restée en base après une mise à jour de GLPI : pas de retard.
        CoreConfig::setConfigurationValues('core', ['found_new_version' => SoftwareVersions::normalize(GLPI_VERSION)]);
        $this->assertSame([], self::withLink(self::analyze(), SoftwareVersionsCheck::UPDATE_DOC_URL));

        CoreConfig::setConfigurationValues('core', ['found_new_version' => '']);
        $this->assertSame([], self::withLink(self::analyze(), SoftwareVersionsCheck::UPDATE_DOC_URL));
    }

    public function testTheNativeUpdateCheckTaskIsWatched(): void
    {
        global $DB;

        $taskUrl = CronTask::getFormURLWithID((int) $this->task['id']);

        $DB->update(CronTask::getTable(), ['state' => CronTask::STATE_DISABLE], ['id' => $this->task['id']]);
        $findings = self::withLink(self::analyze(), $taskUrl);
        $this->assertCount(1, $findings, 'tâche désactivée');
        $this->assertSame(AuditFinding::SEVERITY_WARNING, $findings[0]->severity);

        $DB->update(CronTask::getTable(), ['state' => CronTask::STATE_WAITING, 'lastrun' => null], ['id' => $this->task['id']]);
        $this->assertCount(1, self::withLink(self::analyze(), $taskUrl), 'tâche jamais lancée');

        $this->scheduleTask('You have the latest available version');
        $this->assertSame([], self::withLink(self::analyze(), $taskUrl), 'dernière vérification réussie');

        $this->scheduleTask('Connection failed. If you use a proxy, please configure it. (cURL error 6)');
        $this->assertCount(1, self::withLink(self::analyze(), $taskUrl), 'dernière vérification en échec');

        $this->scheduleTask('Execution error', CronTaskLog::STATE_ERROR);
        $this->assertCount(1, self::withLink(self::analyze(), $taskUrl), 'exécution en erreur');

        $this->scheduleTask('You have the latest available version', CronTaskLog::STATE_RUN, 60 * 86400);
        $this->assertCount(1, self::withLink(self::analyze(), $taskUrl), 'ne tourne plus depuis deux mois');
    }

    public function testOutdatedPluginsUseTheMarketplaceData(): void
    {
        global $CFG_GLPI;

        $CFG_GLPI['glpinetwork_registration_key'] = 'cle-fictive-582-a-ne-jamais-afficher';
        $minor = $this->plugin('a', Plugin::ACTIVATED, '1.0.0', '1.0.1');
        $major = $this->plugin('b', Plugin::ACTIVATED, '1.0.0', '1.0.5');
        $upToDate = $this->plugin('c', Plugin::ACTIVATED, '2.0.0', '2.0.0');

        $findings = self::analyze();
        $this->assertSame(AuditFinding::SEVERITY_WARNING, self::citing($findings, $minor)[0]->severity);
        $this->assertSame(AuditFinding::SEVERITY_CRITICAL, self::citing($findings, $major)[0]->severity);
        $this->assertSame([], self::citing($findings, $upToDate));
        $this->assertSame([Plugin::getSearchURL()], array_values(self::citing($findings, $minor)[0]->links));

        // Aucune donnée sensible, comme la clé d'enregistrement, dans les constats (rapport, JSON).
        $this->assertStringNotContainsString('cle-fictive-582', (string) json_encode(array_map(static fn (AuditFinding $f): array => (array) $f, $findings)));
    }

    public function testTheMarketplaceStateIsReported(): void
    {
        global $CFG_GLPI;

        $isInfoWithoutPlugin = static fn (AuditFinding $f): bool => $f->severity === AuditFinding::SEVERITY_INFO
            && !str_contains($f->description, self::PREFIX) && !str_contains($f->description, 'Plugin fictif');

        $CFG_GLPI['glpinetwork_registration_key'] = '';
        $notConfigured = array_filter(self::analyze(), $isInfoWithoutPlugin);
        $this->assertCount(1, $notConfigured, 'place de marché non configurée');

        $CFG_GLPI['glpinetwork_registration_key'] = 'cle-fictive-582';
        $this->plugin('d', Plugin::ACTIVATED, '1.0.0', '1.0.0');
        $this->assertCount(0, array_filter(self::analyze(), $isInfoWithoutPlugin), 'catalogue déjà récupéré');
    }

    public function testDisabledUnfinishedAndIncompatiblePluginsAreReported(): void
    {
        $disabled = $this->plugin('e', Plugin::NOTACTIVATED, '1.0.0');
        $unfinished = $this->plugin('f', Plugin::NOTUPDATED, '1.0.0');
        $incompatible = $this->plugin('g', Plugin::ACTIVATED, '1.0.0');
        $this->plugin('h', Plugin::NOTINSTALLED, '1.0.0');

        $findings = self::analyze(static fn (string $directory): array => $directory === self::PREFIX . 'g'
            ? ['requirements' => ['glpi' => ['min' => '99.0.0']]]
            : ['requirements' => ['glpi' => ['min' => '1.0.0']]]);

        $this->assertSame(AuditFinding::SEVERITY_INFO, self::citing($findings, $disabled)[0]->severity);
        $this->assertSame(AuditFinding::SEVERITY_WARNING, self::citing($findings, $unfinished)[0]->severity);
        $this->assertSame(AuditFinding::SEVERITY_WARNING, self::citing($findings, $incompatible)[0]->severity);
        $this->assertSame([], self::citing($findings, 'Plugin fictif h'), 'plugin non installé ignoré');
    }

    public function testTheRealPluginInformationIsReadLocally(): void
    {
        // Lecture par défaut du setup.php, comme la page native des plugins : ce plugin est compatible.
        $findings = (new SoftwareVersionsCheck())->analyze();
        $this->assertSame([], self::citing($findings, 'Configuration GLPI Auto'));
    }

    public function testAZeroThresholdDisablesTheCheck(): void
    {
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'audit_versions_gap' => 0]);
        CoreConfig::setConfigurationValues('core', ['found_new_version' => self::glpiPlus(5)]);

        $this->assertSame(0, SoftwareVersionsCheck::threshold());
        $this->assertSame([], self::analyze());
        $this->assertContains(SoftwareVersionsCheck::KEY, AuditControlCatalog::notApplicable(Config::getConfig()->fields));
    }

    public function testTheThresholdIsSavedFromTheSettingsPageAndBounded(): void
    {
        $config = Config::getConfig();
        $this->assertSame(SoftwareVersions::MAX_GAP, (int) $config->prepareInputForUpdate(['audit_versions_gap' => '500'])['audit_versions_gap']);

        ConfigSettings::save(['save_park' => 1, 'audit_ghost_days' => $config->fields['audit_ghost_days'], 'audit_warranty_days' => $config->fields['audit_warranty_days'], 'audit_versions_gap' => 7], []);
        $this->assertSame(7, SoftwareVersionsCheck::threshold());
    }
}
