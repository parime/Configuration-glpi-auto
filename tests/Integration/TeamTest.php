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
use CommonITILActor;
use CommonITILObject_CommonITILObject;
use CommonITILValidation;
use Config as CoreConfig;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use Group;
use Group_User;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\Team\Badges;
use GlpiPlugin\Configurationglpiauto\Team\BadgeShare;
use GlpiPlugin\Configurationglpiauto\Team\Challenge;
use GlpiPlugin\Configurationglpiauto\Team\ChallengeBoard;
use GlpiPlugin\Configurationglpiauto\Team\ChallengeCron;
use GlpiPlugin\Configurationglpiauto\Team\ChallengeForm;
use GlpiPlugin\Configurationglpiauto\Team\Indicator;
use GlpiPlugin\Configurationglpiauto\Team\TeamSettings;
use GlpiPlugin\Configurationglpiauto\Workday\WorkdaySettings;
use GlpiPlugin\Configurationglpiauto\Workday\WorkdayTab;
use KnowbaseItem;
use KnowbaseItem_Item;
use PHPUnit\Framework\TestCase;
use Session;
use Ticket;
use User;

/**
 * Issue #337 : défis d'équipe et badges personnels. Transaction annulée à la fin de chaque test ; aucune
 * assertion sur un libellé traduit.
 */
