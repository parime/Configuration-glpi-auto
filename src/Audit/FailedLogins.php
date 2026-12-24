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

namespace GlpiPlugin\Configurationglpiauto\Audit;

use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy;

/**
 * Issue #579 : essais de connexion échoués, lus dans le journal des événements de GLPI (service
 * « login »), où le cœur note chaque échec avec l'identifiant tapé et l'adresse IP. Lecture seule.
 *
 * Le cœur écrit le message dans la langue du navigateur de la personne qui se connecte : chaque
 * message est comparé à la forme « Failed login for %1$s from IP %2$s » de toutes les langues de
 * GLPI (MoLookup). Le classement (`analyze`) est pur, testable sans GLPI.
 */
final class FailedLogins
{
    /** Période lue dans le journal (jours). */
    public const DAYS = 7;

    /** Échecs sur la période à partir desquels un compte est signalé. */
    public const ACCOUNT_THRESHOLD = 10;

    /** Échecs sur la période à partir desquels une adresse IP est signalée. */
    public const IP_THRESHOLD = 20;

    /** Adresses différentes à partir desquelles les essais sur un compte forment une attaque répartie. */
    public const DISTRIBUTED_IPS = 5;

    /** Niveau de journalisation minimal pour que GLPI note les échecs de connexion. */
    public const MIN_LOGLEVEL = 3;

    /** Message source du cœur (fichier src/Auth.php de GLPI 11 et 12). */
    public const SOURCE = 'Failed login for %1$s from IP %2$s';

    /** Garde-fou : jamais plus d'événements lus que cela. */
    private const MAX_EVENTS = 20000;

    private const CACHE_KEY = 'configurationglpiauto_failed_login_templates';

