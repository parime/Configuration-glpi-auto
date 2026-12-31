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

use DateTimeZone;
use GlpiPlugin\Configurationglpiauto\Team\Badges;
use GlpiPlugin\Configurationglpiauto\Team\ChallengeBoard;
use GlpiPlugin\Configurationglpiauto\Team\ChallengePeriod;
use GlpiPlugin\Configurationglpiauto\Team\Indicator;
use GlpiPlugin\Configurationglpiauto\Team\TeamSettings;
use PHPUnit\Framework\TestCase;

/** Issue #337 : règles des défis d'équipe et des badges, sans GLPI. */
final class TeamRulesTest extends TestCase
{
    public function testEverythingIsOffByDefault(): void
    {
        $settings = TeamSettings::normalize([]);

        $this->assertFalse($settings['challenges']);
        $this->assertFalse($settings['badges']);
        $this->assertSame([Badges::LASTING => 10, Badges::ON_TIME => 10, Badges::KNOWLEDGE => 1], $settings['thresholds']);
        $this->assertSame([], $settings['groups']);
    }

    public function testUnsafeSettingsAreReduced(): void
    {
        $settings = TeamSettings::normalize([
            'team_badges_enabled'   => '1',
            'team_badge_thresholds' => [Badges::LASTING => '99999', Badges::ON_TIME => '-4', Badges::KNOWLEDGE => 'abc', 'autre' => '3'],
            'team_badge_groups'     => ['', '7', '7', '-1', 'x'],
        ]);

        $this->assertSame([Badges::LASTING => TeamSettings::MAX_THRESHOLD, Badges::ON_TIME => 0, Badges::KNOWLEDGE => 1], $settings['thresholds']);
        $this->assertSame([7], $settings['groups']);
        $this->assertSame([7], TeamSettings::normalize(['team_badge_groups' => '[7]'])['groups']);
    }

    /** Le dernier jour est compris, et la période suit l'heure d'été du fuseau du serveur. */
    public function testPeriodCoversWholeDaysInTheServerZone(): void
    {
        $paris = new DateTimeZone('Europe/Paris');
        $period = new ChallengePeriod('2026-03-28', '2026-03-29', $paris);

        $this->assertSame(gmmktime(23, 0, 0, 3, 27, 2026), $period->from);
        $this->assertSame(gmmktime(22, 0, 0, 3, 29, 2026), $period->to, 'jour de 23 heures');
        $this->assertSame(ChallengePeriod::UPCOMING, $period->state($period->from - 1));
        $this->assertSame(ChallengePeriod::RUNNING, $period->state($period->from));
        $this->assertSame(ChallengePeriod::RUNNING, $period->state($period->to - 1));
        $this->assertSame(ChallengePeriod::PROVISIONAL, $period->state($period->to));
        $this->assertSame($period->to + 3 * 86400, $period->finalAt());
    }

    public function testDatesAreChecked(): void
    {
        $this->assertTrue(ChallengePeriod::isDate('2028-02-29'));
        $this->assertFalse(ChallengePeriod::isDate('2026-02-29'));
        $this->assertFalse(ChallengePeriod::isDate('demain'));
        $this->assertSame(1, ChallengePeriod::days('2026-01-01', '2026-01-01'));
        $this->assertSame(365, ChallengePeriod::days('2026-01-01', '2026-12-31'));
        $this->assertLessThan(1, ChallengePeriod::days('2026-01-02', '2026-01-01'));
    }

    /** Une valeur arrondie ne doit jamais faire croire que l'objectif est atteint. */
    public function testValuesAreRoundedDown(): void
    {
        $this->assertNull(Indicator::percent(0, 0));
        $this->assertSame(66.6, Indicator::percent(2, 3));
        $this->assertSame(89.9, Indicator::percent(8996, 10000));
        $this->assertSame(4.3, Indicator::floorTenth(4.3));
        $this->assertSame(3.9, Indicator::floorTenth(3.99));
        $this->assertFalse(ChallengeBoard::reached(89.9, 90.0));
        $this->assertTrue(ChallengeBoard::reached(0.1 + 0.2, 0.3));
    }
}
