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

use GlpiPlugin\Configurationglpiauto\LoginProtection\LoginThrottle;
use PHPUnit\Framework\TestCase;

/**
 * Issue #579 : calculs purs de la protection contre les essais de connexion répétés (identifiants
 * et adresses fictifs, date fixe).
 */
final class LoginThrottleTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const WINDOW = 900;

    private const DURATION = 600;

    /**
     * @param list<int> $minutesAgo
     */
    private static function until(array $minutesAgo, int $threshold = 3, int $resetAt = 0): ?int
    {
        $times = array_map(static fn (int $minutes): int => self::NOW - $minutes * 60, $minutesAgo);

        return LoginThrottle::blockedUntil($times, $threshold, self::WINDOW, self::DURATION, $resetAt, self::NOW);
    }

    public function testDefaultsAreDisabledWithAdministratorsExcludedWhenNothingIsSent(): void
    {
        $settings = LoginThrottle::normalizeSettings([]);

        $this->assertSame(0, $settings['login_protection_enabled']);
        $this->assertSame(LoginThrottle::DEFAULT_THRESHOLD, $settings['login_protection_threshold']);
        $this->assertSame(LoginThrottle::DEFAULT_WINDOW, $settings['login_protection_window']);
        $this->assertSame(LoginThrottle::DEFAULT_DURATION, $settings['login_protection_duration']);
        $this->assertSame('', $settings['login_protection_excluded']);
    }

    public function testSettingsAreBounded(): void
    {
        $settings = LoginThrottle::normalizeSettings([
            'login_protection_enabled'        => '1',
            'login_protection_threshold'      => '1',
            'login_protection_window'         => '99999',
            'login_protection_duration'       => 'abc',
            'login_protection_exclude_admins' => '0',
            'login_protection_excluded'       => " secours ,admin.fictif;\nSECOURS\n\n",
        ]);

        $this->assertSame(1, $settings['login_protection_enabled']);
        $this->assertSame(LoginThrottle::MIN_THRESHOLD, $settings['login_protection_threshold']);
        $this->assertSame(LoginThrottle::MAX_MINUTES, $settings['login_protection_window']);
        $this->assertSame(LoginThrottle::DEFAULT_DURATION, $settings['login_protection_duration']);
        $this->assertSame(0, $settings['login_protection_exclude_admins']);
        $this->assertSame("secours\nadmin.fictif", $settings['login_protection_excluded']);
        $this->assertSame(LoginThrottle::MAX_THRESHOLD, LoginThrottle::normalizeSettings(['login_protection_threshold' => 5000])['login_protection_threshold']);
    }

    public function testExcludedListIsCappedAndSkipsOverlongNames(): void
    {
        $raw = str_repeat('x', 256) . "\n" . implode("\n", array_map(static fn (int $i): string => 'fictif' . $i, range(1, 300)));
        $logins = LoginThrottle::parseExcluded($raw);

        $this->assertCount(LoginThrottle::MAX_EXCLUDED, $logins);
        $this->assertSame('fictif1', $logins[0]);
        $this->assertSame('fictif579', LoginThrottle::normalizeLogin(' FICTIF579 '));
    }

    public function testFormatsBecomeRegexesInEveryArgumentOrder(): void
    {
        $english = LoginThrottle::regexFromFormat('Failed login for %1$s from IP %2$s');
        $reversed = LoginThrottle::regexFromFormat('Depuis %2$s, échec pour %1$s');
        $plain = LoginThrottle::regexFromFormat('Échec %s / %s');
        $this->assertNotNull($english);
        $this->assertNotNull($reversed);
        $this->assertNotNull($plain);

        $this->assertSame(['login' => 'fictif.579', 'ip' => '192.0.2.7'], LoginThrottle::parseMessage('Failed login for fictif.579 from IP 192.0.2.7', [$english]));
        $this->assertSame(['login' => 'fictif.579', 'ip' => '192.0.2.7'], LoginThrottle::parseMessage('Depuis 192.0.2.7, échec pour fictif.579', [$english, $reversed]));
        $this->assertSame(['login' => 'a', 'ip' => 'b'], LoginThrottle::parseMessage('Échec a / b', [$plain]));
        // Caractères spéciaux d'une expression régulière dans un identifiant : pris tels quels.
        $this->assertSame('fic(tif)+*', LoginThrottle::parseMessage('Failed login for fic(tif)+* from IP 192.0.2.7', [$english])['login'] ?? null);
    }

    public function testOtherMessagesAreNotFailures(): void
    {
        $regex = (string) LoginThrottle::regexFromFormat('Failed login for %1$s from IP %2$s');

        $this->assertNull(LoginThrottle::parseMessage('fictif579 log in from IP 192.0.2.7', [$regex]));
        $this->assertNull(LoginThrottle::parseMessage('Failed login for  from IP 192.0.2.7', [$regex]));
        $this->assertNull(LoginThrottle::regexFromFormat('Pas de valeur'));
        $this->assertNull(LoginThrottle::regexFromFormat('Une seule %1$s'));
        $this->assertNull(LoginThrottle::regexFromFormat('Deux fois %1$s et %1$s'));
        $this->assertNull(LoginThrottle::regexFromFormat('Trois %s %s %s'));
    }

    public function testThresholdReachedInsideTheWindowBlocks(): void
    {
        $this->assertSame(self::NOW - 60 + self::DURATION, self::until([10, 5, 1]));
        $this->assertNull(self::until([5, 1]), 'sous le seuil');
    }

    public function testExpiredWindowResetsTheCount(): void
    {
        // Trois échecs, mais jamais trois dans la même fenêtre de 15 minutes.
        $this->assertNull(self::until([40, 25, 1]));
        $this->assertNull(self::until([30, 29, 1]));
    }

    public function testBlockEndsAfterItsDurationAndCountsRestartFromZero(): void
    {
        // Blocage au 3e échec il y a 12 minutes, fini il y a 2 minutes : les échecs consommés ne
        // comptent plus, un seul nouvel échec ne rebloque pas.
        $this->assertNull(self::until([14, 13, 12, 1]));
        // Les échecs pendant le blocage sont ignorés (ils ne le prolongent pas).
        $this->assertNull(self::until([14, 13, 12, 11, 10, 3]));
        // Trois nouveaux échecs après la fin du blocage : nouveau blocage.
        $this->assertSame(self::NOW + self::DURATION, self::until([14, 13, 12, 2, 1, 0]));
    }

    public function testManualUnblockForgetsEarlierFailures(): void
    {
        $this->assertNull(self::until([10, 5, 1], 3, self::NOW - 120));
        $this->assertNotNull(self::until([10, 5, 1], 3, self::NOW - 900));
    }

    public function testFutureFailuresAreIgnored(): void
    {
        $this->assertNull(self::until([-5, -4, -3]));
    }
}
