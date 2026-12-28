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

namespace GlpiPlugin\Configurationglpiauto\Audit\Exposure;

/**
 * Issue #606 : règles de l'exposition de l'instance. Calcul pur, sans GLPI, sans réseau et sans
 * lecture de fichier, testable seul : InstanceExposure lit l'état réel, WebProbe interroge
 * l'adresse de GLPI.
 *
 * Règle commune : ce qui ne peut pas être déterminé est « non vérifiable », jamais « conforme ».
 */
final class ExposureRules
{
    public const STATUS_OK           = 'ok';
    public const STATUS_INFO         = 'info';
    public const STATUS_WARNING      = 'warning';
    public const STATUS_CRITICAL     = 'critical';
    public const STATUS_UNVERIFIABLE = 'unverifiable';

    /** Contrôles pour lesquels une exception justifiée est admise (jamais files/, config/ ni la racine web). */
    public const EXCEPTION_KEYS = ['https', 'cookies', 'debug', 'display_errors', 'leftovers', 'headers'];

    public const REASON_MAX = 255;

    /**
     * Fichiers et dossiers qui n'ont rien à faire dans la racine publique : copies de base,
     * archives, copies d'éditeur, page phpinfo(), outils d'administration, installeur.
     */
    private const LEFTOVER_PATTERNS = [
        '/\.(sql|dump|bak|old|orig|save|swp|zip|tar|tgz|gz|bz2|xz|7z|rar)$/i',
        '/~$/',
        '/^(phpinfo|info|test|install)\.php$/i',
        '/^(adminer.*\.php|phpmyadmin|adminer|install)$/i',
        '/^\.(env.*|git|svn|htpasswd)$/i',
    ];

    /**
     * Adresse de l'application (déjà normalisée, vide si elle manque ou n'est pas valide).
     */
    public static function https(string $url): string
    {
        if ($url === '') {
            return self::STATUS_UNVERIFIABLE;
        }
        if (str_starts_with($url, 'https://')) {
            return self::STATUS_OK;
        }

        return self::isLoopback((string) parse_url($url, PHP_URL_HOST)) ? self::STATUS_INFO : self::STATUS_WARNING;
    }

    public static function isLoopback(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        return $host === 'localhost' || $host === '::1' || str_ends_with($host, '.localhost')
            || (str_starts_with($host, '127.') && filter_var($host, FILTER_VALIDATE_IP) !== false);
    }

    /**
     * Attributs du cookie de session de GLPI (« glpi_… ») dans les en-têtes Set-Cookie, sans jamais
     * garder sa valeur. Null si aucun cookie de session n'est présent.
     *
     * @param list<string> $setCookie
     * @return null|array{secure: bool, httponly: bool, samesite: string}
     */
    public static function sessionCookie(array $setCookie): ?array
    {
        foreach ($setCookie as $line) {
            $parts = array_map('trim', explode(';', $line));
            if (!str_starts_with((string) array_shift($parts), 'glpi_')) {
                continue;
            }
            $cookie = ['secure' => false, 'httponly' => false, 'samesite' => ''];
            foreach ($parts as $part) {
                [$name, $value] = explode('=', $part, 2) + [1 => ''];
                $name = strtolower(trim($name));
                if ($name === 'secure' || $name === 'httponly') {
                    $cookie[$name] = true;
                } elseif ($name === 'samesite') {
                    $cookie['samesite'] = strtolower(trim($value));
                }
            }

            return $cookie;
        }

        return null;
    }

    /**
     * Protections absentes du cookie de session. « Secure » n'est attendu que si l'adresse est en
     * HTTPS (en HTTP, le navigateur refuserait le cookie). SameSite vide est admis, comme dans le
     * cœur de GLPI : le navigateur applique alors « Lax ».
     *
     * @param array{secure: bool, httponly: bool, samesite: string} $cookie
     * @return list<string>
     */
    public static function missingCookieFlags(array $cookie, bool $https): array
    {
        $missing = [];
        if ($https && !$cookie['secure']) {
            $missing[] = 'Secure';
        }
        if (!$cookie['httponly']) {
            $missing[] = 'HttpOnly';
        }
        if (!in_array(strtolower($cookie['samesite']), ['', 'lax', 'strict'], true)) {
            $missing[] = 'SameSite';
        }

        return $missing;
    }

    /**
     * Noms suspects parmi ceux de la racine publique (les fichiers ne sont jamais ouverts).
     *
     * @param list<string> $names
     * @return list<string>
     */
    public static function leftovers(array $names): array
    {
        $found = [];
        foreach ($names as $name) {
            foreach (self::LEFTOVER_PATTERNS as $pattern) {
                if (preg_match($pattern, $name) === 1) {
                    $found[] = $name;
                    break;
                }
            }
        }
        sort($found);

        return $found;
    }

    /**
     * En-têtes de protection absents de la page d'accueil. HSTS n'a de sens qu'en HTTPS ; la
     * directive frame-ancestors remplace X-Frame-Options.
     *
     * @param array<string, list<string>> $headers noms en minuscules
     * @return list<string>
     */
    public static function missingHeaders(array $headers, bool $https): array
    {
        $missing = [];
        if ($https && !isset($headers['strict-transport-security'])) {
            $missing[] = 'Strict-Transport-Security';
        }
        if (strtolower(trim($headers['x-content-type-options'][0] ?? '')) !== 'nosniff') {
            $missing[] = 'X-Content-Type-Options';
        }
        if (
            !isset($headers['x-frame-options'])
            && !str_contains(strtolower(implode(' ', $headers['content-security-policy'] ?? [])), 'frame-ancestors')
        ) {
            $missing[] = 'X-Frame-Options';
        }
        if (!isset($headers['referrer-policy'])) {
            $missing[] = 'Referrer-Policy';
        }

        return $missing;
    }

    /** Valeur d'une directive PHP d'activation (« On », « 1 », « stdout »...). « stderr » n'affiche rien. */
    public static function isIniOn(string $value): bool
    {
        $value = strtolower(trim($value));

        return $value === 'stdout' || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Exceptions justifiées : contrôles connus seulement, justification sur une ligne et sans
     * balise. Sans justification, pas d'exception.
     *
     * @param mixed $value tableau du formulaire ou JSON enregistré
     * @return array<string, string>
     */
    public static function exceptions(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        $exceptions = [];
        foreach (self::EXCEPTION_KEYS as $key) {
            $reason = is_array($value) && is_string($value[$key] ?? null) ? $value[$key] : '';
            $reason = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', strip_tags($reason)));
            if ($reason !== '') {
                $exceptions[$key] = mb_substr($reason, 0, self::REASON_MAX);
            }
        }

        return $exceptions;
    }
}
