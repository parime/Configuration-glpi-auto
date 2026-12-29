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
use CronTaskLog;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReport;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\CronHealthCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NotificationQueueCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Health\CronHealth;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Audit\Health\QueueHealth;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\Console\CliReport;
use PHPUnit\Framework\TestCase;
use QueuedNotification;

/**
 * Issue #605 : santé des actions automatiques et de la file des notifications dans un vrai GLPI. Les
 * actions, réglages et notifications d'origine sont remis à la fin.
 */
final class HealthCheckTest extends TestCase
{
    /** Valeur témoin posée dans les notifications et journaux : ne doit ressortir nulle part. */
    private const WITNESS = 'cga605-witness@example.org';

    private const CORE_KEYS = ['use_notifications', 'notifications_mailing', 'smtp_max_retries'];

    private const SETTINGS = [
        'audit_cron_late_factor', 'audit_cron_stuck_hours', 'audit_cron_essential',
        'audit_queue_max_pending', 'audit_queue_max_age', 'audit_health_exceptions',
    ];

    /** @var array<string, mixed> */
    private array $core = [];

    /** @var array<string, mixed> */
    private array $settings = [];

    /** @var list<array<string, mixed>> */
    private array $tasks = [];

    /** @var list<int> notifications réelles, mises de côté le temps du test */
    private array $realQueue = [];

