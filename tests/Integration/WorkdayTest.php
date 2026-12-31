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

use Central;
use Change;
use ChangeTask;
use Config as CoreConfig;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Search\SearchEngine;
use Group;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\Team\TeamSettings;
use GlpiPlugin\Configurationglpiauto\Workday\AssignedTickets;
use GlpiPlugin\Configurationglpiauto\Workday\DayAgenda;
use GlpiPlugin\Configurationglpiauto\Workday\RemainingTime;
use GlpiPlugin\Configurationglpiauto\Workday\WorkdaySettings;
use GlpiPlugin\Configurationglpiauto\Workday\WorkdayTab;
use PHPUnit\Framework\TestCase;
use Planning;
use PlanningExternalEvent;
use Problem;
use ProblemTask;
use Session;
use Ticket;
use TicketTask;

/**
 * Issue #348 : onglet « Ma journée » de l'accueil. Chaque test tourne dans une transaction annulée à la
 * fin ; aucune assertion sur un libellé traduit (la CI tourne en anglais et en français).
 */
final class WorkdayTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $session;

    private int $now;

    protected function setUp(): void
    {
        global $DB;

        $this->session = $_SESSION;
        // Midi : les éléments créés autour de l'heure courante restent dans la journée.
        $this->now = (int) strtotime(date('Y-m-d 12:00:00'));
        $DB->beginTransaction();
        CoreConfig::deleteConfigurationValues(WorkdaySettings::CONTEXT, array_merge(WorkdaySettings::KEYS, TeamSettings::KEYS));
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->rollBack();
        $_SESSION = $this->session;
    }

    private function date(int $offset): string
    {
        return date('Y-m-d H:i:s', $this->now + $offset);
    }

    /**
     * Ticket créé par GLPI, puis champs fixés en base (les règles métier ne doivent pas les changer).
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $actors
     */
    private function ticket(string $name, array $fields = [], ?array $actors = null): int
    {
        global $DB;

        $id = (int) (new Ticket())->add([
            'name'        => $name,
            'content'     => 'essai',
            'entities_id' => 0,
        ] + ($actors ?? ['_users_id_assign' => (int) Session::getLoginUserID()]));
        $this->assertGreaterThan(0, $id);
        $DB->update(Ticket::getTable(), $fields + ['status' => Ticket::ASSIGNED, 'urgency' => 3, 'impact' => 3], ['id' => $id]);

        return $id;
    }

    /** Nombre de lignes de la liste de GLPI ouverte par un lien de l'onglet. */
    private function listCount(string $url): int
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        return (int) SearchEngine::getData(Ticket::class, $params)['data']['totalcount'];
    }

    public function testCountsMatchTheFilteredLists(): void
    {
        $group = (int) (new Group())->add(['name' => 'Support essai', 'entities_id' => 0, 'is_assign' => 1]);
        $_SESSION['glpigroups'] = [$group];
        $before = AssignedTickets::priorities();

        $this->ticket('maintenant', ['urgency' => 5, 'impact' => 4]);
        $this->ticket('à planifier', ['urgency' => 3, 'impact' => 5]);
        $this->ticket('à déléguer', ['urgency' => 4, 'impact' => 2], ['_groups_id_assign' => $group]);
        $this->ticket('en attente', ['status' => Ticket::WAITING]);
        // Attribué à la fois à la personne et à son groupe : compté une seule fois.
        $this->ticket('plus tard', [], ['_users_id_assign' => (int) Session::getLoginUserID(), '_groups_id_assign' => $group]);
        $this->ticket('résolu', ['status' => Ticket::SOLVED, 'urgency' => 5, 'impact' => 5]);
        $this->ticket('à personne', ['urgency' => 5, 'impact' => 5], ['_users_id_assign' => 0]);

        $cells = AssignedTickets::priorities();
        foreach (['now' => 1, 'plan' => 1, 'delegate' => 1, 'later' => 2] as $key => $added) {
            $this->assertSame($before[$key]['count'] + $added, $cells[$key]['count'], $key);
            $this->assertSame($cells[$key]['count'], $this->listCount($cells[$key]['url']), 'liste ' . $key);
            $this->assertLessThanOrEqual(AssignedTickets::PER_CELL, count($cells[$key]['tickets']));
        }
        $this->assertSame($before['later']['waiting'] + 1, $cells['later']['waiting']);
        $this->assertSame(AssignedTickets::countWaiting(), $this->listCount(AssignedTickets::waitingUrl()));
    }

    public function testWithoutAnyGroupOnlyOwnTicketsAreListed(): void
    {
        $_SESSION['glpigroups'] = [];
        $this->ticket('seul', ['urgency' => 5, 'impact' => 5]);

        $cells = AssignedTickets::priorities();
        $this->assertGreaterThanOrEqual(1, $cells['now']['count']);
        $this->assertSame($cells['now']['count'], $this->listCount($cells['now']['url']));
        $this->assertStringNotContainsString('mygroups', $cells['now']['url']);
    }

    public function testDeadlinesLeaveOutWaitingTicketsAndFollowTheNativeDate(): void
    {
        // Dates très anciennes : ces tickets passent avant ceux qui existeraient déjà.
        $late = $this->ticket('en retard', ['time_to_resolve' => '2001-01-01 10:00:00']);
        $this->ticket('en attente', ['time_to_resolve' => '2001-01-01 09:00:00', 'status' => Ticket::WAITING]);
        $this->ticket('sans échéance');
        // Le plus en retard de tous, mais attribué à personne : il ne doit pas apparaître.
        $other = $this->ticket('à personne', ['time_to_resolve' => '2000-01-01 10:00:00'], ['_users_id_assign' => 0]);

        $deadlines = AssignedTickets::deadlines($this->now, 4);
        $this->assertSame($late, $deadlines[0]['id']);
        $this->assertSame(RemainingTime::OVERDUE, $deadlines[0]['state']);
        $this->assertSame((int) strtotime('2001-01-01 10:00:00'), $deadlines[0]['due']);
        $this->assertNotContains($other, array_column($deadlines, 'id'));
        $this->assertNotContains('en attente', array_column($deadlines, 'name'));
        $this->assertNotContains('sans échéance', array_column($deadlines, 'name'));
        $this->assertLessThanOrEqual(AssignedTickets::DEADLINES, count($deadlines));
    }

    /** L'échéance affichée après une attente est celle que GLPI a repoussée, pas l'ancienne. */
    public function testDeadlineIsTheOneGlpiPostponedAfterAWait(): void
    {
        $id = $this->ticket('repris', [
            'time_to_resolve'    => '2001-01-01 10:00:00',
            'status'             => Ticket::WAITING,
            'begin_waiting_date' => date('Y-m-d H:i:s', (int) strtotime($_SESSION['glpi_currenttime']) - 7200),
        ]);
        $ticket = new Ticket();
        $this->assertTrue($ticket->update(['id' => $id, 'status' => Ticket::ASSIGNED]));
        $ticket->getFromDB($id);

        $shown = array_column(AssignedTickets::deadlines($this->now, 4), 'due', 'id');
        $this->assertGreaterThan((int) strtotime('2001-01-01 10:00:00'), $shown[$id]);
        $this->assertSame((int) strtotime($ticket->fields['time_to_resolve']), $shown[$id]);
    }

    public function testOtherEntitiesStayHidden(): void
    {
        $entity = (int) (new \Entity())->add(['name' => 'Entité essai', 'entities_id' => 0]);
        $id = $this->ticket('ailleurs', ['entities_id' => $entity, 'time_to_resolve' => '2001-01-01 10:00:00']);
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        $_SESSION['glpishowallentities'] = 0;

        $this->assertNotContains($id, array_column(AssignedTickets::deadlines($this->now, 4), 'id'));
    }

    public function testAgendaGathersTasksAndRepeatedEvents(): void
    {
        $me = (int) Session::getLoginUserID();
        $plan = fn (int $from, int $to): array => ['plan' => ['begin' => $this->date($from), 'end' => $this->date($to)], 'users_id_tech' => $me];
        $ticket = $this->ticket('Tâche de ticket');
        $change = (int) (new Change())->add(['name' => 'Tâche de changement', 'content' => 'essai', 'entities_id' => 0]);
        $problem = (int) (new Problem())->add(['name' => 'Tâche de problème', 'content' => 'essai', 'entities_id' => 0]);
        (new TicketTask())->add(['tickets_id' => $ticket, 'content' => 'essai', 'state' => Planning::DONE] + $plan(-7200, -3600));
        (new ChangeTask())->add(['changes_id' => $change, 'content' => 'essai', 'state' => Planning::TODO] + $plan(-600, 600));
        (new ProblemTask())->add(['problems_id' => $problem, 'content' => 'essai', 'state' => Planning::TODO] + $plan(3600, 7200));
        (new TicketTask())->add(['tickets_id' => $this->ticket('Demain'), 'content' => 'essai'] + $plan(DAY_TIMESTAMP, DAY_TIMESTAMP + 600));
        $week = 7 * DAY_TIMESTAMP;
        (new PlanningExternalEvent())->add([
            'name'        => 'Point hebdomadaire',
            'users_id'    => $me,
            'entities_id' => 0,
            'state'       => Planning::INFO,
            'plan'        => ['begin' => $this->date(-$week + 10800), 'end' => $this->date(-$week + 12600)],
            'rrule'       => ['freq' => 'weekly', 'interval' => 1],
        ]);

        $items = array_column(DayAgenda::today($this->now)['items'], null, 'name');
        $this->assertTrue($items['Tâche de ticket']['done']);
        $this->assertSame(DayAgenda::PAST, $items['Tâche de ticket']['moment']);
        $this->assertSame(DayAgenda::CURRENT, $items['Tâche de changement']['moment']);
        $this->assertSame(DayAgenda::NEXT, $items['Tâche de problème']['moment']);
        $this->assertSame('15:00', $items['Point hebdomadaire']['from']);
        $this->assertSame('15:30', $items['Point hebdomadaire']['to']);
        $this->assertStringNotContainsString('invisible', $items['Point hebdomadaire']['icon']);
        $this->assertArrayNotHasKey('Demain', $items);
    }

    public function testTabIsHiddenUntilEnabledAndFollowsProfilesAndRights(): void
    {
        $tab = new WorkdayTab();
        $central = new Central();
        $this->assertSame('', $tab->getTabNameForItem($central));
        $this->assertFalse(WorkdayTab::displayTabContentForItem($central));

        $profile = (int) $_SESSION['glpiactiveprofile']['id'];
        $this->assertSame(ConfigSettings::TAB_WORKDAY, ConfigSettings::save([
            'save_workday' => 1, 'workday_enabled' => 1, 'workday_blocks' => WorkdaySettings::BLOCKS, 'workday_profiles' => [$profile],
        ], []));
        $this->assertNotSame('', $tab->getTabNameForItem($central));
        $this->assertSame('', $tab->getTabNameForItem(new Ticket()));

        $settings = WorkdaySettings::get();
        $this->assertSame([], WorkdayTab::visibleBlocks(['profiles' => [$profile + 1000]] + $settings));
        $_SESSION['glpiactiveprofile'][Ticket::$rightname] = Ticket::READMY;
        $this->assertSame([WorkdaySettings::BLOCK_AGENDA], WorkdayTab::visibleBlocks($settings));
        $_SESSION['glpiactiveprofile'][Planning::$rightname] = 0;
        $this->assertSame([], WorkdayTab::visibleBlocks($settings));
        $this->assertFalse(WorkdayTab::displayTabContentForItem($central));
    }

    public function testNoCheckedBlockMeansNoTab(): void
    {
        ConfigSettings::save(['save_workday' => 1, 'workday_enabled' => 1], []);
        $this->assertSame([], WorkdaySettings::get()['blocks']);
        $this->assertSame('', (new WorkdayTab())->getTabNameForItem(new Central()));

        ConfigSettings::save(['save_workday' => 1], []);
        $this->assertFalse(WorkdaySettings::get()['enabled']);
        WorkdaySettings::uninstall();
        $this->assertSame(WorkdaySettings::BLOCKS, WorkdaySettings::get()['blocks']);
    }

    public function testContentIsEscapedAndReadableByAScreenReader(): void
    {
        $this->ticket('<img src=x onerror=alert(1)>', ['urgency' => 5, 'impact' => 5, 'priority' => 6, 'date' => '2001-01-01 08:00:00', 'time_to_resolve' => '2001-01-01 10:00:00']);
        CoreConfig::setConfigurationValues(WorkdaySettings::CONTEXT, ['workday_enabled' => 1]);

        ob_start();
        $shown = WorkdayTab::displayTabContentForItem(new Central());
        $html = (string) ob_get_clean();

        $this->assertTrue($shown);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
        $this->assertSame(1, substr_count($html, 'role="status"'));
        $this->assertStringNotContainsString('aria-live', $html);
        $this->assertSame(4, substr_count($html, 'data-cga-cell='));
        $this->assertStringContainsString('js/workday.js', $html);
    }

    /** Le nombre de requêtes ne dépend pas du nombre de tickets. */
    public function testNumberOfQueriesDoesNotGrowWithTickets(): void
    {
        $measure = function (): int {
            $before = $this->queries();
            AssignedTickets::priorities();
            AssignedTickets::deadlines($this->now, 4);
            AssignedTickets::countWaiting();

            return $this->queries() - $before;
        };
        foreach ([[5, 5], [1, 5], [5, 1], [1, 1]] as [$urgency, $impact]) {
            $this->ticket('premier', ['urgency' => $urgency, 'impact' => $impact, 'time_to_resolve' => $this->date(60)]);
        }
        $few = $measure();
        for ($i = 0; $i < 12; $i++) {
            $this->ticket('suivant', ['urgency' => 5, 'impact' => 5, 'time_to_resolve' => $this->date(60)]);
        }

        $this->assertSame($few, $measure());
    }

    /** Requêtes déjà envoyées par cette connexion. */
    private function queries(): int
    {
        global $DB;

        return (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
    }

    public function testSettingsTabAndGroupedBackups(): void
    {
        $this->assertLessThanOrEqual(7, count(ConfigSettings::tabs()));
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/config.html.twig', ConfigSettings::view(ConfigSettings::TAB_WORKDAY));
        $this->assertStringContainsString('name="save_workday"', $html);
        $this->assertSame(count(WorkdaySettings::BLOCKS), substr_count($html, 'name="workday_blocks[]"'));

        $view = ConfigSettings::view(ConfigSettings::TAB_BACKUP);
        $this->assertSame([false, false, true], array_column($view['sub_tabs'], 'active'));
        $this->assertSame([ConfigSettings::TAB_GENERAL], array_column(array_filter($view['tabs'], static fn (array $tab): bool => $tab['active']), 'key'));
        $this->assertSame(ConfigSettings::TAB_BACKUP, ConfigSettings::tab(ConfigSettings::TAB_BACKUP));
        $this->assertStringContainsString('aria-current="page"', TemplateRenderer::getInstance()->render('@configurationglpiauto/config.html.twig', $view));
    }
}
