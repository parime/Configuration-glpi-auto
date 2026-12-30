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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #605 : règles de santé des actions automatiques, sans GLPI.
 *
 * @phpstan-import-type Task from HealthRules
 */
final class HealthRulesTest extends TestCase
{
    private string $timezone = 'UTC';

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    private static function at(string $date): int
    {
        return (int) strtotime($date);
    }

    /**
     * @param array<string, mixed> $values
     * @return Task
     */
    private static function task(array $values = []): array
    {
        /** @var Task $task */
        $task = $values + [
            'id' => 1, 'itemtype' => 'CronTask', 'name' => 'session', 'frequency' => 3600, 'state' => HealthRules::STATE_WAITING,
            'mode' => HealthRules::MODE_CLI, 'allowmode' => 3, 'hourmin' => 0, 'hourmax' => 24, 'lastrun' => null,
            'next_run' => null, 'created' => null, 'failures' => 0, 'param' => 0,
        ];

        return $task;
    }

    public function testThresholdsAreBounded(): void
    {
        $this->assertSame(3, HealthRules::bounded(null, 3, 10));
        $this->assertSame(3, HealthRules::bounded('', 3, 10));
        $this->assertSame(0, HealthRules::bounded(-5, 3, 10));
        $this->assertSame(10, HealthRules::bounded('999', 3, 10));
    }

    public function testTheOlaTaskKeepsItsKeyInGlpi12(): void
    {
        $this->assertSame('CronTask::session', HealthRules::taskKey('CronTask', 'session'));
        $this->assertContains(HealthRules::taskKey('OlaLevel_Ticket', 'olaticket'), HealthRules::DEFAULT_ESSENTIAL);
        $this->assertContains(HealthRules::taskKey('Item_Ola', 'olaticket'), HealthRules::DEFAULT_ESSENTIAL);
    }

    public function testEssentialListDefaultsAndCanBeEmptied(): void
    {
        $this->assertSame(HealthRules::DEFAULT_ESSENTIAL, HealthRules::essential(null));
        $this->assertSame(HealthRules::DEFAULT_ESSENTIAL, HealthRules::essential(''));
        $this->assertSame([], HealthRules::essential('[]'));
        $this->assertSame([], HealthRules::essential(['']));
        $this->assertSame(
            ['CronTask::session', 'GlpiPlugin\\X\\Task::run'],
            HealthRules::essential(['CronTask::session', 'GlpiPlugin\\X\\Task::run', 'CronTask::session', '<b>::x', 'bad'])
        );
    }

    public function testExceptionsKeepKnownControlsAndPlainText(): void
    {
        $this->assertSame(
            ['cron_mode' => 'Petit parc'],
            HealthRules::exceptions(['cron_mode' => " <b>Petit</b>\n parc ", 'unknown' => 'x', 'queue_pending' => '  '])
        );
        $this->assertSame([], HealthRules::exceptions('not json'));
    }

    public function testLatenessCountsFromTheFrequency(): void
    {
        $now = self::at('2026-03-10 12:00:00');

        $this->assertFalse(HealthRules::isLate(self::task(['lastrun' => $now - 3 * 3600]), 3, $now));
        $this->assertTrue(HealthRules::isLate(self::task(['lastrun' => $now - 3 * 3600 - 1]), 3, $now));
        $this->assertFalse(HealthRules::isLate(self::task(['lastrun' => $now - 999999]), 0, $now), 'not checked');
        $this->assertFalse(HealthRules::isLate(self::task(['lastrun' => $now - 999999, 'state' => HealthRules::STATE_DISABLED]), 3, $now));
        $this->assertFalse(HealthRules::isLate(self::task(), 3, $now), 'never run is another control');
    }

    public function testAMinutelyTaskHasAMarginThatDependsOnItsRunMode(): void
    {
        $now = self::at('2026-03-10 12:00:00');
        $task = ['frequency' => 60, 'lastrun' => $now - 7200];

        $this->assertTrue(HealthRules::isLate(self::task($task), 3, $now));
        $this->assertFalse(HealthRules::isLate(self::task($task + ['mode' => HealthRules::MODE_GLPI]), 3, $now), 'no visit for two hours');
        $this->assertTrue(HealthRules::isLate(self::task(['frequency' => 60, 'lastrun' => $now - 90000, 'mode' => HealthRules::MODE_GLPI]), 3, $now));
    }

