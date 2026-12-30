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

use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Blueprint\DeploymentPlan;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialSets;
use PHPUnit\Framework\TestCase;

/**
 * Issue #595 : référentiels gardés dans un Blueprint. Données fictives.
 */
final class ReferentialSetsTest extends TestCase
{
    /**
     * @param list<array<string, string>> $rows
     * @return array{type: string, entity: string, recursive: bool, rows: list<array<string, string>>}
     */
    private static function set(string $type, array $rows, string $entity = ''): array
    {
        return ['type' => $type, 'entity' => $entity, 'recursive' => true, 'rows' => $rows];
    }

    public function testOnlyKnownTypesFieldsAndValuesAreKept(): void
    {
        $sets = ReferentialSets::sanitize((string) json_encode([
            ['type' => 'location', 'entity' => ' Client  A>Agence ', 'recursive' => 1, 'rows' => [
                ['name' => ' Siège ', 'town' => 'Paris', 'users_id' => '2', 'comment' => ['x'], 'code' => ''],
                ['town' => 'sans nom'],
                'texte',
            ]],
            ['type' => 'user', 'rows' => [['name' => 'x']]],
            ['type' => 'group', 'rows' => 'x'],
            'texte',
        ]));
        $this->assertEquals([self::set('location', [['name' => 'Siège', 'town' => 'Paris']], 'Client A > Agence')], $sets);
        $this->assertSame($sets, ReferentialSets::sanitize($sets), 'Déjà rangé : inchangé.');
        $this->assertSame([], ReferentialSets::sanitize('pas du JSON'));
        $this->assertSame([], ReferentialSets::sanitize(null));
    }

    public function testASecondImportCompletesTheSameSet(): void
    {
        $sets = ReferentialSets::merge([], self::set('location', [['name' => 'Siège', 'town' => 'Paris', 'code' => 'S']]));
        $sets = ReferentialSets::merge($sets, self::set('location', [['name' => 'siège', 'town' => 'Lyon'], ['name' => 'A', 'parent' => 'Siège']]));
        $sets = ReferentialSets::merge($sets, self::set('location', [['name' => 'Siège']], 'Client A'));
        $this->assertCount(2, $sets);
        $this->assertEquals(['name' => 'siège', 'town' => 'Lyon', 'code' => 'S'], $sets[0]['rows'][0]);
        $this->assertSame(['location' => 3], ReferentialSets::counts($sets));
        $this->assertSame($sets, ReferentialSets::merge($sets, self::set('group', [])), 'Lot vide : ignoré.');
    }

    public function testTheLimitIsAnnouncedBeforeRowsAreLost(): void
    {
        $rows = [];
        for ($i = 0; $i < ReferentialParser::MAX_ROWS; $i++) {
            $rows[] = ['name' => 'Lieu ' . $i];
        }
        $sets = ReferentialSets::merge([], self::set('location', $rows));
        $this->assertTrue(ReferentialSets::fits($sets, self::set('location', [['name' => 'Lieu 3']])));
        $this->assertTrue(ReferentialSets::fits($sets, self::set('group', [['name' => 'x']])));
        $this->assertFalse(ReferentialSets::fits($sets, self::set('location', [['name' => 'un de trop']])));
        $this->assertSame(ReferentialParser::MAX_ROWS, ReferentialSets::counts(ReferentialSets::merge($sets, self::set('location', [['name' => 'un de trop']])))['location']);
    }

    public function testEntitiesComeFirstFromTheTop(): void
    {
        $row = [['name' => 'x']];
        $ordered = ReferentialSets::ordered([self::set('group', $row), self::set('entity', $row, 'A > B'), self::set('entity', $row), self::set('entity', $row, 'A')]);
        $this->assertSame([['entity', ''], ['entity', 'A'], ['entity', 'A > B'], ['group', '']], array_map(static fn (array $set): array => [$set['type'], $set['entity']], $ordered));
    }

    public function testRowsAreCheckedAgainWhenReadBack(): void
    {
        $rows = ReferentialParser::fromRecords('location', [
            ['name' => 'Bât A', 'parent' => 'Siège', 'latitude' => '48,85'],
            ['name' => 'Faux', 'latitude' => '999'],
            ['name' => 'Bât A', 'parent' => 'Siège'],
        ]);
        $this->assertSame('Siège > Bât A', $rows[0]['path']);
        $this->assertSame(['latitude' => '48.85'], $rows[0]['fields']);
        $this->assertSame(['coordinate:latitude'], $rows[1]['errors']);
        $this->assertSame(['duplicate_in_file:1'], $rows[2]['errors']);
    }

    public function testTheBlueprintCarriesThemAndTheDeploymentFormDoesNot(): void
    {
        $sets = [self::set('group', [['name' => 'Support']])];
        $fields = [ReferentialSets::FIELD => (string) json_encode($sets), 'sla_enabled' => 1];
        $blueprint = BlueprintSerializer::export($fields, 'Essai', '1.0.0');
        $this->assertSame($sets, $blueprint['config'][ReferentialSets::FIELD]);
        $defaults = [ReferentialSets::FIELD => '[]', 'sla_enabled' => 0];
        $this->assertSame($sets, json_decode((string) BlueprintSerializer::import($blueprint, $defaults)[ReferentialSets::FIELD], true));
        $this->assertSame([ReferentialSets::FIELD], array_keys(BlueprintSerializer::diff(['sla_enabled' => 1] + $defaults, $fields)));
        $this->assertSame(['sla_enabled' => '1'], DeploymentPlan::formFields($fields));
    }
}