final class TeamTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $session;

    private int $group;

    /** @var list<int> */
    private array $members = [];

    protected function setUp(): void
    {
        global $DB, $GLPI_CACHE;

        $this->session = $_SESSION;
        // Arborescence des entités relue : des tests précédents en ont créé, puis annulé.
        $GLPI_CACHE->clear();
        Session::changeActiveEntities('all');
        $DB->beginTransaction();
        CoreConfig::deleteConfigurationValues(TeamSettings::CONTEXT, array_merge(TeamSettings::KEYS, WorkdaySettings::KEYS));
        $DB->delete(Challenge::TABLE, ['id' => ['>', 0]]);
        $this->group = $this->newGroup('Équipe essai');
        $this->members = [];
        foreach (['un', 'deux', 'trois'] as $name) {
            $this->members[] = $this->newUser($name, $this->group);
        }
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->rollBack();
        $_SESSION = $this->session;
    }

    private function newGroup(string $name): int
    {
        return (int) (new Group())->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1, 'is_assign' => 1]);
    }

    private function newUser(string $name, int $group): int
    {
        $id = (int) (new User())->add(['name' => 'equipe-' . $name . '-' . mt_rand(), 'realname' => 'Essai ' . $name]);
        $this->assertGreaterThan(0, $id);
        (new Group_User())->add(['users_id' => $id, 'groups_id' => $group]);

        return $id;
    }

    /**
     * Ticket résolu aujourd'hui sauf champs contraires, attribué en base (aucune règle métier).
     *
     * @param array<string, mixed> $fields
     * @param list<int> $users
     */
    private function ticket(array $fields = [], array $users = [], ?int $group = null): int
    {
        global $DB;

        $id = (int) (new Ticket())->add(['name' => 'défi', 'content' => 'essai', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $DB->delete('glpi_tickets_users', ['tickets_id' => $id, 'type' => CommonITILActor::ASSIGN]);
        $DB->delete('glpi_groups_tickets', ['tickets_id' => $id, 'type' => CommonITILActor::ASSIGN]);
        $DB->update('glpi_tickets', $fields + ['status' => Ticket::SOLVED, 'solvedate' => date('Y-m-d H:i:s')], ['id' => $id]);
        foreach ($users as $user) {
            $DB->insert('glpi_tickets_users', ['tickets_id' => $id, 'users_id' => $user, 'type' => CommonITILActor::ASSIGN]);
        }
        if ($group !== null) {
            $DB->insert('glpi_groups_tickets', ['tickets_id' => $id, 'groups_id' => $group, 'type' => CommonITILActor::ASSIGN]);
        }

        return $id;
    }

    private function solution(int $ticket, int $status, ?string $date = null): void
    {
        global $DB;

        $DB->insert('glpi_itilsolutions', [
            'itemtype' => Ticket::class, 'items_id' => $ticket, 'content' => 'essai', 'status' => $status,
            'date_creation' => $date ?? date('Y-m-d H:i:s'),
        ]);
    }

    /** @param array<string, mixed> $fields */
    private function challenge(array $fields = []): Challenge
    {
        $challenge = new Challenge();
        $id = $challenge->add($fields + [
            'groups_id'    => $this->group,
            'entities_id'  => 0,
            'is_recursive' => 0,
            'indicator'    => Indicator::LASTING,
            'target'       => 90,
            'begin_date'   => date('Y-m-d', strtotime('-2 days')),
            'end_date'     => date('Y-m-d', strtotime('+2 days')),
            'min_tickets'  => 1,
            'old_days'     => 30,
        ]);
        $this->assertNotFalse($id);
        $this->assertTrue($challenge->getFromDB((int) $id));

        return $challenge;
    }

    /** Session d'un technicien qui ne règle rien, limité à ces groupes et à ces entités. */
    private function actAsTechnician(int $userId, array $groups, array $entities = [0]): void
    {
        $_SESSION['glpiID'] = $userId;
        $_SESSION['glpigroups'] = $groups;
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = "'" . implode("','", $entities) . "'";
        $_SESSION['glpishowallentities'] = 0;
        $_SESSION['glpiactiveprofile']['config'] = 0;
        $_SESSION['glpiactiveprofile'][\GlpiPlugin\Configurationglpiauto\Config::$rightname] = 0;
        $_SESSION['glpiactiveprofile'][Ticket::$rightname] = Ticket::READASSIGN;
    }

    public function testDeadlineIndicatorCountsEachTicketOnce(): void
    {
        global $DB;

        $soon = date('Y-m-d H:i:s', time() + 3600);
        $past = date('Y-m-d H:i:s', time() - 3600);
        // À l'heure, attribué à deux membres et au groupe : une seule fois.
        $this->ticket(['time_to_resolve' => $soon], [$this->members[0], $this->members[1]], $this->group);
        $this->ticket(['time_to_resolve' => $soon, 'status' => Ticket::CLOSED], [$this->members[2]]);
        $this->ticket(['time_to_resolve' => $past], [], $this->group);
        // Rien de ce qui suit ne compte.
        $this->ticket([], [], $this->group);
        $this->ticket(['time_to_resolve' => $soon], [(int) Session::getLoginUserID()]);
        $this->ticket(['time_to_resolve' => $soon, 'is_deleted' => 1], [], $this->group);
        $this->ticket(['time_to_resolve' => $past, 'status' => Ticket::ASSIGNED, 'solvedate' => null], [], $this->group);
        $this->ticket(['time_to_resolve' => $soon, 'solvedate' => date('Y-m-d H:i:s', strtotime('-5 days'))], [], $this->group);
        $duplicate = $this->ticket(['time_to_resolve' => $soon], [], $this->group);
        $DB->insert('glpi_tickets_tickets', ['tickets_id_1' => $duplicate, 'tickets_id_2' => 999999, 'link' => CommonITILObject_CommonITILObject::DUPLICATE_WITH]);

        $this->assertSame(['total' => 3, 'good' => 2, 'value' => 66.6], $this->challenge(['indicator' => Indicator::DEADLINE])->measure());
    }

    public function testMergedTicketIsNotCounted(): void
    {
        $target = $this->ticket([], [], $this->group);
        $merged = $this->ticket([], [], $this->group);
        $challenge = $this->challenge();
        $this->assertSame(2, $challenge->measure()['total']);

        $status = [];
        $this->assertTrue(Ticket::merge($target, [$merged], $status, ['full_transaction' => false, 'append_actors' => []]));
        $this->assertSame(1, $challenge->measure()['total']);
    }

    /** GLPI garde la trace d'une réouverture sur la solution : vérifié avec une vraie réouverture. */
    public function testReopenedTicketCountsAgainstTheTeamEvenWhileOpen(): void
    {
        $this->ticket([], [], $this->group);
        $id = $this->ticket([], [], $this->group);
        $this->solution($id, CommonITILValidation::WAITING);
        $challenge = $this->challenge();
        $this->assertSame(['total' => 2, 'good' => 2, 'value' => 100.0], $challenge->measure());

        $ticket = new Ticket();
        $this->assertTrue($ticket->update(['id' => $id, 'status' => Ticket::ASSIGNED]));
        $this->assertTrue($ticket->getFromDB($id));
        $this->assertNotContains((int) $ticket->fields['status'], Indicator::solvedStatuses());
        $this->assertSame(['total' => 2, 'good' => 1, 'value' => 50.0], $challenge->measure());

        // Résolu de nouveau : toujours un ticket rouvert, compté une fois.
        $this->solution($id, CommonITILValidation::ACCEPTED);
        global $DB;
        $DB->update('glpi_tickets', ['status' => Ticket::CLOSED, 'solvedate' => date('Y-m-d H:i:s')], ['id' => $id]);
        $this->assertSame(['total' => 2, 'good' => 1, 'value' => 50.0], $challenge->measure());
    }

    public function testSatisfactionUsesAnswersOfThePeriodOnFive(): void
    {
        global $DB;

        foreach ([[4.0, 'now'], [3.0, 'now'], [4.0, 'now'], [1.0, '-10 days'], [null, 'now']] as [$note, $date]) {
            $DB->insert('glpi_ticketsatisfactions', [
                'tickets_id' => $this->ticket(['status' => Ticket::CLOSED], [], $this->group),
                'date_answered' => $note === null ? null : date('Y-m-d H:i:s', strtotime($date)),
                'satisfaction_scaled_to_5' => $note,
            ]);
        }

        $this->assertSame(['total' => 3, 'good' => 0, 'value' => 3.6], $this->challenge(['indicator' => Indicator::SATISFACTION, 'target' => 4])->measure());
    }

    public function testOldTicketsAreThoseAlreadyOldOnTheFirstDay(): void
    {
        $old = ['date' => date('Y-m-d H:i:s', strtotime('-60 days'))];
        $open = ['status' => Ticket::WAITING, 'solvedate' => null];
        $this->ticket($old, [], $this->group);
        $this->ticket($old + $open, [], $this->group);
        // Trop récent le premier jour, ou déjà résolu avant.
        $this->ticket(['date' => date('Y-m-d H:i:s', strtotime('-31 days'))] + $open, [], $this->group);
        $this->ticket($old + ['solvedate' => date('Y-m-d H:i:s', strtotime('-10 days'))], [], $this->group);

        $this->assertSame(['total' => 2, 'good' => 1, 'value' => 50.0], $this->challenge(['indicator' => Indicator::OLD])->measure());
    }

    public function testNoFigureForTooFewTicketsOrMembers(): void
    {
        global $DB;

        $this->ticket([], [], $this->group);
        $this->assertNull($this->challenge(['min_tickets' => 2])->measure()['value']);
        $challenge = $this->challenge();
        $this->assertSame(100.0, $challenge->measure()['value']);
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $this->members[0]]);
        $this->assertNull($challenge->measure()['value'], 'deux membres actifs : le chiffre désignerait une personne');
    }

    public function testOtherEntitiesAreNeitherCountedNorVisible(): void
    {
        $entity = (int) (new \Entity())->add(['name' => 'Entité défi', 'entities_id' => 0]);
        $_SESSION['glpiactiveentities'] = array_merge($_SESSION['glpiactiveentities'], [$entity]);
        $this->ticket([], [], $this->group);
        $this->ticket(['entities_id' => $entity], [], $this->group);
        $local = $this->challenge();
        $wide = $this->challenge(['is_recursive' => 1]);
        $other = $this->challenge(['entities_id' => $entity]);
        $this->assertSame([1, 2, 1], [$local->measure()['total'], $wide->measure()['total'], $other->measure()['total']]);

        // Membre du groupe, limité à l'entité racine : pas de total qui compte aussi l'autre entité.
        $this->actAsTechnician($this->members[0], [$this->group]);
        $this->assertTrue((new Challenge())->can($local->getID(), READ));
        $this->assertFalse((new Challenge())->can($wide->getID(), READ));
        $this->assertFalse((new Challenge())->can($other->getID(), READ));
        $this->assertSame([$local->getID()], array_column(ChallengeBoard::view(time())['current'], 'id'));

        // Limité à l'autre entité.
        $this->actAsTechnician($this->members[0], [$this->group], [$entity]);
        $this->assertSame([$other->getID()], array_column(ChallengeBoard::view(time())['current'], 'id'));
    }

    public function testOnlyTheTeamSeesItsChallengeAndNobodyElseChangesIt(): void
    {
        $challenge = $this->challenge();
        $id = $challenge->getID();
        $this->assertTrue((new Challenge())->can($id, UPDATE));

        $this->actAsTechnician($this->members[0], [$this->group]);
        $this->assertTrue((new Challenge())->can($id, READ));
        foreach ([UPDATE, DELETE, PURGE] as $right) {
            $this->assertFalse((new Challenge())->can($id, $right));
        }
        $this->actAsTechnician($this->members[0], [$this->newGroup('Autre équipe')]);
        $this->assertFalse((new Challenge())->can($id, READ));
        $this->assertSame([], ChallengeBoard::view(time())['current']);
        $_SESSION['glpigroups'] = [];
        $this->assertSame([], ChallengeBoard::view(time())['current']);

        $_SESSION['glpigroups'] = [$this->group];
        $_SESSION['glpiactiveprofile']['interface'] = 'helpdesk';
        $this->assertFalse((new Challenge())->can($id, READ));
    }

    public function testResultIsKeptOnceTheGracePeriodIsOver(): void
    {
        $this->ticket(['solvedate' => date('Y-m-d H:i:s', strtotime('-6 days'))], [], $this->group);
        $dates = ['begin_date' => date('Y-m-d', strtotime('-9 days'))];
        $finished = $this->challenge($dates + ['end_date' => date('Y-m-d', strtotime('-5 days'))]);
        $short = $this->challenge($dates + ['end_date' => date('Y-m-d', strtotime('-5 days')), 'min_tickets' => 50]);
        $recent = $this->challenge($dates + ['end_date' => date('Y-m-d', strtotime('-1 day'))]);

        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(ChallengeCron::class, ChallengeCron::TASK_NAME));
        $this->assertArrayHasKey('description', ChallengeCron::cronInfo(ChallengeCron::TASK_NAME));
        $this->assertSame(0, ChallengeCron::cronTeamchallenges($task), 'défis désactivés : rien');
        CoreConfig::setConfigurationValues(TeamSettings::CONTEXT, ['team_challenges_enabled' => 1]);
        $this->assertSame(1, ChallengeCron::cronTeamchallenges($task));

        foreach ([[$finished, true, 100.0], [$short, true, null], [$recent, false, null]] as [$challenge, $final, $value]) {
            $challenge->getFromDB($challenge->getID());
            $this->assertSame($final, $challenge->isFinal());
            $this->assertSame($value, $challenge->fields['result_value'] === null ? null : (float) $challenge->fields['result_value']);
        }
        // Le ticket supprimé ensuite ne change plus le résultat enregistré.
        global $DB;
        $DB->update('glpi_tickets', ['is_deleted' => 1], ['name' => 'défi']);
        $this->assertSame(0, Challenge::closeFinished(time()));
        $view = ChallengeBoard::view(time());
        $history = array_column($view['history'], null, 'id');
        $this->assertTrue($history[$finished->getID()]['reached']);
        $this->assertNull($history[$short->getID()]['value']);
        $this->assertSame('provisional', array_column($view['current'], 'state', 'id')[$recent->getID()]);
    }

    /** @return array<string, mixed> */
    private function post(): array
    {
        return [
            'save_challenge' => 1,
            'groups_id'      => (string) $this->group,
            'entities_id'    => '0',
            'is_recursive'   => '1',
            'indicator'      => Indicator::OLD,
            'target'         => '75',
            'begin_date'     => date('Y-m-d'),
            'end_date'       => date('Y-m-d', strtotime('+30 days')),
            'min_tickets'    => '20',
            'old_days'       => '45',
            'name'           => '<b>Ménage</b>',
        ];
    }

    private function countChallenges(): int
    {
        return countElementsInTable(Challenge::TABLE, ['groups_id' => $this->group]);
    }

    public function testChallengeIsCreatedChangedAndDeletedFromTheSettings(): void
    {
        $this->assertSame(ConfigSettings::TAB_TEAM, ConfigSettings::save($this->post(), []));
        $challenge = new Challenge();
        $this->assertTrue($challenge->getFromDBByCrit(['groups_id' => $this->group]));
        $this->assertSame(45, (int) $challenge->fields['old_days']);

        ConfigSettings::save(['challenge_id' => (string) $challenge->getID(), 'target' => '80,5'] + $this->post(), []);
        $challenge->getFromDB($challenge->getID());
        $this->assertSame(80.5, (float) $challenge->fields['target']);
        $this->assertSame(1, $this->countChallenges());

        $_GET['challenge'] = (string) $challenge->getID();
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/config.html.twig', ConfigSettings::view(ConfigSettings::TAB_TEAM));
        unset($_GET['challenge']);
        $this->assertStringNotContainsString('<b>Ménage', $html);
        $this->assertStringContainsString('value="80.5"', $html);
        $this->assertStringContainsString('name="save_team"', $html);

        ConfigSettings::save(['delete_challenge' => (string) $challenge->getID()], []);
        $this->assertSame(0, $this->countChallenges());
        ConfigSettings::save(['delete_challenge' => (string) $challenge->getID()], []);
    }

    public function testPostedChallengeIsBounded(): void
    {
        $input = ChallengeForm::normalize([
            'name'        => str_repeat('é', 150),
            'groups_id'   => ['x'],
            'indicator'   => 'classement',
            'target'      => '87,59',
            'min_tickets' => '1',
            'old_days'    => '-3',
        ]);

        $this->assertSame(100, mb_strlen((string) $input['name']));
        $this->assertSame(0, $input['groups_id']);
        $this->assertSame('', $input['indicator']);
        $this->assertSame(87.5, $input['target']);
        $this->assertSame(5, $input['min_tickets']);
        $this->assertSame(1, $input['old_days']);
        $this->assertSame(0, $input['is_recursive']);
    }

    public function testInvalidChallengesAreRefused(): void
    {
        global $DB;

        $notAssignable = $this->newGroup('Demandeurs');
        $DB->update('glpi_groups', ['is_assign' => 0], ['id' => $notAssignable]);
        $small = $this->newGroup('Petite équipe');
        $refused = [
            ['indicator' => 'classement'],
            ['target' => '101'],
            ['indicator' => Indicator::SATISFACTION, 'target' => '5.5'],
            ['end_date' => date('Y-m-d', strtotime('-1 day')), 'begin_date' => date('Y-m-d', strtotime('-3 days'))],
            ['begin_date' => date('Y-m-d', strtotime('+40 days'))],
            ['end_date' => date('Y-m-d', strtotime('+400 days'))],
            ['begin_date' => 'demain'],
            ['groups_id' => '0'],
            ['groups_id' => (string) $notAssignable],
            ['groups_id' => (string) $small],
            ['entities_id' => '999999'],
        ];
        $before = countElementsInTable(Challenge::TABLE);
        foreach ($refused as $case) {
            ChallengeForm::handle($case + $this->post());
            $this->assertSame($before, countElementsInTable(Challenge::TABLE), (string) json_encode($case));
        }
    }

    public function testFinishedChallengeCannotBeRewritten(): void
    {
        $challenge = $this->challenge();
        $challenge->update(['id' => $challenge->getID(), 'date_result' => date('Y-m-d H:i:s')]);
        ChallengeForm::handle(['challenge_id' => (string) $challenge->getID()] + $this->post());
        $challenge->getFromDB($challenge->getID());
        $this->assertSame(90.0, (float) $challenge->fields['target']);
    }

    /** @param array<string, mixed> $values */
    private function enableBadges(array $values = []): void
    {
        CoreConfig::setConfigurationValues(TeamSettings::CONTEXT, $values + [
            'team_badges_enabled'   => 1,
            'team_badge_thresholds' => (string) json_encode([Badges::LASTING => 2, Badges::ON_TIME => 1, Badges::KNOWLEDGE => 1]),
        ]);
    }

    public function testBadgesCountOnlyTheirOwnersRecentWork(): void
    {
        global $DB;

        [$me, $other] = $this->members;
        $soon = date('Y-m-d H:i:s', time() + 3600);
        $this->ticket(['time_to_resolve' => $soon], [$me, $other]);
        $kept = $this->ticket([], [$me]);
        $reopened = $this->ticket([], [$me]);
        $this->solution($reopened, CommonITILValidation::REFUSED);
        $this->ticket(['solvedate' => date('Y-m-d H:i:s', strtotime('-13 months'))], [$me]);
        $this->ticket(['is_deleted' => 1], [$me]);
        foreach ([[$me, $kept], [$me, null], [$other, null]] as [$author, $source]) {
            $article = (int) (new KnowbaseItem())->add(['name' => 'Savoir', 'answer' => 'essai', 'users_id' => $author]);
            $DB->update('glpi_knowbaseitems', ['users_id' => $author], ['id' => $article]);
            if ($source !== null) {
                (new KnowbaseItem_Item())->add(['knowbaseitems_id' => $article, 'itemtype' => Ticket::class, 'items_id' => $source]);
            }
        }

        $counts = Badges::counts([$me, $other], [Badges::LASTING, Badges::ON_TIME, Badges::KNOWLEDGE], (int) strtotime('-12 months'));
        $this->assertSame([$me => 2, $other => 1], $counts[Badges::LASTING]);
        $this->assertSame([$me => 1, $other => 1], $counts[Badges::ON_TIME]);
        $this->assertSame([$me => 1], $counts[Badges::KNOWLEDGE]);

        // Les tickets d'une entité que l'on ne voit pas n'apprennent rien.
        $this->actAsTechnician($me, [$this->group], [999999]);
        $this->assertSame([[], [], []], array_values(Badges::counts([$me], [Badges::LASTING, Badges::ON_TIME, Badges::KNOWLEDGE], 0)));
    }

    public function testBadgesStayPrivateUntilTheirOwnerAgrees(): void
    {
        [$owner, $viewer, $third] = $this->members;
        $this->enableBadges();
        $settings = TeamSettings::get();
        $this->ticket([], [$owner]);
        $this->ticket([], [$owner]);
        $this->ticket([], [$third]);
        $stranger = $this->newUser('ailleurs', $this->newGroup('Autre équipe'));

        $this->actAsTechnician($viewer, [$this->group]);
        $this->assertSame([], Badges::view($settings, time())['team']);

        BadgeShare::set($owner, true);
        BadgeShare::set($owner, true);
        BadgeShare::set($third, true);
        $team = Badges::view($settings, time())['team'];
        $this->assertCount(1, $team, 'la troisième personne n\'a rien obtenu : elle n\'est pas citée');
        $this->assertStringContainsString('Essai un', $team[0]['name']);
        $this->assertCount(1, $team[0]['badges']);
        $this->assertArrayNotHasKey('count', $team[0]['badges'][0]);

        $this->actAsTechnician($stranger, [$this->newGroup('Encore une autre')]);
        $this->assertSame([], Badges::view($settings, time())['team']);

        $this->actAsTechnician($owner, [$this->group]);
        $this->assertTrue(Badges::view($settings, time())['shared']);
        BadgeShare::set($owner, false);
        $this->actAsTechnician($viewer, [$this->group]);
        $this->assertSame([], Badges::view($settings, time())['team']);
    }

    public function testBadgesAreOfferedToTheChosenTechniciansOnly(): void
    {
        $this->assertFalse(Badges::isOffered(TeamSettings::get()));
        $this->enableBadges(['team_badge_groups' => (string) json_encode([$this->group])]);
        $settings = TeamSettings::get();

        $this->actAsTechnician($this->members[0], [$this->group]);
        $this->assertTrue(Badges::isOffered($settings));
        $_SESSION['impersonator_id'] = 2;
        $this->assertFalse(Badges::isOffered($settings), 'un administrateur sous l\'identité d\'un autre ne voit pas ses badges');
        unset($_SESSION['impersonator_id']);
        $_SESSION['glpigroups'] = [];
        $this->assertFalse(Badges::isOffered($settings));
        $_SESSION['glpigroups'] = [$this->group];
        $_SESSION['glpiactiveprofile']['interface'] = 'helpdesk';
        $this->assertFalse(Badges::isOffered($settings));
    }

    public function testBlocksAppearInMyDayOnlyWhenEnabled(): void
    {
        CoreConfig::setConfigurationValues(WorkdaySettings::CONTEXT, ['workday_enabled' => 1, 'workday_blocks' => '[]']);
        $this->assertSame([], WorkdayTab::visibleBlocks(WorkdaySettings::get()));
        $this->assertFalse(WorkdaySettings::view()['shown']);

        ConfigSettings::save(['save_team' => 1, 'team_challenges_enabled' => 1, 'team_badges_enabled' => 1, 'team_badge_groups' => ['']], []);
        $this->assertSame([TeamSettings::BLOCK_CHALLENGES, TeamSettings::BLOCK_BADGES], WorkdayTab::visibleBlocks(WorkdaySettings::get()));
        $this->assertTrue(WorkdaySettings::view()['shown']);

        $_SESSION['glpigroups'] = [$this->group];
        $this->ticket([], [], $this->group);
        $this->challenge(['name' => '<img src=x onerror=alert(1)>']);
        $this->challenge(['begin_date' => date('Y-m-d', strtotime('+3 days')), 'end_date' => date('Y-m-d', strtotime('+9 days'))]);
        $this->challenge(['min_tickets' => 40]);
        $this->challenge(['date_result' => date('Y-m-d H:i:s'), 'result_value' => 95, 'result_total' => 40, 'result_good' => 38]);
        BadgeShare::set($this->members[0], true);
        ob_start();
        $shown = WorkdayTab::displayTabContentForItem(new Central());
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertSame(3, substr_count($html, 'data-cga-challenge='));
        $this->assertStringContainsString('data-cga-history', $html);
        $this->assertSame(3, substr_count($html, 'data-cga-badge='));
        $this->assertStringContainsString('name="share_badges" value="1"', $html);
        $this->assertStringNotContainsString('data-cga-colleague', $html);

        CoreConfig::setConfigurationValues(WorkdaySettings::CONTEXT, ['workday_enabled' => 0]);
        $this->assertSame([], WorkdayTab::visibleBlocks(WorkdaySettings::get()));
    }

    public function testGroupsOfHiddenEntitiesAreKeptWhenSaving(): void
    {
        CoreConfig::setConfigurationValues(TeamSettings::CONTEXT, ['team_badge_groups' => (string) json_encode([999999, $this->group])]);
        ChallengeForm::handle(['save_team' => 1, 'team_badge_groups' => ['']]);
        $this->assertSame([999999], TeamSettings::get()['groups']);
    }

    public function testPurgedOwnersLeaveNothingBehind(): void
    {
        BadgeShare::set($this->members[0], true);
        $this->challenge();
        $this->assertTrue((new User())->delete(['id' => $this->members[0]], true));
        $this->assertFalse(BadgeShare::isShared($this->members[0]));
        $this->assertTrue((new Group())->delete(['id' => $this->group], true));
        $this->assertSame(0, $this->countChallenges());
    }

    /** Le nombre de requêtes ne dépend ni du nombre de tickets ni du nombre de collègues. */
    public function testNumberOfQueriesDoesNotGrowWithTickets(): void
    {
        $this->enableBadges();
        $challenge = $this->challenge();
        $users = $this->members;
        $measure = function () use ($challenge, $users): int {
            $before = $this->queries();
            $challenge->measure();
            Badges::counts($users, [Badges::LASTING, Badges::ON_TIME, Badges::KNOWLEDGE], 0);

            return $this->queries() - $before;
        };
        $this->ticket([], [$users[0]]);
        $few = $measure();
        for ($i = 0; $i < 10; $i++) {
            $this->ticket([], $users, $this->group);
        }

        $this->assertSame($few, $measure());
        $this->assertLessThanOrEqual(7, $few);
    }

    /** Liens vers un défi : onglet du plugin ; la recherche de GLPI sait aussi construire le lien du nom. */
    public function testLinksOfAChallengeOpenTheSettingsTab(): void
    {
        $url = ConfigSettings::url(ConfigSettings::TAB_TEAM);
        $this->assertSame($url, Challenge::getSearchURL());
        $this->assertSame($url . '&challenge=7', Challenge::getFormURLWithID(7));

        $challenge = $this->challenge();
        $data = \Search::getDatas(Challenge::class, ['criteria' => [], 'reset' => 'reset'], [1]);
        $this->assertSame(1, $data['data']['totalcount']);
        $this->assertStringContainsString('challenge=' . $challenge->getID(), (string) json_encode($data['data']['rows']));
    }

    private function queries(): int
    {
        global $DB;

        return (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
    }
}
