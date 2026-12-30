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

use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImportModel;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetTableParser;
use GlpiPlugin\Configurationglpiauto\AssetImport\SnipeItPreset;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #608 : lecture d'un tableau de matériels, préréglage Snipe-IT et correspondance enregistrée.
 * Données fictives, titres de colonnes de la documentation et du code de Snipe-IT.
 */
final class AssetTableParserTest extends TestCase
{
    /** En-tête du rapport « Custom Asset Report » de Snipe-IT, et une ligne au format qu'il produit. */
    private const SNIPE_REPORT = "ID,Company,\"Asset Name\",\"Asset Tag\",Model,\"Model No.\",Category,Manufacturer,Serial,Purchased,Cost,EOL,Warranty,\"Warranty Expires\",\"Order Number\",Supplier,Location,\"Default Location\",\"Checked Out\",Type,Username,Email,Status,Notes,URL\n"
        . "1,Exemple SA,,INV-1,Latitude,L-5440,Laptops,Dell,SN-1,2025-09-01,\"1,234.56\",2029-09-01,36,2028-09-01,CMD-1,Revendeur,Paris,Stock,Jean Dupont,user,jdupont,jdupont@example.com,\"Ready to Deploy (deployed)\",`=1+1,https://snipe.example.com/hardware/1\n";

    /**
     * @return array<string, mixed>
     */
    private static function parse(string $csv, string $preset = AssetTableParser::PRESET_GENERIC, string $dates = AssetTableParser::DATE_DMY): array
    {
        return AssetTableParser::parse($csv, $preset, $dates);
    }

    public function testSnipeItReportIsReadWithoutAnyChoice(): void
    {
        $parsed = self::parse(self::SNIPE_REPORT, AssetTableParser::PRESET_SNIPEIT);
        $this->assertSame(['ID', 'Company', 'EOL', 'Warranty Expires', 'URL'], $parsed['ignored']);
        $this->assertSame([], $parsed['rows'][0]['errors']);
        $this->assertSame([
            'name' => '', 'serial' => 'SN-1', 'asset_tag' => 'INV-1', 'category' => 'Laptops', 'manufacturer' => 'Dell',
            'model' => 'Latitude', 'model_number' => 'L-5440', 'state' => 'Ready to Deploy', 'location' => 'Paris',
            'default_location' => 'Stock', 'user' => 'jdupont', 'user_email' => 'jdupont@example.com', 'contact' => 'Jean Dupont',
            'checkout_type' => 'user', 'group' => '', 'supplier' => 'Revendeur', 'order_number' => 'CMD-1',
            'purchase_date' => '2025-09-01', 'purchase_cost' => '1234.56', 'warranty' => '36', 'comment' => '=1+1',
        ], $parsed['rows'][0]['cells']);
    }

    public function testSnipeItListExportAndFrenchTitlesAreRecognised(): void
    {
        $english = AssetTableParser::suggest(['Asset Name', 'Asset Tag', 'Serial', 'Model', 'Status', 'Checked Out To', 'Purchase Date', 'Purchase Cost'], AssetTableParser::PRESET_SNIPEIT);
        $this->assertSame(['name' => 0, 'serial' => 2, 'asset_tag' => 1, 'model' => 3, 'state' => 4, 'contact' => 5, 'purchase_date' => 6, 'purchase_cost' => 7], $english);
        // Le « С » de cette « Сatégorie » est cyrillique, comme dans la traduction de Snipe-IT.
        $french = AssetTableParser::suggest(["Étiquette de l'actif", 'Modèle', "\u{0421}atégorie", 'Fabricant', 'Série ', 'Acheté', 'Coût', 'Garantie', 'Statut'], AssetTableParser::PRESET_SNIPEIT);
        $this->assertSame(['serial' => 4, 'asset_tag' => 0, 'category' => 2, 'manufacturer' => 3, 'model' => 1, 'state' => 8, 'purchase_date' => 5, 'purchase_cost' => 6, 'warranty' => 7], $french);
        $this->assertSame([], array_diff_key(SnipeItPreset::COLUMNS, AssetTableParser::COLUMNS));
    }

    public function testTemplateIsReadWithoutError(): void
    {
        $csv = implode("\n", array_map(static fn (array $line): string => implode(';', $line), AssetTableParser::template()));
        $parsed = self::parse($csv);
        $this->assertSame([], $parsed['ignored']);
        $this->assertSame([[], []], array_column($parsed['rows'], 'errors'));
        $this->assertSame('Siège > Bâtiment A', $parsed['rows'][0]['cells']['location']);
        $this->assertSame('899.90', $parsed['rows'][0]['cells']['purchase_cost']);
    }

