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

namespace GlpiPlugin\Configurationglpiauto\LoginProtection;

use Auth;
use Glpi\Event;
use GlpiPlugin\Configurationglpiauto\Config;
use Session;
use User;

/**
 * Issue #579 : protection facultative contre les essais de connexion répétés.
 *
 * Désactivée par défaut : tant que l'administrateur ne l'active pas, rien n'est bloqué. Activée,
 * un identifiant qui cumule `seuil` échecs dans la fenêtre est refusé pendant la durée réglée,
 * avec le message même du cœur pour un mauvais mot de passe (rien ne dit si le compte existe).
 * Le compte n'est ni désactivé ni modifié, son mot de passe n'est pas touché : le blocage cesse
 * seul à la fin de la durée, ou plus tôt par un déblocage manuel. Les comptes exclus (dont, par
 * défaut, les comptes locaux qui peuvent modifier la configuration) ne sont jamais bloqués.
 *
 * Les échecs sont ceux du journal des événements du cœur (FailureLog) ; seuls les déblocages
 * manuels sont gardés par le plugin (UNBLOCKS_TABLE). Blocages et déblocages sont écrits dans le
 * journal des événements du cœur.
 */
final class LoginProtection
{
    public const UNBLOCKS_TABLE = 'glpi_plugin_configurationglpiauto_loginunblocks';

    /** Message du cœur pour un mauvais identifiant ou mot de passe (domaine « glpi »). */
    private const CORE_BAD_CREDENTIALS = 'Incorrect username or password';

    /** Déblocages plus anciens oubliés (ils ne jouent plus aucun rôle bien avant). */
    private const UNBLOCK_RETENTION_DAYS = 30;

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * Réglages en vigueur (bornés).
     *
     * @return array{login_protection_enabled: int, login_protection_threshold: int, login_protection_window: int, login_protection_duration: int, login_protection_exclude_admins: int, login_protection_excluded: string}
     */
    public static function settings(): array
    {
        return LoginThrottle::normalizeSettings(Config::getConfig()->fields);
    }

    public static function isEnabled(): bool
    {
        return self::settings()['login_protection_enabled'] === 1;
    }

    /**
     * Seul un administrateur règle la protection et débloque un compte : droit natif de modifier la
     * configuration de GLPI, et droit de modification de ce plugin (mêmes droits que ses réglages).
     */
    public static function canManage(): bool
    {
        return (bool) Session::haveRight('config', UPDATE) && (bool) Session::haveRight(Config::$rightname, UPDATE);
    }

    /**
     * Arrête la requête si la session ne peut pas débloquer un compte.
     */
    public static function checkManage(): void
    {
        Session::checkRight(Config::$rightname, UPDATE);
        Session::checkRight('config', UPDATE);
    }

    /**
     * Le message affiché à un identifiant bloqué : celui du cœur pour un mauvais mot de passe,
     * dans la langue de la page de connexion.
     */
    public static function neutralMessage(): string
    {
        return __(self::CORE_BAD_CREDENTIALS);
    }

    /**
     * Enregistre les réglages (droits vérifiés par l'appelant).
     *
     * @param array<string, mixed> $post
     */
    public static function saveSettings(array $post): void
    {
        $config = Config::getConfig();
        $config->update(['id' => $config->getID()] + LoginThrottle::normalizeSettings($post));
    }

    /**
     * @param array<string, mixed>|null $settings
     */
    public static function isExcluded(string $login, ?array $settings = null): bool
    {
        $settings ??= self::settings();
        $wanted = LoginThrottle::normalizeLogin($login);
        foreach (LoginThrottle::parseExcluded((string) $settings['login_protection_excluded']) as $excluded) {
            if (LoginThrottle::normalizeLogin($excluded) === $wanted) {
                return true;
            }
        }

        return !empty($settings['login_protection_exclude_admins']) && self::isLocalAdministrator($login);
    }

