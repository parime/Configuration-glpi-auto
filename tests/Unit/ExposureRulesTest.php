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
use GlpiPlugin\Configurationglpiauto\Audit\AuditReport;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\HardeningScore;
use PHPUnit\Framework\TestCase;

/**
 * Issue #606 : règles de l'exposition de l'instance (calcul pur) et statut « non vérifiable ».
 */
final class ExposureRulesTest extends TestCase
{
    public function testHttps(): void
    {
        $this->assertSame('ok', ExposureRules::https('https://glpi.example.test'));
        $this->assertSame('warning', ExposureRules::https('http://glpi.example.test'));
        $this->assertSame('info', ExposureRules::https('http://localhost:8080'));
        $this->assertSame('info', ExposureRules::https('http://[::1]/glpi'));
        $this->assertSame('warning', ExposureRules::https('http://127.example.test'));
        $this->assertSame('unverifiable', ExposureRules::https(''));
    }

    public function testSessionCookieAttributesAreReadWithoutKeepingTheValue(): void
    {
        $cookie = ExposureRules::sessionCookie([
            'other=1; Secure',
            'glpi_abc=secretvalue; path=/; HttpOnly; SameSite=Strict',
        ]);
        $this->assertSame(['secure' => false, 'httponly' => true, 'samesite' => 'strict'], $cookie);
        $this->assertSame(['Secure'], ExposureRules::missingCookieFlags($cookie, true));
        $this->assertSame([], ExposureRules::missingCookieFlags($cookie, false));
        $this->assertSame(
            ['Secure', 'HttpOnly', 'SameSite'],
            ExposureRules::missingCookieFlags(['secure' => false, 'httponly' => false, 'samesite' => 'None'], true)
        );
        $this->assertNull(ExposureRules::sessionCookie(['other=1; Secure']));
        $this->assertNull(ExposureRules::sessionCookie([]));
    }

    public function testLeftovers(): void
    {
        $normal = ['.', '..', 'build', 'css', 'css_compiled', 'index.php', 'js', 'lib', 'pics', 'sound', '.htaccess', 'robots.txt', '.user.ini'];
        $this->assertSame([], ExposureRules::leftovers($normal));

        $forgotten = ['.env', '.git', 'adminer-4.php', 'backup.sql.gz', 'dump.SQL', 'glpi.tgz', 'index.php.bak', 'index.php~', 'install', 'phpinfo.php'];
        $this->assertSame($forgotten, ExposureRules::leftovers([...$normal, ...$forgotten]));
    }

    public function testHeaders(): void
    {
        $this->assertSame(
            ['Strict-Transport-Security', 'X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy'],
            ExposureRules::missingHeaders([], true)
        );
        $this->assertSame([], ExposureRules::missingHeaders([
            'x-content-type-options'  => ['nosniff'],
            'content-security-policy' => ["default-src 'self'", "frame-ancestors 'self'"],
            'referrer-policy'         => ['same-origin'],
        ], false));
    }

    public function testIniValues(): void
    {
        foreach (['1', 'On', 'yes', 'stdout'] as $on) {
            $this->assertTrue(ExposureRules::isIniOn($on), $on);
        }
        foreach (['', '0', 'Off', 'stderr'] as $off) {
            $this->assertFalse(ExposureRules::isIniOn($off), $off);
        }
    }

    public function testExceptionsKeepKnownControlsWithAReason(): void
    {
        $expected = ['https' => 'Lab only'];
        $this->assertSame($expected, ExposureRules::exceptions([
            'https'   => " <b>Lab</b>\n only ",
            'cookies' => '   ',
            'files'   => 'never accepted',
            'config'  => 'never accepted',
            'unknown' => 'x',
            'debug'   => ['x'],
        ]));
        $this->assertSame($expected, ExposureRules::exceptions('{"https":"Lab only"}'));
        $this->assertSame([], ExposureRules::exceptions('not json'));
        $this->assertSame([], ExposureRules::exceptions(null));
        $this->assertSame(ExposureRules::REASON_MAX, mb_strlen(ExposureRules::exceptions(['https' => str_repeat('é', 400)])['https']));
    }

    public function testUnverifiableIsNeitherOkNorFailedAndLeavesTheScore(): void
    {
        $unverifiable = static fn (string $key): AuditFinding
            => new AuditFinding($key, 'Domain', AuditFinding::SEVERITY_INFO, 'Title', '', '', unverifiable: true);
        $findings = [
            $unverifiable('a'),
            $unverifiable('b'),
            new AuditFinding('b', 'Domain', AuditFinding::SEVERITY_CRITICAL, 'Title', '', ''),
            $unverifiable('d'),
        ];

        $statuses = HardeningScore::statuses(['a', 'b', 'c', 'd'], $findings, ['d']);
        $this->assertSame(['a' => 'unverifiable', 'b' => 'critical', 'c' => 'ok', 'd' => 'na'], $statuses);
        $this->assertSame(50, HardeningScore::score($statuses, []));
        $this->assertNull(HardeningScore::score(['a' => 'unverifiable'], []));
        $this->assertSame(
            [['domain' => 'D', 'score' => 100, 'controls' => 1]],
            HardeningScore::byDomain(['a' => 'unverifiable', 'c' => 'ok'], [], ['a' => 'D', 'c' => 'D'])
        );

        $report = AuditReport::build(['a', 'b', 'c'], array_slice($findings, 0, 3));
        $this->assertSame(['a' => 'unverifiable', 'b' => 'critical', 'c' => 'ok'], $report['statuses']);
        $this->assertSame(['ok' => 1, 'warning' => 0, 'critical' => 1, 'unverifiable' => 1, 'total' => 3], $report['counts']);
        $this->assertSame(
            ['first_report' => false, 'worsened' => [], 'improved' => []],
            AuditReport::evolution(['a' => 'ok', 'b' => 'critical', 'c' => 'unverifiable'], $report['statuses'])
        );
    }
}
