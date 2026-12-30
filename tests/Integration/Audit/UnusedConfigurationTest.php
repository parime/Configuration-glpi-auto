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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Audit;

use Calendar;
use CommonDBTM;
use Computer;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Form\Form;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\UnusedConfigurationCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\HiddenConfiguration;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\ReferenceReader;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedConfiguration;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedRules;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedTypes;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use Group;
use Group_User;
use ITILCategory;
use PHPUnit\Framework\TestCase;
use Profile;
use Rule;
use RuleAction;
use RuleTicket;
use Session;
use SLA;
use SLM;
use SolutionTemplate;
use TaskTemplate;
use Ticket;
use TicketTemplate;

/**
 * Issue #616 : configuration inutilisée, dans un vrai GLPI. Tout est fait dans une transaction annulée
 * à la fin : la base de test ne garde rien.
 */
final class UnusedConfigurationTest extends TestCase
{
    private const OLD = '2015-03-01 10:00:00';

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        global $DB;

        $this->session = $_SESSION;
        $DB->beginTransaction();
        Session::changeActiveEntities('all');
        // Rien de déjà présent ne doit empêcher de conclure ; un vieux ticket prouve l'historique.
        $DB->update('glpi_entities', ['autopurge_delay' => Entity::CONFIG_NEVER], ['id' => ['>=', 0]]);
        $DB->update('glpi_rules', ['is_active' => 0, 'date_mod' => date('Y-m-d H:i:s')], ['id' => ['>=', 0]]);
        $this->ticket([], self::OLD);
        $this->settings(12);
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->rollBack();
        $_SESSION = $this->session;
        Session::changeActiveEntities('all');
        UnusedConfiguration::reset();
        $config = Config::getConfig();
        $config->getFromDB($config->getID());
    }

    /** @param array<string, string> $exceptions */
    private function settings(int $months, array $exceptions = []): void
    {
        ConfigSettings::save(['save_unused' => 1, 'audit_unused_months' => $months, 'audit_unused_exceptions' => $exceptions], []);
    }

    /**
     * @param class-string<CommonDBTM> $class
     * @param array<string, mixed>     $input
     */
    private function add(string $class, array $input, ?string $created = self::OLD): int
    {
        global $DB;

        $id = (int) (new $class())->add($input + ['name' => 'cga616-' . bin2hex(random_bytes(4)), 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $id);
        if ($created !== null && $DB->fieldExists($class::getTable(), 'date_creation')) {
            $DB->update($class::getTable(), ['date_creation' => $created], ['id' => $id]);
        }

        return $id;
    }

    /** @param array<string, mixed> $values */
    private function ticket(array $values, ?string $date = null): int
    {
        global $DB;

        $id = (int) (new Ticket())->add(['name' => 'cga616', 'content' => 'cga616', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $DB->update('glpi_tickets', $values + ['date_creation' => $date ?? date('Y-m-d H:i:s')], ['id' => $id]);

        return $id;
    }

    /** « unused », « doubtful » ou « kept ». */
    private function state(string $key, int $id): string
    {
        foreach (UnusedConfiguration::view()['lists'] as $list) {
            if ($list['key'] !== $key) {
                continue;
            }
            $this->assertSame(0, $list['more'], 'trop d\'éléments dans la base de test pour ce contrôle');
            foreach ($list['items'] as $item) {
                if (str_ends_with($item['url'], '?id=' . $id)) {
                    $this->assertNotSame('', $item['why']);

                    return $item['sure'] ? 'unused' : 'doubtful';
                }
            }
        }

        return 'kept';
    }

    /** @return array<string, mixed> */
    private function row(string $key): array
    {
        return array_column(UnusedConfiguration::rows(), null, 'key')[$key];
    }

    public function testCategoriesAreJudgedOnTicketsAndOnWhatCitesThem(): void
    {
        global $DB;

        $dead     = $this->add(ITILCategory::class, ['is_incident' => 1, 'is_request' => 1]);
        $recent   = $this->add(ITILCategory::class, ['is_incident' => 1], null);
        $hidden   = $this->add(ITILCategory::class, ['is_incident' => 0, 'is_request' => 0]);
        $active   = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $former   = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $imported = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $undated  = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $ruled    = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $preset   = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $asked    = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $parent   = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $child    = $this->add(ITILCategory::class, ['is_incident' => 1, 'itilcategories_id' => $parent]);
        $branch   = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $leaf     = $this->add(ITILCategory::class, ['is_incident' => 1, 'itilcategories_id' => $branch]);

        $this->ticket(['itilcategories_id' => $active]);
        $this->ticket(['itilcategories_id' => $child]);
        $this->ticket(['itilcategories_id' => $former], self::OLD);
        // Dernière ligne ajoutée ancienne (import), mais un ticket récent existe.
        $this->ticket(['itilcategories_id' => $imported]);
        $this->ticket(['itilcategories_id' => $imported], self::OLD);
        $DB->update('glpi_tickets', ['date_creation' => null], ['id' => $this->ticket(['itilcategories_id' => $undated])]);

        $rule = $this->add(RuleTicket::class, ['sub_type' => 'RuleTicket', 'match' => 'AND', 'is_active' => 1, 'condition' => 1]);
        (new RuleAction())->add(['rules_id' => $rule, 'action_type' => 'assign', 'field' => 'itilcategories_id', 'value' => $ruled]);
        $template = $this->add(TicketTemplate::class, []);
        $field = (int) array_search('itilcategories_id', TicketTemplate::getAllowedFields(true, true), true);
        $this->assertGreaterThan(0, $field);
        $DB->insert('glpi_tickettemplatepredefinedfields', ['tickettemplates_id' => $template, 'num' => $field, 'value' => $preset]);
        $form = $this->add(Form::class, []);
        $DB->insert('glpi_forms_destinations_formdestinations', [
            'forms_forms_id' => $form, 'itemtype' => 'Glpi\\Form\\Destination\\FormDestinationTicket', 'name' => 'cga616',
            'config' => json_encode(['category' => ['specific_itilcategory_id' => $asked]]), 'conditions' => '[]', 'creation_strategy' => 'always_created',
        ]);
        UnusedConfiguration::reset();

        foreach (['dead' => $dead, 'former' => $former, 'branch' => $branch, 'leaf' => $leaf] as $name => $id) {
            $this->assertSame('unused', $this->state('unused_categories', $id), $name);
        }
        foreach (['recent' => $recent, 'hidden' => $hidden, 'active' => $active, 'imported' => $imported, 'undated' => $undated, 'ruled' => $ruled, 'preset' => $preset, 'asked' => $asked, 'parent' => $parent, 'child' => $child] as $name => $id) {
            $this->assertSame('kept', $this->state('unused_categories', $id), $name);
        }
        $this->assertSame('warning', $this->row('unused_categories')['status']);
    }

    public function testMissingProofGivesToCheck(): void
    {
        global $DB;

        $category = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $this->assertSame('unused', $this->state('unused_categories', $category));

        // Une règle active choisit la catégorie d'après un texte.
        $rule = $this->add(RuleTicket::class, ['sub_type' => 'RuleTicket', 'match' => 'AND', 'is_active' => 1, 'condition' => 1]);
        $action = (int) (new RuleAction())->add(['rules_id' => $rule, 'action_type' => 'regex_result', 'field' => '_affect_itilcategory_by_code', 'value' => '#0']);
        UnusedConfiguration::reset();
        $this->assertSame('doubtful', $this->state('unused_categories', $category));
        $DB->delete('glpi_ruleactions', ['id' => $action]);

        // Tickets fermés supprimés automatiquement avant la fin de la période.
        $DB->update('glpi_entities', ['autopurge_delay' => 30], ['id' => 0]);
        UnusedConfiguration::reset();
        $this->assertSame('doubtful', $this->state('unused_categories', $category));
        $DB->update('glpi_entities', ['autopurge_delay' => Entity::CONFIG_NEVER], ['id' => 0]);

        // Historique plus court que la période.
        $DB->update('glpi_tickets', ['date_creation' => date('Y-m-d H:i:s')], ['id' => ['>=', 0]]);
        UnusedConfiguration::reset();
        $this->assertSame('doubtful', $this->state('unused_categories', $category));
        $this->assertSame('info', $this->row('unused_categories')['status']);
    }

    public function testGroups(): void
    {
        global $DB;

        $empty   = $this->add(Group::class, ['is_assign' => 1]);
        $former  = $this->add(Group::class, ['is_assign' => 1]);
        $busy    = $this->add(Group::class, ['is_assign' => 1]);
        $idle    = $this->add(Group::class, ['is_assign' => 1]);
        $manager = $this->add(Group::class, ['is_assign' => 0]);
        $synced  = $this->add(Group::class, ['is_assign' => 1, 'ldap_group_dn' => 'cn=demo,dc=example,dc=org']);
        $notified = $this->add(Group::class, ['is_assign' => 1]);
        foreach ([$idle, $manager] as $id) {
            $this->assertNotFalse((new Group_User())->add(['groups_id' => $id, 'users_id' => Session::getLoginUserID()]));
        }
        $DB->insert('glpi_groups_tickets', ['tickets_id' => $this->ticket([], self::OLD), 'groups_id' => $former, 'type' => 2]);
        $DB->insert('glpi_groups_tickets', ['tickets_id' => $this->ticket([]), 'groups_id' => $busy, 'type' => 2]);
        $DB->insert('glpi_notificationtargets', ['items_id' => $notified, 'type' => \Notification::GROUP_TYPE, 'notifications_id' => 1]);
        UnusedConfiguration::reset();

        $expected = [$empty => 'unused', $former => 'unused', $busy => 'kept', $idle => 'doubtful', $manager => 'kept', $synced => 'doubtful', $notified => 'kept'];
        foreach ($expected as $id => $state) {
            $this->assertSame($state, $this->state('unused_groups', $id), "groupe $id");
        }
        $items = array_column(UnusedConfiguration::view()['lists'], null, 'key')['unused_groups']['items'];
        $lasts = array_column($items, 'last', 'url');
        $this->assertSame(\Html::convDate(self::OLD), $lasts[Group::getFormURLWithID($former)]);
        $this->assertSame('', $lasts[Group::getFormURLWithID($empty)]);
    }

    public function testTemplatesAgreementsCalendarsAndProfiles(): void
    {
        global $DB;

        $calendar = $this->add(Calendar::class, []);
        $used     = $this->add(Calendar::class, []);
        $slm      = $this->add(SLM::class, ['calendars_id' => $used]);
        $sla      = $this->add(SLA::class, ['slms_id' => $slm, 'type' => SLM::TTR, 'number_time' => 4, 'definition_time' => 'hour']);
        $applied  = $this->add(SLA::class, ['slms_id' => $slm, 'type' => SLM::TTR, 'number_time' => 4, 'definition_time' => 'hour']);
        $this->ticket(['slas_id_ttr' => $applied]);
        $solution = $this->add(SolutionTemplate::class, ['content' => 'cga616']);
        $task     = $this->add(TaskTemplate::class, ['content' => 'cga616']);
        $profile  = $this->add(Profile::class, ['interface' => 'central']);
        $default  = $this->add(Profile::class, ['interface' => 'central']);
        $DB->update('glpi_profiles', ['is_default' => 1], ['id' => $default]);
        UnusedConfiguration::reset();

        $this->assertSame('unused', $this->state('unused_calendars', $calendar));
        $this->assertSame('kept', $this->state('unused_calendars', $used));
        $this->assertSame('unused', $this->state('unused_slas', $sla));
        $this->assertSame('kept', $this->state('unused_slas', $applied));
        $this->assertSame('doubtful', $this->state('unused_solution_templates', $solution));
        $this->assertSame('unused', $this->state('unused_task_templates', $task));
        $this->assertSame('unused', $this->state('unused_profiles', $profile));
        $this->assertSame('kept', $this->state('unused_profiles', $default));
        // Livrés par GLPI, sans date de création : un profil d'origine sans utilisateur est normal.
        foreach (UnusedTypes::SHIPPED[Profile::class] as $shipped) {
            $DB->update('glpi_profiles', ['date_creation' => null], ['id' => $shipped]);
        }
        $DB->update('glpi_profiles_users', ['profiles_id' => (int) $_SESSION['glpiactiveprofile']['id']], ['id' => ['>', 0]]);
        UnusedConfiguration::reset();
        foreach (UnusedTypes::SHIPPED[Profile::class] as $shipped) {
            $this->assertSame('kept', $this->state('unused_profiles', $shipped));
        }
        $this->assertSame('kept', $this->state('unused_profiles', (int) $_SESSION['glpiactiveprofile']['id']));
    }

    /** Les modèles de tickets de GLPI 11 n'ont pas de date de création : l'historique la donne. */
    public function testAgeWithoutCreationDateComesFromTheHistory(): void
    {
        global $DB;

        $new = $this->add(TicketTemplate::class, [], null);
        $old = $this->add(TicketTemplate::class, []);
        $unknown = $this->add(TicketTemplate::class, []);
        if ($DB->fieldExists('glpi_tickettemplates', 'date_creation')) {
            $DB->update('glpi_tickettemplates', ['date_creation' => null], ['id' => [$new, $old, $unknown]]);
        }
        $DB->update('glpi_logs', ['date_mod' => self::OLD], ['itemtype' => 'TicketTemplate', 'items_id' => $old]);
        $DB->delete('glpi_logs', ['itemtype' => 'TicketTemplate', 'items_id' => $unknown]);
        UnusedConfiguration::reset();

        $this->assertSame('kept', $this->state('unused_ticket_templates', $new));
        $this->assertSame('unused', $this->state('unused_ticket_templates', $old));
        $this->assertSame('doubtful', $this->state('unused_ticket_templates', $unknown));
    }

    public function testEntities(): void
    {
        global $DB;

        $empty  = $this->add(Entity::class, []);
        $parent = $this->add(Entity::class, []);
        $child  = $this->add(Entity::class, ['entities_id' => $parent]);
        $tagged = $this->add(Entity::class, []);
        $DB->update('glpi_entities', ['tag' => 'demo'], ['id' => $tagged]);
        Session::changeActiveEntities('all');
        $this->add(Computer::class, ['entities_id' => $child]);
        UnusedConfiguration::reset();

        $this->assertSame('unused', $this->state('unused_entities', $empty));
        $this->assertSame('kept', $this->state('unused_entities', $parent));
        $this->assertSame('kept', $this->state('unused_entities', $child));
        $this->assertSame('doubtful', $this->state('unused_entities', $tagged));
        $this->assertSame('kept', $this->state('unused_entities', 0));
    }

    public function testDisabledRules(): void
    {
        global $DB;

        $rules = [];
        foreach (['old' => self::OLD, 'fresh' => date('Y-m-d H:i:s'), 'undated' => null] as $name => $date) {
            $rules[$name] = $this->add(RuleTicket::class, ['sub_type' => 'RuleTicket', 'match' => 'AND', 'is_active' => 0, 'condition' => 1]);
            $DB->update('glpi_rules', ['date_mod' => $date], ['id' => $rules[$name]]);
        }
        $active = $this->add(RuleTicket::class, ['sub_type' => 'RuleTicket', 'match' => 'AND', 'is_active' => 1, 'condition' => 1]);
        $DB->update('glpi_rules', ['date_mod' => self::OLD], ['id' => $active]);
        // Règle livrée désactivée par GLPI : état normal.
        $xml = (string) file_get_contents(GLPI_ROOT . '/resources/Rules/RuleTicket.xml');
        $this->assertSame(1, preg_match('#<uuid>(?:<!\[CDATA\[)?([^<\]]+)#', $xml, $uuid));
        $shipped = $this->add(RuleTicket::class, ['sub_type' => 'RuleTicket', 'match' => 'AND', 'is_active' => 0, 'condition' => 1]);
        $DB->update('glpi_rules', ['date_mod' => self::OLD, 'uuid' => $uuid[1]], ['id' => $shipped]);
        UnusedConfiguration::reset();

        $this->assertSame('unused', $this->state(UnusedTypes::RULES, $rules['old']));
        $this->assertSame('kept', $this->state(UnusedTypes::RULES, $rules['fresh']));
        $this->assertSame('doubtful', $this->state(UnusedTypes::RULES, $rules['undated']));
        $this->assertSame('kept', $this->state(UnusedTypes::RULES, $active));
        $this->assertSame('kept', $this->state(UnusedTypes::RULES, $shipped));
    }

    public function testAPartialViewCannotConclude(): void
    {
        $this->add(Entity::class, []);
        $this->add(ITILCategory::class, ['is_incident' => 1]);
        Session::changeActiveEntities('all');
        UnusedConfiguration::reset();
        $this->assertFalse(UnusedConfiguration::limitedByRights());

        Session::changeActiveEntities(0, false);
        $this->assertTrue(UnusedConfiguration::limitedByRights());
        $this->assertSame(['unverifiable'], array_values(array_unique(array_column(UnusedConfiguration::rows(), 'status'))));
        $this->assertSame([], UnusedConfiguration::view()['lists']);
        $findings = (new UnusedConfigurationCheck())->analyze();
        $this->assertCount(1, $findings);
        $this->assertTrue($findings[0]->unverifiable);
    }

    public function testATypeThatCannotBeReadIsNotListed(): void
    {
        $this->add(ITILCategory::class, ['is_incident' => 1]);
        $this->add(Calendar::class, []);
        $_SESSION['glpiactiveprofile'][ITILCategory::$rightname] = 0;
        UnusedConfiguration::reset();

        $this->assertSame('unverifiable', $this->row('unused_categories')['status']);
        $this->assertSame('warning', $this->row('unused_calendars')['status']);
        $this->assertNotContains('unused_categories', array_column(UnusedConfiguration::view()['lists'], 'key'));
        $this->assertTrue(UnusedConfiguration::limitedByRights());
    }

    public function testSettingsExceptionsAndPage(): void
    {
        $name = 'cga616 <script>alert(1)</script>';
        $this->add(Calendar::class, ['name' => $name]);
        $this->settings(12);

        $findings = (new UnusedConfigurationCheck())->analyze();
        $this->assertContains(AuditFinding::SEVERITY_WARNING, array_column($findings, 'severity'));
        foreach ($findings as $finding) {
            $this->assertStringNotContainsString('cga616', $finding->title . $finding->description);
        }
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_unused.html.twig', ['unused' => UnusedConfiguration::view()]);
        $this->assertStringContainsString('data-control="unused_calendars" data-status="warning"', $html);
        $this->assertStringContainsString('cga616 &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);

        $this->settings(12, ['unused_calendars' => 'Calendriers <b>saisonniers</b>', 'unknown' => 'x']);
        $this->assertSame(['unused_calendars' => 'Calendriers saisonniers'], UnusedConfiguration::exceptions());
        $this->assertSame('info', $this->row('unused_calendars')['status']);

        $this->settings(0);
        $this->assertSame([], UnusedConfiguration::rows());
        $this->assertSame([], (new UnusedConfigurationCheck())->analyze());
        $this->assertFalse(UnusedConfiguration::limitedByRights());
        $this->assertContains('unused_configuration', AuditControlCatalog::notApplicable(Config::getConfig()->fields));
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_unused.html.twig', ['unused' => UnusedConfiguration::view()]);
        $this->assertStringNotContainsString('data-control', $html);

        $this->settings(9999);
        $this->assertSame(UnusedRules::MAX_MONTHS, UnusedConfiguration::months());
        $this->assertSame(UnusedRules::MAX_MONTHS, UnusedConfiguration::settingsView()['months']);
        $this->expectException(\LogicException::class);
        (new UnusedConfigurationCheck())->fix();
    }

    /** @return array<int, string> identifiant => état */
    private function journalStates(int $history): array
    {
        return array_column(HiddenConfiguration::status($this->journal($history)), 'state', 'id');
    }

    /** @return list<array{itemtype: class-string<CommonDBTM>, id: int, before: array<string, int>}> */
    private function journal(int $history): array
    {
        $entry = new ConfigHistory();
        $this->assertTrue($entry->getFromDB($history));
        $this->assertSame(1, (int) $entry->fields['is_manual']);

        return (array) HiddenConfiguration::decode((array) json_decode((string) $entry->fields['snapshot'], true));
    }

    /**
     * @param class-string<CommonDBTM> $class
     * @return array<string, int>
     */
    private function flags(string $class, int $id): array
    {
        $item = new $class();
        $this->assertTrue($item->getFromDB($id));

        return array_map(intval(...), array_intersect_key($item->fields, HiddenConfiguration::criteria($class)));
    }

    public function testHideThenRestoreCategories(): void
    {
        $dead    = $this->add(ITILCategory::class, ['is_incident' => 1, 'is_request' => 0, 'is_problem' => 1, 'is_change' => 0, 'is_helpdeskvisible' => 1]);
        $reopen  = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $gone    = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $active  = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $other   = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $before  = $this->flags(ITILCategory::class, $dead);
        UnusedConfiguration::reset();
        $this->assertSame('unused', $this->state('unused_categories', $active));
        // Sert entre l'affichage de la page et l'action : la preuve est relue, l'élément est gardé.
        $this->ticket(['itilcategories_id' => $active]);

        $done = HiddenConfiguration::hide('unused_categories', [$dead, $reopen, $gone, $active, $active, 99999999]);
        $this->assertSame(['hidden' => 3, 'refused' => 2], array_diff_key($done, ['journal' => 0]));
        $this->assertSame(0, array_sum($this->flags(ITILCategory::class, $dead)));
        $this->assertSame(1, $this->flags(ITILCategory::class, $active)['is_incident']);
        $this->assertSame(1, $this->flags(ITILCategory::class, $other)['is_incident']);
        $this->assertSame('kept', $this->state('unused_categories', $dead));
        $this->assertSame('unused', $this->state('unused_categories', $other));

        $this->assertTrue((new ITILCategory())->update(['id' => $reopen, 'is_request' => 1]));
        $this->assertTrue((new ITILCategory())->delete(['id' => $gone], true));
        $this->assertSame(
            [$dead => HiddenConfiguration::STATE_HIDDEN, $reopen => HiddenConfiguration::STATE_SHOWN, $gone => HiddenConfiguration::STATE_GONE],
            $this->journalStates($done['journal'])
        );
        $html = $this->undoPage($done['journal']);
        $this->assertStringContainsString('name="restore_hidden"', $html);
        $this->assertStringContainsString(ITILCategory::getFormURLWithID($dead), $html);

        $journal = $this->journal($done['journal']);
        $this->assertSame(['restored' => 1, 'shown' => 1, 'gone' => 1, 'denied' => 0], HiddenConfiguration::restore($journal));
        $this->assertSame($before, $this->flags(ITILCategory::class, $dead));
        // Une seconde fois : plus rien à faire.
        $this->assertSame(['restored' => 0, 'shown' => 2, 'gone' => 1, 'denied' => 0], HiddenConfiguration::restore($journal));
        $this->assertStringNotContainsString('name="restore_hidden"', $this->undoPage($done['journal']));
    }

    private function undoPage(int $history): string
    {
        return TemplateRenderer::getInstance()->render('@configurationglpiauto/hidden_items.html.twig', [
            'action' => '/undo', 'history_url' => '/history', 'item_id' => $history, 'date' => date('Y-m-d H:i:s'),
            'items' => HiddenConfiguration::status($this->journal($history)), 'can_restore' => true,
        ]);
    }

    /** Une branche se masque en plusieurs fois : un sous-élément déjà masqué ne protège pas son parent. */
    public function testAHiddenChildDoesNotKeepItsParent(): void
    {
        $parent = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $child  = $this->add(ITILCategory::class, ['is_incident' => 1, 'itilcategories_id' => $parent]);
        UnusedConfiguration::reset();
        $this->assertSame(1, HiddenConfiguration::hide('unused_categories', [$child])['hidden']);
        $this->assertSame('unused', $this->state('unused_categories', $parent));

        // Masqué, mais il sert encore : le parent est gardé.
        $this->ticket(['itilcategories_id' => $child]);
        UnusedConfiguration::reset();
        $this->assertSame('kept', $this->state('unused_categories', $parent));
    }

    public function testHideGroupsOnlyWhenProven(): void
    {
        $empty  = $this->add(Group::class, ['is_assign' => 1, 'is_requester' => 0]);
        $synced = $this->add(Group::class, ['is_assign' => 1, 'ldap_group_dn' => 'cn=demo,dc=example,dc=org']);
        $before = $this->flags(Group::class, $empty);
        $done   = HiddenConfiguration::hide('unused_groups', [$empty, $synced]);
        $this->assertSame(['hidden' => 1, 'refused' => 1], array_diff_key($done, ['journal' => 0]));
        $this->assertSame('kept', $this->state('unused_groups', $empty));
        $this->assertSame('doubtful', $this->state('unused_groups', $synced));
        $this->assertSame(1, HiddenConfiguration::restore($this->journal($done['journal']))['restored']);
        $this->assertSame($before, $this->flags(Group::class, $empty));
        $this->assertSame('unused', $this->state('unused_groups', $empty));
    }

    public function testHidingIsRefusedWithoutProofOrRight(): void
    {
        $category = $this->add(ITILCategory::class, ['is_incident' => 1]);
        $calendar = $this->add(Calendar::class, []);
        $refused  = ['hidden' => 0, 'refused' => 1, 'journal' => 0];
        $entries  = countElementsInTable(ConfigHistory::getTable());

        // Type que GLPI ne permet pas de masquer, type inconnu.
        $this->assertSame($refused, HiddenConfiguration::hide('unused_calendars', [$calendar]));
        $this->assertSame($refused, HiddenConfiguration::hide('unknown', [$category]));
        // Écart accepté par une exception justifiée.
        $this->settings(12, ['unused_categories' => 'cga616']);
        $this->assertSame($refused, HiddenConfiguration::hide('unused_categories', [$category]));
        // Contrôle désactivé.
        $this->settings(0);
        $this->assertSame($refused, HiddenConfiguration::hide('unused_categories', [$category]));
        $this->settings(12);

        // Lecture seule sur les catégories.
        $right = $_SESSION['glpiactiveprofile'][ITILCategory::$rightname];
        $_SESSION['glpiactiveprofile'][ITILCategory::$rightname] = READ;
        UnusedConfiguration::reset();
        $this->assertSame('unused', $this->state('unused_categories', $category));
        $this->assertFalse($this->list('unused_categories')['can_hide']);
        $this->assertSame($refused, HiddenConfiguration::hide('unused_categories', [$category]));
        $_SESSION['glpiactiveprofile'][ITILCategory::$rightname] = $right;

        // Vue partielle des entités.
        Session::changeActiveEntities(0, false);
        if (countElementsInTable('glpi_entities') > 1) {
            $this->assertSame($refused, HiddenConfiguration::hide('unused_categories', [$category]));
        }
        Session::changeActiveEntities('all');
        $this->assertSame($entries, countElementsInTable(ConfigHistory::getTable()));

        // Rétablir demande aussi le droit de modifier chaque élément.
        $journal = $this->journal(HiddenConfiguration::hide('unused_categories', [$category])['journal']);
        $_SESSION['glpiactiveprofile'][ITILCategory::$rightname] = 0;
        $this->assertSame(['restored' => 0, 'shown' => 0, 'gone' => 0, 'denied' => 1], HiddenConfiguration::restore($journal));
        $status = HiddenConfiguration::status($journal)[0];
        $this->assertSame(['', '', false], [$status['name'], $status['url'], $status['can_restore']]);
    }

    public function testDecodeKeepsOnlyKnownTypesAndFlags(): void
    {
        $this->assertNull(HiddenConfiguration::decode(['format' => 'configurationglpiauto-rule-import']));
        $this->assertSame(
            [['itemtype' => Group::class, 'id' => 3, 'before' => ['is_assign' => 1]]],
            HiddenConfiguration::decode(['format' => 'configurationglpiauto-hidden-items', 'items' => [
                ['itemtype' => 'User', 'id' => 2, 'before' => ['is_active' => 1]],
                'x',
                ['itemtype' => Group::class, 'id' => '3', 'before' => ['is_assign' => '1', 'entities_id' => 9]],
            ]])
        );
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function list(string $key, array $query = []): array
    {
        return array_column(UnusedConfiguration::view($query)['lists'], null, 'key')[$key] ?? [];
    }

    public function testFilterAndExport(): void
    {
        $mark     = 'cga616%' . bin2hex(random_bytes(4));
        $category = $this->add(ITILCategory::class, ['name' => $mark . 'a', 'is_incident' => 1]);
        $this->add(ITILCategory::class, ['name' => str_replace('%', '-', $mark), 'is_incident' => 1]);
        $solution = $this->add(SolutionTemplate::class, ['name' => '=' . $mark, 'content' => 'cga616']);
        UnusedConfiguration::reset();

        // Le signe % est un caractère comme un autre ; une valeur inconnue est ignorée.
        $found = UnusedConfiguration::view(['unused_text' => $mark, 'unused_state' => 'x', 'unused_type' => ['y']]);
        $this->assertSame(['type' => '', 'state' => '', 'text' => $mark], $found['filter']);
        $this->assertSame(['unused_categories' => [$category], 'unused_solution_templates' => [$solution]], array_map(
            static fn (array $items): array => array_column($items, 'id'),
            array_column($found['lists'], 'items', 'key')
        ));
        $this->assertStringContainsString('export=unused', $found['export_url']);
        $this->assertSame([], $this->list('unused_categories', ['unused_text' => $mark, 'unused_state' => 'doubtful']));
        $this->assertSame([], $this->list('unused_categories', ['unused_type' => 'unused_groups']));

        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_unused.html.twig', ['unused' => $found]);
        $this->assertStringContainsString('name="unused_ids[]" value="' . $category . '"', $html);
        $this->assertStringNotContainsString('name="unused_ids[]" value="' . $solution . '"', $html);
        $this->assertStringContainsString('name="hide_unused" value="unused_categories"', $html);

        $lines = array_map(
            static fn (string $line): array => str_getcsv($line, ';', '"', ''),
            explode("\n", trim(UnusedConfiguration::csv(['unused_text' => $mark])))
        );
        $this->assertCount(3, $lines);
        $this->assertSame([(string) $category, $mark . 'a'], [$lines[1][1], $lines[1][2]]);
        // Une cellule qui commence par « = » n'est pas une formule pour le tableur.
        $this->assertSame("'=" . $mark, $lines[2][2]);
    }

    /** Une règle que la personne ne peut pas ouvrir n'est pas nommée, mais la liste dit qu'elle manque. */
    public function testAnIncompleteExportSaysSo(): void
    {
        global $DB;

        $mark = 'cga616-' . bin2hex(random_bytes(4));
        $rule = $this->add(RuleTicket::class, ['name' => $mark, 'sub_type' => 'RuleTicket', 'match' => 'AND', 'is_active' => 0, 'condition' => 1]);
        $DB->update('glpi_rules', ['date_mod' => self::OLD], ['id' => $rule]);
        $query = ['unused_type' => UnusedTypes::RULES, 'unused_text' => $mark];
        $this->assertStringContainsString($mark, UnusedConfiguration::csv($query));

        $_SESSION['glpiactiveprofile'][RuleTicket::$rightname] = 0;
        UnusedConfiguration::reset();
        $this->assertSame(1, $this->list(UnusedTypes::RULES, $query)['closed']);
        $csv = UnusedConfiguration::csv($query);
        $this->assertStringNotContainsString($mark, $csv);
        $this->assertCount(2, explode("\n", trim($csv)));
    }

    /** Au-delà du nombre affiché, le total reste donné et la requête ne dépend pas du nombre d'éléments. */
    public function testLongListsAreCut(): void
    {
        global $DB;

        for ($i = 0; $i < UnusedRules::MAX_SHOWN + 5; $i++) {
            $DB->insert('glpi_calendars', ['name' => 'cga616-' . $i, 'entities_id' => 0, 'date_creation' => self::OLD]);
        }
        UnusedConfiguration::reset();
        $list = array_column(UnusedConfiguration::view()['lists'], null, 'key')['unused_calendars'];
        $this->assertCount(UnusedRules::MAX_SHOWN, $list['items']);
        $this->assertGreaterThanOrEqual(5, $list['more']);
        $this->assertSame(0, $list['closed']);
        $this->assertSame('', $list['confirm_url']);
        // Fiches fermées tant que le mot de passe n'est pas confirmé (GLPI 12) : un lien pour le faire.
        $view             = UnusedConfiguration::view();
        $view['lists'][0] = ['items' => [], 'closed' => 1, 'confirm_url' => '/front/group.php?cga616'] + $view['lists'][0];
        $html             = TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_unused.html.twig', ['unused' => $view]);
        $this->assertStringContainsString('href="/front/group.php?cga616"', $html);

        // Au-delà de mille identifiants, la colonne est lue sans les citer.
        $wanted = array_fill_keys(range(900001, 901500), true);
        $reader = new ReferenceReader($DB, UnusedTypes::classes());
        $this->assertSame([], array_intersect_key($wanted, $reader->used('glpi_slas', 'calendars_id', $wanted)));
        $this->assertSame([], $reader->usedSince('glpi_tickets', 'itilcategories_id', $wanted, self::OLD));
    }

    /**
     * Les noms de champs reconnus sont ceux du cœur installé : chaque critère ou action de règle qui
     * désigne une table regardée doit mener à cette table.
     */
    public function testRuleFieldsOfThisGlpiAreAllRecognized(): void
    {
        global $CFG_GLPI;

        $tables = array_values(UnusedTypes::classes());
        $this->assertSame(array_values(UnusedRules::TABLES), array_values(array_intersect(UnusedRules::TABLES, $tables)));
        $seen   = 0;
        $missed = [];
        foreach (array_merge($CFG_GLPI['rulecollections_types'], ['SlaLevelCollection']) as $collection) {
            if (!is_a($collection, \RuleCollection::class, true)) {
                continue;
            }
            $rule = (new $collection())->getRuleClass();
            if (!$rule instanceof Rule) {
                continue;
            }
            foreach ([$rule->getAllCriteria(), $rule->getAllActions()] as $definitions) {
                foreach ($definitions as $field => $definition) {
                    // Un critère « oui ou non » ne porte pas d'identifiant.
                    if (!is_array($definition) || !in_array($definition['table'] ?? '', $tables, true) || ($definition['type'] ?? '') === 'yesno') {
                        continue;
                    }
                    $seen++;
                    if (UnusedRules::tableForField((string) $field) !== $definition['table']) {
                        $missed[] = $rule::class . ' ' . $field;
                    }
                }
            }
        }
        $this->assertSame([], $missed);
        $this->assertGreaterThan(20, $seen);
    }

    /** Chaque clé étrangère déclarée par GLPI vers un type regardé est lue ou volontairement écartée. */
    public function testRelationsOfThisGlpiAreAllRead(): void
    {
        global $DB;

        $reader    = new ReferenceReader($DB, UnusedTypes::classes());
        $relations = getDbRelations();
        foreach (UnusedTypes::all() as $type) {
            $table = $type['class']::getTable();
            $read  = array_map(static fn (array $pair): string => implode('.', $pair), $reader->columnsTo($table, $type['ignored']));
            foreach ($relations[$table] ?? [] as $from => $columns) {
                $from = ltrim((string) $from, '_');
                foreach ((array) $columns as $column) {
                    if (!is_string($column) || $from === $table || in_array($from, $type['ignored'], true) || !$DB->fieldExists($from, $column)) {
                        continue;
                    }
                    $this->assertContains("$from.$column", $read, $table);
                }
            }
        }
    }
}
