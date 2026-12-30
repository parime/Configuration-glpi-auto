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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Compat\ReAuth;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImporter;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImportJournal;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImportLabels;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleStore;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleTableParser;
use Group;
use ITILCategory;
use PHPUnit\Framework\TestCase;
use Profile;
use Rule;
use RuleAction;
use RuleCriteria;
use RuleRight;
use RuleTicket;
use User;

/**
 * Issue #609 : aperçu, création et annulation d'un import de règles, avec les droits de la personne
 * connectée. Aucune assertion sur un libellé traduit. Données fictives.
 */
final class RuleImporterTest extends TestCase
{
    private string $prefix;

    /** @var array<string, mixed> */
    private array $session;

    private int $lastHistory;

    protected function setUp(): void
    {
        global $DB;

        $this->prefix = 'PHPUNIT609-' . random_int(10000, 99999) . ' ';
        $this->session = $_SESSION;
        $this->lastHistory = (int) ($DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => ConfigHistory::getTable()])->current()['last'] ?? 0);
    }

    protected function tearDown(): void
    {
        global $DB;

        $_SESSION = $this->session;
        foreach ([Rule::class, Group::class, ITILCategory::class, Profile::class, User::class, Entity::class] as $itemtype) {
            $rows = iterator_to_array($DB->request([
                'SELECT' => ['id'],
                'FROM'   => $itemtype::getTable(),
                'WHERE'  => ['name' => ['LIKE', $this->prefix . '%']],
                'ORDER'  => 'id DESC',
            ]), false);
            foreach ($rows as $row) {
                (new $itemtype())->delete(['id' => $row['id']], true);
            }
        }
        $DB->delete(ConfigHistory::getTable(), ['id' => ['>', $this->lastHistory]]);
    }

    /**
     * @return array{entities_id: int, recursive: bool, prefix: string, create_groups: bool}
     */
    private function options(bool $createGroups = false, int $entitiesId = 0, bool $recursive = true): array
    {
        return RuleImporter::options($entitiesId, $recursive, $this->prefix, $createGroups);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parse(string $type, string $csv): array
    {
        return RuleTableParser::parse($csv, $type, RuleImportLabels::criteria($type))['rows'];
    }

    /**
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool}|null $options
     * @return list<array<string, mixed>>
     */
    private function preview(string $type, string $csv, ?array $options = null): array
    {
        return RuleImporter::preview($type, $this->parse($type, $csv), $options ?? $this->options());
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function group(string $name, array $fields = []): int
    {
        return (int) (new Group())->add(['name' => $this->prefix . $name, 'entities_id' => 0, 'is_recursive' => 1] + $fields);
    }

    /** Session d'un profil limité, sur l'entité donnée seulement. */
    private function restrictSession(int $entitiesId, array $rights): void
    {
        $_SESSION['glpiactiveprofile'] = $rights + ['id' => 0, 'interface' => 'central', 'entities' => [
            ['id' => $entitiesId, 'name' => 'x', 'is_recursive' => 0],
        ]];
        $_SESSION['glpiactiveentities'] = [$entitiesId => $entitiesId];
        $_SESSION['glpiactiveentities_string'] = "'" . $entitiesId . "'";
        $_SESSION['glpiactive_entity'] = $entitiesId;
        $_SESSION['glpiparententities'] = [0 => 0];
        $_SESSION['glpishowallentities'] = 0;
    }

    public function testOperatorsMatchGlpiConstants(): void
    {
        $this->assertSame([
            'is'       => Rule::PATTERN_IS,
            'contains' => Rule::PATTERN_CONTAIN,
            'begins'   => Rule::PATTERN_BEGIN,
            'ends'     => Rule::PATTERN_END,
            'regex'    => Rule::REGEX_MATCH,
            'under'    => Rule::PATTERN_UNDER,
            'cidr'     => Rule::PATTERN_CIDR,
        ], RuleTableParser::OPERATORS);
        foreach (RuleTableParser::TYPES as $type => [$itemtype, ]) {
            $this->assertInstanceOf($itemtype, RuleStore::newRule($type));
            $this->assertArrayHasKey($type, RuleImporter::importableTypes());
            $native = (new $itemtype())->getCriterias();
            foreach (RuleImportLabels::criteria($type) as $key => $criterion) {
                $this->assertArrayHasKey($key, $native);
                $this->assertNotSame('', $criterion['label']);
            }
            $this->assertNotSame('', RuleImporter::rulesUrl($type));
        }
        $this->assertArrayHasKey('memberof', RuleImportLabels::criteria('right'));
        $this->assertSame([], RuleImportLabels::criteria('software'));
        $this->assertFalse(RuleImporter::canImport('software'));
    }

    public function testRightRulesAreCreatedInactiveAndNeverDuplicated(): void
    {
        $groupId = $this->group('Compta');
        $profileId = (int) (new Profile())->add(['name' => $this->prefix . 'Lecteur', 'interface' => 'helpdesk']);
        $entityId = (int) (new Entity())->add(['name' => $this->prefix . 'Site', 'entities_id' => 0]);
        $csv = "nom;critère;opérateur;valeur;profil;entité;sous-entités;groupe\n"
            . ";memberof;contient;GRP-COMPTA;;;;{$this->prefix}Compta\n"
            . "Lecteurs;memberof;est;GRP-LECT;{$this->prefix}Lecteur;{$this->prefix}Site;oui;\n";
        $rows = $this->preview('right', $csv);
        $this->assertSame([[], []], array_column($rows, 'errors'));
        $this->assertSame([RuleImporter::ACTION_CREATE, RuleImporter::ACTION_CREATE], array_column($rows, 'action'));
        $this->assertSame([$this->prefix . 'Lecteur' => 1], RuleImporter::grantedProfiles($rows));
        $this->assertSame(0, countElementsInTable(Rule::getTable(), ['name' => ['LIKE', $this->prefix . '%']]), 'l\'aperçu n\'écrit rien');

        $result = RuleImporter::import('right', $this->parse('right', $csv), $this->options(), false);
        $this->assertSame([2, 0, 0, []], [$result['created'], $result['unchanged'], $result['groups'], $result['errors']]);
        $this->assertGreaterThan(0, $result['journal']);

        $rule = new RuleRight();
        $this->assertTrue($rule->getFromDBByCrit(['name' => $this->prefix . 'Lecteurs']));
        $this->assertSame(0, (int) $rule->fields['is_active']);
        $this->assertSame(RuleRight::class, $rule->fields['sub_type']);
        $actions = [];
        foreach ((new RuleAction())->find(['rules_id' => $rule->getID()]) as $action) {
            $actions[$action['field']] = $action['action_type'] . ':' . $action['value'];
        }
        $this->assertEquals(['profiles_id' => "assign:$profileId", 'entities_id' => "assign:$entityId", 'is_recursive' => 'assign:1'], $actions);
        $criteria = array_values((new RuleCriteria())->find(['rules_id' => $rule->getID()]));
        $this->assertCount(1, $criteria);
        $this->assertSame(['memberof', Rule::PATTERN_IS, 'GRP-LECT'], [$criteria[0]['criteria'], (int) $criteria[0]['condition'], $criteria[0]['pattern']]);
        $this->assertSame(1, countElementsInTable(RuleAction::getTable(), ['field' => 'specific_groups_id', 'value' => $groupId]));

        // Réimport, même avec un autre préfixe : rien de nouveau.
        $other = ['prefix' => $this->prefix . 'bis '] + $this->options();
        $this->assertSame([RuleImporter::ACTION_SAME, RuleImporter::ACTION_SAME], array_column($this->preview('right', $csv, $other), 'action'));
        $again = RuleImporter::import('right', $this->parse('right', $csv), $this->options(), true);
        $this->assertSame([0, 2, 0], [$again['created'], $again['unchanged'], $again['journal']]);
        $rule->getFromDB($rule->getID());
        $this->assertSame(0, (int) $rule->fields['is_active'], 'la règle existante n\'est pas activée');

        // Même nom, autre contenu : refusé, la règle existante reste telle quelle.
        $rows = $this->preview('right', "nom;critère;valeur;groupe\nLecteurs;memberof;AUTRE;{$this->prefix}Compta\n");
        $this->assertSame(['name_taken:' . $this->prefix . 'Lecteurs'], $rows[0]['errors']);
    }

    public function testActivationIsAnExplicitChoice(): void
    {
        $this->group('Compta');
        $csv = "nom;critère;valeur;groupe\nActive;memberof;GRP;{$this->prefix}Compta\n";
        RuleImporter::import('right', $this->parse('right', $csv), $this->options(), true);
        $this->assertSame(1, countElementsInTable(Rule::getTable(), ['name' => $this->prefix . 'Active', 'is_active' => 1]));
    }

    public function testDuplicatesInsideTheTable(): void
    {
        $this->group('A');
        $this->group('B');
        $rows = $this->preview('right', "nom;critère;valeur;groupe\n"
            . "R;memberof;x;{$this->prefix}A\nS;memberof;X;{$this->prefix}A\nR;memberof;x;{$this->prefix}B\n");
        $this->assertSame([], $rows[0]['errors']);
        $this->assertSame(['duplicate_in_file:2'], $rows[1]['errors']);
        $this->assertSame(['name_in_file:2'], $rows[2]['errors']);
    }

    public function testUnknownAndAmbiguousTargetsAreRefused(): void
    {
        $parent = $this->group('Parent');
        $other = $this->group('Autre');
        $this->group('Doublon', ['groups_id' => $parent]);
        $this->group('Doublon', ['groups_id' => $other]);
        $this->group('Sans', ['is_usergroup' => 0, 'is_assign' => 0]);
        $p = $this->prefix;
        $rows = $this->preview('right', "critère;opérateur;valeur;profil;entité;groupe\n"
            . "memberof;est;a;;;{$p}Rien\nmemberof;est;b;;;{$p}Doublon\nmemberof;est;c;;;{$p}Parent > {$p}Doublon\n"
            . "memberof;est;d;;;{$p}Sans\nmemberof;est;e;{$p}Rien;;\nmemberof;est;f;;{$p}Rien;\ngroupe;est;{$p}Rien;;;{$p}Parent\n");
        $this->assertSame([
            ["group_unknown:{$p}Rien"],
            ["group_ambiguous:{$p}Doublon"],
            [],
            ["group_no_user:{$p}Sans"],
            ["profile_unknown:{$p}Rien"],
            ["entity_unknown:{$p}Rien"],
            ["group_unknown:{$p}Rien"],
        ], array_column($rows, 'errors'));
        foreach (RuleImportLabels::withMessages($rows) as $row) {
            foreach ($row['messages'] as $index => $message) {
                $this->assertNotSame($row['errors'][$index], $message);
            }
        }
        $this->assertSame(["group_no_assign:{$p}Sans"], $this->preview('ticket', "critère;valeur;groupe\ntitre;x;{$p}Sans\n")[0]['errors']);
    }

    public function testMissingGroupsAreCreatedOnlyOnRequest(): void
    {
        $p = $this->prefix;
        $csv = "critère;valeur;groupe\nmemberof;x;{$p}Neuf\nmemberof;y;{$p}Neuf\nmemberof;z;{$p}Haut > Bas\n";
        $rows = $this->preview('right', $csv, $this->options(true));
        $this->assertSame([$p . 'Neuf'], RuleImporter::newGroups($rows));
        $this->assertSame(["group_tree:{$p}Haut > Bas"], $rows[2]['errors']);

        $result = RuleImporter::import('right', $this->parse('right', $csv), $this->options(true), false);
        $this->assertSame([2, 1, []], [$result['created'], $result['groups'], $result['errors']]);
        $group = new Group();
        $this->assertTrue($group->getFromDBByCrit(['name' => $p . 'Neuf']));
        $this->assertSame(2, countElementsInTable(RuleAction::getTable(), ['field' => 'specific_groups_id', 'value' => $group->getID()]));
    }

    public function testTicketRulesUseTheChosenEntityAndApplyOnlyAtCreation(): void
    {
        $p = $this->prefix;
        $groupId = $this->group('Support');
        $categoryId = (int) (new ITILCategory())->add(['name' => $p . 'Matériel', 'entities_id' => 0, 'is_recursive' => 1]);
        $userId = (int) (new User())->add(['name' => $p . 'jdupont', '_profiles_id' => 1, '_entities_id' => 0, '_is_recursive' => 1]);
        $entityId = (int) (new Entity())->add(['name' => $p . 'Site', 'entities_id' => 0]);
        $csv = "nom;critère;opérateur;valeur;groupe\n"
            . "Cat;catégorie;sous;{$p}Matériel;{$p}Support\nDem;demandeur;est;{$p}jdupont;{$p}Support\nGrp;groupe du demandeur;contient;Compta;{$p}Support\n";
        $result = RuleImporter::import('ticket', $this->parse('ticket', $csv), $this->options(false, $entityId, false), false);
        $this->assertSame([3, []], [$result['created'], $result['errors']]);

        $rule = new RuleTicket();
        $this->assertTrue($rule->getFromDBByCrit(['name' => $p . 'Cat']));
        $this->assertSame(
            [$entityId, 0, RuleTicket::ONADD],
            [(int) $rule->fields['entities_id'], (int) $rule->fields['is_recursive'], (int) $rule->fields['condition']]
        );
        $patterns = [];
        foreach ($this->rulesNamed($p) as $id) {
            foreach ((new RuleCriteria())->find(['rules_id' => $id]) as $criterion) {
                $patterns[$criterion['criteria']] = $criterion['pattern'];
            }
            $this->assertSame(1, countElementsInTable(RuleAction::getTable(), ['rules_id' => $id, 'field' => '_groups_id_assign', 'value' => $groupId]));
        }
        $this->assertEquals([
            'itilcategories_id' => (string) $categoryId, '_users_id_requester' => (string) $userId, '_groups_id_of_requester' => 'Compta',
        ], $patterns);

        // Dans une autre entité, ce n'est pas la même règle.
        $this->assertSame(RuleImporter::ACTION_CREATE, $this->preview('ticket', $csv, $this->options())[0]['action']);
        $this->assertSame(RuleImporter::ACTION_SAME, $this->preview('ticket', $csv, $this->options(false, $entityId, false))[0]['action']);
    }

    /**
     * @return list<int>
     */
    private function rulesNamed(string $prefix): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], array_values((new Rule())->find(['name' => ['LIKE', $prefix . '%']])));
    }

    public function testInventoryRulesFindEntitiesByFullShortOrRelativeName(): void
    {
        $p = $this->prefix;
        $parent = (int) (new Entity())->add(['name' => $p . 'Client', 'entities_id' => 0]);
        $child = (int) (new Entity())->add(['name' => $p . 'Nord', 'entities_id' => $parent]);
        $_SESSION['glpiactiveentities'][$parent] = $parent;
        $_SESSION['glpiactiveentities'][$child] = $child;
        $rows = $this->preview('entity', "critère;opérateur;valeur;entité\n"
            . "adresse IP;dans le réseau;192.0.2.0/24;{$p}Client > {$p}Nord\ntag;est;NORD;{$p}Nord\n");
        $this->assertSame([[], []], array_column($rows, 'errors'));
        $this->assertSame([['entities_id' => (string) $child], ['entities_id' => (string) $child]], array_column($rows, 'assign'));
        $this->assertSame(2, RuleImporter::import('entity', $this->parse('entity', "critère;opérateur;valeur;entité\n"
            . "adresse IP;dans le réseau;192.0.2.0/24;{$p}Nord\ntag;est;NORD;{$p}Nord\n"), $this->options(), false)['created']);
    }

    /** Un import ne donne jamais plus que ce que la personne pourrait donner dans GLPI. */
    public function testProfilesAndEntitiesBeyondTheSessionAreRefused(): void
    {
        $p = $this->prefix;
        $site = (int) (new Entity())->add(['name' => $p . 'Site', 'entities_id' => 0]);
        (new Entity())->add(['name' => $p . 'Autre', 'entities_id' => 0]);
        $lines = "critère;opérateur;valeur;profil;entité;sous-entités\n"
            . "memberof;est;a;Super-Admin;{$p}Site;\n"
            . "memberof;est;b;Self-Service;{$p}Site;\n"
            . "memberof;est;c;Self-Service;{$p}Autre;\n"
            . "memberof;est;d;Self-Service;{$p}Site;oui\n"
            . "memberof;est;e;Self-Service;;\n";
        $this->restrictSession($site, ['rule_ldap' => READ | UPDATE, 'profile' => 0]);
        $rows = $this->preview('right', $lines);
        $this->assertSame([
            ['profile_forbidden:Super-Admin'],
            [],
            ["entity_unknown:{$p}Autre"],
            ["entity_recursive_forbidden:{$p}Site"],
            ['profile_needs_entity'],
        ], array_column($rows, 'errors'));
        $result = RuleImporter::import('right', $this->parse('right', $lines), $this->options(false, $site, false), true);
        $this->assertSame(1, $result['created']);
        $this->assertFalse(RuleImporter::canCreateGroups());
        $this->assertFalse($this->options(true)['create_groups']);
    }

    public function testNothingIsCreatedWithoutTheNativeRightOrTheEntity(): void
    {
        $p = $this->prefix;
        $this->group('Support');
        $site = (int) (new Entity())->add(['name' => $p . 'Site', 'entities_id' => 0]);
        $rows = $this->parse('ticket', "critère;valeur;groupe\ntitre;x;{$p}Support\n");

        $this->restrictSession($site, ['rule_ldap' => READ, 'rule_ticket' => READ]);
        $this->assertSame([], RuleImporter::importableTypes());
        $this->assertSame(0, RuleImporter::import('ticket', $rows, $this->options(false, $site, false), false)['created']);

        $this->restrictSession($site, ['rule_ticket' => READ | UPDATE, 'group' => READ]);
        $this->assertSame(['ticket'], array_keys(RuleImporter::importableTypes()));
        $this->assertFalse(RuleImporter::isScopeAllowed('ticket', $this->options()));
        $this->assertSame(0, RuleImporter::import('ticket', $rows, $this->options(), false)['created']);
        $this->assertTrue(RuleImporter::isScopeAllowed('ticket', $this->options(false, $site, false)));
        $this->assertSame(1, RuleImporter::import('ticket', $rows, $this->options(false, $site, false), false)['created']);

        // Sans droit de lecture sur les groupes, le groupe est introuvable.
        $this->restrictSession($site, ['rule_ticket' => READ | UPDATE]);
        $this->assertSame(["group_unknown:{$p}Support"], $this->preview('ticket', "critère;valeur;groupe\ntitre;y;{$p}Support\n")[0]['errors']);
    }

    public function testFingerprintChangesWithTheResult(): void
    {
        $p = $this->prefix;
        $csv = "critère;valeur;groupe\nmemberof;x;{$p}Tard\n";
        $before = RuleImporter::fingerprint('right', $this->preview('right', $csv), $this->options());
        $this->assertSame($before, RuleImporter::fingerprint('right', $this->preview('right', $csv), $this->options()));
        $this->group('Tard');
        $this->assertNotSame($before, RuleImporter::fingerprint('right', $this->preview('right', $csv), $this->options()));
    }

    public function testImportIsUndoneFromTheHistory(): void
    {
        $p = $this->prefix;
        $this->group('Support');
        $csv = "nom;critère;valeur;groupe\nA;memberof;a;{$p}Support\nB;memberof;b;{$p}Support\nC;memberof;c;{$p}Support\n";
        $result = RuleImporter::import('right', $this->parse('right', $csv), $this->options(), false);
        $history = new ConfigHistory();
        $this->assertTrue($history->getFromDB($result['journal']));
        $this->assertSame(1, (int) $history->fields['is_manual'], 'jamais purgé automatiquement');
        $journal = RuleImportJournal::decode((array) json_decode((string) $history->fields['snapshot'], true));
        $this->assertNotNull($journal);

        $rule = new RuleRight();
        $rule->getFromDBByCrit(['name' => $p . 'B']);
        (new RuleCriteria())->add(['rules_id' => $rule->getID(), 'criteria' => 'title', 'condition' => Rule::PATTERN_IS, 'pattern' => 'x']);
        $gone = new RuleRight();
        $gone->getFromDBByCrit(['name' => $p . 'C']);
        $gone->delete(['id' => $gone->getID()], true);
        $status = RuleImportJournal::status($journal);
        $this->assertSame([RuleImportJournal::STATE_PRESENT, RuleImportJournal::STATE_MODIFIED, RuleImportJournal::STATE_GONE], array_column($status, 'state'));
        $this->assertSame([$p . 'A', $p . 'B', ''], array_column($status, 'name'));

        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/rule_import_undo.html.twig', [
            'action' => '/x', 'history_url' => '/h', 'item_id' => 1, 'date' => '2026-01-02 03:04:05',
            'type_label' => '<b>', 'rules' => $status, 'can_undo' => true,
        ]);
        $this->assertStringContainsString('name="undo_rule_import"', $html);
        $this->assertStringNotContainsString('<b>', $html);

        // Sans le droit, rien n'est supprimé et les noms ne sont pas montrés.
        $full = $_SESSION;
        $this->restrictSession(0, ['rule_ldap' => 0]);
        $this->assertSame(['', '', ''], array_column(RuleImportJournal::status($journal), 'name'));
        $this->assertSame(['deleted' => 0, 'modified' => 1, 'gone' => 1, 'denied' => 1], RuleImportJournal::undo($journal));
        $_SESSION = $full;

        $this->assertSame(['deleted' => 1, 'modified' => 1, 'gone' => 1, 'denied' => 0], RuleImportJournal::undo($journal));
        $this->assertCount(1, $this->rulesNamed($p));
        $this->assertNull(RuleImportJournal::decode(['fields' => []]));
        $this->assertNull(RuleImportJournal::decode(['format' => 'configurationglpiauto-rule-import', 'type' => 'software']));
    }

    /** Le nombre de requêtes de l'aperçu ne dépend pas du nombre de lignes. */
    public function testPreviewOfAThousandLinesDoesNotQueryPerLine(): void
    {
        $p = $this->prefix;
        for ($i = 0; $i < 20; $i++) {
            $this->group('G' . $i);
        }
        $csv = "critère;opérateur;valeur;profil;entité;groupe\n";
        for ($i = 0; $i < RuleTableParser::MAX_ROWS; $i++) {
            $csv .= "memberof;contient;GRP-{$i};Self-Service;;{$p}G" . ($i % 20) . "\n";
        }
        $rows = $this->parse('right', $csv);
        $before = $this->queries();
        $rows = RuleImporter::preview('right', $rows, $this->options());
        $this->assertLessThan(40, $this->queries() - $before);
        $this->assertCount(RuleTableParser::MAX_ROWS, array_keys(array_column($rows, 'action'), RuleImporter::ACTION_CREATE, true));
    }

    private function queries(): int
    {
        global $DB;

        return (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];
    }

    /** GLPI 12 : la confirmation du mot de passe n'est appelée que si la classe la connaît. */
    public function testPasswordConfirmationIsSkippedWhenGlpiDoesNotKnowIt(): void
    {
        $this->assertFalse(ReAuth::confirmFor(self::class));
        $known = new class () {
            public static int $calls = 0;

            public static function checkReAuthenticationOrRedirect(): bool
            {
                self::$calls++;

                return true;
            }
        };
        $this->assertTrue(ReAuth::confirmFor($known::class));
        $this->assertSame(1, $known::$calls);
    }

    public function testEveryErrorHasAReadableMessage(): void
    {
        $codes = [
            'criterion_missing', 'criterion_unknown:x', 'operator_unknown:x', 'operator_not_allowed:x', 'value_missing', 'value_wildcard',
            'regex_invalid', 'regex_matches_all', 'cidr_invalid', 'target_missing', 'recursive_invalid', 'recursive_without_entity',
            'too_long:name', 'too_long:criterion', 'too_long:operator', 'too_long:value', 'too_long:profile', 'duplicate_in_file:2',
            'name_in_file:2', 'name_taken:x', 'profile_forbidden:x', 'profile_needs_entity', 'entity_recursive_forbidden:x', 'group_no_user:x',
            'group_no_assign:x', 'group_tree:x', 'category_unknown:x', 'user_ambiguous:x',
        ];
        foreach ($codes as $code) {
            $this->assertNotSame($code, RuleImportLabels::error($code));
        }
        $this->assertSame('autre', RuleImportLabels::error('autre'));
        foreach (array_keys(RuleTableParser::TYPES) as $type) {
            $this->assertNotSame($type, RuleImportLabels::shortType($type));
        }
        $this->assertSame('autre', RuleImportLabels::shortType('autre'));
        $this->assertSame('autre', RuleImportLabels::operator('autre'));
    }
}
