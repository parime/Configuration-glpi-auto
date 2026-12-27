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
 * Issue #580 : journal des documents refusés par l'analyse antivirus, et des analyses impossibles
 * (démon injoignable, délai dépassé), que le document ait été accepté ou refusé. Conservé
 * KEEP_DAYS jours.
 */
final class AntivirusLog
{
    public const TABLE = 'glpi_plugin_configurationglpiauto_antiviruslogs';

    public const KEEP_DAYS = 365;

    public static function isInstalled(): bool
    {
        global $DB;

        return $DB->tableExists(self::TABLE);
    }

    /**
     * @param array{filename: string, users_id: int, itemtype: string, items_id: int} $context
     */
    public static function record(ScanResult $result, bool $accepted, array $context): int
    {
        global $DB;

        if (!self::isInstalled()) {
            return 0;
        }
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $DB->insert(self::TABLE, [
            'filename'      => mb_substr($context['filename'], 0, 255),
            'outcome'       => $result->status,
            'signature'     => mb_substr($result->signature, 0, 255),
            'detail'        => mb_substr($result->detail, 0, 255),
            'accepted'      => $accepted ? 1 : 0,
            'users_id'      => $context['users_id'],
            'itemtype'      => mb_substr($context['itemtype'], 0, 100),
            'items_id'      => $context['items_id'],
            'date_creation' => $now,
        ]);
        $id = (int) $DB->insertId();
        $DB->delete(self::TABLE, ['date_creation' => ['<', date('Y-m-d H:i:s', (int) strtotime($now) - self::KEEP_DAYS * 86400)]]);

        return $id;
    }

    /**
     * Dernières lignes du journal, les plus récentes d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function latest(int $limit = 20): array
    {
        global $DB;

        if (!self::isInstalled()) {
            return [];
        }
        $rows = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'ORDER' => ['date_creation DESC', 'id DESC'], 'LIMIT' => $limit]) as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Nombre de refus depuis une date (fichiers infectés et analyses impossibles refusées).
     */
    public static function refusedSince(string $date): int
    {
        global $DB;

        if (!self::isInstalled()) {
            return 0;
        }

        return (int) $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => self::TABLE,
            'WHERE' => ['accepted' => 0, 'date_creation' => ['>=', $date]],
        ])->current()['cpt'];
    }
}
