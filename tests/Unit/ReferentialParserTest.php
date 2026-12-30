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

use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use PHPUnit\Framework\TestCase;

/**
 * Issue #583 : lecture d'un tableau de référentiels fictif, sans GLPI.
 */
final class ReferentialParserTest extends TestCase
{
    public function testFrenchHeadersParentPathAndFields(): void
    {
        $csv = "Nom;Parent;Code;Ville;Latitude;zz_extra\n"
            . "Siège;;SIE;Paris;48,8566;x\n"
            . "Bâtiment A; Siège ;SIE-A;;;\n"
            . "Salle 101;Siège>Bâtiment A;;;;\n";
        $parsed = ReferentialParser::parse($csv, 'location');

        $this->assertFalse($parsed['missing_name']);
        $this->assertSame(['zz_extra'], $parsed['ignored']);
        $this->assertCount(3, $parsed['rows']);
        [$site, $building, $room] = $parsed['rows'];
        $this->assertSame([], $site['errors']);
        $this->assertSame(['code' => 'SIE', 'town' => 'Paris', 'latitude' => '48.8566'], $site['fields']);
        $this->assertSame('Siège > Bâtiment A', $building['path']);
        $this->assertSame('Siège > Bâtiment A > Salle 101', $room['path']);
        $this->assertSame(2, $room['depth']);
        $this->assertSame(4, $room['line']);
    }

    public function testCompleteNameColumnSplitsIntoParentAndName(): void
    {
        $parsed = ReferentialParser::parse("complete name,comment\nSupport > Level 1,first line\n", 'group');

        $this->assertSame('Level 1', $parsed['rows'][0]['name']);
        $this->assertSame('Support', $parsed['rows'][0]['parent']);
        $this->assertSame(['comment' => 'first line'], $parsed['rows'][0]['fields']);
    }

    public function testRowErrorsAreReportedLineByLine(): void
    {
        $csv = "nom\tparent\tcourriel\n"
            . "\t\tcontact@exemple.invalid\n"
            . "A > B\t\t\n"
            . "Client\t\tpas-une-adresse\n"
            . "client\t\t\n";
        $rows = ReferentialParser::parse($csv, 'entity')['rows'];

        $this->assertSame(['name_missing'], $rows[0]['errors']);
        $this->assertSame(['name_separator'], $rows[1]['errors']);
        $this->assertSame(['email'], $rows[2]['errors']);
        $this->assertSame(['duplicate_in_file:4'], $rows[3]['errors']);
    }

    public function testCoordinatesOutOfRangeAndTooLongValues(): void
    {
        $csv = "nom;latitude;longitude;code\nSite;91;abc;" . str_repeat('x', 256) . "\n";
        $errors = ReferentialParser::parse($csv, 'location')['rows'][0]['errors'];

        $this->assertContains('coordinate:latitude', $errors);
        $this->assertContains('coordinate:longitude', $errors);
        $this->assertContains('too_long:code', $errors);
    }

    public function testMissingNameColumnIsReported(): void
    {
        $parsed = ReferentialParser::parse("ville;pays\nParis;France\n", 'location');

        $this->assertTrue($parsed['missing_name']);
        $this->assertSame([], $parsed['rows']);
    }

    public function testParentColumnIsIgnoredForFlatTypes(): void
    {
        $parsed = ReferentialParser::parse("nom;parent\nFabricant Exemple;Autre\n", 'manufacturer');

        $this->assertSame(['parent'], $parsed['ignored']);
        $this->assertSame('Fabricant Exemple', $parsed['rows'][0]['path']);
    }

    public function testNeutralizedCellOfAnExportedErrorFileIsReadBack(): void
    {
        $this->assertSame('=Groupe', ReferentialParser::cleanCell("'=Groupe"));
        $this->assertSame("'Groupe", ReferentialParser::cleanCell("'Groupe"));
    }