    public function testTheHourWindowDelaysTheFirstOpportunity(): void
    {
        // Action horaire autorisée de 0 h à 6 h, lancée pour la dernière fois à 5 h 30.
        $task = self::task(['hourmin' => 0, 'hourmax' => 6, 'lastrun' => self::at('2026-03-10 05:30:00')]);

        $this->assertFalse(HealthRules::isLate($task, 3, self::at('2026-03-10 23:00:00')));
        $this->assertFalse(HealthRules::isLate($task, 3, self::at('2026-03-11 01:30:00')));
        $this->assertTrue(HealthRules::isLate($task, 3, self::at('2026-03-11 03:00:00')));
    }

    public function testWindowsAcrossMidnightAndEmptyWindows(): void
    {
        $this->assertTrue(HealthRules::inWindow(23, 22, 4));
        $this->assertTrue(HealthRules::inWindow(3, 22, 4));
        $this->assertFalse(HealthRules::inWindow(12, 22, 4));
        $this->assertFalse(HealthRules::inWindow(8, 8, 8));
        $this->assertSame(self::at('2026-03-10 22:00:00'), HealthRules::firstOpportunity(self::at('2026-03-10 12:00:00'), 22, 4));
        $this->assertNull(HealthRules::firstOpportunity(self::at('2026-03-10 12:00:00'), 8, 8));
        $this->assertTrue(HealthRules::isLate(self::task(['hourmin' => 8, 'hourmax' => 8, 'lastrun' => 0]), 3, self::at('2026-03-10 12:00:00')));
    }

    public function testTheNextRunRecordedByGlpiWinsOverTheFrequency(): void
    {
        $now = self::at('2026-03-10 12:00:00');

        $this->assertFalse(HealthRules::isLate(self::task(['lastrun' => $now - 90000, 'next_run' => $now - 60]), 3, $now));
    }

    public function testNeverRunLeavesARecentlyRegisteredTaskSomeTime(): void
    {
        $now = self::at('2026-03-10 12:00:00');

        $this->assertTrue(HealthRules::isNeverRun(self::task(), 3, $now));
        $this->assertFalse(HealthRules::isNeverRun(self::task(['created' => $now - 60]), 3, $now));
        $this->assertFalse(HealthRules::isNeverRun(self::task(['state' => HealthRules::STATE_DISABLED]), 3, $now));
        $this->assertFalse(HealthRules::isNeverRun(self::task(['lastrun' => $now]), 3, $now));
    }

    public function testStuckFailingAndRunMode(): void
    {
        $now = self::at('2026-03-10 12:00:00');
        $running = ['state' => HealthRules::STATE_RUNNING, 'lastrun' => $now - 3 * 3600];

        $this->assertTrue(HealthRules::isStuck(self::task($running), 2, $now));
        $this->assertFalse(HealthRules::isStuck(self::task($running), 4, $now));
        $this->assertFalse(HealthRules::isStuck(self::task($running), 0, $now));
        $this->assertTrue(HealthRules::isFailing(self::task(['failures' => 1])));
        $this->assertTrue(HealthRules::isFailing(self::task(['state' => HealthRules::STATE_ERROR])));
        $this->assertTrue(HealthRules::isFailing(self::task(['state' => HealthRules::STATE_ABORTED])));
        $this->assertFalse(HealthRules::isFailing(self::task(['state' => HealthRules::STATE_DISABLED, 'failures' => 4])));
        $this->assertTrue(HealthRules::isWebMode(self::task(['mode' => HealthRules::MODE_GLPI])));
        $this->assertFalse(HealthRules::isWebMode(self::task(['mode' => HealthRules::MODE_GLPI, 'allowmode' => 1])));
    }

    public function testNoAbandonedSendIsOnlyProvenIfTheQueueKeepsSevenDays(): void
    {
        $this->assertSame('warning', HealthRules::abandonedStatus(1, 1));
        $this->assertSame('unverifiable', HealthRules::abandonedStatus(0, 3));
        $this->assertSame('ok', HealthRules::abandonedStatus(0, 30));
        $this->assertSame('ok', HealthRules::abandonedStatus(0, 0));
        $this->assertSame('ok', HealthRules::abandonedStatus(0, null));
    }
}
