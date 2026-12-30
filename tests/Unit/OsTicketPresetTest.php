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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Import\CsvColumns;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use GlpiPlugin\Configurationglpiauto\Import\OsTicketPreset;
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;
use PHPUnit\Framework\TestCase;

/**
 * Issue #617 : export CSV d'une file osTicket (titres et formats du code d'osTicket 1.18.5, données
 * fictives) et second fichier de réponses, rattaché par le numéro du ticket.
 */
final class OsTicketPresetTest extends TestCase
{
    /** Titres de CustomQueue::getExportableFields(), dans l'ordre d'osTicket. */
    private const HEADER = 'Ticket Number,Date Created,Subject,From,From Email,Priority,Department,Help Topic,Source,'
        . 'Current Status,Last Updated,SLA Due Date,SLA Plan,Due Date,Closed Date,Overdue,Merged,Linked,Answered,'
        . 'Agent Assigned,Team Assigned,Thread Count,Reopen Count,Attachment Count,Task Count';

    private const EXPORT = "\xEF\xBB\xBF" . self::HEADER . "\n"
        . '00201,2026-11-03 09:15:00,Étiquette à imprimer,Camille Durand,camille.durand@exemple.invalid,Emergency,Support,'
        . "Postes fictifs,Web,Resolved,2026-11-04 10:00:00,,,,2026-11-04 10:00:00,No,No,No,Yes,Alex Martin,Support N1,3,0,0,0\n"
        . "00202,2026-11-05 08:00:00,'=Titre en formule,Lou Petit,lou.petit@exemple.invalid,Low,Support,,Email,Open,,,,,,"
        . "No,No,No,No,,,1,0,0,0\n";

    /** Cas signalé dans l'issue : « ID » est le numéro du message, pas celui du ticket. */
    public function testMessageIdIsNotTakenForTheTicketNumber(): void
    {
        $file = "ID,Ticket Number,Body\n71,00201,Étiquette prête\n72,00201,Étiquette envoyée\n";
        $read = CsvColumns::parseCommentsFile($file);

        $this->assertSame(1, $read['key_column']);
        $this->assertSame(['00201'], array_map(strval(...), array_keys($read['comments'])));
        $parsed = CsvColumns::parse(self::EXPORT, $this->mapping(), '', $read['comments']);
        $this->assertSame(['Étiquette prête', 'Étiquette envoyée'], array_column($parsed['issues'][0]['comments'], 'body'));
        $this->assertSame(['count' => 0, 'examples' => []], CsvColumns::unmatchedComments($read['comments'], $parsed['issues']));

        $withoutId = CsvColumns::parseCommentsFile("Ticket Number,Body\n00201,Une\n00201,Deux\n");
        $this->assertCount(2, $withoutId['comments']['00201']);
    }

    public function testChosenKeyColumnWinsAndUnmatchedLinesAreCounted(): void
    {
        $file = "ID,Ticket Number,Body\n71,00201,Une\n72,00201,Deux\n73,00999,Autre file\n";
        $issues = CsvColumns::parse(self::EXPORT, $this->mapping())['issues'];

        $wrong = CsvColumns::parseCommentsFile($file, 0);
        $this->assertSame(0, $wrong['key_column']);
        $this->assertSame(
            ['count' => 3, 'examples' => ['71', '72', '73']],
            CsvColumns::unmatchedComments($wrong['comments'], $issues)
        );
        $right = CsvColumns::parseCommentsFile($file, 1);
        $this->assertSame(['count' => 1, 'examples' => ['00999']], CsvColumns::unmatchedComments($right['comments'], $issues));
        // Colonne absente du fichier : celle qui est proposée est gardée.
        $this->assertSame(1, CsvColumns::parseCommentsFile($file, 9)['key_column']);
        // Colonne du ticket non reconnue : elle peut être choisie.
        $this->assertFalse(CsvColumns::parseCommentsFile("Dossier,Texte\n00201,Une\n")['columns_found']);
        $this->assertTrue(CsvColumns::parseCommentsFile("Dossier,Texte\n00201,Une\n", 0)['columns_found']);
    }

    public function testDocumentedCommentColumnsStillWork(): void
    {
        $this->assertSame(1, CsvColumns::parseCommentsFile("Date;Identifiant;Commentaire\n;5;Fait\n")['key_column']);
        $this->assertSame(0, CsvColumns::parseCommentsFile("id;texte\n5;Fait\n")['key_column']);
    }

    public function testExportIsReadWithoutChoosingAnyColumn(): void
    {
        $parsed = CsvColumns::parse(self::EXPORT, $this->mapping(), '', [], OsTicketPreset::cell(...));

        $this->assertSame([], $parsed['errors']);
        $first = $parsed['issues'][0];
        $this->assertSame('00201', $first['key']);
        $this->assertSame('Étiquette à imprimer', $first['summary']);
        $this->assertSame('camille.durand@exemple.invalid', $first['reporter_email']);
        $this->assertSame('Alex Martin', $first['assignee']);
        $this->assertSame('Support N1', $first['group']);
        $this->assertSame('Postes fictifs', $first['category']);
        $this->assertSame('2026-11-03 09:15:00', $first['created']);
        $this->assertSame('2026-11-04 10:00:00', $first['resolved']);
        $this->assertSame([], $first['comments'], 'Le nombre de messages n\'est pas un commentaire.');
        $this->assertSame('=Titre en formule', $parsed['issues'][1]['summary']);
        $this->assertSame(5, TicketMapping::defaultPriority($first['priority']));
        $this->assertSame(TicketMapping::STATUS_CLOSED, TicketMapping::defaultStatus('Archived'));
    }

    public function testTicketKeyIsNeverGuessed(): void
    {
        $mapping = OsTicketPreset::suggest(['ID', 'Subject', 'Statut']);
        $this->assertArrayNotHasKey('key', $mapping);
        $this->assertSame(['summary' => 1, 'status' => 2], $mapping, 'Les autres champs gardent les titres habituels.');
        $this->assertSame(1, OsTicketPreset::suggest(['ID', 'Ticket Number', 'Subject'])['key']);
    }

    public function testOnlyTheApostropheAddedByOsTicketIsRemoved(): void
    {
        $this->assertSame('-10 % de toner', OsTicketPreset::cell("'-10 % de toner"));
        $this->assertSame("'cité'", OsTicketPreset::cell("'cité'"));
        $this->assertSame('', OsTicketPreset::cell(''));
    }

    /** @return array<string, int> */
    private function mapping(): array
    {
        return OsTicketPreset::suggest(CsvReader::read(self::EXPORT)['header']);
    }
}
