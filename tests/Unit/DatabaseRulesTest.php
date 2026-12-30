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

use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseRules;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\CycleMatcher;
use PHPUnit\Framework\TestCase;

/**
 * Issues #607 et #613 : règles de la base de données et de la conservation des journaux, sans GLPI.
 *
 * @phpstan-import-type Retention from DatabaseRules
 */
final class DatabaseRulesTest extends TestCase
{
    public function testOfficialDatesDecideTheSupportOfAServer(): void
    {
        $status = static fn (string $server, string $version, string $today): string => DatabaseRules::support($server, $version, [], $today, 180)['status'];

        $this->assertSame(CycleMatcher::STATUS_SUPPORTED, $status('MariaDB', '10.11.6', '2026-12-30'));
        $this->assertSame(CycleMatcher::STATUS_SOON, $status('MariaDB', '10.11.6', '2027-12-01'));
        $this->assertSame(CycleMatcher::STATUS_EOL, $status('MariaDB', '10.6.18', '2026-12-30'));
        $this->assertSame(CycleMatcher::STATUS_EOL, $status('MySQL', '8.0.36', '2026-12-30'));
        $this->assertSame(CycleMatcher::STATUS_SUPPORTED, $status('MySQL', '8.4.3', '2026-12-30'));
    }

    public function testAShortSeriesNeedsTheEndOfLifeCacheAndIsNeverGuessed(): void
    {
        $unknown = DatabaseRules::support('MariaDB', '11.5.2', [], '2026-12-30', 180);
        $this->assertSame(CycleMatcher::STATUS_UNKNOWN, $unknown['status']);
        $this->assertFalse($unknown['official']);

        $cycles = [
            ['cycle' => '11', 'codename' => '', 'eol' => '2040-01-01', 'latest' => ''],
            ['cycle' => '11.5', 'codename' => '', 'eol' => '2024-11-21', 'latest' => ''],
        ];
        $known = DatabaseRules::support('MariaDB', '11.5.2', $cycles, '2026-12-30', 180);
        $this->assertSame([CycleMatcher::STATUS_EOL, '2024-11-21', false], [$known['status'], $known['eol'], $known['official']]);
        $this->assertSame(CycleMatcher::STATUS_UNKNOWN, DatabaseRules::support('MariaDB', '11.9.1', $cycles, '2026-12-30', 180)['status'], 'another series');
        $this->assertSame(CycleMatcher::STATUS_UNKNOWN, DatabaseRules::support('MySQL', 'unreadable', $cycles, '2026-12-30', 180)['status']);
    }

    public function testEveryOfficialDateIsValidAndHasASource(): void
    {
        foreach (DatabaseRules::SUPPORT as $server => $series) {
            $this->assertStringStartsWith('https://', DatabaseRules::SUPPORT_URLS[$server]);
            foreach ($series as $name => $date) {
                $this->assertSame($date, date('Y-m-d', (int) strtotime($date)), "$server $name");
            }
        }
    }

    public function testAutoIncrementUsageDependsOnTheType(): void
    {
        $this->assertEqualsWithDelta(100.0, DatabaseRules::autoIncrementUsage(127, 'tinyint', false), 0.001);
        $this->assertEqualsWithDelta(49.8, DatabaseRules::autoIncrementUsage(127, 'TINYINT', true), 0.01);
        $this->assertEqualsWithDelta(100.0, DatabaseRules::autoIncrementUsage(2147483647, 'int', false), 0.001);
        $this->assertEqualsWithDelta(50.0, DatabaseRules::autoIncrementUsage(2147483648, 'int', true), 0.001);
        $this->assertLessThan(1, DatabaseRules::autoIncrementUsage(4294967295, 'bigint', true));
        $this->assertNull(DatabaseRules::autoIncrementUsage(1, 'decimal', true));
    }

    /**
     * @param array<string, mixed> $values
     * @return Retention
     */
    private static function retention(int $value, array $values = []): array
    {
        /** @var Retention $retention */
        $retention = $values + ['key' => 'purge_all', 'value' => $value, 'unit' => DatabaseRules::UNIT_MONTH, 'security' => true, 'active' => true];

        return $retention;
    }

    public function testTooShortComparesEachTraceWithItsOwnMinimum(): void
    {
        $day = ['unit' => DatabaseRules::UNIT_DAY];
        $short = static fn (array $r, int $min = 12, int $other = 1): bool => DatabaseRules::tooShort([$r], $min, $other) !== [];

        $this->assertTrue($short(self::retention(11)));
        $this->assertFalse($short(self::retention(12)));
        $this->assertTrue($short(self::retention(364, $day)));
        $this->assertFalse($short(self::retention(365, $day)));
        $this->assertFalse($short(self::retention(1, ['security' => false])));
        $this->assertTrue($short(self::retention(DatabaseRules::DELETE_ALL, ['security' => false])));
        $this->assertFalse($short(self::retention(DatabaseRules::KEEP_ALL)), 'kept forever');
        $this->assertFalse($short(self::retention(1, ['active' => false])), 'a stopped purge deletes nothing');
        $this->assertFalse($short(self::retention(1), 0), 'check disabled');
    }

    public function testTooLongIgnoresUnlimitedAndStoppedPurges(): void
    {
        $long = static fn (array $r, int $max = 60): bool => DatabaseRules::tooLong([$r], $max) !== [];

        $this->assertTrue($long(self::retention(61)));
        $this->assertFalse($long(self::retention(60)));
        $this->assertFalse($long(self::retention(DatabaseRules::KEEP_ALL)));
        $this->assertFalse($long(self::retention(DatabaseRules::DELETE_ALL)));
        $this->assertFalse($long(self::retention(61, ['active' => false])));
        $this->assertFalse($long(self::retention(61), 0));
    }

    public function testOnlyABigUnlimitedTableNeedsAPurge(): void
    {
        $this->assertTrue(DatabaseRules::needsPurge(1048576, false, 1));
        $this->assertFalse(DatabaseRules::needsPurge(1048575, false, 1));
        $this->assertFalse(DatabaseRules::needsPurge(1048576, true, 1));
        $this->assertFalse(DatabaseRules::needsPurge(null, false, 1));
        $this->assertFalse(DatabaseRules::needsPurge(PHP_INT_MAX, false, 0));
    }

    public function testSizesIgnoreUnknownTables(): void
    {
        $table = static fn (string $name, ?int $size): array => ['name' => $name, 'rows' => null, 'size' => $size, 'next' => null];
        $tables = [$table('a', 5), $table('b', null), $table('c', 9)];

        $this->assertSame(['c', 'a'], array_column(DatabaseRules::largest($tables), 'name'));
        $this->assertSame(['c'], array_column(DatabaseRules::largest($tables, 1), 'name'));
        $this->assertSame(14, DatabaseRules::totalSize($tables));
        $this->assertNull(DatabaseRules::totalSize([$table('b', null)]));
    }

    public function testTrend(): void
    {
        $this->assertSame(['bytes' => 50, 'percent' => 25.0], DatabaseRules::trend(200, 250));
        $this->assertSame(['bytes' => -50, 'percent' => -25.0], DatabaseRules::trend(200, 150));
        $this->assertSame(['bytes' => 5, 'percent' => null], DatabaseRules::trend(0, 5));
        $this->assertNull(DatabaseRules::trend(null, 5));
    }
}
