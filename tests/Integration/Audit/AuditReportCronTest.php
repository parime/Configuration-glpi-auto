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
use GlpiPlugin\Configurationglpiauto\Audit\AuditHistory;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\Config;
use PHPUnit\Framework\TestCase;
use QueuedNotification;

/**
 * Issue #285 : tâche du rapport d'audit périodique. Notifications coupées, rien n'est émis et
 * l'état du dernier rapport ne bouge pas ; activées (en mémoire, le temps du test), le rapport
 * part, l'état est mis à jour et l'historique des audits reçoit sa photo. Les courriels mis en
 * file par le test sont supprimés, la configuration est remise.
 */
final class AuditReportCronTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedGlobals = [];

    private string $savedState = '';

    private int $lastQueued = 0;

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        foreach (['use_notifications', 'notifications_mailing', 'admin_email'] as $key) {
            $this->savedGlobals[$key] = $CFG_GLPI[$key] ?? null;
        }
        $this->savedState = (string) (Config::getConfig()->fields['audit_report_state'] ?? '');
        $this->lastQueued = (int) ($DB->request([
            'SELECT' => ['MAX' => 'id AS id'],
            'FROM'   => QueuedNotification::getTable(),
        ])->current()['id'] ?? 0);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI, $DB;

        foreach ($this->savedGlobals as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'audit_report_state' => $this->savedState]);
        $DB->delete(QueuedNotification::getTable(), [
            'id'       => ['>', $this->lastQueued],
            'itemtype' => Config::class,
        ]);
    }

    public function testCronIsDescribed(): void
    {
        $this->assertNotSame('', AuditReportCron::cronInfo(AuditReportCron::TASK_NAME)['description']);
    }

    /**
     * Notifications coupées : GLPI accepte l'événement sans mettre de courriel en file ; l'état du
     * rapport est tout de même gardé pour la comparaison suivante. La tâche planifiée, sans
     * l'option « seulement si changement », émet le rapport à chaque passage.
     */
    public function testWithNotificationsOffNoMailIsQueuedAndTheTaskStillRuns(): void
    {
        global $CFG_GLPI, $DB;

        $CFG_GLPI['use_notifications'] = 0;
        $config = Config::getConfig();
        $onlyOnChange = (int) ($config->fields['audit_report_only_on_change'] ?? 0);
        try {
            $DB->update(Config::getTable(), ['audit_report_only_on_change' => 0], ['id' => $config->getID()]);
            $this->assertTrue(AuditReportCron::run(false));
            $this->assertSame(0, countElementsInTable(QueuedNotification::getTable(), [
                'id'       => ['>', $this->lastQueued],
                'itemtype' => Config::class,
            ]));
            $state = json_decode((string) Config::getConfig()->fields['audit_report_state'], true);
            $this->assertIsArray($state);

            $task = new CronTask();
            $this->assertTrue($task->getFromDBbyName(AuditReportCron::class, AuditReportCron::TASK_NAME));
            $this->assertSame(1, AuditReportCron::cronAuditreport($task));
        } finally {
            $DB->update(Config::getTable(), ['audit_report_only_on_change' => $onlyOnChange], ['id' => $config->getID()]);
        }
    }

    public function testTheReportIsQueuedAndItsStateKeptForTheNextComparison(): void
    {
        global $CFG_GLPI;

        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        // Destinataire de la cible « administrateur de GLPI » : adresse de documentation.
        $CFG_GLPI['admin_email'] = 'glpi-admin@example.test';
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'audit_report_state' => '']);

        $this->assertTrue(AuditReportCron::run(true));

        $state = json_decode((string) Config::getConfig()->fields['audit_report_state'], true);
        $this->assertIsArray($state);
        $this->assertNotEmpty($state['statuses']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $state['date']);
        $this->assertGreaterThan(0, countElementsInTable(QueuedNotification::getTable(), [
            'id'       => ['>', $this->lastQueued],
            'itemtype' => Config::class,
        ]), 'courriel du rapport mis en file');
        $this->assertGreaterThan(0, countElementsInTable(AuditHistory::TABLE, [
            'source'        => 'report',
            'date_creation' => ['>=', date('Y-m-d') . ' 00:00:00'],
        ]), 'photo du jour dans l\'historique');
    }
}
