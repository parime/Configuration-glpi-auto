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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use GlpiPlugin\Configurationglpiauto\Import\CsvImportProfile;
use GlpiPlugin\Configurationglpiauto\Import\SavedMapping;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialMapping;
use PHPUnit\Framework\TestCase;

/**
 * Issue #595 : correspondances de colonnes enregistrées par type. Données fictives.
 */
final class ReferentialMappingTest extends TestCase
{
    private string $name;

    protected function setUp(): void
    {
        $this->name = 'PHPUNIT Map ' . random_int(1000, 9999);
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->delete(SavedMapping::TABLE, ['name' => $this->name]);
    }

    /**
     * @param list<string> $types
     * @return list<array{id: int, type: string, name: string, columns: array<string, string>}>
     */
    private function own(array $types): array
    {
        return array_values(array_filter(ReferentialMapping::all($types), fn (array $saved): bool => $saved['name'] === $this->name));
    }

    public function testAMappingIsSavedReplacedAndKeptApartByType(): void
    {
        $header = ['Désignation', 'Ville', ''];
        $id = ReferentialMapping::save('location', $this->name, $header, ['name' => 0, 'town' => 1, 'code' => 2]);
        $this->assertGreaterThan(0, $id);
        $this->assertEquals([['id' => $id, 'type' => 'location', 'name' => $this->name, 'columns' => ['name' => 'Désignation', 'town' => 'Ville']]], $this->own(['location']));

        // Même nom : remplacé pour ce type, séparé pour un autre type et pour l'import de tickets.
        $this->assertSame($id, ReferentialMapping::save('location', $this->name, $header, ['name' => 1]));
        $this->assertSame(['name' => 'Ville'], $this->own(['location'])[0]['columns']);
        $group = ReferentialMapping::save('group', $this->name, $header, ['name' => 0, 'town' => 1]);
        $ticket = CsvImportProfile::save($this->name, ['columns' => ['key' => 'Réf.']]);
        $this->assertCount(3, array_unique([$id, $group, $ticket]));
        $this->assertSame(['name' => 'Désignation'], $this->own(['group'])[0]['columns'], 'Un groupe n\'a pas de ville.');
        $this->assertNull(CsvImportProfile::get($id));
        $this->assertSame([], $this->own([]));

        // Seuls les types que la personne peut importer se suppriment.
        ReferentialMapping::delete($id, ['group']);
        $this->assertCount(1, $this->own(['location']));
        CsvImportProfile::delete($id);
        $this->assertCount(1, $this->own(['location']));
        ReferentialMapping::delete($id, ['location']);
        $this->assertSame([], $this->own(['location']));
        $this->assertSame(0, ReferentialMapping::save('group', '  ', $header, ['name' => 0]));
    }
}
