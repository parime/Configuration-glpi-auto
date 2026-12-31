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

namespace GlpiPlugin\Configurationglpiauto\Team;

use CommonITILActor;
use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Configurationglpiauto\Workday\AssignedTickets;
use Session;
use Ticket;

/**
 * Issue #337 : badges personnels, calculés à l'affichage sur les douze derniers mois et jamais enregistrés.
 * Chacun ne voit que les siens, et ceux des collègues de ses groupes qui l'ont accepté, sans aucun nombre.
 *
 * Seuls comptent les tickets des entités actives de la personne qui regarde : le badge d'un collègue
 * n'apprend rien sur une entité interdite.
 */
final class Badges
{
    public const LASTING = 'lasting';
    public const ON_TIME = 'ontime';
    public const KNOWLEDGE = 'knowledge';

    public const PERIOD = '-12 months';

    /** Collègues affichés au plus. */
    public const COLLEAGUES = 50;

    /** @return array<string, array{label: string, icon: string, color: string, rule: string}> */
    public static function descriptions(): array
    {
        return [
            self::LASTING => [
                'label' => __('Résolu pour de bon', 'configurationglpiauto'),
                'icon'  => 'ti ti-circle-check',
                'color' => 'green',
                'rule'  => __('Tickets résolus et jamais rouverts', 'configurationglpiauto'),
            ],
            self::ON_TIME => [
                'label' => __('À l\'heure', 'configurationglpiauto'),
                'icon'  => 'ti ti-clock-check',
                'color' => 'blue',
                'rule'  => __('Tickets résolus avant leur échéance', 'configurationglpiauto'),
            ],
            self::KNOWLEDGE => [
                'label' => __('Savoir partagé', 'configurationglpiauto'),
                'icon'  => 'ti ti-book',
                'color' => 'teal',
                'rule'  => __('Articles de la base de connaissances écrits à partir d\'un ticket', 'configurationglpiauto'),
            ],
        ];
    }

    /**
     * Badges proposés à la personne connectée ? Jamais à un administrateur qui a pris l'identité d'un autre.
     *
     * @param array{challenges: bool, badges: bool, thresholds: array<string, int>, groups: list<int>} $settings
     */
    public static function isOffered(array $settings): bool
    {
        return $settings['badges']
            && array_filter($settings['thresholds']) !== []
            && Session::getCurrentInterface() === 'central'
            && !Session::isImpersonateActive()
            && AssignedTickets::canView()
            && ($settings['groups'] === [] || self::teams($settings) !== []);
    }

    /**
     * Groupes de la personne où les badges sont proposés.
     *
     * @param array{challenges: bool, badges: bool, thresholds: array<string, int>, groups: list<int>} $settings
     * @return list<int>
     */
    private static function teams(array $settings): array
    {
        $groups = Challenge::sessionGroups();

        return $settings['groups'] === [] ? $groups : array_values(array_intersect($groups, $settings['groups']));
    }

    /**
     * @param array{challenges: bool, badges: bool, thresholds: array<string, int>, groups: list<int>} $settings
     * @return array<string, mixed>
     */
    public static function view(array $settings, int $now): array
    {
        $me = (int) Session::getLoginUserID();
        $colleagues = self::sharingColleagues(self::teams($settings), $me);
        $thresholds = array_filter($settings['thresholds']);
        $counts = self::counts(array_merge([$me], array_keys($colleagues)), array_keys($thresholds), (int) strtotime(self::PERIOD, $now));
        $descriptions = array_intersect_key(self::descriptions(), $thresholds);

        $mine = [];
        foreach ($descriptions as $badge => $description) {
            $count = $counts[$badge][$me] ?? 0;
            $mine[] = $description + ['count' => $count, 'threshold' => $thresholds[$badge], 'earned' => $count >= $thresholds[$badge]];
        }
        $team = [];
        foreach ($colleagues as $userId => $name) {
            $earned = array_filter($descriptions, static fn (string $badge): bool => ($counts[$badge][$userId] ?? 0) >= $thresholds[$badge], ARRAY_FILTER_USE_KEY);
            if ($earned !== []) {
                $team[] = ['name' => $name, 'badges' => array_values($earned)];
            }
        }

        return ['mine' => $mine, 'team' => $team, 'shared' => BadgeShare::isShared($me)];
    }

