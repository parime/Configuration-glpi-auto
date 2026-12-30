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

use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #616 : ce qui cite un élément de configuration, sans GLPI ni base de données.
 */
final class UnusedRulesTest extends TestCase
{
    private const CLASSES = ['ITILCategory' => 'glpi_itilcategories', 'Group' => 'glpi_groups', 'Glpi\\Odd' => 'glpi_entities'];

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function fields(): array
    {
        return [
            'clé simple'              => ['itilcategories_id', 'glpi_itilcategories'],
            'clé avec suffixe'        => ['groups_id_tech', 'glpi_groups'],
            'champ de règle'          => ['_groups_id_assign', 'glpi_groups'],
            'modèle d\'une catégorie' => ['tickettemplates_id_demand', 'glpi_tickettemplates'],
            'action sans clé'         => ['task_template', 'glpi_tasktemplates'],
            'entité par étiquette'    => ['_affect_entity_by_tag', 'glpi_entities'],
            'réglage de GLPI'         => ['lock_lockprofile_id', 'glpi_profiles'],
            'table d\'un plugin'      => ['plugin_demo_groups_id', null],
            'autre clé'               => ['locations_id', null],
            'nom voisin'              => ['subgroups_id', null],
        ];
    }

    #[DataProvider('fields')]
    public function testFieldNamesPointToTheirTable(string $field, ?string $table): void
    {
        $this->assertSame($table, UnusedRules::tableForField($field));
    }

    public function testFormSettingsCiteTheirElements(): void
    {
        $found = UnusedRules::formReferences([
            'glpi-form-destination-commonitilfield-itilcategoryfield' => ['strategy' => 'specific_value', 'specific_itilcategory_id' => 4, 'specific_question_id' => 99],
            'glpi-form-destination-commonitilfield-templatefield'     => ['template_id' => '5'],
            'glpi-form-destination-commonitilfield-slattofield'       => ['slm_id' => 6],
            'glpi-form-destination-commonitilfield-olattrfield'       => ['slm_id' => 7],
            'other'                                                   => ['slm_id' => 8],
            'glpi-form-destination-commonitilfield-assigneefield'     => ['specific_itilactors_ids' => ['groups_id-9', 'users_id-10', 'Group-11', 'text']],
            'strategy_configs'                                        => [['specific_actors' => ['groups_id' => [12], 'Group' => [13]]]],
            'conditions'                                              => [['value' => ['itemtype' => 'ITILCategory', 'items_id' => '14', 'root_items_id' => 15]]],
            'odd'                                                     => ['itemtype' => 'Computer', 'items_id' => 16],
            'profile_ids'                                             => [17, 0, 'all'],
        ], self::CLASSES);

        ksort($found);
        $this->assertSame([4, 14, 15], array_keys($found['glpi_itilcategories']));
        $this->assertSame([9, 11, 12, 13], array_keys($found['glpi_groups']));
        $this->assertSame([6, 8], array_keys($found['glpi_slas']));
        $this->assertSame([7, 8], array_keys($found['glpi_olas']));
        $this->assertSame([17], array_keys($found['glpi_profiles']));
        foreach (['glpi_tickettemplates', 'glpi_changetemplates', 'glpi_problemtemplates'] as $table) {
            $this->assertSame([5], array_keys($found[$table]));
        }
        $this->assertCount(8, $found);
        $this->assertSame([], UnusedRules::formReferences(null, self::CLASSES));
    }

    public function testOnlyPositiveIdentifiersCount(): void
    {
        $this->assertSame([3 => true, 5 => true], UnusedRules::ids([3, '5', 0, '0', -1, '#2', null, 1.5, ['7']]));
        $this->assertSame([8 => true], UnusedRules::ids('8'));
        $this->assertSame([], UnusedRules::ids(''));
    }

    public function testABranchIsUnusedOnlyWhenEverythingBelowIs(): void
    {
        $node  = static fn (int $parent): array => ['parent' => $parent, 'created' => null];
        // 1 > 2 > 3 (utilisé) ; 1 > 4 ; 5 > 6 ; 7 est son propre parent.
        $nodes = [1 => $node(0), 2 => $node(1), 3 => $node(2), 4 => $node(1), 5 => $node(0), 6 => $node(5), 7 => $node(7)];
        $left  = array_fill_keys([1, 2, 4, 5, 6, 7], true);

        $this->assertSame([4, 5, 6, 7], array_keys(UnusedRules::withoutParentsOfUsed($left, $nodes)));
    }

    public function testThePeriodStartsAtMidnight(): void
    {
        $now = (int) strtotime('2026-05-15 13:45:10');
        $this->assertSame('2025-05-15 00:00:00', UnusedRules::since(12, $now));
        $this->assertSame('2026-04-15 00:00:00', UnusedRules::since(1, $now));
    }
}
