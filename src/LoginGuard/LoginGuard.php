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

namespace GlpiPlugin\Configurationglpiauto\LoginGuard;

use Glpi\Event;
use GlpiPlugin\Configurationglpiauto\Audit\PrivilegedAccounts;
use GlpiPlugin\Configurationglpiauto\Config;
use NotificationEvent;
use User;

/**
 * Issue #579 : protection facultative contre les essais répétés de mot de passe (désactivée par
 * défaut). Note les échecs de connexion et les demandes de réinitialisation du mot de passe, bloque
 * temporairement un compte ou une adresse IP après N essais, débloque et purge.
 *
 * Garde-fous : les adresses et réseaux de confiance ne sont jamais bloqués et leurs essais ne
 * comptent pas ; les comptes exclus (compte de secours) ne sont jamais bloqués ; la constante
 * LoginGuardPolicy::KILL_SWITCH et la commande `plugins:configurationglpiauto:loginguard` lèvent
 * tous les blocages sans passer par l'interface.
 */
final class LoginGuard
{
    public const ATTEMPTS_TABLE = 'glpi_plugin_configurationglpiauto_loginattempts';
    public const BLOCKS_TABLE = 'glpi_plugin_configurationglpiauto_loginblocks';

    /** Événement de notification « compte à privilèges bloqué » (voir NotificationTargetConfig). */
    public const EVENT = 'login_blocked';

    /** Essais et blocages terminés conservés ce nombre de jours, puis purgés. */
    public const PURGE_DAYS = 30;

    /**
     * @return array{enabled: bool, threshold: int, window: int, duration: int, password_reset: bool, notify: bool, trusted: list<string>, proxies: list<string>, excluded: list<string>}
     */
    public static function settings(): array
    {
        return LoginGuardPolicy::settings(Config::getConfig()->fields);
    }

    public static function isInstalled(): bool
    {
        global $DB;

        return $DB->tableExists(self::ATTEMPTS_TABLE) && $DB->tableExists(self::BLOCKS_TABLE);
    }

    /**
     * Blocage en cours qui interdit cet essai, ou null.
     *
     * @param array{trusted: list<string>, excluded: list<string>} $settings
     * @return null|array{id: int, scope: string, value: string, until: int}
     */
    public static function blockingFor(array $settings, string $kind, string $login, string $ip, int $now): ?array
    {
        if (Networks::contains($settings['trusted'], $ip)) {
            return null;
        }
        $ipBlock = self::activeBlock(LoginGuardPolicy::SCOPE_IP, $ip, $now);
        if ($ipBlock !== null) {
            return $ipBlock;
        }
        $login = LoginGuardPolicy::normalizeLogin($login);
        if ($login === '') {
            return null;
        }
        if ($kind === LoginGuardPolicy::KIND_LOGIN) {
            return in_array($login, $settings['excluded'], true)
                ? null
                : self::activeBlock(LoginGuardPolicy::SCOPE_ACCOUNT, $login, $now);
        }

        return self::activeBlock(LoginGuardPolicy::SCOPE_EMAIL, $login, $now);
    }

    /**
     * Note un essai (échec de connexion, ou demande de réinitialisation du mot de passe) et pose
     * les blocages dont le seuil est atteint.
     *
     * @param array{threshold: int, window: int, duration: int, notify: bool, trusted: list<string>, excluded: list<string>} $settings
     * @return list<array{scope: string, value: string, until: int, failures: int}> blocages posés
     */
    public static function recordAttempt(array $settings, string $kind, string $login, string $ip, int $now): array
    {
        global $DB;

        if ($ip === '' || Networks::contains($settings['trusted'], $ip)) {
            return [];
        }
        $login = mb_substr(LoginGuardPolicy::normalizeLogin($login), 0, 255);
        $DB->insert(self::ATTEMPTS_TABLE, [
            'kind'          => $kind,
            'login'         => $login,
            'ip'            => mb_substr($ip, 0, 45),
            'date_creation' => date('Y-m-d H:i:s', $now),
        ]);

        $created = [];
        $targets = [[LoginGuardPolicy::SCOPE_IP, 'ip', $ip]];
        if ($login !== '') {
            if ($kind === LoginGuardPolicy::KIND_PASSWORD) {
                $targets[] = [LoginGuardPolicy::SCOPE_EMAIL, 'login', $login];
            } elseif (!in_array($login, $settings['excluded'], true)) {
                $targets[] = [LoginGuardPolicy::SCOPE_ACCOUNT, 'login', $login];
            }
        }
        foreach ($targets as [$scope, $column, $value]) {
            $previous = self::findBlock($scope, $value);
            $since = max($now - $settings['window'] * 60, $previous === null ? 0 : $previous['until']);
            $failures = countElementsInTable(self::ATTEMPTS_TABLE, [
                'kind'          => $kind,
                $column         => $value,
                'date_creation' => ['>', date('Y-m-d H:i:s', $since - 1)],
            ]);
            if ($failures < $settings['threshold']) {
                continue;
            }
            $created[] = self::block($scope, $value, $failures, $settings['duration'], $previous, $now);
        }

        foreach ($created as $block) {
            self::logBlock($block);
            if ($settings['notify'] && $block['scope'] === LoginGuardPolicy::SCOPE_ACCOUNT && self::isPrivileged($block['value'])) {
                self::notify($block);
            }
        }

        return $created;
    }

