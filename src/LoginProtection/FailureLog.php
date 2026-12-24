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

use Glpi\Event;
use Laminas\I18n\Translator\Loader\Gettext;

/**
 * Issue #579 : lecture des échecs de connexion dans le journal des événements du cœur.
 *
 * Le plugin ne tient aucun compteur à lui : à chaque échec, Auth::login() écrit dans glpi_events
 * (type « system », service « login ») le message « Failed login for %1$s from IP %2$s », traduit
 * dans la langue de la requête. Cette langue suit l'en-tête Accept-Language du navigateur, donc
 * celle que choisit l'auteur des essais : le message est reconnu dans toutes les langues livrées
 * avec GLPI (fichiers locales/*.mo du cœur, lus une fois puis gardés dans le cache de GLPI).
 */
final class FailureLog
{
    /** Message du cœur (domaine « glpi »), jamais extrait dans les chaînes du plugin. */
    public const CORE_FORMAT = 'Failed login for %1$s from IP %2$s';

    /** Niveau de l'événement d'échec écrit par le cœur (Event::log(..., 3, 'login', ...)). */
    public const CORE_LEVEL = 3;

    /** @var list<string>|null */
    private static ?array $regexes = null;

    /**
     * Expressions qui reconnaissent le message d'échec dans chaque langue de GLPI.
     *
     * @return list<string>
     */
    public static function regexes(): array
    {
        /** @var \Psr\SimpleCache\CacheInterface|null $GLPI_CACHE */
        global $GLPI_CACHE;

        if (self::$regexes !== null) {
            return self::$regexes;
        }
        $key = 'configurationglpiauto_login_failure_formats_' . preg_replace('/[^A-Za-z0-9_.]/', '_', GLPI_VERSION);
        $formats = $GLPI_CACHE?->get($key);
        if (!is_array($formats) || $formats === []) {
            $formats = self::formats();
            $GLPI_CACHE?->set($key, $formats);
        }
        // Le message de la langue courante d'abord : le plus probable sur cette instance.
        array_unshift($formats, __(self::CORE_FORMAT));

        $regexes = [];
        foreach (array_unique(array_map('strval', $formats)) as $format) {
            $regex = LoginThrottle::regexFromFormat($format);
            if ($regex !== null) {
                $regexes[] = $regex;
            }
        }

        return self::$regexes = $regexes;
    }

    /**
     * Le message source et ses traductions, lus dans les fichiers de langue du cœur.
     *
     * @return list<string>
     */
    public static function formats(): array
    {
        $formats = [self::CORE_FORMAT => true];
        foreach (glob(GLPI_I18N_DIR . '/*.mo') ?: [] as $file) {
            try {
                $domain = (new Gettext())->load(basename($file, '.mo'), $file);
            } catch (\Throwable) {
                continue;
            }
            $translation = $domain[self::CORE_FORMAT] ?? null;
            if (is_string($translation) && $translation !== '') {
                $formats[$translation] = true;
            }
        }

        return array_keys($formats);
    }

    /**
     * Échecs de connexion journalisés depuis `$since`, du plus ancien au plus récent, pour un
     * identifiant (comparé sans tenir compte de la casse) ou pour tous.
     *
     * @return list<array{login: string, ip: string, time: int}>
     */
    public static function failures(int $since, ?string $login = null): array
    {
        global $DB;

        $where = [
            'type'    => 'system',
            'service' => 'login',
            'date'    => ['>=', date('Y-m-d H:i:s', $since)],
        ];
        if ($login !== null) {
            $where['message'] = ['LIKE', '%' . trim($login) . '%'];
        }

        $regexes = self::regexes();
        $wanted = $login !== null ? LoginThrottle::normalizeLogin($login) : null;
        $failures = [];
        foreach ($DB->request(['SELECT' => ['date', 'message'], 'FROM' => Event::getTable(), 'WHERE' => $where, 'ORDER' => ['date ASC', 'id ASC']]) as $row) {
            $parsed = LoginThrottle::parseMessage((string) $row['message'], $regexes);
            if ($parsed === null || ($wanted !== null && LoginThrottle::normalizeLogin($parsed['login']) !== $wanted)) {
                continue;
            }
            $failures[] = $parsed + ['time' => (int) strtotime((string) $row['date'])];
        }

        return $failures;
    }

    /**
     * Vrai si le niveau de journalisation de GLPI (Configuration > Générale > Système) garde les
     * échecs de connexion : en dessous, ni la protection ni l'audit ne peuvent les voir.
     */
    public static function isLogged(): bool
    {
        global $CFG_GLPI;

        return (int) ($CFG_GLPI['event_loglevel'] ?? 5) >= self::CORE_LEVEL;
    }

    /**
     * Adresse du client telle que le cœur l'écrit dans ses messages de connexion.
     */
    public static function clientIp(): string
    {
        return (string) (getenv('HTTP_X_FORWARDED_FOR') ?: getenv('REMOTE_ADDR') ?: '');
    }
}