    public function testChosenAndSavedColumnsReplaceTheSuggestion(): void
    {
        $csv = "a;b\nPC-1;SN-1\n";
        $this->assertSame([], self::parse($csv)['columns']);
        $this->assertSame([], self::parse($csv)['rows']);
        $chosen = AssetTableParser::parse($csv, 'generic', 'dmy', ['name' => '0', 'serial' => '1', 'model' => '9', 'inconnu' => '0', 'state' => '']);
        $this->assertSame(['name' => 0, 'serial' => 1], $chosen['columns']);
        $this->assertSame('SN-1', $chosen['rows'][0]['cells']['serial']);
        $this->assertSame(['serial' => 1], AssetTableParser::parse($csv, 'generic', 'dmy', null, ['serial' => 'B', 'name' => 'absent'])['columns']);
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function costs(): array
    {
        return [
            'entier'               => ['1500', '1500'],
            'point décimal'        => ['1234.5', '1234.5'],
            'virgule décimale'     => ['1234,56', '1234.56'],
            'milliers anglais'     => ['12,234.56', '12234.56'],
            'milliers allemands'   => ['1.234,56', '1234.56'],
            'espaces et devise'    => ['1 234,56 €', '1234.56'],
            'devise devant'        => ['$99.90', '99.90'],
            'milliers répétés'     => ['1,234,567', '1234567'],
            'ambigu'               => ['1,234', null],
            'milliers mal placés'  => ['12,34.56', null],
            'milliers incohérents' => ['1.2.3', null],
            'négatif'              => ['-5', null],
            'texte'                => ['gratuit', null],
        ];
    }

    #[DataProvider('costs')]
    public function testCostIsReadOrRefusedButNeverGuessed(string $cell, ?string $expected): void
    {
        $this->assertSame($expected, AssetTableParser::parseCost($cell));
    }

    public function testDatesFollowTheChosenOrder(): void
    {
        $this->assertSame('2025-04-03', AssetTableParser::parseDate('03/04/2025', AssetTableParser::DATE_DMY));
        $this->assertSame('2025-03-04', AssetTableParser::parseDate('03/04/2025', AssetTableParser::DATE_MDY));
        $this->assertSame('2023-01-23', AssetTableParser::parseDate('1/23/23', AssetTableParser::DATE_MDY));
        $this->assertNull(AssetTableParser::parseDate('1/23/23', AssetTableParser::DATE_DMY));
        $this->assertSame('2025-09-01', AssetTableParser::parseDate('2025-09-01 10:00:00', AssetTableParser::DATE_MDY));
    }

    public function testUnreadableCellsRefuseTheLine(): void
    {
        $rows = self::parse("nom;date d'achat;prix;garantie;commentaire\n"
            . "PC-1;hier;1,234;toujours;" . str_repeat('x', 300) . "\n"
            . str_repeat('n', 256) . ";;;24 mois;\n"
            . "PC-3;;;601;\n"
            . ";;;;seul\n")['rows'];
        $this->assertSame(['purchase_date_invalid:hier', 'purchase_cost_invalid:1,234', 'warranty_invalid:toujours'], $rows[0]['errors']);
        $this->assertSame(['too_long:name'], $rows[1]['errors']);
        $this->assertSame('24', $rows[1]['cells']['warranty']);
        $this->assertSame(['warranty_invalid:601'], $rows[2]['errors']);
        $this->assertSame(['identity_missing'], $rows[3]['errors']);
    }

    public function testRowsAreBounded(): void
    {
        $parsed = self::parse("nom\n" . str_repeat("PC\n", AssetTableParser::MAX_ROWS + 5));
        $this->assertTrue($parsed['truncated']);
        $this->assertCount(AssetTableParser::MAX_ROWS, $parsed['rows']);
    }

    public function testModelIsExportedAndReadBack(): void
    {
        $json = AssetImportModel::export('generic', 'mdy', ['serial' => 'N° série'], ['Laptops' => 'Computer', 'Divers' => 'none', '42' => ''], 'Phone');
        $this->assertSame([
            'preset'       => 'generic',
            'date_order'   => 'mdy',
            'columns'      => ['serial' => 'N° série'],
            'types'        => ['Laptops' => 'Computer', 'Divers' => 'none'],
            'default_type' => 'Phone',
        ], AssetImportModel::parse($json));
    }

    public function testForeignOrDamagedModelsAreRefused(): void
    {
        $this->assertNull(AssetImportModel::parse('pas du json'));
        $this->assertNull(AssetImportModel::parse('{"format":"autre","columns":{"serial":"a"}}'));
        $this->assertNull(AssetImportModel::parse('{"format":"' . AssetImportModel::FORMAT . '","columns":{"inconnu":"a","serial":["a"]}}'));
        $minimal = AssetImportModel::parse('{"format":"' . AssetImportModel::FORMAT . '","columns":{"serial":"a"},"types":"x","default_type":[]}');
        $this->assertSame(['preset' => 'snipeit', 'date_order' => 'dmy', 'columns' => ['serial' => 'a'], 'types' => [], 'default_type' => ''], $minimal);
    }
}