    /**
     * Expressions régulières tirées des formes traduites du message (%1$s = identifiant, %2$s =
     * adresse ; %s accepté dans l'ordre).
     *
     * @param list<string> $templates
     * @return list<string>
     */
    public static function patterns(array $templates): array
    {
        $patterns = [];
        foreach ($templates as $template) {
            if (!str_contains($template, '%')) {
                continue;
            }
            // Morceaux de texte fixes entre les marqueurs, échappés un par un.
            $pieces = preg_split('/(%(?:\d\$)?s)/', $template, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($pieces === false) {
                continue;
            }
            $position = 0;
            $regex = '';
            foreach ($pieces as $piece) {
                if (preg_match('/^%(?:(\d)\$)?s$/', $piece, $marker) === 1) {
                    $position++;
                    $index = ($marker[1] ?? '') !== '' ? (int) $marker[1] : $position;
                    $regex .= $index === 1 ? '(?P<login>.*)' : '(?P<ip>.+)';
                    continue;
                }
                $regex .= preg_quote($piece, '/');
            }
            if ($position === 2 && str_contains($regex, '(?P<login>') && str_contains($regex, '(?P<ip>')) {
                $patterns[$template] = '/^' . $regex . '$/u';
            }
        }

        return array_values($patterns);
    }

    /**
     * Identifiant et adresse d'un message d'échec, ou null s'il s'agit d'un autre message.
     *
     * @param list<string> $patterns
     * @return null|array{login: string, ip: string}
     */
    public static function parse(string $message, array $patterns): ?array
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, trim($message), $match) === 1) {
                return [
                    'login' => LoginGuardPolicy::normalizeLogin($match['login']),
                    // GLPI 11 note l'en-tête X-Forwarded-For tel quel : la première adresse est celle
                    // annoncée pour le client.
                    'ip'    => strtolower(trim(explode(',', $match['ip'])[0])),
                ];
            }
        }

        return null;
    }

    /**
     * Comptes et adresses les plus visés, et attaques réparties.
     *
     * @param list<array{login: string, ip: string}> $failures
     * @return array{
     *     total: int,
     *     accounts: list<array{login: string, count: int, ips: int}>,
     *     ips: list<array{ip: string, count: int, logins: int}>,
     *     distributed: list<array{login: string, count: int, ips: int}>
     * }
     */
    public static function analyze(array $failures): array
    {
        $accounts = [];
        $ips = [];
        foreach ($failures as $failure) {
            $login = $failure['login'];
            $ip = $failure['ip'];
            if ($login !== '') {
                $accounts[$login] ??= ['login' => $login, 'count' => 0, 'ip_set' => []];
                $accounts[$login]['count']++;
                $accounts[$login]['ip_set'][$ip] = true;
            }
            if ($ip !== '') {
                $ips[$ip] ??= ['ip' => $ip, 'count' => 0, 'login_set' => []];
                $ips[$ip]['count']++;
                $ips[$ip]['login_set'][$login] = true;
            }
        }

        $accountRows = array_map(
            static fn (array $a): array => ['login' => (string) $a['login'], 'count' => $a['count'], 'ips' => count($a['ip_set'])],
            array_values($accounts)
        );
        $ipRows = array_map(
            static fn (array $a): array => ['ip' => (string) $a['ip'], 'count' => $a['count'], 'logins' => count($a['login_set'])],
            array_values($ips)
        );
        usort($accountRows, static fn (array $a, array $b): int => [$b['count'], $a['login']] <=> [$a['count'], $b['login']]);
        usort($ipRows, static fn (array $a, array $b): int => [$b['count'], $a['ip']] <=> [$a['count'], $b['ip']]);

        return [
            'total'       => count($failures),
            'accounts'    => array_values(array_filter($accountRows, static fn (array $a): bool => $a['count'] >= self::ACCOUNT_THRESHOLD)),
            'ips'         => array_values(array_filter($ipRows, static fn (array $a): bool => $a['count'] >= self::IP_THRESHOLD)),
            'distributed' => array_values(array_filter($accountRows, static fn (array $a): bool => $a['ips'] >= self::DISTRIBUTED_IPS)),
        ];
    }

    /**
     * Formes du message d'échec dans toutes les langues de GLPI (anglais compris), mises en cache.
     *
     * @return list<string>
     */
    public static function templates(): array
    {
        global $GLPI_CACHE;

        // Une clé par version de GLPI (les traductions du cœur changent avec elle).
        $key = self::CACHE_KEY . '_' . preg_replace('/\W/', '_', defined('GLPI_VERSION') ? (string) GLPI_VERSION : 'glpi');
        $cached = $GLPI_CACHE->get($key);
        if (is_array($cached) && $cached !== []) {
            return array_values(array_map('strval', $cached));
        }

        $templates = [self::SOURCE => self::SOURCE];
        $directory = defined('GLPI_I18N_DIR') ? (string) GLPI_I18N_DIR : '';
        foreach (glob($directory . '/*.mo') ?: [] as $file) {
            $translation = MoLookup::find($file, [self::SOURCE])[self::SOURCE] ?? null;
            if ($translation !== null) {
                $templates[$translation] = $translation;
            }
        }
        $templates = array_values($templates);
        $GLPI_CACHE->set($key, $templates, 7 * DAY_TIMESTAMP);

        return $templates;
    }

    /**
     * Lit le journal : niveau de journalisation, échecs reconnus sur la période et analyse.
     *
     * @return array{
     *     loglevel: int,
     *     logged: bool,
     *     failures: list<array{login: string, ip: string}>,
     *     analysis: array{total: int, accounts: list<array{login: string, count: int, ips: int}>, ips: list<array{ip: string, count: int, logins: int}>, distributed: list<array{login: string, count: int, ips: int}>}
     * }
     */
    public static function collect(int $now): array
    {
        global $DB, $CFG_GLPI;

        $loglevel = (int) ($CFG_GLPI['event_loglevel'] ?? 5);
        $patterns = self::patterns(self::templates());
        $failures = [];
        foreach (
            $DB->request([
                'SELECT' => ['message'],
                'FROM'   => 'glpi_events',
                'WHERE'  => [
                    'type'    => 'system',
                    'service' => 'login',
                    'date'    => ['>', date('Y-m-d H:i:s', $now - self::DAYS * 86400)],
                ],
                'ORDER'  => 'id DESC',
                'LIMIT'  => self::MAX_EVENTS,
            ]) as $row
        ) {
            $failure = self::parse((string) $row['message'], $patterns);
            if ($failure !== null) {
                $failures[] = $failure;
            }
        }

        return [
            'loglevel' => $loglevel,
            'logged'   => $loglevel >= self::MIN_LOGLEVEL,
            'failures' => $failures,
            'analysis' => self::analyze($failures),
        ];
    }
}
