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

use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardListener;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy;
use PHPUnit\Framework\TestCase;

/**
 * Issue #579 : règles pures de la protection des connexions (comptes fictifs).
 */
final class LoginGuardPolicyTest extends TestCase
{
    public function testProtectionIsDisabledByDefault(): void
    {
        $settings = LoginGuardPolicy::settings([]);

        $this->assertFalse($settings['enabled']);
        $this->assertFalse(LoginGuardPolicy::isActive($settings));
        $this->assertSame(LoginGuardPolicy::DEFAULT_THRESHOLD, $settings['threshold']);
        $this->assertSame(LoginGuardPolicy::DEFAULT_WINDOW, $settings['window']);
        $this->assertSame(LoginGuardPolicy::DEFAULT_DURATION, $settings['duration']);
        $this->assertTrue($settings['password_reset']);
        $this->assertFalse($settings['notify']);
        $this->assertSame([], $settings['excluded']);
    }

    public function testSettingsAreBounded(): void
    {
        $settings = LoginGuardPolicy::settings([
            'loginguard_enabled'        => 1,
            'loginguard_threshold'      => 1,
            'loginguard_window'         => 99999,
            'loginguard_duration'       => 'abc',
            'loginguard_password_reset' => 0,
            'loginguard_excluded'       => " Secours.Admin \nsecours.admin;autre.compte",
            'loginguard_trusted'        => "192.0.2.0/24\nfaux",
        ]);

        $this->assertTrue($settings['enabled']);
        $this->assertSame(3, $settings['threshold']);
        $this->assertSame(1440, $settings['window']);
        $this->assertSame(LoginGuardPolicy::DEFAULT_DURATION, $settings['duration']);
        $this->assertFalse($settings['password_reset']);
        $this->assertSame(['secours.admin', 'autre.compte'], $settings['excluded']);
        $this->assertSame(['192.0.2.0/24'], $settings['trusted']);
    }

    public function testBlockDurationDoublesAndIsCapped(): void
    {
        $this->assertSame(15, LoginGuardPolicy::blockMinutes(15, 0));
        $this->assertSame(30, LoginGuardPolicy::blockMinutes(15, 1));
        $this->assertSame(120, LoginGuardPolicy::blockMinutes(15, 3));
        $this->assertSame(LoginGuardPolicy::MAX_BLOCK_MINUTES, LoginGuardPolicy::blockMinutes(15, 50));
        $this->assertSame(1, LoginGuardPolicy::blockMinutes(0, 0));
    }

    public function testStrikesGrowOnlyForCloseRepeats(): void
    {
        $now = 1_800_000_000;

        $this->assertSame(0, LoginGuardPolicy::nextStrikes(null, 0, $now));
        $this->assertSame(3, LoginGuardPolicy::nextStrikes($now - 3600, 2, $now));
        $this->assertSame(0, LoginGuardPolicy::nextStrikes($now - 2 * 86400, 4, $now));
    }

    public function testRescueAccountsAreExcludedPrivilegedAccounts(): void
    {
        $this->assertSame(
            ['secours.admin'],
            LoginGuardPolicy::rescueAccounts(['secours.admin', 'utilisateur.simple'], ['Secours.Admin', 'glpi'])
        );
        $this->assertSame([], LoginGuardPolicy::rescueAccounts(['utilisateur.simple'], ['glpi']));
    }

    public function testOnlyTheTwoFormPostsAreWatched(): void
    {
        $this->assertSame(LoginGuardPolicy::KIND_LOGIN, LoginGuardListener::kindFor('POST', '/front/login.php'));
        $this->assertSame(LoginGuardPolicy::KIND_LOGIN, LoginGuardListener::kindFor('post', '/glpi/front/login.php?noAUTO=1'));
        $this->assertSame(LoginGuardPolicy::KIND_PASSWORD, LoginGuardListener::kindFor('POST', '/front/lostpassword.php'));
        $this->assertNull(LoginGuardListener::kindFor('GET', '/front/login.php'));
        $this->assertNull(LoginGuardListener::kindFor('POST', '/front/ticket.form.php'));
    }
}
