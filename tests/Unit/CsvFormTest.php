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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Import\CsvForm;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use PHPUnit\Framework\TestCase;

/**
 * Issue #609 : lecture du tableau envoyé ou collé et fichier CSV produit, communs aux pages d'import.
 */
final class CsvFormTest extends TestCase
{
    public function testPastedTextIsReadInUtf8AndBounded(): void
    {
        $this->assertSame(['content' => 'Équipe', 'error' => false], CsvForm::read(null, "\xC9quipe", 100));
        $this->assertSame(['content' => 'a', 'error' => false], CsvForm::read(['error' => UPLOAD_ERR_NO_FILE], 'a', 100));
        $this->assertSame(['content' => '', 'error' => true], CsvForm::read(null, str_repeat('a', 101), 100));
    }

    public function testRefusedUploadsNeverFallBackToThePastedText(): void
    {
        $this->assertSame(['content' => '', 'error' => true], CsvForm::read(['error' => UPLOAD_ERR_INI_SIZE], 'a', 100));
        // Chemin qui ne vient pas d'un envoi HTTP : jamais lu.
        $this->assertSame(['content' => '', 'error' => true], CsvForm::read(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__], 'a', 100000));
    }

    public function testCsvCellsAreNeutralized(): void
    {
        $csv = CsvForm::toCsv([['nom', 'valeur'], ['=1+1', '@x']]);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertSame([["'=1+1", "'@x"]], array_column(CsvReader::read($csv)['rows'], 'values'));
    }

    public function testSendWritesTheFile(): void
    {
        ob_start();
        @CsvForm::send('modele.csv', [['nom']]);
        $this->assertStringContainsString('nom', (string) ob_get_clean());
    }

    public function testSpreadsheetsAreRefusedAndUnicodeTextIsRead(): void
    {
        foreach (["PK\x03\x04xl/workbook.xml", "\xD0\xCF\x11\xE0ancien", "%PDF-1.7", "nom\0"] as $content) {
            $this->assertSame(['content' => '', 'error' => true], CsvForm::read(null, $content, 100));
        }
        $text = "nom\tville\r\nÉté\tParis\r\n";
        foreach (['UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF"] as $encoding => $mark) {
            $read = CsvForm::read(null, $mark . mb_convert_encoding($text, $encoding, 'UTF-8'), 200);
            $this->assertSame(['content' => "nom\tville\nÉté\tParis\n", 'error' => false], $read);
        }
    }
}