    /**
     * Connexion réussie : les échecs passés de ce compte ne comptent plus (ceux de l'adresse IP
     * restent, sans quoi un compte valide suffirait à effacer les traces d'une attaque).
     */
    public static function recordSuccess(string $login): void
    {
        global $DB;

        $login = LoginGuardPolicy::normalizeLogin($login);
        if ($login !== '') {
            // Identifiant effacé, ligne gardée : l'essai compte encore pour son adresse IP.
            $DB->update(self::ATTEMPTS_TABLE, ['login' => ''], ['kind' => LoginGuardPolicy::KIND_LOGIN, 'login' => $login]);
        }
    }

    /**
     * @return null|array{id: int, scope: string, value: string, until: int}
     */
    public static function activeBlock(string $scope, string $value, int $now): ?array
    {
        $block = self::findBlock($scope, $value);

        return $block !== null && $block['until'] > $now ? $block : null;
    }

    /**
     * Blocages en cours, les plus récents d'abord.
     *
     * @return list<array{id: int, scope: string, value: string, until: int, failures: int, strikes: int, date_mod: string, users_id: int}>
     */
    public static function activeBlocks(int $now): array
    {
        global $DB;

        $blocks = [];
        foreach (
            $DB->request([
                'FROM'  => self::BLOCKS_TABLE,
                'WHERE' => ['blocked_until' => ['>', date('Y-m-d H:i:s', $now)]],
                'ORDER' => 'date_mod DESC',
                'LIMIT' => 500,
            ]) as $row
        ) {
            $scope = (string) $row['scope'];
            $value = (string) $row['value'];
            $blocks[] = [
                'id'       => (int) $row['id'],
                'scope'    => $scope,
                'value'    => $value,
                'until'    => (int) strtotime((string) $row['blocked_until']),
                'failures' => (int) $row['failures'],
                'strikes'  => (int) $row['strikes'],
                'date_mod' => (string) $row['date_mod'],
                'users_id' => $scope === LoginGuardPolicy::SCOPE_ACCOUNT ? self::userId($value) : 0,
            ];
        }

        return $blocks;
    }

    /**
     * Lève un blocage et oublie les essais qui l'avaient provoqué.
     */
    public static function unblock(int $id): bool
    {
        global $DB;

        $row = $DB->request(['FROM' => self::BLOCKS_TABLE, 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();
        if (!is_array($row)) {
            return false;
        }
        self::forget((string) $row['scope'], (string) $row['value']);
        $DB->delete(self::BLOCKS_TABLE, ['id' => $id]);

        return true;
    }

    /**
     * Lève tous les blocages (issue de secours : page du plugin ou ligne de commande).
     */
    public static function unblockAll(): int
    {
        global $DB;

        $count = countElementsInTable(self::BLOCKS_TABLE);
        $DB->delete(self::BLOCKS_TABLE, ['id' => ['>', 0]]);
        $DB->delete(self::ATTEMPTS_TABLE, ['id' => ['>', 0]]);

        return $count;
    }

    /**
     * Supprime les essais et les blocages terminés depuis plus de $days jours.
     */
    public static function purge(int $days, int $now): int
    {
        global $DB;

        $limit = date('Y-m-d H:i:s', $now - max(1, $days) * 86400);
        $attempts = countElementsInTable(self::ATTEMPTS_TABLE, ['date_creation' => ['<', $limit]]);
        $DB->delete(self::ATTEMPTS_TABLE, ['date_creation' => ['<', $limit]]);
        $blocks = countElementsInTable(self::BLOCKS_TABLE, ['blocked_until' => ['<', $limit]]);
        $DB->delete(self::BLOCKS_TABLE, ['blocked_until' => ['<', $limit]]);

        return $attempts + $blocks;
    }

    /**
     * Compteurs affichés sur la page du plugin.
     *
     * @return array{attempts_day: int, attempts_total: int}
     */
    public static function counters(int $now): array
    {
        return [
            'attempts_day'   => countElementsInTable(self::ATTEMPTS_TABLE, ['date_creation' => ['>', date('Y-m-d H:i:s', $now - 86400)]]),
            'attempts_total' => countElementsInTable(self::ATTEMPTS_TABLE),
        ];
    }

    /**
     * Identifiants des comptes à privilèges actifs (pour le compte de secours).
     *
     * @return list<string>
     */
    public static function privilegedLogins(): array
    {
        return array_map(static fn (array $account): string => $account['name'], PrivilegedAccounts::findActive());
    }

    private static function isPrivileged(string $login): bool
    {
        return in_array($login, array_map(LoginGuardPolicy::normalizeLogin(...), self::privilegedLogins()), true);
    }

    private static function userId(string $login): int
    {
        $user = new User();

        return $user->getFromDBbyName($login) ? (int) $user->getID() : 0;
    }

    /**
     * @return null|array{id: int, scope: string, value: string, until: int, strikes: int}
     */
    private static function findBlock(string $scope, string $value): ?array
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => self::BLOCKS_TABLE,
            'WHERE' => ['scope' => $scope, 'value' => $value],
            'LIMIT' => 1,
        ])->current();
        if (!is_array($row)) {
            return null;
        }

