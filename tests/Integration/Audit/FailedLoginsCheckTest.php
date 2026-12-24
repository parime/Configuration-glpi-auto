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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Audit;

use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\FailedLoginsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\FailedLogins;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use PHPUnit\Framework\TestCase;

/**
 * Issue #579 : échecs de connexion fictifs écrits dans le journal des événements de GLPI, dans la
 * forme anglaise et la forme française du message du cœur, puis effacés. Les constats sont
 * repérés par leur gravité et les identifiants fictifs, jamais par leur texte traduit.
 */
final class FailedLoginsCheckTest extends TestCase
{
    private const LOGIN = 'cgafictif579.cible';

    private int $enabled = 0;

    private string $excluded = '';

    private int $lastHistoryId = 0;

    protected function setUp(): void
    {
        global $DB;

        $this->enabled = (int) (Config::getConfig()->fields['loginguard_enabled'] ?? 0);
        $this->excluded = (string) (Config::getConfig()->fields['loginguard_excluded'] ?? '');
        $rows = (new ConfigHistory())->find([], ['id DESC'], 1);
        $this->lastHistoryId = $rows === [] ? 0 : (int) reset($rows)['id'];
        $date = date('Y-m-d H:i:s', time() - 3600);
        for ($i = 0; $i < FailedLogins::ACCOUNT_THRESHOLD + 2; $i++) {
            $ip = '203.0.113.' . ($i % (FailedLogins::DISTRIBUTED_IPS + 1) + 1);
            $message = $i % 2 === 0
                ? sprintf('Failed login for %s from IP %s', self::LOGIN, $ip)
                : sprintf('Connexion échouée de %s depuis l\'IP %s', self::LOGIN, $ip);
            $DB->insert('glpi_events', [
                'items_id' => 0,
                'type'     => 'system',
                'date'     => $date,
                'service'  => 'login',
                'level'    => 3,
                'message'  => $message,
            ]);
        }
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->delete('glpi_events', ['service' => 'login', 'message' => ['LIKE', '%' . self::LOGIN . '%']]);
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'loginguard_enabled' => $this->enabled, 'loginguard_excluded' => $this->excluded]);
        foreach ((new ConfigHistory())->find(['id' => ['>', $this->lastHistoryId]]) as $row) {
            (new ConfigHistory())->delete(['id' => $row['id']], true);
        }
    }

    public function testTheCheckIsRegisteredWithASecurityWeight(): void
    {
        $keys = array_map(static fn (string $class): string => (new $class())->getKey(), AuditService::getRegisteredChecks());

        $this->assertContains('failed_logins', $keys);
        $this->assertSame(AuditControlCatalog::WEIGHT_SECURITY, AuditControlCatalog::weights(['failed_logins'])['failed_logins']);
        $this->assertFalse((new FailedLoginsCheck())->canFix());
    }

    public function testFailuresInSeveralLanguagesAreRead(): void
    {
        $state = FailedLogins::collect(time());
        $accounts = array_column($state['analysis']['accounts'], null, 'login');

        $this->assertArrayHasKey(self::LOGIN, $accounts);
        $this->assertSame(FailedLogins::ACCOUNT_THRESHOLD + 2, $accounts[self::LOGIN]['count']);
        $this->assertSame(FailedLogins::DISTRIBUTED_IPS + 1, $accounts[self::LOGIN]['ips']);
        $this->assertContains(self::LOGIN, array_column($state['analysis']['distributed'], 'login'));
    }

    public function testTargetedAccountAndDisabledProtectionAreReported(): void
    {
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'loginguard_enabled' => 0]);

        $findings = (new FailedLoginsCheck())->analyze();
        $mentioning = array_filter($findings, static fn (AuditFinding $f): bool => str_contains($f->description, self::LOGIN));

        $this->assertNotEmpty($mentioning, 'compte fictif signalé');
        $this->assertContains(AuditFinding::SEVERITY_CRITICAL, array_map(static fn (AuditFinding $f): string => $f->severity, $mentioning), 'attaque répartie critique');
        // Protection désactivée alors que des essais sont signalés : constat en alerte, avec un lien
        // vers l'onglet « Connexions » de la page du plugin.
        $protection = array_filter($findings, static fn (AuditFinding $f): bool => $f->severity === AuditFinding::SEVERITY_WARNING
            && array_filter($f->links, static fn (string $url): bool => str_contains($url, 'tab=login')) !== []);
        $this->assertNotEmpty($protection);
    }

    public function testEnabledProtectionWithoutRescueAccountIsReported(): void
    {
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'loginguard_enabled' => 1, 'loginguard_excluded' => 'cgafictif579.inexistant']);

        $findings = (new FailedLoginsCheck())->analyze();
        $protection = array_filter($findings, static fn (AuditFinding $f): bool => $f->severity === AuditFinding::SEVERITY_WARNING
            && array_filter($f->links, static fn (string $url): bool => str_contains($url, 'tab=login')) !== []);

        // Protection activée : seul le constat « aucun compte de secours » renvoie vers l'onglet.
        $this->assertCount(1, $protection);
    }
}
