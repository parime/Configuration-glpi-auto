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

use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy;
use PHPUnit\Framework\TestCase;
use Profile;
use Profile_User;
use User;

/**
 * Issue #579 : protection des connexions sur une vraie base (comptes fictifs, adresses de
 * documentation 203.0.113.0/24 et 198.51.100.0/24). Les réglages de l'instance sont restaurés et
 * seules les lignes fictives sont effacées.
 */
final class LoginGuardTest extends TestCase
{
    private const PREFIX = 'cgafictif579';
    private const NOW = 1_900_000_000;

    /** @var array<string, mixed> */
    private array $saved = [];

    private int $profileId = 0;
    private int $userId = 0;

    protected function setUp(): void
    {
        $this->assertTrue(LoginGuard::isInstalled(), 'tables de la protection');
        $config = Config::getConfig();
        foreach (array_keys(Config::getDefaults()) as $field) {
            if (str_starts_with($field, 'loginguard_')) {
                $this->saved[$field] = $config->fields[$field] ?? null;
            }
        }
    }

    protected function tearDown(): void
    {
        global $DB;

        $config = Config::getConfig();
        $config->update(['id' => $config->getID()] + $this->saved);
        $DB->delete(LoginGuard::ATTEMPTS_TABLE, ['OR' => [
            ['login' => ['LIKE', self::PREFIX . '%']],
            ['ip' => ['LIKE', '203.0.113.%']],
            ['ip' => ['LIKE', '198.51.100.%']],
        ]]);
        $DB->delete(LoginGuard::BLOCKS_TABLE, ['OR' => [
            ['value' => ['LIKE', self::PREFIX . '%']],
            ['value' => ['LIKE', '203.0.113.%']],
            ['value' => ['LIKE', '198.51.100.%']],
        ]]);
        if ($this->userId > 0) {
            (new User())->delete(['id' => $this->userId], true);
        }
        if ($this->profileId > 0) {
            (new Profile())->delete(['id' => $this->profileId], true);
        }
    }

    /**
     * @return array{enabled: bool, threshold: int, window: int, duration: int, password_reset: bool, notify: bool, trusted: list<string>, proxies: list<string>, excluded: list<string>}
     */
    private function settings(): array
    {
        return LoginGuardPolicy::settings([
            'loginguard_enabled'   => 1,
            'loginguard_threshold' => 3,
            'loginguard_window'    => 15,
            'loginguard_duration'  => 10,
            'loginguard_trusted'   => '198.51.100.0/24',
            'loginguard_excluded'  => self::PREFIX . '.secours',
        ]);
    }