    protected function setUp(): void
    {
        global $DB;

        $this->core = \Config::getConfigurationValues('core', self::CORE_KEYS);
        $this->settings = array_intersect_key(Config::getConfig()->fields, array_flip(self::SETTINGS));
        $this->tasks = iterator_to_array($DB->request(['FROM' => CronTask::getTable()]), false);
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => QueuedNotification::getTable(), 'WHERE' => ['mode' => 'mailing']]) as $row) {
            $this->realQueue[] = (int) $row['id'];
        }
        $this->setQueueMode($this->realQueue, 'ajax');
        \Config::setConfigurationValues('core', ['use_notifications' => 1, 'notifications_mailing' => 1, 'smtp_max_retries' => 5]);
        // Base saine : les actions actives sont planifiées, lancées à l'instant par le serveur. Les
        // actions désactivées le restent (le cron de l'instance ne doit pas se mettre à les lancer),
        // sauf les trois jugées indispensables ici. Une transaction : une seule écriture sur le disque.
        $healthy = ['mode' => 2, 'lastrun' => date('Y-m-d H:i:s'), 'hourmin' => 0, 'hourmax' => 24];
        if ($DB->fieldExists(CronTask::getTable(), 'next_run')) {
            $healthy += ['next_run' => null, 'error_count' => 0];
        }
        $DB->beginTransaction();
        $DB->update(CronTask::getTable(), $healthy, [new \Glpi\DBAL\QueryExpression('true')]);
        $DB->update(CronTask::getTable(), ['state' => 1], ['state' => ['<>', 0]]);
        $DB->update(CronTask::getTable(), ['state' => 1], ['name' => ['session', 'watcher', 'queuednotification']]);
        $DB->commit();
        $DB->delete(CronTaskLog::getTable(), ['state' => CronTaskLog::STATE_ERROR]);
        $this->save([]);
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->delete(QueuedNotification::getTable(), ['recipient' => self::WITNESS]);
        $DB->delete(CronTaskLog::getTable(), ['content' => self::WITNESS]);
        $this->setQueueMode($this->realQueue, 'mailing');
        // Une seule transaction : sinon une écriture sur le disque par action remise.
        $DB->beginTransaction();
        foreach ($this->tasks as $row) {
            $DB->update(CronTask::getTable(), array_diff_key($row, ['id' => 0]), ['id' => $row['id']]);
        }
        $DB->commit();
        $DB->update(Config::getTable(), $this->settings, ['id' => Config::getConfig()->getID()]);
        \Config::setConfigurationValues('core', $this->core);
    }

    /** @param list<int> $ids */
    private function setQueueMode(array $ids, string $mode): void
    {
        global $DB;

        if ($ids !== []) {
            $DB->update(QueuedNotification::getTable(), ['mode' => $mode], ['id' => $ids]);
        }
    }

    /** @param array<string, mixed> $post */
    private function save(array $post): void
    {
        ConfigSettings::save($post + [
            'save_health' => 1, 'audit_cron_late_factor' => 3, 'audit_cron_stuck_hours' => 2,
            'audit_queue_max_pending' => 100, 'audit_queue_max_age' => 2, 'audit_health_exceptions' => [],
            'audit_cron_essential' => ['', 'CronTask::session', 'CronTask::watcher', 'QueuedNotification::queuednotification'],
        ], []);
    }

    private function taskId(string $itemtype, string $name): int
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName($itemtype, $name), "$itemtype::$name exists");

        return $task->getID();
    }

    /** @param array<string, mixed> $values */
    private function setTask(string $name, array $values): int
    {
        global $DB;

        $id = $this->taskId(CronTask::class, $name);
        $DB->update(CronTask::getTable(), $values, ['id' => $id]);

        return $id;
    }

    /** @return array<string, string> */
    private function statuses(): array
    {
        return array_column(array_merge(CronHealth::rows(), QueueHealth::rows()), 'status', 'key');
    }

    /** @param array<string, mixed> $values */
    private function queue(array $values = []): void
    {
        global $DB;

        $DB->insert(QueuedNotification::getTable(), $values + [
            'mode' => 'mailing', 'recipient' => self::WITNESS, 'recipientname' => self::WITNESS, 'name' => self::WITNESS,
            'body_text' => self::WITNESS, 'body_html' => self::WITNESS, 'sender' => self::WITNESS,
            'create_time' => date('Y-m-d H:i:s'), 'send_time' => date('Y-m-d H:i:s'),
        ]);
    }

    public function testDefaultEssentialTasksExistInThisGlpi(): void
    {
        $keys = array_map(
            static fn (array $task): string => HealthRules::taskKey((string) $task['itemtype'], (string) $task['name']),
            $this->tasks
        );
        foreach (HealthRules::DEFAULT_ESSENTIAL as $key) {
            $this->assertContains($key, $keys, $key);
        }
    }

    public function testHealthyInstanceHasNoFinding(): void
    {
        $this->assertSame(['ok'], array_values(array_unique($this->statuses())));
        $this->assertSame([], (new CronHealthCheck())->analyze());
        $this->assertSame([], (new NotificationQueueCheck())->analyze());
    }

    public function testDisabledNeverRunLateStuckAndModeAreReported(): void
    {
        $old = date('Y-m-d H:i:s', time() - 10 * 86400);
        $this->setTask('session', ['lastrun' => $old, 'mode' => 1]);
        $this->setTask('watcher', ['lastrun' => null, 'date_creation' => null]);
        $this->setTask('temp', ['state' => 2, 'lastrun' => $old]);
        $statuses = $this->statuses();
        foreach (['cron_late', 'cron_never_run', 'cron_stuck', 'cron_mode'] as $key) {
            $this->assertSame('warning', $statuses[$key], $key);
        }
        $this->assertSame('ok', $statuses['cron_disabled']);

        $this->setTask('session', ['state' => 0]);
        $this->assertSame('warning', $this->statuses()['cron_disabled']);
        $this->assertSame('ok', $this->statuses()['cron_late'], 'a disabled task is not also late');
    }

    public function testADisabledTaskThatIsNotEssentialIsNotADefect(): void
    {
        $this->setTask('temp', ['state' => 0]);
        $this->assertSame('ok', $this->statuses()['cron_disabled']);
    }

    public function testFailuresAreCountedFromTheRecentLogsWithoutReadingThem(): void
    {
        $id = $this->taskId(CronTask::class, 'temp');
        $log = ['crontasks_id' => $id, 'crontasklogs_id' => 0, 'state' => CronTaskLog::STATE_ERROR, 'elapsed' => 0, 'volume' => 0, 'content' => self::WITNESS];
        (new CronTaskLog())->add($log + ['date' => date('Y-m-d H:i:s', time() - 30 * 86400)]);
        $this->assertSame('ok', $this->statuses()['cron_failures'], 'older than a week');

        (new CronTaskLog())->add($log + ['date' => date('Y-m-d H:i:s')]);
        $this->assertSame('warning', $this->statuses()['cron_failures']);
        $this->assertStringNotContainsString(self::WITNESS, $this->render());
    }

    public function testAJustifiedExceptionKeepsTheRowAsInformation(): void
    {
        $this->setTask('session', ['mode' => 1]);
        $this->save(['audit_health_exceptions' => ['cron_mode' => 'Petit parc']]);

        $this->assertSame('info', $this->statuses()['cron_mode']);
        $this->assertStringContainsString('Petit parc', $this->render());
    }

    public function testOnlyADisabledEssentialTaskIsReenabled(): void
    {
        $session = $this->setTask('session', ['state' => 0]);
        $temp = $this->setTask('temp', ['state' => 0]);

        $this->assertSame([$session], array_keys(CronHealth::reenableable()));
        $this->assertFalse(CronHealth::reenable($temp));
        $this->assertTrue(CronHealth::reenable($session));
        $task = new CronTask();
        $this->assertTrue($task->getFromDB($session));
        $this->assertSame(1, (int) $task->fields['state']);
    }

    public function testReenablingNeedsTheRightOnTheAutomaticAction(): void
    {
        $session = $this->setTask('session', ['state' => 0]);
        $rights = $_SESSION['glpiactiveprofile']['config'] ?? 0;
        $_SESSION['glpiactiveprofile']['config'] = READ;
        try {
            $this->assertFalse(CronHealth::reenable($session));
        } finally {
            $_SESSION['glpiactiveprofile']['config'] = $rights;
        }
    }

    public function testQueueVolumeAgeAndAbandonedSends(): void
    {
        $this->save(['audit_queue_max_pending' => 1]);
        $this->queue();
        $this->queue(['send_time' => date('Y-m-d H:i:s', time() + 3600)]);
        $statuses = $this->statuses();
        $this->assertSame('warning', $statuses['queue_pending']);
        $this->assertSame('ok', $statuses['queue_oldest']);

        $this->queue(['create_time' => date('Y-m-d H:i:s', time() - 5 * 3600)]);
        // Supprimée à la main (aucun essai) puis envoyée : ni l'une ni l'autre n'est un abandon.
        $this->queue(['is_deleted' => 1]);
        $this->queue(['is_deleted' => 1, 'sent_try' => 1, 'sent_time' => date('Y-m-d H:i:s')]);
        $statuses = $this->statuses();
        $this->assertSame('warning', $statuses['queue_oldest']);
        $this->assertSame('ok', $statuses['queue_abandoned']);

        $this->queue(['is_deleted' => 1, 'sent_try' => 6]);
        $this->assertSame('warning', $this->statuses()['queue_abandoned']);
        $this->assertSame(1, QueueHealth::collect()['abandoned']);
    }

    public function testQueueIsNotApplicableWithoutEmailNotifications(): void
    {
        \Config::setConfigurationValues('core', ['notifications_mailing' => 0]);
        $this->queue(['is_deleted' => 1, 'sent_try' => 6]);

        foreach (HealthRules::QUEUE_KEYS as $key) {
            $this->assertSame('na', $this->statuses()[$key]);
        }
        $this->assertContains(AuditControlCatalog::label('notification_queue'), AuditControlCatalog::evaluate()['not_applicable']);
    }

    public function testNoRecipientNorContentEverLeavesTheQueue(): void
    {
        $this->save(['audit_queue_max_pending' => 0, 'audit_queue_max_age' => 1]);
        $this->queue(['create_time' => date('Y-m-d H:i:s', time() - 7200)]);
        $this->queue(['is_deleted' => 1, 'sent_try' => 6]);
        $findings = (new NotificationQueueCheck())->analyze();
        $this->assertCount(2, $findings);

        $outputs = [
            'state'  => json_encode(QueueHealth::collect()),
            'page'   => $this->render(),
            'json'   => json_encode(CliReport::findings($findings)),
            'report' => json_encode(AuditReport::build(['notification_queue'], $findings)),
        ];
        foreach ($outputs as $where => $text) {
            $this->assertStringNotContainsString('cga605-witness', (string) $text, $where);
        }
    }

    private function render(): string
    {
        return TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_health.html.twig', [
            'health' => HealthReport::view(), 'can_fix' => true, 'csrf_token' => 'cga605',
        ]);
    }

    public function testSectionAndSettingsRender(): void
    {
        $id = $this->setTask('session', ['state' => 0]);
        $html = $this->render();
        foreach (array_merge(HealthRules::CRON_KEYS, HealthRules::QUEUE_KEYS) as $key) {
            $this->assertStringContainsString('data-control="' . $key . '"', $html);
        }
        $this->assertStringContainsString('name="reenable_cron_task" value="' . $id . '"', $html);
        $this->assertStringContainsString('return confirm(', $html);
        $this->assertStringContainsString('text-decoration-underline', $html);

        $choices = CronHealth::choices();
        $this->assertArrayHasKey('CronTask::session', $choices);
        $settings = TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_health_settings.html.twig', [
            'action' => '#', 'can_edit' => true, 'disabled' => '',
            'health' => [
                'late_factor' => 3, 'stuck_hours' => 2, 'max_pending' => 100, 'max_age' => 2,
                'choices' => $choices, 'essential' => ['CronTask::session'], 'labels' => HealthReport::labels(), 'exceptions' => [],
                'limits' => ['late_factor' => 1000, 'hours' => 8760, 'pending' => 1000000, 'reason' => 200],
            ],
        ]);
        $this->assertStringContainsString('value="CronTask::session"', $settings);
        $this->assertStringContainsString('name="save_health"', $settings);
    }

    public function testSettingsAreSavedAndBounded(): void
    {
        $this->save(['audit_cron_late_factor' => 999999, 'audit_cron_essential' => ['']]);

        $this->assertSame(HealthRules::MAX_LATE_FACTOR, CronHealth::lateFactor());
        $this->assertSame([], CronHealth::essential(), 'an empty list is a choice');
    }

    public function testChecksAreRegisteredAndNeverFixedInBulk(): void
    {
        foreach ([new CronHealthCheck(), new NotificationQueueCheck()] as $check) {
            $this->assertContains($check::class, AuditService::getRegisteredChecks());
            $this->assertSame(AuditControlCatalog::WEIGHT_OPERATIONS, AuditControlCatalog::weight($check->getKey()));
            $this->assertNotSame($check->getKey(), AuditControlCatalog::label($check->getKey()));
            $this->assertFalse($check->canFix());
        }
    }
}
