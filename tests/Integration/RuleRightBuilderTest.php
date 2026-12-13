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

use Entity;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\RuleRightBuilder;
use PHPUnit\Framework\TestCase;
use Profile;
use Rule;
use RuleAction;
use RuleCriteria;
use RuleRight;

/**
 * Règles d'habilitation LDAP (RuleRight) créées par l'assistant : elles donnent un profil sur une
 * entité à tout membre d'un groupe de l'annuaire. Code sensible : ces tests vérifient les règles
 * réellement écrites et leur effet dans le moteur de règles de GLPI (le bon groupe reçoit le bon
 * profil sur la bonne entité, un autre groupe ne reçoit rien), les cas où rien ne doit être créé
 * et l'idempotence. Données fictives uniquement.
 */
final class RuleRightBuilderTest extends TestCase
{
    private const PROFILE = 'Observer';

    /** @var int[] */
    private array $entityIds = [];

    private string $suffix = '';

    protected function setUp(): void
    {
        $this->suffix = (string) mt_rand(100000, 999999);
    }

    protected function tearDown(): void
    {
        global $DB;

        $rows = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => Rule::getTable(),
            'WHERE'  => ['sub_type' => RuleRight::class, 'name' => ['LIKE', '%PHPUnit%']],
        ]);
        foreach ($rows as $row) {
            (new RuleRight())->delete(['id' => (int) $row['id']], true);
        }

        foreach (array_reverse($this->entityIds) as $id) {
            (new Entity())->delete(['id' => $id], true);
        }
    }

    private function entity(string $name, int $parentId = 0): int
    {
        $id = (int) (new Entity())->add(['name' => $name, 'entities_id' => $parentId]);
        $this->assertGreaterThan(0, $id);
        $this->entityIds[] = $id;

        return $id;
    }

    private function profileId(string $name): int
    {
        $profile = new Profile();
        $this->assertTrue($profile->getFromDBByCrit(['name' => $name]));

        return (int) $profile->getID();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function config(array $tree, array $overrides = []): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'ldap_rights_enabled' => 1,
            'ldap_rights_group_template' => 'GRP_{ENTITY}',
            'ldap_rights_profile' => self::PROFILE,
            'entity_tree' => json_encode($tree),
        ], $overrides);

        return $config;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rulesNamed(string $like): array
    {
        return array_values((new RuleRight())->find(['sub_type' => RuleRight::class, 'name' => ['LIKE', $like]]));
    }

    /**
     * Applique une règle seule, comme le moteur de GLPI à la synchronisation d'un utilisateur LDAP.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function applyRule(int $ruleId, array $input): array
    {
        $rule = new RuleRight();
        $this->assertTrue($rule->getRuleWithCriteriasAndActions($ruleId, true, true));
        $output = [];
        $params = [];
        $rule->process($input, $output, $params);

        return $output;
    }

    /**
     * Arbre fictif : une société (nœud), deux sites (feuilles). Seules les feuilles reçoivent une
     * règle, avec un groupe dont les espaces deviennent des soulignés.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: int, 3: string, 4: string}
     */
    private function buildTree(): array
    {
        $company = 'PHPUnit Societe ' . $this->suffix;
        $siteA = 'PHPUnit Site Nord ' . $this->suffix;
        $siteB = 'PHPUnit Site Sud ' . $this->suffix;
        $companyId = $this->entity($company);
        $siteAId = $this->entity($siteA, $companyId);
        $siteBId = $this->entity($siteB, $companyId);

        $tree = [['name' => $company, 'children' => [
            ['name' => $siteA, 'children' => []],
            ['name' => $siteB, 'children' => []],
        ]]];

        return [$tree, $siteAId, $siteBId, $siteA, $siteB];
    }

    public function testDisabledOptionCreatesNoRule(): void
    {
        [$tree] = $this->buildTree();

        $this->assertSame(0, (new RuleRightBuilder())->build($this->config($tree, ['ldap_rights_enabled' => 0])));
        $this->assertSame([], $this->rulesNamed('%' . $this->suffix . '%'));
    }

    public function testTemplateWithoutEntityPlaceholderCreatesNoRule(): void
    {
        [$tree] = $this->buildTree();

        // Sans {ENTITY}, toutes les entités recevraient le même groupe : refusé.
        $this->assertSame(0, (new RuleRightBuilder())->build($this->config($tree, ['ldap_rights_group_template' => 'GRP_TOUS'])));
        $this->assertSame([], $this->rulesNamed('%' . $this->suffix . '%'));
    }

    public function testUnknownProfileCreatesNoRule(): void
    {
        [$tree] = $this->buildTree();

        $this->assertSame(0, (new RuleRightBuilder())->build($this->config($tree, ['ldap_rights_profile' => 'PHPUnit profil inexistant'])));
        $this->assertSame([], $this->rulesNamed('%' . $this->suffix . '%'));
    }

    public function testOneRulePerLeafEntityGrantingTheProfileOnThatEntityOnly(): void
    {
        [$tree, $siteAId, $siteBId, $siteA] = $this->buildTree();
        $profileId = $this->profileId(self::PROFILE);

        $this->assertSame(2, (new RuleRightBuilder())->build($this->config($tree)));

        $rules = $this->rulesNamed('%' . $siteA . '%');
        $this->assertCount(1, $rules);
        $rule = $rules[0];
        $this->assertSame(Rule::OR_MATCHING, $rule['match']);
        $this->assertSame(1, (int) $rule['is_active']);

        $group = 'GRP_' . str_replace(' ', '_', $siteA);
        $criteria = (new RuleCriteria())->find(['rules_id' => $rule['id']]);
        $this->assertCount(2, $criteria);
        foreach ($criteria as $criterion) {
            $this->assertContains($criterion['criteria'], ['_groups_id', 'memberof']);
            $this->assertSame(Rule::PATTERN_CONTAIN, (int) $criterion['condition']);
            $this->assertSame($group, $criterion['pattern']);
        }

        $actions = [];
        foreach ((new RuleAction())->find(['rules_id' => $rule['id']]) as $action) {
            $actions[$action['field']] = (int) $action['value'];
        }
        $this->assertSame([
            '_entities_id_default' => $siteAId,
            '_profiles_id_default' => $profileId,
            'entities_id' => $siteAId,
            'profiles_id' => $profileId,
        ], (static function (array $a): array {
            ksort($a);

            return $a;
        })($actions));

        // Effet réel : un membre du groupe reçoit le profil sur son site, pas sur l'autre.
        $member = $this->applyRule((int) $rule['id'], ['memberof' => ['CN=' . $group . ',OU=Groupes,DC=exemple,DC=test']]);
        $this->assertTrue($member['_rule_process'] ?? false);
        $this->assertSame($siteAId, (int) $member['entities_id']);
        $this->assertNotSame($siteBId, (int) $member['entities_id']);
        $this->assertSame($profileId, (int) $member['profiles_id']);

        $stranger = $this->applyRule((int) $rule['id'], ['memberof' => ['CN=GRP_Autre_Service,OU=Groupes,DC=exemple,DC=test']]);
        $this->assertArrayNotHasKey('_rule_process', $stranger);
        $this->assertArrayNotHasKey('profiles_id', $stranger);
    }

    public function testRebuildDoesNotDuplicateRules(): void
    {
        [$tree] = $this->buildTree();
        $config = $this->config($tree);

        (new RuleRightBuilder())->build($config);
        (new RuleRightBuilder())->build($config);

        $this->assertCount(2, $this->rulesNamed('%' . $this->suffix . '%'));
    }

    public function testFunctionRightsGrantTheProfileWithoutEntityAction(): void
    {
        $group = 'PHPUnit_Fonction_' . $this->suffix;
        $profileId = $this->profileId(self::PROFILE);

        $created = (new RuleRightBuilder())->buildFunctionRights([
            ['group' => $group, 'profile' => self::PROFILE],
            ['group' => 'PHPUnit_Ignore_' . $this->suffix, 'profile' => 'PHPUnit profil inexistant'],
        ]);

        // Le couple au profil inconnu est ignoré, pas créé avec un profil vide.
        $this->assertSame(1, $created);
        $this->assertSame([], $this->rulesNamed('%PHPUnit_Ignore_' . $this->suffix . '%'));

        $rules = $this->rulesNamed('%' . $group . '%');
        $this->assertCount(1, $rules);
        $fields = array_column((new RuleAction())->find(['rules_id' => $rules[0]['id']]), 'field');
        sort($fields);
        // Aucune action d'entité : le profil vaut sur les entités que GLPI attribue par ailleurs.
        $this->assertSame(['_profiles_id_default', 'profiles_id'], $fields);

        $member = $this->applyRule((int) $rules[0]['id'], ['memberof' => ['CN=' . $group . ',OU=Groupes,DC=exemple,DC=test']]);
        $this->assertTrue($member['_rule_process'] ?? false);
        $this->assertSame($profileId, (int) $member['profiles_id']);
        $this->assertArrayNotHasKey('entities_id', $member);

        // Idempotence.
        (new RuleRightBuilder())->buildFunctionRights([['group' => $group, 'profile' => self::PROFILE]]);
        $this->assertCount(1, $this->rulesNamed('%' . $group . '%'));
    }

    public function testNoPairsCreatesNothing(): void
    {
        $this->assertSame(0, (new RuleRightBuilder())->buildFunctionRights([]));
    }
}
