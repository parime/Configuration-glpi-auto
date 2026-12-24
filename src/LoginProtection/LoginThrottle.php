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

/**
 * Issue #579 : calculs purs de la protection contre les essais de connexion répétés, sans GLPI
 * (testés seuls) : réglages bornés, comptes exclus, reconnaissance des messages d'échec que le
 * cœur écrit dans son journal des événements, et décision de blocage.
 */
final class LoginThrottle
{
    public const DEFAULT_THRESHOLD = 5;
    public const MIN_THRESHOLD = 3;
    public const MAX_THRESHOLD = 100;

    /** Fenêtre de comptage des échecs et durée du blocage, en minutes. */
    public const DEFAULT_WINDOW = 15;
    public const DEFAULT_DURATION = 15;
    public const MAX_MINUTES = 1440;

    /** Comptes exclus saisis à la main : au plus ce nombre, chacun d'au plus 255 caractères. */
    public const MAX_EXCLUDED = 200;

    /**
     * Réglages enregistrés, bornés (toujours les mêmes clés, quel que soit le formulaire reçu).
     *
     * @param array<string, mixed> $input
     * @return array{login_protection_enabled: int, login_protection_threshold: int, login_protection_window: int, login_protection_duration: int, login_protection_exclude_admins: int, login_protection_excluded: string}
     */
    public static function normalizeSettings(array $input): array
    {
        return [
            'login_protection_enabled'        => empty($input['login_protection_enabled']) ? 0 : 1,
            'login_protection_threshold'      => self::bound($input['login_protection_threshold'] ?? null, self::DEFAULT_THRESHOLD, self::MIN_THRESHOLD, self::MAX_THRESHOLD),
            'login_protection_window'         => self::bound($input['login_protection_window'] ?? null, self::DEFAULT_WINDOW, 1, self::MAX_MINUTES),
            'login_protection_duration'       => self::bound($input['login_protection_duration'] ?? null, self::DEFAULT_DURATION, 1, self::MAX_MINUTES),
            'login_protection_exclude_admins' => empty($input['login_protection_exclude_admins']) ? 0 : 1,
            'login_protection_excluded'       => implode("\n", self::parseExcluded((string) ($input['login_protection_excluded'] ?? ''))),
        ];
    }

    private static function bound(mixed $value, int $default, int $min, int $max): int
    {
        if (!is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    /**
     * Identifiants saisis (un par ligne, ou séparés par des virgules ou points-virgules), sans
     * doublon, dans l'ordre de saisie.
     *
     * @return list<string>
     */
    public static function parseExcluded(string $raw): array
    {
        $logins = [];
        foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $line) {
            $login = trim($line);
            if ($login === '' || mb_strlen($login) > 255) {
                continue;
            }
            $key = self::normalizeLogin($login);
            if (!isset($logins[$key])) {
                $logins[$key] = $login;
            }
            if (count($logins) >= self::MAX_EXCLUDED) {
                break;
            }
        }

        return array_values($logins);
    }

    /**
     * Forme de comparaison d'un identifiant : GLPI compare les identifiants sans tenir compte de
     * la casse (interclassement de la base), la protection fait de même.
     */
    public static function normalizeLogin(string $login): string
    {
        return mb_strtolower(trim($login));
    }

    /**
     * Expression régulière qui reconnaît un message construit avec ce format (« Failed login for
     * %1$s from IP %2$s » ou l'une de ses traductions) et en extrait l'identifiant et l'adresse.
     * Null si le format ne contient pas les deux valeurs attendues.
     */
    public static function regexFromFormat(string $format): ?string
    {
        $parts = preg_split('/(%(?:[12]\$)?s)/', $format, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return null;
        }
        $regex = '';
        $position = 0;
        $seen = [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $regex .= preg_quote($part, '/');
                continue;
            }
            $position++;
            $slot = match ($part) {
                '%1$s'  => 1,
                '%2$s'  => 2,
                default => $position,
            };
            if (isset($seen[$slot]) || $slot > 2) {
                return null;
            }
            $seen[$slot] = true;
            $regex .= $slot === 1 ? '(?<login>.*)' : '(?<ip>.*)';
        }

        return count($seen) === 2 ? '/^' . $regex . '$/su' : null;
    }

    /**
     * @param list<string> $regexes expressions de regexFromFormat()
     * @return array{login: string, ip: string}|null identifiant et adresse d'un message d'échec
     */
    public static function parseMessage(string $message, array $regexes): ?array
    {
        foreach ($regexes as $regex) {
            if (preg_match($regex, $message, $matches) === 1 && trim($matches['login']) !== '') {
                return ['login' => trim($matches['login']), 'ip' => trim($matches['ip'])];
            }
        }

        return null;
    }

    /**
     * Fin du blocage en cours (horodatage), ou null si l'identifiant n'est pas bloqué.
     *
     * Les échecs sont lus dans l'ordre : dès que `$threshold` échecs tiennent dans la fenêtre, le
     * compte est bloqué pendant `$duration` secondes, et ces échecs sont consommés (le compteur
     * repart de zéro). Un échec plus ancien que la fenêtre ne compte plus. Les échecs antérieurs à
     * un déblocage manuel (`$resetAt`) sont ignorés.
     *
     * @param list<int> $failures horodatages des échecs
     */
    public static function blockedUntil(array $failures, int $threshold, int $window, int $duration, int $resetAt, int $now): ?int
    {
        sort($failures);
        $until = null;
        $recent = [];
        foreach ($failures as $time) {
            if ($time <= $resetAt || $time > $now || ($until !== null && $time < $until)) {
                continue;
            }
            $recent[] = $time;
            while ($recent !== [] && $time - $recent[0] > $window) {
                array_shift($recent);
            }
            if (count($recent) >= $threshold) {
                $until = $time + $duration;
                $recent = [];
            }
        }

        return $until !== null && $until > $now ? $until : null;
    }
}
