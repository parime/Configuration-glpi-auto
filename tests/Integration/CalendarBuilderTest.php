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
use CalendarSegment;
use Entity;
use GlpiPlugin\Configurationglpiauto\CalendarBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use PHPUnit\Framework\TestCase;

/**
 * Runs against a real GLPI instance (see tests/integration-bootstrap.php): CalendarBuilder writes
 * real Calendar/CalendarSegment rows and its own core validation (overlap rejection) only fires
 * against the real DB, so this can't be a pure-PHP unit test.
 *
 * testRebuildWithChangedHoursDoesNotThrowOnOverlap() is a regression test for the real bug reported
 * by the user 2026-08-14 (see CalendarBuilder's class docblock and CHANGELOG [0.61.1]): resubmitting
 * the wizard with different hours for a day that already had a calendar segment used to try to
 * insert an overlapping segment, which GLPI's own CalendarSegment::prepareInput() rejects
 * ("Impossible d'ajouter une plage chevauchant une plage existante") : silently, since the old code
 * never checked add()'s return value.
 */
final class CalendarBuilderTest extends TestCase
{
    private const CALENDAR_NAME = 'PHPUnit: Horaires test';

    protected function tearDown(): void
    {
        $calendar = new Calendar();
        if ($calendar->getFromDBByCrit(['name' => self::CALENDAR_NAME])) {
            $calendar->delete(['id' => $calendar->getID()], true);
        }
    }

