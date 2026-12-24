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
 * Issue #579 : adresses et réseaux saisis par l'administrateur (réseaux de confiance, proxys
 * inverses déclarés) et adresse réelle du client. Fonctions pures, testables sans GLPI.
 *
 * Une entrée est une adresse IPv4 ou IPv6 seule, ou un réseau en notation CIDR (192.0.2.0/24,
 * 2001:db8::/32). Les lignes invalides sont ignorées, jamais interprétées.
 */
final class Networks
{
    /** Nombre maximal d'entrées conservées dans une liste. */
    public const MAX_ENTRIES = 100;

    /**
     * Entrées valides d'un texte saisi (une par ligne ; virgules, points-virgules et espaces
     * acceptés), sans doublon, dans l'ordre de saisie.
     *
     * @return list<string>
     */
    public static function parse(string $raw): array
    {
        $entries = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $candidate) {
            $candidate = strtolower(trim($candidate));
            if ($candidate === '' || !self::isValidEntry($candidate)) {
                continue;
            }
            $entries[$candidate] = $candidate;
            if (count($entries) >= self::MAX_ENTRIES) {
                break;
            }
        }

        return array_values($entries);
    }

    /**
     * Texte rangé (une entrée valide par ligne), tel qu'enregistré dans la configuration.
     */
    public static function normalize(string $raw): string
    {
        return implode("\n", self::parse($raw));
    }

    public static function isValidEntry(string $entry): bool
    {
        $parts = explode('/', $entry, 2);
        $packed = self::pack($parts[0]);
        if ($packed === null) {
            return false;
        }
        if (!isset($parts[1])) {
            return true;
        }
        if (!ctype_digit($parts[1])) {
            return false;
        }

        return (int) $parts[1] <= strlen($packed) * 8;
    }

    public static function isValidIp(string $ip): bool
    {
        return self::pack($ip) !== null;
    }

    /**
     * Vrai si l'adresse appartient à l'une des entrées (adresse exacte ou réseau CIDR).
     *
     * @param list<string> $entries
     */
    public static function contains(array $entries, string $ip): bool
    {
        $packedIp = self::pack($ip);
        if ($packedIp === null) {
            return false;
        }
        foreach ($entries as $entry) {
            $parts = explode('/', $entry, 2);
            $packedNet = self::pack($parts[0]);
            if ($packedNet === null || strlen($packedNet) !== strlen($packedIp)) {
                continue;
            }
            $bits = isset($parts[1]) ? (int) $parts[1] : strlen($packedNet) * 8;
            if (self::samePrefix($packedIp, $packedNet, $bits)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adresse réelle du client. Sans proxy déclaré, ou si la connexion ne vient pas d'un proxy
     * déclaré, c'est l'adresse de la connexion (REMOTE_ADDR) : un en-tête X-Forwarded-For envoyé
     * par n'importe qui n'est jamais cru. Derrière un proxy déclaré, l'en-tête est lu de droite à
     * gauche et la première adresse qui n'est pas un proxy déclaré est retenue.
     *
     * @param list<string> $proxies
     */
    public static function clientAddress(string $remoteAddr, ?string $forwardedFor, array $proxies): string
    {
        $remoteAddr = strtolower(trim($remoteAddr));
        if ($proxies === [] || $forwardedFor === null || trim($forwardedFor) === '' || !self::contains($proxies, $remoteAddr)) {
            return $remoteAddr;
        }

        $hops = array_reverse(array_map(static fn (string $hop): string => strtolower(trim($hop)), explode(',', $forwardedFor)));
        foreach ($hops as $hop) {
            if (!self::isValidIp($hop)) {
                // En-tête mal formé : on s'arrête à la dernière adresse sûre.
                return $remoteAddr;
            }
            if (!self::contains($proxies, $hop)) {
                return $hop;
            }
            $remoteAddr = $hop;
        }

        return $remoteAddr;
    }

    private static function pack(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $packed = inet_pton($ip);

        return $packed === false ? null : $packed;
    }

    private static function samePrefix(string $a, string $b, int $bits): bool
    {
        $bytes = intdiv($bits, 8);
        if (strncmp($a, $b, $bytes) !== 0) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}
