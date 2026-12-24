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

/**
 * Issue #579 : règles de la protection facultative contre les essais répétés de mot de passe.
 * Fonctions pures (réglages bornés, durée de blocage croissante, compte de secours), testables
 * sans GLPI. La protection est désactivée par défaut : rien ne se passe tant que l'administrateur
 * ne l'a pas activée.
 */
final class LoginGuardPolicy
{
    public const DEFAULT_THRESHOLD = 5;
    public const DEFAULT_WINDOW = 15;
    public const DEFAULT_DURATION = 15;

    /** Durée de blocage maximale (minutes), quelle que soit la répétition. */
    public const MAX_BLOCK_MINUTES = 1440;

    /** Un nouveau blocage moins de 24 h après le précédent double la durée. */
    public const STRIKE_MEMORY_SECONDS = 86400;

    public const SCOPE_ACCOUNT = 'account';
    public const SCOPE_IP = 'ip';
    public const SCOPE_EMAIL = 'email';

    public const KIND_LOGIN = 'login';
    public const KIND_PASSWORD = 'password';

    /**
     * Constante facultative de config/local_define.php : déclarée à true, la protection ne bloque
     * plus rien, quel que soit le réglage enregistré (issue de secours documentée).
     */
    public const KILL_SWITCH = 'PLUGIN_CONFIGURATIONGLPIAUTO_LOGINGUARD_OFF';

    /**
     * Réglages bornés lus depuis la ligne de configuration du plugin.
     *
     * @param array<string, mixed> $fields
     * @return array{enabled: bool, threshold: int, window: int, duration: int, password_reset: bool, notify: bool, trusted: list<string>, proxies: list<string>, excluded: list<string>}
     */
    public static function settings(array $fields): array
    {
        return [
            'enabled'        => !empty($fields['loginguard_enabled']),
            'threshold'      => self::bounded($fields['loginguard_threshold'] ?? null, self::DEFAULT_THRESHOLD, 3, 100),
            'window'         => self::bounded($fields['loginguard_window'] ?? null, self::DEFAULT_WINDOW, 1, 1440),
            'duration'       => self::bounded($fields['loginguard_duration'] ?? null, self::DEFAULT_DURATION, 1, self::MAX_BLOCK_MINUTES),
            'password_reset' => !array_key_exists('loginguard_password_reset', $fields) || !empty($fields['loginguard_password_reset']),
            'notify'         => !empty($fields['loginguard_notify']),
            'trusted'        => Networks::parse((string) ($fields['loginguard_trusted'] ?? '')),
            'proxies'        => Networks::parse((string) ($fields['loginguard_proxies'] ?? '')),
            'excluded'       => self::parseLogins((string) ($fields['loginguard_excluded'] ?? '')),
        ];
    }

    public static function bounded(mixed $value, int $default, int $min, int $max): int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    /**
     * Identifiant comparé sans tenir compte de la casse ni des espaces autour (comme la base).
     */
    public static function normalizeLogin(string $login): string
    {
        return mb_strtolower(trim($login));
    }

    /**
     * Identifiants saisis (un par ligne ; virgules et points-virgules acceptés), sans doublon.
     *
     * @return list<string>
     */
    public static function parseLogins(string $raw): array
    {
        $logins = [];
        foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $candidate) {
            $login = self::normalizeLogin($candidate);
            if ($login !== '' && mb_strlen($login) <= 255) {
                $logins[$login] = $login;
            }
        }

        return array_values($logins);
    }

    /**
     * Durée du blocage (minutes) : la durée de base, doublée à chaque nouveau blocage rapproché,
     * jamais plus de MAX_BLOCK_MINUTES.
     */
    public static function blockMinutes(int $baseMinutes, int $strikes): int
    {
        $minutes = max(1, $baseMinutes);
        for ($i = 0; $i < max(0, $strikes) && $minutes < self::MAX_BLOCK_MINUTES; $i++) {
            $minutes *= 2;
        }

        return min($minutes, self::MAX_BLOCK_MINUTES);
    }

    /**
     * Rang du nouveau blocage : 0 pour un premier blocage, ou le rang précédent + 1 si le blocage
     * précédent s'est terminé il y a moins de 24 h.
     */
    public static function nextStrikes(?int $previousUntil, int $previousStrikes, int $now): int
    {
        if ($previousUntil === null || $previousUntil < $now - self::STRIKE_MEMORY_SECONDS) {
            return 0;
        }

        return $previousStrikes + 1;
    }

    /**
     * Comptes de secours : identifiants exclus qui sont des comptes à privilèges actifs.
     *
     * @param list<string> $excluded
     * @param list<string> $privilegedLogins
     * @return list<string>
     */
    public static function rescueAccounts(array $excluded, array $privilegedLogins): array
    {
        $privileged = array_map(self::normalizeLogin(...), $privilegedLogins);

        return array_values(array_intersect($excluded, $privileged));
    }

    /**
     * Vrai si la protection bloque réellement (activée, et pas coupée par la constante de secours).
     *
     * @param array{enabled: bool} $settings
     */
    public static function isActive(array $settings): bool
    {
        return $settings['enabled'] && !self::killSwitch();
    }

    public static function killSwitch(): bool
    {
        return defined(self::KILL_SWITCH) && constant(self::KILL_SWITCH) === true;
    }
}
