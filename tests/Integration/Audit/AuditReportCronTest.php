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

use GlpiPlugin\Configurationglpiauto\Audit\AuditReport;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\NotificationTargetConfig;
use Notification_NotificationTemplate;
use PHPUnit\Framework\TestCase;
use QueuedNotification;

/**
 * Rapport d'audit périodique par e-mail : tâche AuditReportCron et cible de notification
 * NotificationTargetConfig (destinataires supplémentaires, balises du modèle). Appels directs,
 * jamais par le planificateur de GLPI (même convention que AuditWatchCronTest). Adresses fictives
 * en .test ; la configuration du plugin et celle des notifications de GLPI sont restaurées.
 */
final class AuditReportCronTest extends TestCase
{
    private const EMAIL = 'rapport-audit-phpunit@exemple.test';

    /** @var array<string, mixed> */
    private array $originalFields = [];

    /** @var array<string, mixed> */
    private array $originalCfg = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;

        $fields = Config::getConfig()->fields;
        foreach (['audit_report_emails', 'audit_report_state', 'audit_report_only_on_change'] as $key) {
            $this->originalFields[$key] = $fields[$key] ?? null;
        }
        foreach (['use_notifications', 'notifications_mailing'] as $key) {
            $this->originalCfg[$key] = $CFG_GLPI[$key] ?? null;
        }
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI, $DB;

        $config = Config::getConfig();
        $config->update(['id' => $config->getID()] + $this->originalFields);
        foreach ($this->originalCfg as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $DB->delete(QueuedNotification::getTable(), ['recipient' => self::EMAIL]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function configure(array $fields): Config
    {
        $config = Config::getConfig();
        $config->update(['id' => $config->getID()] + $fields);

        return Config::getConfig();
    }

    private function target(Config $config): NotificationTargetConfig
    {
        $target = new NotificationTargetConfig(0, AuditReportCron::EVENT, $config);
        $target->setMode(Notification_NotificationTemplate::MODE_MAIL);

        return $target;
    }

    public function testDeclaresTheAuditReportEvent(): void
    {
        $this->assertArrayHasKey(AuditReportCron::EVENT, (new NotificationTargetConfig())->getEvents());
    }

    public function testExtraAddressesTargetAddsOnlyValidConfiguredAddresses(): void
    {
        $config = $this->configure(['audit_report_emails' => self::EMAIL . ', pas-une-adresse']);
        $target = $this->target($config);

        $target->addSpecificTargets(['items_id' => NotificationTargetConfig::EXTRA_ADDRESSES_TARGET], []);

        $this->assertSame([self::EMAIL], array_keys($target->target));
    }

    public function testOtherTargetsAddNoExtraAddress(): void
    {
        $config = $this->configure(['audit_report_emails' => self::EMAIL]);
        $target = $this->target($config);

        $target->addSpecificTargets(['items_id' => NotificationTargetConfig::EXTRA_ADDRESSES_TARGET + 1], []);

        $this->assertSame([], $target->target);
    }

    public function testTemplateDataMatchesTheAuditReport(): void
    {
        global $CFG_GLPI;

        $checkKeys = array_map(
            static fn (string $class): string => (new $class())->getKey(),
            AuditService::getRegisteredChecks()
        );
        $report = AuditReport::build($checkKeys, AuditService::runAll());
        $target = $this->target(Config::getConfig());

        $target->addDataForTemplate(AuditReportCron::EVENT, [
            'check_keys' => $checkKeys,
            'evolution'  => AuditReport::evolution(null, []),
        ]);

        $this->assertSame((string) $report['counts']['total'], $target->data['##audit.total##']);
        $this->assertSame((string) $report['counts']['ok'], $target->data['##audit.ok##']);
        $this->assertSame((string) $report['counts']['warning'], $target->data['##audit.warning##']);
        $this->assertSame((string) $report['counts']['critical'], $target->data['##audit.critical##']);
        $this->assertSame(
            rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . '/plugins/configurationglpiauto/front/audit.php',
            $target->data['##audit.url##']
        );
        $this->assertNotSame('', $target->data['##audit.evolution##']);

        // Une ligne par constat, dans le bloc ##FOREACHproblems## du modèle.
        $problems = (array) $target->data['problems'];
        $this->assertCount(count($report['problems']), $problems);
        foreach ($problems as $row) {
            $this->assertSame(
                ['##problem.severity##', '##problem.domain##', '##problem.title##', '##problem.recommendation##'],
                array_keys((array) $row)
            );
        }
        $this->assertArrayHasKey(
            '##FOREACHproblems## ##ENDFOREACHproblems##',
            (array) $target->tag_descriptions[NotificationTargetConfig::TAG_VALUE]
        );
    }

    public function testForcedRunQueuesTheReportAndRemembersTheStatuses(): void
    {
        global $CFG_GLPI, $DB;

        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $this->configure(['audit_report_emails' => self::EMAIL, 'audit_report_state' => null]);

        $this->assertTrue(AuditReportCron::run(true));

        $queued = $DB->request([
            'FROM'  => QueuedNotification::getTable(),
            'WHERE' => ['recipient' => self::EMAIL, 'itemtype' => Config::class],
        ]);
        $this->assertSame(1, count($queued), 'Le rapport doit être mis en file pour l\'adresse supplémentaire.');

        $state = json_decode((string) Config::getConfig()->fields['audit_report_state'], true);
        $this->assertIsArray($state);
        $this->assertIsArray($state['statuses']);
        $this->assertNotEmpty($state['date']);
    }

    public function testDisabledNotificationsSendNothingAndKeepTheState(): void
    {
        global $CFG_GLPI;

        $CFG_GLPI['use_notifications'] = 0;
        $this->configure(['audit_report_emails' => self::EMAIL, 'audit_report_state' => null]);

        $this->assertFalse(AuditReportCron::run(true));
        $this->assertEmpty(Config::getConfig()->fields['audit_report_state']);
    }
}
