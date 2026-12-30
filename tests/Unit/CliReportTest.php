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

use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Console\CliReport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Issue #469 : logique des commandes console (formats, champs, écarts, code de sortie de l'audit).
 */
final class CliReportTest extends TestCase
{
    private function finding(string $severity, string $key = 'sample_check'): AuditFinding
    {
        return new AuditFinding($key, 'domain', $severity, 'title', 'description', 'recommendation');
    }

    public function testFormatDefaultsToTextAndRejectsUnknownFormats(): void
    {
        $this->assertSame(CliReport::FORMAT_TEXT, CliReport::format(null));
        $this->assertSame(CliReport::FORMAT_TEXT, CliReport::format(''));
        $this->assertSame(CliReport::FORMAT_JSON, CliReport::format(' JSON '));

        $this->expectException(InvalidArgumentException::class);
        CliReport::format('xml');
    }

    public function testFieldsIsNullWithoutOptionAndKeepsKnownFields(): void
    {
        $known = ['entity_mode' => 'single', 'state_enabled' => 1];

        $this->assertNull(CliReport::fields(null, $known));
        $this->assertNull(CliReport::fields('  ', $known));
        $this->assertSame(['entity_mode', 'state_enabled'], CliReport::fields('entity_mode, state_enabled,,entity_mode', $known));
    }

    public function testFieldsRejectsUnknownFieldsInsteadOfIgnoringThem(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CliReport::fields('entity_mode,not_a_field', ['entity_mode' => 'single']);
    }

    public function testDiffRowsAreSortedAndScalar(): void
    {
        $rows = CliReport::diffRows([
            'state_names' => ['current' => ['A'], 'snapshot' => ['A', 'B']],
            'entity_mode' => ['current' => 'single', 'snapshot' => 'multi'],
            'twofa'       => ['current' => null, 'snapshot' => true],
        ]);

        $this->assertSame(['entity_mode', 'state_names', 'twofa'], array_column($rows, 'field'));
        $this->assertSame(['field' => 'entity_mode', 'current' => 'single', 'blueprint' => 'multi'], $rows[0]);
        $this->assertSame('["A","B"]', $rows[1]['blueprint']);
        $this->assertSame('', $rows[2]['current']);
        $this->assertSame('1', $rows[2]['blueprint']);
    }

    public function testFindingsAndCountsKeepEverySeverity(): void
    {
        $findings = [$this->finding(AuditFinding::SEVERITY_WARNING), $this->finding(AuditFinding::SEVERITY_WARNING, 'other')];

        $rows = CliReport::findings($findings);
        $this->assertSame(['sample_check', 'other'], array_column($rows, 'check'));
        $this->assertSame(['check', 'domain', 'severity', 'title', 'description', 'recommendation', 'fixable', 'unverifiable', 'references'], array_keys($rows[0]));
        $this->assertSame(
            [AuditFinding::SEVERITY_INFO => 0, AuditFinding::SEVERITY_WARNING => 2, AuditFinding::SEVERITY_CRITICAL => 0],
            CliReport::countBySeverity($findings)
        );
    }

    public function testAuditExitCodeFollowsTheRequestedSeverity(): void
    {
        $warning = [$this->finding(AuditFinding::SEVERITY_WARNING)];

        $this->assertSame(0, CliReport::auditExitCode($warning, CliReport::FAIL_ON_NONE));
        $this->assertSame(0, CliReport::auditExitCode($warning, AuditFinding::SEVERITY_CRITICAL));
        $this->assertSame(1, CliReport::auditExitCode($warning, AuditFinding::SEVERITY_WARNING));
        $this->assertSame(1, CliReport::auditExitCode($warning, AuditFinding::SEVERITY_INFO));
        $this->assertSame(0, CliReport::auditExitCode([], AuditFinding::SEVERITY_INFO));
    }

    public function testAuditExitCodeRejectsUnknownSeverity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CliReport::auditExitCode([], 'fatal');
    }
}
