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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use GlpiPlugin\Configurationglpiauto\Referential\ReferentialImporter;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use PHPUnit\Framework\TestCase;

/**
 * Issue #583 : simulation puis création des référentiels avec les classes du cœur, sans doublon
 * au réimport, parents manquants signalés. Données fictives.
 */
final class ReferentialImporterTest extends TestCase
{
    private string $prefix;

    protected function setUp(): void
    {
        $this->prefix = 'PHPUNIT Ref ' . random_int(1000, 9999);
    }

    protected function tearDown(): void
    {
        global $DB;

        // Classes lues dans ReferentialParser : celle des catégories de la base de connaissances
        // n'existe pas sous GLPI 12.
        foreach (array_reverse(array_keys(ReferentialParser::TYPES)) as $type) {
            $itemtype = ReferentialParser::itemtype($type);
            if (!ReferentialImporter::exists($type)) {
                continue;
            }
            $rows = iterator_to_array($DB->request([
                'FROM'  => $itemtype::getTable(),
                'WHERE' => ['name' => ['LIKE', $this->prefix . '%']],
                'ORDER' => $type === 'manufacturer' ? 'id DESC' : 'level DESC',
            ]), false);
            foreach ($rows as $row) {
                (new $itemtype())->delete(['id' => $row['id']], true);
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function preview(string $type, string $csv): array
    {
        return ReferentialImporter::preview($type, ReferentialParser::parse($csv, $type)['rows'], 0);
    }

    public function testLocationsAreCreatedParentsFirstAndNotDuplicatedOnReimport(): void
    {
        $p = $this->prefix;
        // L'enfant est écrit avant son parent : l'import crée le parent d'abord.
        $csv = "nom;parent;ville\n{$p} Bât A;{$p} Siège;\n{$p} Siège;;Paris\n";
        $rows = $this->preview('location', $csv);
        $this->assertSame([ReferentialImporter::ACTION_CREATE, ReferentialImporter::ACTION_CREATE], array_column($rows, 'action'));
        $this->assertSame(3, $rows[0]['parent_line']);

        $result = ReferentialImporter::import('location', $rows, 0, true);
        $this->assertSame(2, $result['created']);
        $this->assertSame([], $result['errors']);

        $child = ReferentialImporter::find('location', "{$p} Siège > {$p} Bât A", 0);
        $parent = ReferentialImporter::find('location', "{$p} Siège", 0);
        $this->assertNotNull($child);
        $this->assertNotNull($parent);
        $this->assertSame($parent['id'], (int) $child['fields']['locations_id']);
        $this->assertSame('Paris', $parent['fields']['town']);
        $this->assertSame(1, (int) $parent['fields']['is_recursive']);

        // Réimport : rien à créer ; une valeur nouvelle complète l'objet existant.
        $rows = $this->preview('location', $csv);
        $this->assertSame([ReferentialImporter::ACTION_SAME, ReferentialImporter::ACTION_SAME], array_column($rows, 'action'));
        $rows = $this->preview('location', "nom;ville\n{$p} Siège;Lyon\n");
        $this->assertSame(ReferentialImporter::ACTION_UPDATE, $rows[0]['action']);
        $result = ReferentialImporter::import('location', $rows, 0, true);
        $this->assertSame(['created' => 0, 'updated' => 1, 'unchanged' => 0, 'errors' => []], $result);
        $this->assertSame('Lyon', ReferentialImporter::find('location', "{$p} Siège", 0)['fields']['town'] ?? null);
    }

    public function testUnknownParentAndCascadingErrorsAreReported(): void
    {
        $p = $this->prefix;
        $csv = "nom;parent;latitude\n{$p} Orphelin;{$p} Inconnu;\n{$p} Faux;;999\n{$p} Enfant;{$p} Faux;\n";
        $rows = $this->preview('location', $csv);

        $this->assertSame(['parent_unknown:' . $p . ' Inconnu'], $rows[0]['errors']);
        $this->assertSame(['coordinate:latitude'], $rows[1]['errors']);
        $this->assertSame(['parent_in_error:3'], $rows[2]['errors']);
        $this->assertSame(0, ReferentialImporter::import('location', $rows, 0, true)['created']);
        $this->assertNull(ReferentialImporter::find('location', "{$p} Faux", 0));
    }

    public function testEntitiesAreCreatedUnderTheTargetEntity(): void
    {
        $p = $this->prefix;
        $csv = "nom;parent;ville\n{$p} Client;;Lille\n{$p} Agence;{$p} Client;\n";
        $result = ReferentialImporter::import('entity', $this->preview('entity', $csv), 0, true);
        $this->assertSame(2, $result['created']);

        $client = ReferentialImporter::find('entity', "{$p} Client", 0);
        $agency = ReferentialImporter::find('entity', "{$p} Client > {$p} Agence", 0);
        $this->assertNotNull($client);
        $this->assertSame(0, (int) $client['fields']['entities_id']);
        $this->assertSame($client['id'], (int) ($agency['fields']['entities_id'] ?? 0));
        $this->assertSame([ReferentialImporter::ACTION_SAME, ReferentialImporter::ACTION_SAME], array_column($this->preview('entity', $csv), 'action'));
    }

    public function testChangesIgnoreEmptyCellsAndUnknownFields(): void
    {
        $this->assertSame(['town' => 'Lyon'], ReferentialImporter::changes(['town' => 'Lyon', 'code' => 'X'], ['town' => 'Paris', 'code' => 'X']));
        $this->assertSame([], ReferentialImporter::changes(['other' => 'x'], ['town' => 'Paris']));
    }

    public function testEveryTypeIsOfferedToTheSuperAdministratorWithReadableLabels(): void
    {
        // GLPI 12 n'a plus de catégories de la base de connaissances : type absent, non proposé.
        $available = array_values(array_filter(array_keys(ReferentialParser::TYPES), [ReferentialImporter::class, 'exists']));
        $this->assertSame(class_exists('KnowbaseItemCategory') ? 6 : 5, count($available));
        $this->assertSame($available, array_keys(ReferentialImporter::importableTypes()));
        $this->assertSame(array_keys(ReferentialParser::TYPES), array_keys(ReferentialImporter::typeLabels()));
        foreach (array_keys(ReferentialParser::TYPES) as $type) {
            foreach (array_merge(ReferentialParser::fields($type), ['completename']) as $field) {
                $this->assertNotSame($field, ReferentialImporter::fieldLabel($field), $field);
            }
        }
        $this->assertSame('inconnu', ReferentialImporter::fieldLabel('inconnu'));
        $this->assertFalse(ReferentialImporter::canImport('inconnu'));
        $codes = ['name_missing', 'name_separator', 'too_long:code', 'coordinate:latitude', 'email', 'duplicate_in_file:2', 'parent_unknown:X', 'parent_in_error:3'];
        $rows = ReferentialImporter::withMessages([['errors' => $codes]]);
        foreach ($codes as $index => $code) {
            $this->assertNotSame($code, $rows[0]['messages'][$index], $code);
        }
        $this->assertSame('autre', ReferentialImporter::errorMessage('autre'));
    }

    public function testOtherTypesAreCreatedWithTheirParentAndWithoutDuplicate(): void
    {
        $p = $this->prefix;
        foreach (['group', 'itilcategory', 'knowbasecategory'] as $type) {
            $itemtype = ReferentialParser::itemtype($type);
            if (!ReferentialImporter::exists($type)) {
                $this->assertNull(ReferentialImporter::find($type, 'X', 0));
                $this->assertSame([], ReferentialImporter::preview($type, [], 0));
                continue;
            }
            $csv = "nom;parent;commentaire\n{$p} Fils;{$p} Racine;\n{$p} Racine;;Fictif\n";
            $result = ReferentialImporter::import($type, $this->preview($type, $csv), 0, false);
            $this->assertSame(2, $result['created'], $type);
            $child = ReferentialImporter::find($type, "{$p} Racine > {$p} Fils", 0);
            $root = ReferentialImporter::find($type, "{$p} Racine", 0);
            $this->assertNotNull($root, $type);
            $this->assertSame($root['id'], (int) ($child['fields'][(new $itemtype())->getForeignKeyField()] ?? 0), $type);
            $this->assertSame(0, (int) $root['fields']['is_recursive'], $type);
            $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 2, 'errors' => []], ReferentialImporter::import($type, $this->preview($type, $csv), 0, false), $type);
        }

        $csv = "nom;commentaire\n{$p} Fabricant;Fictif\n";
        $this->assertSame(1, ReferentialImporter::import('manufacturer', $this->preview('manufacturer', $csv), 0, true)['created']);
        $this->assertSame([ReferentialImporter::ACTION_SAME], array_column($this->preview('manufacturer', $csv), 'action'));
        $this->assertNull(ReferentialImporter::find('manufacturer', '', 0));
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []], ReferentialImporter::import('inconnu', [], 0, true));
    }
}
