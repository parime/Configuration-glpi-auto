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

use GlpiPlugin\Configurationglpiauto\CsvCell;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/CsvCell.php';

/**
 * Cellules des CSV produits par le plugin : une valeur qu'un tableur exécuterait comme formule
 * (= + - @ tabulation, retour chariot) est préfixée d'une apostrophe ; le texte ordinaire et les
 * nombres restent tels quels.
 */
final class CsvCellTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function cells(): iterable
    {
        yield 'lien hypertexte' => ['=HYPERLINK("https://exemple.invalid","x")', '\'=HYPERLINK("https://exemple.invalid","x")'];
        yield 'plus' => ['+1+1', "'+1+1"];
        yield 'moins' => ['-1+1', "'-1+1"];
        yield 'arobase' => ['@SUM(A1)', "'@SUM(A1)"];
        yield 'tabulation' => ["\t=1", "'\t=1"];
        yield 'retour chariot' => ["\r=1", "'\r=1"];
        yield 'texte' => ['Imprimante en panne', 'Imprimante en panne'];
        yield 'formule au milieu' => ['Total =1+1', 'Total =1+1'];
        yield 'nombre négatif' => ['-5', '-5'];
        yield 'décimal' => ['12.50', '12.50'];
        yield 'décimal à virgule signé' => ['+3,25', '+3,25'];
        yield 'entier' => [42, '42'];
        yield 'flottant négatif' => [-1.5, '-1.5'];
        yield 'vide' => ['', ''];
        yield 'null' => [null, ''];
        yield 'booléen' => [true, '1'];
    }

    #[DataProvider('cells')]
    public function testNeutralizeCell(mixed $value, string $expected): void
    {
        $this->assertSame($expected, CsvCell::neutralizeCell($value));
    }

    public function testNeutralizeRowKeepsKeysAndTreatsEveryCell(): void
    {
        $this->assertSame(
            ['date' => '2026-11-14 09:30:00', 'message' => "'=1+1", 0 => '-7'],
            CsvCell::neutralizeRow(['date' => '2026-11-14 09:30:00', 'message' => '=1+1', 0 => -7])
        );
    }

    public function testCsvLineWrittenWithTheHelperStartsWithAQuote(): void
    {
        $handle = fopen('php://memory', 'w+');
        $this->assertNotFalse($handle);
        fputcsv($handle, CsvCell::neutralizeRow(['@SUM(A1)', 'ok']), ';', '"', '');
        rewind($handle);
        $line = (string) stream_get_contents($handle);
        fclose($handle);
        $this->assertSame("'@SUM(A1);ok\n", $line);
    }
}
