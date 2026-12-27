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

namespace GlpiPlugin\Configurationglpiauto\Antivirus;

/**
 * Issue #580 : état du moteur lu par PING et VERSION (version de ClamAV, numéro et date de la base
 * de signatures), et fichier de test EICAR pour vérifier la détection.
 */
final class EngineStatus
{
    /** Base de signatures plus ancienne : signalée par l'audit (freshclam la met à jour chaque jour). */
    public const STALE_DAYS = 7;

    /**
     * Chaîne de test EICAR (https://www.eicar.org/download-anti-malware-testfile/), reconnue par
     * tous les antivirus et sans aucun danger. Assemblée à l'exécution : écrite d'un seul tenant
     * dans le code, elle ferait mettre en quarantaine ce fichier source par l'antivirus du poste ou
     * du serveur qui le stocke.
     */
    public static function eicar(): string
    {
        return implode('', ['X5O!P%@AP[4\PZX54(P^)7CC)7}$', 'EICAR-STANDARD-', 'ANTIVIRUS-TEST-', 'FILE!$H+H*']);
    }

    /**
     * Lit la réponse à VERSION : « ClamAV 1.4.1/27500/Sat Dec 26 08:24:02 2026 ». Sans base chargée,
     * seule la version du moteur est présente.
     *
     * @return array{engine: string, database: int, date: ?int}
     */
    public static function parseVersion(string $reply): array
    {
        $parts = explode('/', trim($reply, "\0\r\n\t "));
        $engine = trim((string) preg_replace('/^ClamAV\s+/i', '', $parts[0]));
        $database = isset($parts[1]) && ctype_digit(trim($parts[1])) ? (int) trim($parts[1]) : 0;
        $date = null;
        if (isset($parts[2])) {
            // Jour de la semaine ignoré : createFromFormat() décalerait la date s'il ne correspondait pas.
            $text = (string) preg_replace('/^[A-Za-z]{3}\s+/', '', (string) preg_replace('/\s+/', ' ', trim($parts[2])));
            $parsed = \DateTimeImmutable::createFromFormat('!M j H:i:s Y', $text, new \DateTimeZone('UTC'));
            $date = $parsed === false ? null : $parsed->getTimestamp();
        }

        return ['engine' => $engine, 'database' => $database, 'date' => $date];
    }

    public static function isStale(?int $date, int $now): bool
    {
        return $date === null || $now - $date > self::STALE_DAYS * 86400;
    }

    /**
     * Interroge le démon : joignable ou non, version, base de signatures et détection du fichier de
     * test (seulement si $withEicar).
     *
     * @param array{address: string, timeout: int} $settings
     * @return array{reachable: bool, error: string, engine: string, database: int, date: ?int, eicar: ?ScanResult}
     */
    public static function probe(array $settings, bool $withEicar = false): array
    {
        $client = AntivirusSettings::client($settings);
        $status = ['reachable' => false, 'error' => '', 'engine' => '', 'database' => 0, 'date' => null, 'eicar' => null];
        try {
            if (!$client->ping()) {
                $status['error'] = 'unexpected reply to PING';

                return $status;
            }
            $status = array_merge($status, ['reachable' => true], self::parseVersion($client->version()));
        } catch (ClamdException $e) {
            $status['error'] = $e->getMessage();

            return $status;
        }
        if ($withEicar) {
            $status['eicar'] = $client->scanString(self::eicar());
        }

        return $status;
    }
}