    public function testAccountAndAddressAreBlockedAtTheThreshold(): void
    {
        $settings = $this->settings();
        $login = self::PREFIX . '.cible';
        $ip = '203.0.113.10';

        $this->assertSame([], LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, $login, $ip, self::NOW));
        $this->assertSame([], LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, $login, $ip, self::NOW + 10));
        $this->assertNull(LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, $login, $ip, self::NOW + 20));

        $blocks = LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, $login, $ip, self::NOW + 20);
        $this->assertSame([LoginGuardPolicy::SCOPE_IP, LoginGuardPolicy::SCOPE_ACCOUNT], array_column($blocks, 'scope'));
        $this->assertSame(self::NOW + 20 + 10 * 60, $blocks[0]['until']);

        // Même compte depuis une autre adresse : refusé (blocage du compte).
        $block = LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, mb_strtoupper($login), '203.0.113.99', self::NOW + 30);
        $this->assertNotNull($block);
        $this->assertSame(LoginGuardPolicy::SCOPE_ACCOUNT, $block['scope']);
        // Autre compte depuis la même adresse : refusé (blocage de l'adresse).
        $block = LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, self::PREFIX . '.autre', $ip, self::NOW + 30);
        $this->assertNotNull($block);
        $this->assertSame(LoginGuardPolicy::SCOPE_IP, $block['scope']);
        // Fin du blocage.
        $this->assertNull(LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, $login, '203.0.113.99', self::NOW + 20 + 10 * 60 + 1));
    }

    public function testRepeatedBlocksLastLonger(): void
    {
        $settings = $this->settings();
        $ip = '203.0.113.20';
        for ($i = 0; $i < 3; $i++) {
            LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, '', $ip, self::NOW + $i);
        }
        $after = self::NOW + 2 + 10 * 60 + 1;
        // Les essais d'avant le premier blocage ne comptent plus : il en faut 3 nouveaux.
        $this->assertSame([], LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, '', $ip, $after));
        LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, '', $ip, $after + 1);
        $blocks = LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, '', $ip, $after + 2);

        $this->assertCount(1, $blocks);
        $this->assertSame($after + 2 + 20 * 60, $blocks[0]['until']);
    }

    public function testRescueAccountAndTrustedNetworkAreNeverBlocked(): void
    {
        $settings = $this->settings();
        $rescue = self::PREFIX . '.secours';
        for ($i = 0; $i < 5; $i++) {
            LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, $rescue, '203.0.113.' . (30 + $i), self::NOW + $i);
            $this->assertSame([], LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, self::PREFIX . '.interne', '198.51.100.5', self::NOW + $i));
        }

        $this->assertNull(LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, $rescue, '203.0.113.50', self::NOW + 10));
        $this->assertNull(LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, self::PREFIX . '.interne', '198.51.100.5', self::NOW + 10));
        $this->assertSame(0, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['ip' => '198.51.100.5']));
    }

    public function testPasswordResetRequestsAreLimitedPerAddressAndEmail(): void
    {
        $settings = $this->settings();
        $email = self::PREFIX . '@example.com';
        for ($i = 0; $i < 3; $i++) {
            $blocks = LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_PASSWORD, $email, '203.0.113.' . (60 + $i), self::NOW + $i);
        }

        $this->assertSame([LoginGuardPolicy::SCOPE_EMAIL], array_column($blocks, 'scope'));
        $block = LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_PASSWORD, $email, '203.0.113.99', self::NOW + 5);
        $this->assertNotNull($block);
        // Le blocage d'une adresse de réinitialisation ne bloque pas la connexion du compte.
        $this->assertNull(LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, $email, '203.0.113.99', self::NOW + 5));
    }

    public function testSuccessUnblockAndPurge(): void
    {
        $settings = $this->settings();
        $login = self::PREFIX . '.oubli';
        LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, $login, '203.0.113.70', self::NOW);
        LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, $login, '203.0.113.70', self::NOW + 1);
        LoginGuard::recordSuccess($login);
        $this->assertSame(0, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['login' => $login]));
        $this->assertSame(2, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['ip' => '203.0.113.70']), 'les essais de l\'adresse restent');

        LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, $login, '203.0.113.70', self::NOW + 2);
        $block = LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, $login, '203.0.113.70', self::NOW + 3);
        $this->assertNotNull($block);
        $this->assertTrue(LoginGuard::unblock($block['id']));
        $this->assertFalse(LoginGuard::unblock($block['id']));
        $this->assertNull(LoginGuard::blockingFor($settings, LoginGuardPolicy::KIND_LOGIN, $login, '203.0.113.70', self::NOW + 3));

        LoginGuard::recordAttempt($settings, LoginGuardPolicy::KIND_LOGIN, self::PREFIX . '.vieux', '203.0.113.71', self::NOW - 40 * 86400);
        $this->assertGreaterThanOrEqual(1, LoginGuard::purge(LoginGuard::PURGE_DAYS, self::NOW));
        $this->assertSame(0, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['login' => self::PREFIX . '.vieux']));
    }

    public function testProtectionCannotBeEnabledWithoutARescueAccount(): void
    {
        $post = [
            'save_loginguard'      => 1,
            'loginguard_enabled'   => 1,
            'loginguard_threshold' => 2,
            'loginguard_excluded'  => self::PREFIX . '.inexistant',
            'loginguard_trusted'   => "198.51.100.0/24\nfaux",
        ];

        $this->assertSame(ConfigSettings::TAB_LOGIN, ConfigSettings::save($post, []));
        $config = Config::getConfig();
        $this->assertSame(0, (int) $config->fields['loginguard_enabled'], 'refusée sans compte de secours');
        $this->assertSame(3, (int) $config->fields['loginguard_threshold'], 'seuil borné');
        $this->assertSame('198.51.100.0/24', (string) $config->fields['loginguard_trusted'], 'entrées invalides écartées');

        // Compte d'administration fictif, actif, ajouté aux comptes exclus : activation acceptée.
        $this->profileId = (int) (new Profile())->add(['name' => self::PREFIX . ' central', 'interface' => 'central']);
        $this->userId = (int) (new User())->add(['name' => self::PREFIX . '.secours', 'is_active' => 1, 'authtype' => 1]);
        $this->assertGreaterThan(0, (int) (new Profile_User())->add(['users_id' => $this->userId, 'profiles_id' => $this->profileId, 'entities_id' => 0]));
        $post['loginguard_excluded'] = self::PREFIX . '.secours';

        ConfigSettings::save($post, []);
        $this->assertSame(1, (int) Config::getConfig()->fields['loginguard_enabled']);
    }
}