    private function buildConfig(array $overrides = []): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'calendar_name' => self::CALENDAR_NAME,
        ], $overrides);

        return $config;
    }

    public function testBuildCreatesOneSegmentPerSelectedDayWithSharedHours(): void
    {
        $config = $this->buildConfig([
            'calendar_days' => json_encode([1, 2, 3, 4, 5]),
            'calendar_begin' => '08:00',
            'calendar_end' => '18:00',
        ]);

        $calendarId = (new CalendarBuilder())->build($config);

        $this->assertNotNull($calendarId);
        $segments = (new CalendarSegment())->find(['calendars_id' => $calendarId]);
        $this->assertCount(5, $segments);
        foreach ($segments as $segment) {
            $this->assertSame('08:00:00', $segment['begin']);
            $this->assertSame('18:00:00', $segment['end']);
        }
    }

    public function testBuildIsIdempotentOnUnchangedSubmission(): void
    {
        $config = $this->buildConfig([
            'calendar_days' => json_encode([1, 2, 3]),
            'calendar_begin' => '09:00',
            'calendar_end' => '17:00',
        ]);
        $builder = new CalendarBuilder();

        $firstId = $builder->build($config);
        $secondId = $builder->build($config);

        $this->assertSame($firstId, $secondId);
        $this->assertCount(3, (new CalendarSegment())->find(['calendars_id' => $firstId]));
    }

    /**
     * Regression test for the 2026-08-14 bug: rebuilding with a *different* end time for a day that
     * already has a segment must not throw and must fully replace that day's schedule, not merge
     * with (and overlap) the old one.
     */
    public function testRebuildWithChangedHoursDoesNotThrowOnOverlap(): void
    {
        $builder = new CalendarBuilder();

        // Friday (day 5) 08:00-18:00 first...
        $config = $this->buildConfig([
            'calendar_days' => json_encode([5]),
            'calendar_begin' => '08:00',
            'calendar_end' => '18:00',
        ]);
        $calendarId = $builder->build($config);

        // ...then the admin goes back and shortens Friday to 09:00-12:00: this exact scenario
        // (a new segment overlapping the old one's bounds on the same day) is what used to throw.
        $config = $this->buildConfig([
            'calendar_days' => json_encode([5]),
            'calendar_begin' => '09:00',
            'calendar_end' => '12:00',
        ]);
        $rebuiltId = $builder->build($config);

        $this->assertSame($calendarId, $rebuiltId);
        $segments = (new CalendarSegment())->find(['calendars_id' => $calendarId, 'day' => 5]);
        $this->assertCount(1, $segments);
        $segment = reset($segments);
        $this->assertSame('09:00:00', $segment['begin']);
        $this->assertSame('12:00:00', $segment['end']);
    }

    public function testLunchBreakSplitsDayIntoTwoSegments(): void
    {
        $config = $this->buildConfig([
            'calendar_days' => json_encode([1]),
            'calendar_begin' => '08:00',
            'calendar_end' => '18:00',
            'calendar_lunch_break_enabled' => 1,
            'calendar_lunch_begin' => '12:00',
            'calendar_lunch_end' => '13:00',
        ]);

        $calendarId = (new CalendarBuilder())->build($config);

        $segments = (new CalendarSegment())->find(['calendars_id' => $calendarId, 'day' => 1]);
        $this->assertCount(2, $segments);
        $segments = array_values($segments);
        usort($segments, static fn (array $a, array $b) => $a['begin'] <=> $b['begin']);
        $this->assertSame(['08:00:00', '12:00:00'], [$segments[0]['begin'], $segments[0]['end']]);
        $this->assertSame(['13:00:00', '18:00:00'], [$segments[1]['begin'], $segments[1]['end']]);
    }

    public function testDayHoursOverrideAppliesOnlyToThatDay(): void
    {
        $config = $this->buildConfig([
            'calendar_days' => json_encode([1, 5]),
            'calendar_begin' => '08:00',
            'calendar_end' => '18:00',
            'calendar_day_hours' => json_encode([5 => ['begin' => '09:00', 'end' => '12:00']]),
        ]);

        $calendarId = (new CalendarBuilder())->build($config);

        $monday = (new CalendarSegment())->find(['calendars_id' => $calendarId, 'day' => 1]);
        $friday = (new CalendarSegment())->find(['calendars_id' => $calendarId, 'day' => 5]);
        $this->assertSame(['08:00:00', '18:00:00'], [reset($monday)['begin'], reset($monday)['end']]);
        $this->assertSame(['09:00:00', '12:00:00'], [reset($friday)['begin'], reset($friday)['end']]);
    }

    public function testDisabledCalendarReturnsNullAndCreatesNothing(): void
    {
        $config = $this->buildConfig(['calendar_enabled' => 0]);

        $result = (new CalendarBuilder())->build($config);

        $this->assertNull($result);
        $this->assertFalse((new Calendar())->getFromDBByCrit(['name' => self::CALENDAR_NAME]));
    }

    /**
     * Calendrier propre à un client (MSP) : rien s'il est désactivé ; sinon nommé d'après le
     * client, avec la pause déjeuner, puis attribué aux entités, une par une ou par
     * correspondance entité => calendrier. Le calendrier partagé se retrouve par son nom.
     */
    public function testClientCalendarIsNamedAfterTheClientAndAssignedToItsEntities(): void
    {
        $builder = new CalendarBuilder();
        $client = 'PHPUnit client ' . random_int(1000, 9999);
        $this->assertNull($builder->buildFromOverride($client, ['enabled' => false, 'days' => [1], 'begin' => '08:00', 'end' => '18:00']));

        $entities = [];
        $calendarId = 0;
        try {
            $calendarId = (int) $builder->buildFromOverride($client, [
                'enabled'           => true,
                'days'              => [1, 3],
                'begin'             => '09:00',
                'end'               => '17:00',
                'lunchBreakEnabled' => true,
                'lunchBegin'        => '12:00',
                'lunchEnd'          => '13:00',
            ]);
            $this->assertGreaterThan(0, $calendarId);
            $calendar = new Calendar();
            $this->assertTrue($calendar->getFromDB($calendarId));
            $this->assertStringContainsString($client, (string) $calendar->fields['name']);
            $this->assertSame([0, 1], [(int) $calendar->fields['entities_id'], (int) $calendar->fields['is_recursive']]);
            $ranges = [];
            foreach ((new CalendarSegment())->find(['calendars_id' => $calendarId], ['day', 'begin']) as $row) {
                $ranges[] = $row['day'] . ' ' . $row['begin'] . '-' . $row['end'];
            }
            $this->assertSame([
                '1 09:00:00-12:00:00', '1 13:00:00-17:00:00',
                '3 09:00:00-12:00:00', '3 13:00:00-17:00:00',
            ], $ranges, 'deux plages par jour autour de la pause');

            foreach (['A', 'B'] as $suffix) {
                $entities[$suffix] = (int) (new Entity())->add(['name' => $client . ' ' . $suffix, 'entities_id' => 0]);
                $this->assertGreaterThan(0, $entities[$suffix]);
            }
            $builder->assignToEntities($calendarId, [$entities['A']]);
            $builder->assignMap([$entities['B'] => $calendarId]);
            foreach ($entities as $entityId) {
                $entity = new Entity();
                $this->assertTrue($entity->getFromDB($entityId));
                $this->assertSame([$calendarId, $calendarId], [(int) $entity->fields['calendars_id'], (int) $entity->fields['calendars_strategy']]);
            }

            $shared = $this->buildConfig(['calendar_enabled' => 1, 'calendar_name' => (string) $calendar->fields['name']]);
            $this->assertSame($calendarId, CalendarBuilder::findShared($shared));
            $this->assertNull(CalendarBuilder::findShared($this->buildConfig(['calendar_enabled' => 0])));
            $this->assertNull(CalendarBuilder::findShared($this->buildConfig([
                'calendar_enabled' => 1,
                'calendar_name'    => $client . ' inconnu',
            ])));
        } finally {
            foreach ($entities as $entityId) {
                (new Entity())->delete(['id' => $entityId], true);
            }
            if ($calendarId > 0) {
                (new Calendar())->delete(['id' => $calendarId], true);
            }
        }
    }
}
