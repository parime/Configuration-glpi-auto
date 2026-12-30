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

declare(strict_types=1);

namespace GlpiPlugin\Configurationglpiauto\Import;

/**
 * Issue #617 : préréglage de l'export CSV d'une file de tickets d'osTicket.
 *
 * La documentation d'osTicket ne liste pas les colonnes de cet export ; elles sont définies par son
 * code, lu en version 1.18.5 (seuls les titres et les formats sont repris, aucun code) :
 * - colonnes proposées (CustomQueue::getExportableFields()) :
 *   https://github.com/osTicket/osTicket/blob/v1.18.5/include/class.queue.php#L574-L622
 * - dates en AAAA-MM-JJ HH:MM:SS (Ticket::getSearchableFields()) :
 *   https://github.com/osTicket/osTicket/blob/v1.18.5/include/class.ticket.php#L2299-L2356
 * - apostrophe ajoutée devant une cellule qui commence par un signe de formule
 *   (CsvExporter::escapeCell()) :
 *   https://github.com/osTicket/osTicket/blob/v1.18.5/include/class.export.php#L623-L638
 *
 * Cet export donne le nombre de messages (« Thread Count ») mais pas leur texte : l'historique vient
 * d'un second fichier, rattaché par le numéro du ticket. Les titres sont ceux de l'interface anglaise ;
 * dans une autre langue, ou s'ils ont été renommés, les colonnes se choisissent à l'écran.
 */
final class OsTicketPreset
{
    /** Valeur du choix « Modèle de correspondance » de l'import CSV. */
    public const KEY = 'osticket';

    public const SOURCE_NAME = 'osTicket';

    /** Titres reconnus, sous leur forme comparable (CsvReader::slug()). */
    private const COLUMNS = [
        'key'            => ['ticket number'],
        'summary'        => ['subject'],
        'status'         => ['current status'],
        'priority'       => ['priority'],
        'category'       => ['help topic'],
        'reporter'       => ['from'],
        'reporter_email' => ['from email'],
        'assignee'       => ['agent assigned'],
        'group'          => ['team assigned'],
        'created'        => ['date created'],
        'resolved'       => ['closed date'],
    ];

    /**
     * Colonnes proposées : celles d'osTicket, puis pour les autres champs celles d'un fichier
     * quelconque. L'identifiant n'est jamais deviné : c'est le numéro du ticket, ou un choix à l'écran.
     *
     * @param list<string> $header
     * @return array<string, int>
     */
    public static function suggest(array $header): array
    {
        $mapping = CsvColumns::match($header, self::COLUMNS, false);
        $others = array_diff_key(CsvColumns::suggest($header), $mapping, ['key' => true]);

        return $mapping + array_diff($others, $mapping);
    }

    /** Cellule débarrassée de l'apostrophe qu'osTicket place devant un signe de formule. */
    public static function cell(string $value): string
    {
        return preg_match('/^\'(?:[\x00-\x20]*[=+\-@]|[\t\r\n])/', $value) === 1 ? substr($value, 1) : $value;
    }
}
