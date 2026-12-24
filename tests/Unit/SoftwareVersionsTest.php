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

use GlpiPlugin\Configurationglpiauto\Audit\SoftwareVersions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #582 : calculs purs du contrôle des versions (versions fictives, date fixe).
 */
final class SoftwareVersionsTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const OK = ['You have the latest available version', 'A new version is available: %s.'];

    private const KO = ['Connection failed. If you use a proxy, please configure it. (%s)', 'No data available on the website'];

    public function testNormalizeKeepsTheNumericPart(): void
    {
        $this->assertSame('11.0.12', SoftwareVersions::normalize('11.0.12-dev'));
        $this->assertSame('2.1', SoftwareVersions::normalize(' 2.1. '));
        $this->assertSame('', SoftwareVersions::normalize(''));
    }

    public function testOutdatedOnlyWhenANewerVersionIsKnown(): void
    {
        $this->assertTrue(SoftwareVersions::isOutdated('11.0.12', '11.0.13'));
        $this->assertFalse(SoftwareVersions::isOutdated('11.0.13', '11.0.13'));
        // Valeur ancienne restée en base après une mise à jour : plus de retard.
        $this->assertFalse(SoftwareVersions::isOutdated('11.0.14', '11.0.13'));
        $this->assertFalse(SoftwareVersions::isOutdated('11.0.12', ''));
        $this->assertFalse(SoftwareVersions::isOutdated('11.0.12', 'inconnue'));
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function gaps(): iterable
    {
        yield 'à jour' => ['11.0.12', '11.0.12', 0];
        yield 'correctifs' => ['11.0.12', '11.0.15', 3];
        yield 'version mineure' => ['11.0.12', '11.1.2', 3];
        yield 'version majeure' => ['10.0.18', '11.0.0', 1];
        yield 'deux versions majeures' => ['9.5.13', '11.0.4', 6];
        yield 'suffixe de développement' => ['11.0.12-dev', '11.0.13', 1];
    }

    #[DataProvider('gaps')]
    public function testGapCountsTheFewestPublishedVersions(string $installed, string $latest, int $expected): void
    {
        $this->assertSame($expected, SoftwareVersions::gap($installed, $latest));
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function task(array $fields = []): array
    {
        return $fields + ['id' => 11, 'state' => 1, 'frequency' => 604800, 'lastrun' => date('Y-m-d H:i:s', self::NOW - 3600)];
    }

    public function testTaskStates(): void
    {
        $run = static fn (string $content): array => ['state' => 1, 'content' => $content];

        $this->assertSame(SoftwareVersions::TASK_MISSING, SoftwareVersions::taskState(null, null, self::NOW, self::OK, self::KO));
        $this->assertSame(SoftwareVersions::TASK_DISABLED, SoftwareVersions::taskState(self::task(['state' => 0]), null, self::NOW, self::OK, self::KO));
        $this->assertSame(SoftwareVersions::TASK_NEVER_RUN, SoftwareVersions::taskState(self::task(['lastrun' => null]), null, self::NOW, self::OK, self::KO));
        $this->assertSame(SoftwareVersions::TASK_OK, SoftwareVersions::taskState(self::task(), $run('You have the latest available version'), self::NOW, self::OK, self::KO));
        $this->assertSame(SoftwareVersions::TASK_OK, SoftwareVersions::taskState(self::task(), $run('A new version is available: 11.0.13.'), self::NOW, self::OK, self::KO));
        $this->assertSame(SoftwareVersions::TASK_FAILED, SoftwareVersions::taskState(self::task(), $run('Connection failed. If you use a proxy, please configure it. (cURL error 6)'), self::NOW, self::OK, self::KO));
        $this->assertSame(SoftwareVersions::TASK_FAILED, SoftwareVersions::taskState(self::task(), ['state' => 3, 'content' => 'Execution error'], self::NOW, self::OK, self::KO));
        // Message dans une autre langue : jamais compté comme un échec.
        $this->assertSame(SoftwareVersions::TASK_OK, SoftwareVersions::taskState(self::task(), $run('Texte fictif non reconnu'), self::NOW, self::OK, self::KO));
        // Trois semaines sans exécution pour une tâche hebdomadaire.
        $this->assertSame(SoftwareVersions::TASK_STALE, SoftwareVersions::taskState(self::task(['lastrun' => date('Y-m-d H:i:s', self::NOW - 21 * 86400)]), null, self::NOW, self::OK, self::KO));
    }

    public function testOnlyRunOrErrorLogsAreRead(): void
    {
        $this->assertFalse(SoftwareVersions::lastRunFailed(['state' => 2, 'content' => 'No data available on the website'], self::OK, self::KO));
        $this->assertTrue(SoftwareVersions::lastRunFailed(['state' => 1, 'content' => 'No data available on the website'], self::OK, self::KO));
    }

    public function testFormatsWithAVariablePartCompareTheTextBeforeIt(): void
    {
        $this->assertTrue(SoftwareVersions::matchesAny('A new version is available: 12.0.0.', self::OK));
        $this->assertFalse(SoftwareVersions::matchesAny('A new', self::OK));
        $this->assertFalse(SoftwareVersions::matchesAny('anything', ['%s']));
    }

    public function testCompatibilityFollowsTheCoreRules(): void
    {
        $this->assertNull(SoftwareVersions::isCompatible('11.0.12', []));
        $this->assertNull(SoftwareVersions::isCompatible('11.0.12', ['glpi' => ['plugins' => []]]));
        $this->assertTrue(SoftwareVersions::isCompatible('11.0.12', ['glpi' => ['min' => '11.0.0', 'max' => '11.0.99']]));
        $this->assertFalse(SoftwareVersions::isCompatible('11.0.12', ['glpi' => ['min' => '11.1.0']]));
        // Borne haute exclue, comme Plugin::checkGlpiVersion().
        $this->assertFalse(SoftwareVersions::isCompatible('11.0.12', ['glpi' => ['max' => '11.0.12']]));
        $this->assertFalse(SoftwareVersions::isCompatible('11.0.12-dev', ['glpi' => ['min' => '10.0.0', 'max' => '10.0.99']]));
    }

    public function testThresholdIsBounded(): void
    {
        $this->assertSame(SoftwareVersions::DEFAULT_GAP, SoftwareVersions::threshold(null));
        $this->assertSame(0, SoftwareVersions::threshold(-4));
        $this->assertSame(SoftwareVersions::MAX_GAP, SoftwareVersions::threshold('1000'));
        $this->assertSame(5, SoftwareVersions::threshold('5'));
    }
}