        return [
            'id'      => (int) $row['id'],
            'scope'   => $scope,
            'value'   => $value,
            'until'   => (int) strtotime((string) $row['blocked_until']),
            'strikes' => (int) $row['strikes'],
        ];
    }

    /**
     * @param null|array{id: int, until: int, strikes: int} $previous
     * @return array{scope: string, value: string, until: int, failures: int}
     */
    private static function block(string $scope, string $value, int $failures, int $baseMinutes, ?array $previous, int $now): array
    {
        global $DB;

        $strikes = LoginGuardPolicy::nextStrikes($previous['until'] ?? null, $previous['strikes'] ?? 0, $now);
        $until = $now + LoginGuardPolicy::blockMinutes($baseMinutes, $strikes) * 60;
        $fields = [
            'failures'      => $failures,
            'strikes'       => $strikes,
            'blocked_until' => date('Y-m-d H:i:s', $until),
            'date_mod'      => date('Y-m-d H:i:s', $now),
        ];
        if ($previous === null) {
            $DB->insert(self::BLOCKS_TABLE, $fields + [
                'scope'         => $scope,
                'value'         => $value,
                'date_creation' => date('Y-m-d H:i:s', $now),
            ]);
        } else {
            $DB->update(self::BLOCKS_TABLE, $fields, ['id' => $previous['id']]);
        }

        return ['scope' => $scope, 'value' => $value, 'until' => $until, 'failures' => $failures];
    }

    private static function forget(string $scope, string $value): void
    {
        global $DB;

        $criteria = match ($scope) {
            LoginGuardPolicy::SCOPE_IP      => ['ip' => $value],
            LoginGuardPolicy::SCOPE_ACCOUNT => ['kind' => LoginGuardPolicy::KIND_LOGIN, 'login' => $value],
            default                         => ['kind' => LoginGuardPolicy::KIND_PASSWORD, 'login' => $value],
        };
        $DB->delete(self::ATTEMPTS_TABLE, $criteria);
    }

    /**
     * Trace dans le journal des événements de GLPI (service « login »), lu par l'administrateur.
     *
     * @param array{scope: string, value: string, until: int, failures: int} $block
     */
    private static function logBlock(array $block): void
    {
        $label = match ($block['scope']) {
            LoginGuardPolicy::SCOPE_IP      => __('adresse IP', 'configurationglpiauto'),
            LoginGuardPolicy::SCOPE_ACCOUNT => __('compte', 'configurationglpiauto'),
            default                         => __('adresse e-mail de réinitialisation', 'configurationglpiauto'),
        };
        Event::log(0, 'system', 3, 'login', sprintf(
            __('Configuration GLPI Auto : %1$s %2$s bloqué(e) jusqu\'au %3$s après %4$d essais', 'configurationglpiauto'),
            $label,
            $block['value'],
            date('Y-m-d H:i', $block['until']),
            $block['failures']
        ));
    }

    /**
     * @param array{scope: string, value: string, until: int, failures: int} $block
     */
    private static function notify(array $block): void
    {
        NotificationEvent::raiseEvent(self::EVENT, Config::getConfig(), [
            'entities_id' => 0,
            'login_block' => $block,
        ]);
    }
}
