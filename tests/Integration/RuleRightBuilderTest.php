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

use GlpiPlugin\Configurationglpiauto\RuleRightBuilder;
use PHPUnit\Framework\TestCase;
use Profile;
use ReflectionMethod;
use Rule;
use RuleAction;
use RuleCriteria;
use RuleRight;

/**
 * #529 : les deux variantes de règle d'habilitation LDAP (par entité, par fonction) passent par
 * une seule méthode. Vérifie, sur de vraies règles GLPI, les critères (groupe OU memberof) et les
 * actions de chacune, dans l'ordre, et qu'un second passage ne crée rien.
 */
final class RuleRightBuilderTest extends TestCase
{
    private const GROUP = 'GLPI_Test_529';

    protected function tearDown(): void
    {
        foreach ([sprintf('Droits LDAP - %s (entité #%d)', 'Test 529', 0), 'Droits LDAP: fonction ' . self::GROUP] as $name) {
            $rule = new RuleRight();
            if ($rule->getFromDBByCrit(['name' => $name])) {
                $rule->delete(['id' => $rule->getID()], true);
            }
        }
    }

    public function testEntityRuleAssignsEntityAndProfileAsBefore(): void
    {
        $profileId = $this->adminProfileId();
        $method = new ReflectionMethod(RuleRightBuilder::class, 'createRule');
        $method->invoke(new RuleRightBuilder(), 0, 'Test 529', self::GROUP, $profileId);
        $method->invoke(new RuleRightBuilder(), 0, 'Test 529', self::GROUP, $profileId);

        $rulesId = $this->ruleId(sprintf('Droits LDAP - %s (entité #%d)', 'Test 529', 0));
        $this->assertCriteria($rulesId);
        $this->assertSame([
            ['entities_id', '0'],
            ['profiles_id', (string) $profileId],
            ['_entities_id_default', '0'],
            ['_profiles_id_default', (string) $profileId],
        ], $this->actions($rulesId));
    }

    public function testFunctionRuleAssignsOnlyTheProfile(): void
    {
        $this->assertSame(1, (new RuleRightBuilder())->buildFunctionRights([['group' => self::GROUP, 'profile' => 'Admin']]));
        (new RuleRightBuilder())->buildFunctionRights([['group' => self::GROUP, 'profile' => 'Admin']]);

        $profileId = $this->adminProfileId();
        $rulesId = $this->ruleId('Droits LDAP: fonction ' . self::GROUP);
        $this->assertCriteria($rulesId);
        $this->assertSame([
            ['profiles_id', (string) $profileId],
            ['_profiles_id_default', (string) $profileId],
        ], $this->actions($rulesId));
    }

    private function adminProfileId(): int
    {
        $profile = new Profile();
        $this->assertTrue($profile->getFromDBByCrit(['name' => 'Admin']));

        return (int) $profile->getID();
    }

    private function ruleId(string $name): int
    {
        global $DB;
        $rows = iterator_to_array($DB->request(['FROM' => RuleRight::getTable(), 'WHERE' => ['name' => $name]]));
        $this->assertCount(1, $rows, 'Une seule règle, même après deux passages.');
        $rule = reset($rows);
        $this->assertSame(RuleRight::class, $rule['sub_type']);
        $this->assertSame(Rule::OR_MATCHING, $rule['match']);
        $this->assertSame(1, (int) $rule['is_active']);

        return (int) $rule['id'];
    }

    private function assertCriteria(int $rulesId): void
    {
        global $DB;
        $criteria = [];
        foreach ($DB->request(['FROM' => RuleCriteria::getTable(), 'WHERE' => ['rules_id' => $rulesId], 'ORDER' => 'id']) as $row) {
            $criteria[] = [$row['criteria'], (int) $row['condition'], $row['pattern']];
        }
        $this->assertSame([
            ['_groups_id', Rule::PATTERN_CONTAIN, self::GROUP],
            ['memberof', Rule::PATTERN_CONTAIN, self::GROUP],
        ], $criteria);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function actions(int $rulesId): array
    {
        global $DB;
        $actions = [];
        foreach ($DB->request(['FROM' => RuleAction::getTable(), 'WHERE' => ['rules_id' => $rulesId], 'ORDER' => 'id']) as $row) {
            $this->assertSame('assign', $row['action_type']);
            $actions[] = [$row['field'], (string) $row['value']];
        }

        return $actions;
    }
}
