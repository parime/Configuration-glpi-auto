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

use Entity;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialImporter;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use Location;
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

        foreach ([Location::class, Entity::class] as $itemtype) {
            $rows = iterator_to_array($DB->request([
                'FROM'  => $itemtype::getTable(),
                'WHERE' => ['name' => ['LIKE', $this->prefix . '%']],
                'ORDER' => 'level DESC',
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
}
