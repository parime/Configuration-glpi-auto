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

use GlpiPlugin\Configurationglpiauto\Audit\Framework\AuditReferences;
use PHPUnit\Framework\TestCase;

/**
 * Issue #615 : table de correspondance des contrôles, sans GLPI.
 */
final class AuditReferencesTest extends TestCase
{
    public function testEveryMappedNumberExistsInItsFramework(): void
    {
        foreach (AuditReferences::map() as $check => $references) {
            $this->assertNotSame(AuditReferences::NONE, $references, $check);
            foreach ($references as $framework => $numbers) {
                foreach ($numbers as $number) {
                    $this->assertTrue(AuditReferences::isKnown($framework, $number), "{$check} : {$framework} {$number}");
                }
            }
        }
    }

    public function testACheckWithoutAClearMatchHasNone(): void
    {
        foreach (['no_sla_configured', 'default_admin_email', 'unknown'] as $check) {
            $this->assertSame(AuditReferences::NONE, AuditReferences::for($check));
        }
        $this->assertSame(['8.5'], AuditReferences::for('session_security')['iso']);
        $this->assertSame([], AuditReferences::for('session_security')['cis']);
    }

    public function testNumbersOutsideTheOfficialRangesAreUnknown(): void
    {
        foreach ([['iso', '5.37'], ['iso', '8.34'], ['cis', '18.5'], ['cis', '16.14'], ['anssi', '42'], ['anssi', '1']] as [$framework, $number]) {
            $this->assertTrue(AuditReferences::isKnown($framework, $number), "{$framework} {$number}");
        }
        foreach ([['iso', '5.38'], ['iso', '4.1'], ['iso', '9.2'], ['iso', '8'], ['cis', '19.1'], ['cis', '1.6'], ['anssi', '43'], ['anssi', '0'], ['nis', '1.1']] as [$framework, $number]) {
            $this->assertFalse(AuditReferences::isKnown($framework, $number), "{$framework} {$number}");
        }
    }

    public function testReferencesTypedByTheAdministratorAreCleaned(): void
    {
        $this->assertSame(
            ['iso' => ['5.9', '5.17', '8.5'], 'cis' => ['6.5'], 'anssi' => ['13']],
            AuditReferences::sanitize(['iso' => 'A.8.5; 5.17, a.5.9 5.17 99.1', 'cis' => ['6.5', '<b>', []], 'anssi' => '13, 43', 'other' => '1'])
        );
        $this->assertSame(AuditReferences::NONE, AuditReferences::sanitize('5.17'));
        $this->assertCount(AuditReferences::MAX_PER_FRAMEWORK, AuditReferences::sanitize(['anssi' => range(1, 42)])['anssi']);
    }

    public function testShortNames(): void
    {
        $this->assertSame(['ISO A.5.17', 'CIS 4.7', 'ANSSI 12'], AuditReferences::shorts(AuditReferences::for('default_credentials_still_active')));
        $this->assertSame([], AuditReferences::shorts(AuditReferences::NONE));
    }
}