    public function testTemplateIsReadBackWithoutErrorForEveryType(): void
    {
        foreach (array_keys(ReferentialParser::TYPES) as $type) {
            $lines = ReferentialParser::template($type);
            $this->assertCount(count(ReferentialParser::fields($type)), $lines[0], $type);
            $csv = implode("\n", array_map(static fn (array $line): string => implode(';', $line), $lines));
            $parsed = ReferentialParser::parse($csv, $type);
            $this->assertSame([], $parsed['ignored'], $type);
            $this->assertGreaterThan(0, count($parsed['rows']), $type);
            foreach ($parsed['rows'] as $row) {
                $this->assertSame([], $row['errors'], $type . ' ligne ' . $row['line']);
            }
        }
    }

    public function testRowLimit(): void
    {
        $csv = "nom\n" . implode("\n", array_map(static fn (int $i): string => 'Lieu ' . $i, range(1, ReferentialParser::MAX_ROWS + 5)));
        $parsed = ReferentialParser::parse($csv, 'location');

        $this->assertTrue($parsed['truncated']);
        $this->assertCount(ReferentialParser::MAX_ROWS, $parsed['rows']);
    }

    public function testColumnsChosenOnScreenThenSavedAreFoundByTheirTitle(): void
    {
        $csv = "Désignation du site;Ville du site;Rattaché à\nBât A;Paris;Siège\n";
        $this->assertTrue(ReferentialParser::parse($csv, 'location')['missing_name']);

        $chosen = ReferentialParser::parse($csv, 'location', ['name' => '0', 'town' => '1', 'parent' => '2', 'code' => '', 'pirate' => '1', 'room' => '9']);
        $this->assertEquals(['name' => 0, 'town' => 1, 'parent' => 2], $chosen['columns']);
        $this->assertSame('Siège > Bât A', $chosen['rows'][0]['path']);
        $this->assertSame(['Bât A', 'Paris', 'Siège'], $chosen['samples']);
        $this->assertSame([], $chosen['ignored']);

        // Fichier suivant : colonnes dans un autre ordre, une colonne en moins, une autre en plus.
        $saved = ['name' => 'Désignation du site', 'town' => 'Ville du site', 'parent' => 'Rattaché à'];
        $next = ReferentialParser::parse("code;VILLE DU SITE;designation du site\nX;Lyon;Agence\n", 'location', null, $saved);
        $this->assertEquals(['name' => 2, 'town' => 1], $next['columns']);
        $this->assertSame(['town' => 'Lyon'], $next['rows'][0]['fields']);
        $this->assertSame(['code'], $next['ignored']);
    }

    public function testRepeatedTitlesAreReportedAndCannotBeSaved(): void
    {
        $parsed = ReferentialParser::parse("nom;ville;Nom;\nA;Paris;B;x\n", 'location');
        $this->assertSame(0, $parsed['columns']['name']);
        $this->assertSame(['nom'], $parsed['duplicates']);
        $this->assertSame([0], ReferentialParser::unsavable($parsed['header'], $parsed['columns']));
        $this->assertSame([2, 3], ReferentialParser::unsavable($parsed['header'], ['name' => 2, 'code' => 3, 'town' => 1]));
        $second = ReferentialParser::parse("nom;ville;Nom;\nA;Paris;B;x\n", 'location', ['name' => 2]);
        $this->assertSame('B', $second['rows'][0]['name']);
    }

    public function testMalformedRowsAreRefusedWithTheirReason(): void
    {
        $parsed = ReferentialParser::parse("nom;commentaire\nA;un;deux\nB;ok;\nC;\"jamais refermé\nD;x\n", 'group');
        $this->assertSame(['too_many_cells'], $parsed['rows'][0]['errors']);
        $this->assertSame([], $parsed['rows'][1]['errors']);
        $this->assertSame(['unclosed_quote'], $parsed['rows'][2]['errors']);
        $this->assertFalse($parsed['unclosed_quote']);
        // Un pouce n'est pas un guillemet ouvert ; une cellule sur deux lignes est permise.
        $parsed = ReferentialParser::parse("nom;commentaire\nÉcran 24\";x\nB;\"sur\ndeux lignes\"\n", 'group');
        $this->assertSame([], $parsed['rows'][0]['errors']);
        $this->assertTrue(ReferentialParser::parse("nom;\"commentaire\nA;x\n", 'group')['unclosed_quote']);
    }
}