    /**
     * Collègues de ces groupes qui montrent leurs badges, par ordre alphabétique.
     *
     * @param list<int> $groups
     * @return array<int, string>
     */
    private static function sharingColleagues(array $groups, int $me): array
    {
        global $DB;

        if ($groups === []) {
            return [];
        }
        $names = [];
        $rows = $DB->request([
            'SELECT'     => ['glpi_users.id'],
            'DISTINCT'   => true,
            'FROM'       => 'glpi_users',
            'INNER JOIN' => [
                'glpi_groups_users' => ['ON' => ['glpi_groups_users' => 'users_id', 'glpi_users' => 'id']],
                BadgeShare::TABLE   => ['ON' => [BadgeShare::TABLE => 'users_id', 'glpi_users' => 'id']],
            ],
            'WHERE'      => [
                'glpi_groups_users.groups_id' => $groups,
                'glpi_users.is_active'        => 1,
                'glpi_users.is_deleted'       => 0,
                'glpi_users.id'               => ['<>', $me],
            ],
            'LIMIT'      => self::COLLEAGUES,
        ]);
        foreach ($rows as $row) {
            $names[(int) $row['id']] = (string) getUserName((int) $row['id']);
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * Une requête par badge, quel que soit le nombre de personnes et de tickets.
     *
     * @param list<int> $users
     * @param list<string> $badges
     * @return array<string, array<int, int>> badge => personne => nombre
     */
    public static function counts(array $users, array $badges, int $since): array
    {
        global $DB;

        $table = Ticket::getTable();
        $counts = [];
        $tickets = [$table . '.is_deleted' => 0] + getEntitiesRestrictCriteria($table);
        foreach ($badges as $badge) {
            $request = $badge === self::KNOWLEDGE ? [
                'SELECT'  => ['glpi_knowbaseitems.users_id', 'COUNT' => 'glpi_knowbaseitems.id AS nb'],
                'FROM'    => 'glpi_knowbaseitems',
                'WHERE'   => [
                    'glpi_knowbaseitems.users_id'      => $users,
                    'glpi_knowbaseitems.date_creation' => ['>=', ChallengePeriod::sql($since)],
                    'glpi_knowbaseitems.id'            => new QuerySubQuery([
                        'SELECT' => 'knowbaseitems_id',
                        'FROM'   => 'glpi_knowbaseitems_items',
                        'WHERE'  => [
                            'itemtype' => Ticket::class,
                            'items_id' => new QuerySubQuery(['SELECT' => $table . '.id', 'FROM' => $table, 'WHERE' => $tickets]),
                        ],
                    ]),
                ],
                'GROUPBY' => 'glpi_knowbaseitems.users_id',
            ] : [
                'SELECT'     => ['glpi_tickets_users.users_id', 'COUNT DISTINCT' => $table . '.id AS nb'],
                'FROM'       => $table,
                'INNER JOIN' => ['glpi_tickets_users' => ['ON' => ['glpi_tickets_users' => 'tickets_id', $table => 'id']]],
                'WHERE'      => array_merge([
                    'glpi_tickets_users.users_id' => $users,
                    'glpi_tickets_users.type'     => CommonITILActor::ASSIGN,
                    $table . '.status'            => Indicator::solvedStatuses(),
                    $table . '.solvedate'         => ['>=', ChallengePeriod::sql($since)],
                    ['NOT' => [$table . '.id' => Indicator::duplicates()]],
                    $badge === self::LASTING
                        ? ['NOT' => [$table . '.id' => Indicator::refusedSolutions()]]
                        : [$table . '.time_to_resolve' => ['>=', new QueryExpression($DB::quoteName($table . '.solvedate'))]],
                ], $tickets),
                'GROUPBY'    => 'glpi_tickets_users.users_id',
            ];
            $counts[$badge] = [];
            foreach ($DB->request($request) as $row) {
                $counts[$badge][(int) $row['users_id']] = (int) $row['nb'];
            }
        }

        return $counts;
    }
}