    /**
     * Compte local (mot de passe gardé par GLPI) dont un profil peut modifier la configuration :
     * le compte de secours et les super-administrateurs, qui doivent toujours pouvoir entrer pour
     * débloquer les autres.
     */
    public static function isLocalAdministrator(string $login): bool
    {
        global $DB;

        $row = $DB->request([
            'SELECT'     => ['glpi_users.id'],
            'FROM'       => User::getTable(),
            'INNER JOIN' => [
                'glpi_profiles_users' => ['ON' => ['glpi_profiles_users' => 'users_id', 'glpi_users' => 'id']],
                'glpi_profilerights'  => ['ON' => ['glpi_profilerights' => 'profiles_id', 'glpi_profiles_users' => 'profiles_id']],
            ],
            'WHERE'      => [
                'glpi_users.name'           => trim($login),
                'glpi_users.authtype'       => Auth::DB_GLPI,
                'glpi_profilerights.name'   => 'config',
                'glpi_profilerights.rights' => ['&', UPDATE],
            ],
            'LIMIT'      => 1,
        ])->current();

        return $row !== null;
    }

    /**
     * Horodatage du dernier déblocage manuel de cet identifiant (0 s'il n'y en a pas).
     */
    public static function resetAt(string $login): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['date_creation'],
            'FROM'   => self::UNBLOCKS_TABLE,
            'WHERE'  => ['login' => LoginThrottle::normalizeLogin($login)],
            'ORDER'  => ['date_creation DESC'],
            'LIMIT'  => 1,
        ])->current();

        return $row === null ? 0 : (int) strtotime((string) $row['date_creation']);
    }

    /**
     * État d'un identifiant, que la protection soit activée ou non : fin du blocage (null si
     * libre) et échecs comptés dans la fenêtre.
     *
     * @return array{until: ?int, failures: int}
     */
    public static function state(string $login, ?int $now = null): array
    {
        $now ??= time();
        $settings = self::settings();
        $window = $settings['login_protection_window'] * 60;
        $duration = $settings['login_protection_duration'] * 60;
        $resetAt = self::resetAt($login);
        $times = array_column(FailureLog::failures($now - $window - $duration, $login), 'time');
        $counted = array_filter($times, static fn (int $time): bool => $time > $resetAt && $time > $now - $window && $time <= $now);

        return [
            'until'    => LoginThrottle::blockedUntil($times, $settings['login_protection_threshold'], $window, $duration, $resetAt, $now),
            'failures' => count($counted),
        ];
    }

    /**
     * Fin du blocage si une connexion de cet identifiant doit être refusée maintenant, sinon
     * null : protection désactivée, compte exclu ou pas de blocage en cours.
     */
    public static function blockedUntil(string $login, ?int $now = null): ?int
    {
        $login = trim($login);
        if ($login === '' || !self::isEnabled() || self::isExcluded($login)) {
            return null;
        }

        return self::state($login, $now)['until'];
    }

    /**
     * Identifiants qui ont échoué depuis `$since`, du plus visé au moins visé.
     *
     * @return list<array{login: string, count: int, last: int, ip: string, ips: int, users_id: int, times: list<int>}>
     */
    public static function recentFailures(int $since): array
    {
        $byLogin = [];
        foreach (FailureLog::failures($since) as $failure) {
            $key = LoginThrottle::normalizeLogin($failure['login']);
            $byLogin[$key] ??= ['login' => $failure['login'], 'times' => [], 'ip' => '', 'ips' => []];
            $byLogin[$key]['times'][] = $failure['time'];
            $byLogin[$key]['ip'] = $failure['ip'];
            $byLogin[$key]['ips'][$failure['ip']] = true;
        }
        $userIds = self::userIds(array_column($byLogin, 'login'));

        $accounts = [];
        foreach ($byLogin as $key => $account) {
            $accounts[] = [
                'login'    => $account['login'],
                'count'    => count($account['times']),
                'last'     => (int) max($account['times']),
                'ip'       => $account['ip'],
                'ips'      => count($account['ips']),
                'users_id' => $userIds[$key] ?? 0,
                'times'    => $account['times'],
            ];
        }
        usort($accounts, static fn (array $a, array $b): int => [$b['count'], $b['last']] <=> [$a['count'], $a['last']]);

        return $accounts;
    }

    /**
     * Identifiants bloqués en ce moment (protection activée, comptes exclus écartés).
     *
     * @return list<array{login: string, count: int, last: int, ip: string, ips: int, users_id: int, times: list<int>, until: int}>
     */
    public static function blockedAccounts(?int $now = null): array
    {
        $now ??= time();
        $settings = self::settings();
        if ($settings['login_protection_enabled'] !== 1) {
            return [];
        }
        $window = $settings['login_protection_window'] * 60;
        $duration = $settings['login_protection_duration'] * 60;

        $blocked = [];
        foreach (self::recentFailures($now - $window - $duration) as $account) {
            $until = LoginThrottle::blockedUntil($account['times'], $settings['login_protection_threshold'], $window, $duration, self::resetAt($account['login']), $now);
            if ($until !== null && !self::isExcluded($account['login'], $settings)) {
                $blocked[] = $account + ['until' => $until];
            }
        }

        return $blocked;
    }

    /**
     * Débloque un identifiant : les échecs antérieurs ne comptent plus. Écrit dans le journal des
     * événements du cœur. Droits vérifiés par l'appelant.
     */
    public static function unblock(string $login): bool
    {
        global $DB;

        $login = trim($login);
        if ($login === '' || mb_strlen($login) > 255) {
            return false;
        }
        $now = date(self::DATE_FORMAT);
        $DB->delete(self::UNBLOCKS_TABLE, ['date_creation' => ['<', date(self::DATE_FORMAT, strtotime('-' . self::UNBLOCK_RETENTION_DAYS . ' days'))]]);
        $DB->insert(self::UNBLOCKS_TABLE, [
            'login'         => LoginThrottle::normalizeLogin($login),
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $now,
        ]);

        $usersId = self::userId($login);
        Event::log(
            $usersId,
            $usersId > 0 ? 'users' : 'system',
            FailureLog::CORE_LEVEL,
            'setup',
            sprintf(
                __('%1$s a débloqué les connexions de l\'identifiant %2$s', 'configurationglpiauto'),
                (string) ($_SESSION['glpiname'] ?? ''),
                $login
            )
        );

        return true;
    }

    /**
     * Traite le formulaire de déblocage (page de configuration ou fiche de l'utilisateur).
     *
     * @param array<string, mixed> $post
     */
    public static function handleUnblock(array $post): void
    {
        self::checkManage();

        $login = is_string($post['unblock_login'] ?? null) ? $post['unblock_login'] : '';
        if (self::unblock($login)) {
            Session::addMessageAfterRedirect(sprintf(__('Connexions débloquées pour %s.', 'configurationglpiauto'), $login));
        }
    }

    /**
     * Journalise une connexion refusée par un blocage en cours.
     */
    public static function logRefusal(string $login, int $until): void
    {
        Event::log(0, 'system', FailureLog::CORE_LEVEL, 'login', sprintf(
            __('Connexion refusée pour %1$s depuis l\'adresse IP %2$s : identifiant bloqué jusqu\'à %3$s après des échecs répétés', 'configurationglpiauto'),
            $login,
            FailureLog::clientIp(),
            date(self::DATE_FORMAT, $until)
        ));
    }

    /**
     * Journalise le début d'un blocage (le dernier échec vient d'atteindre le seuil).
     */
    public static function logBlock(string $login, int $until): void
    {
        Event::log(0, 'system', FailureLog::CORE_LEVEL, 'login', sprintf(
            __('Identifiant %1$s bloqué jusqu\'à %2$s après %3$d échecs de connexion (dernière adresse IP %4$s)', 'configurationglpiauto'),
            $login,
            date(self::DATE_FORMAT, $until),
            self::settings()['login_protection_threshold'],
            FailureLog::clientIp()
        ));
    }

    /**
     * Identifiant du compte GLPI qui porte ce nom (0 s'il n'existe pas).
     */
    public static function userId(string $login): int
    {
        return self::userIds([$login])[LoginThrottle::normalizeLogin($login)] ?? 0;
    }

    /**
     * Comptes GLPI qui portent ces noms, par identifiant normalisé (une seule requête).
     *
     * @param list<string> $logins
     * @return array<string, int>
     */
    private static function userIds(array $logins): array
    {
        global $DB;

        $names = array_values(array_unique(array_filter(array_map('trim', $logins), static fn (string $login): bool => $login !== '')));
        if ($names === []) {
            return [];
        }
        $ids = [];
        foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => User::getTable(), 'WHERE' => ['name' => $names]]) as $row) {
            $ids[LoginThrottle::normalizeLogin((string) $row['name'])] = (int) $row['id'];
        }

        return $ids;
    }
}
