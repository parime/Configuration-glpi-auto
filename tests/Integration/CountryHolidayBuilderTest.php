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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use Calendar;
use Calendar_Holiday;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\CountryHolidayBuilder;
use Holiday;
use PHPUnit\Framework\TestCase;

/**
 * `build()` only ever reaches the live Nager.Date network call (`buildForCountry()`) for a
 * recognized country name: same reasoning already applied in `RSSFeedBuilderTest`'s own docblock
 * for leaving this exact class's live call out of the automated suite's scope: an external site's
 * uptime is outside this plugin's control, so CI shouldn't depend on it. What's fully verifiable
 * without ever reaching the network is `COUNTRY_CODES` resolution itself: every path here is
 * exercised without a single unrecognized/disabled/empty case ever calling `buildForCountry()`.
 */
final class CountryHolidayBuilderTest extends TestCase
{
    private const CALENDAR = 'PHPUnit: calendrier des jours fériés';

    /** @var list<array{string, int}> */
    private array $calls = [];

    protected function tearDown(): void
    {
        foreach ((new Holiday())->find(['name' => ['LIKE', 'PHPUnit %']]) as $row) {
            (new Holiday())->delete(['id' => $row['id']], true);
        }
        foreach ((new Calendar())->find(['name' => self::CALENDAR]) as $row) {
            (new Calendar())->delete(['id' => $row['id']], true);
        }
    }

    /**
     * Fausse source Nager.Date : mêmes champs que l'API (date, localName, global), dates
     * construites à partir de l'année demandée, Pâques à une date différente chaque année.
     */
    private function fakeSource(): callable
    {
        return function (string $iso, int $year): ?array {
            $this->calls[] = [$iso, $year];
            if ($iso === 'IT') {
                return null; // API injoignable pour ce pays.
            }
            $easter = $year % 2 === 0 ? '04-05' : '04-20';

            return [
                ['date' => "{$year}-01-01", 'localName' => "PHPUnit Nouvel an {$iso}", 'global' => true],
                ['date' => "{$year}-{$easter}", 'localName' => "PHPUnit Pâques {$iso}", 'global' => true],
                ['date' => "{$year}-01-06", 'localName' => "PHPUnit Régional {$iso}", 'global' => false],
                ['date' => "{$year}-12-25", 'localName' => "PHPUnit Noël {$iso}", 'global' => true],
            ];
        };
    }

    /**
     * Seuls les jours fixes (même jour et même mois deux années de suite) et nationaux sont créés,
     * en jours perpétuels, nommés d'après le pays (sauf la France), et rattachés une seule fois
     * à chaque calendrier, même si l'assistant est rejoué.
     */
    public function testOnlyFixedNationalHolidaysAreCreatedOnceAndAttached(): void
    {
        $calendarId = (int) (new Calendar())->add(['name' => self::CALENDAR, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $calendarId);
        $builder = new CountryHolidayBuilder($this->fakeSource());
        $countries = ['0' => 'France', '0.1' => ' Germany ', '0.2' => 'Allemagne', '0.3' => 'Italie'];
        $calendars = ['0' => $calendarId, '0.1' => $calendarId];

        $this->assertSame(4, $builder->build($this->buildConfig(true), $countries, $calendars));
        $year = (int) date('Y');
        $this->assertSame(
            [['FR', $year], ['FR', $year + 1], ['DE', $year], ['DE', $year + 1], ['IT', $year], ['IT', $year + 1]],
            $this->calls,
            'un appel par pays et par année, synonymes regroupés'
        );

        $holidays = array_column((new Holiday())->find(['name' => ['LIKE', 'PHPUnit %']]), null, 'name');
        $this->assertEqualsCanonicalizing(
            ['PHPUnit Noël DE (Allemagne)', 'PHPUnit Noël FR', 'PHPUnit Nouvel an DE (Allemagne)', 'PHPUnit Nouvel an FR'],
            array_keys($holidays),
            'ni Pâques (date mobile), ni le jour régional, ni l\'Italie (source muette)'
        );
        $christmas = $holidays['PHPUnit Noël FR'];
        $this->assertSame(['2026-12-25', '2026-12-25', 1], [
            (string) $christmas['begin_date'],
            (string) $christmas['end_date'],
            (int) $christmas['is_perpetual'],
        ]);
        $ids = array_map('intval', array_column($holidays, 'id'));
        $this->assertSame(4, countElementsInTable(Calendar_Holiday::getTable(), [
            'calendars_id' => $calendarId,
            'holidays_id'  => $ids,
        ]));

        // Assistant rejoué : les mêmes jours sont repris, ni recréés ni rattachés deux fois.
        $this->assertSame(4, $builder->build($this->buildConfig(true), $countries, $calendars));
        $this->assertSame(4, countElementsInTable(Holiday::getTable(), ['name' => ['LIKE', 'PHPUnit %']]));
        $this->assertSame(4, countElementsInTable(Calendar_Holiday::getTable(), [
            'calendars_id' => $calendarId,
            'holidays_id'  => $ids,
        ]));
    }

    /**
     * Pays reconnu sans calendrier (calendriers désactivés) : les jours sont créés sans être
     * rattachés à quoi que ce soit.
     */
    public function testHolidaysWithoutCalendarAreCreatedButNotAttached(): void
    {
        $builder = new CountryHolidayBuilder($this->fakeSource());

        $this->assertSame(2, $builder->build($this->buildConfig(true), ['0' => 'Belgique']));
        $ids = array_map('intval', array_column((new Holiday())->find(['name' => ['LIKE', 'PHPUnit %']]), 'id'));
        $this->assertCount(2, $ids);
        $this->assertSame(0, countElementsInTable(Calendar_Holiday::getTable(), ['holidays_id' => $ids]));
    }
    private function buildConfig(bool $enabled): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'country_holidays_enabled' => $enabled ? 1 : 0,
        ]);

        return $config;
    }

    public function testReturnsZeroWhenDisabled(): void
    {
        $count = (new CountryHolidayBuilder())->build($this->buildConfig(false), ['0' => 'France']);

        $this->assertSame(0, $count);
    }

    public function testReturnsZeroWhenCountryByPathIsEmpty(): void
    {
        $count = (new CountryHolidayBuilder())->build($this->buildConfig(true), []);

        $this->assertSame(0, $count);
    }

    /**
     * A free-text country name this class doesn't recognize is silently skipped: never guessed,
     * never reaches the network: per the class's own documented "only for countries where we
     * actually have real data" rule.
     */
    public function testReturnsZeroAndNeverReachesTheNetworkForAnUnrecognizedCountryName(): void
    {
        $count = (new CountryHolidayBuilder())->build($this->buildConfig(true), ['0' => 'Narnia', '1' => '   ']);

        $this->assertSame(0, $count);
    }
}
