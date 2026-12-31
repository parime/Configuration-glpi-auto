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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Workday\DayAgenda;
use GlpiPlugin\Configurationglpiauto\Workday\RemainingTime;
use GlpiPlugin\Configurationglpiauto\Workday\WorkdaySettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #348 : règles de l'onglet « Ma journée », sans GLPI. */
final class WorkdayRulesTest extends TestCase
{
    private const LABELS = [
        'left'        => 'L %s',
        'late'        => 'D %s',
        'underminute' => '<1',
        'minutes'     => '%1$dm',
        'hours'       => '%1$dh%2$dm',
        'days'        => '%1$dd%2$dh',
    ];

    public function testOffByDefaultWithEveryBlock(): void
    {
        $settings = WorkdaySettings::normalize([]);

        $this->assertFalse($settings['enabled']);
        $this->assertSame(WorkdaySettings::BLOCKS, $settings['blocks']);
        $this->assertSame(WorkdaySettings::DEFAULT_ALERT_HOURS, $settings['alert_hours']);
        $this->assertSame([], $settings['profiles']);
        $this->assertFalse(WorkdaySettings::isOffered($settings, 4));
    }

    public function testUnsafeValuesAreReduced(): void
    {
        $settings = WorkdaySettings::normalize([
            'workday_enabled'     => '1',
            'workday_blocks'      => ['agenda', '<script>', 'priorities', ['x']],
            'workday_alert_hours' => '99999',
            'workday_profiles'    => ['4', '4', '-2', 'abc', '6'],
        ]);

        $this->assertSame(['priorities', 'agenda'], $settings['blocks']);
        $this->assertSame(WorkdaySettings::MAX_ALERT_HOURS, $settings['alert_hours']);
        $this->assertSame([4, 6], $settings['profiles']);
        $this->assertSame(1, WorkdaySettings::normalize(['workday_alert_hours' => '-3'])['alert_hours']);
        $this->assertSame($settings['profiles'], WorkdaySettings::normalize(['workday_profiles' => '[4,6]'])['profiles']);
    }

    public function testOfferedToTheChosenProfilesOnly(): void
    {
        $settings = WorkdaySettings::normalize(['workday_enabled' => 1, 'workday_profiles' => [6]]);
        $this->assertTrue(WorkdaySettings::isOffered($settings, 6));
        $this->assertFalse(WorkdaySettings::isOffered($settings, 4));
        $this->assertTrue(WorkdaySettings::isOffered(['profiles' => []] + $settings, 4));
        $this->assertFalse(WorkdaySettings::isOffered(['blocks' => []] + $settings, 6));
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: string}>
     */
    public static function remainingTimes(): array
    {
        return [
            'dépassée de peu'  => [-1, RemainingTime::OVERDUE, 'D <1'],
            'dépassée'         => [-7260, RemainingTime::OVERDUE, 'D 2h1m'],
            'maintenant'       => [0, RemainingTime::NEAR, 'L <1'],
            'vingt-deux min'   => [22 * 60 + 59, RemainingTime::NEAR, 'L 22m'],
            'au seuil'         => [4 * 3600, RemainingTime::NEAR, 'L 4h0m'],
            'après le seuil'   => [4 * 3600 + 1, RemainingTime::LATER, 'L 4h0m'],
            'plusieurs jours'  => [2 * 86400 + 3 * 3600, RemainingTime::LATER, 'L 2d3h'],
        ];
    }

    #[DataProvider('remainingTimes')]
    public function testRemainingTime(int $seconds, string $state, string $text): void
    {
        $this->assertSame($state, RemainingTime::state($seconds, 4));
        $this->assertSame($text, RemainingTime::describe($seconds, self::LABELS));
    }

    public function testOnlyWhatTouchesTheDayIsKept(): void
    {
        $day = ['2026-03-10 00:00:00', '2026-03-11 00:00:00'];

        $this->assertTrue(DayAgenda::touches('2026-03-09 22:00:00', '2026-03-10 01:00:00', ...$day));
        $this->assertTrue(DayAgenda::touches('2026-03-10 09:00:00', '2026-03-10 09:00:00', ...$day));
        $this->assertTrue(DayAgenda::touches('2026-03-10 00:00:00', '2026-03-10 00:00:00', ...$day));
        $this->assertFalse(DayAgenda::touches('2026-03-09 22:00:00', '2026-03-10 00:00:00', ...$day));
        $this->assertFalse(DayAgenda::touches('2026-03-11 00:00:00', '2026-03-11 01:00:00', ...$day));
    }
}
