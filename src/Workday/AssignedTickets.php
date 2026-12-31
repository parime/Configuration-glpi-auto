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

namespace GlpiPlugin\Configurationglpiauto\Workday;

use CommonITILActor;
use Glpi\DBAL\QueryFunction;
use Glpi\DBAL\QuerySubQuery;
use Session;
use Ticket;

/**
 * Issue #348 : tickets non résolus attribués à la personne connectée ou à ses groupes, dans ses entités
 * actives. Chaque compte affiché a son lien vers la liste de tickets de GLPI, filtrée de la même façon :
 * les critères SQL et les critères de recherche sont écrits ici côte à côte.
 *
 * Règle de classement, volontairement simple et écrite à l'écran : « urgent » = urgence Haute ou Très
 * haute, « important » = impact Haut ou Très haut.
 *
 * Nombre de requêtes fixe, quel que soit le nombre de tickets : un compte groupé, une courte liste par
 * case (4) et une liste d'échéances.
 */
final class AssignedTickets
{
    /** À partir de ce niveau (4 = Haute dans l'échelle de GLPI), l'urgence ou l'impact compte. */
    public const HIGH = 4;

    /** Tickets cités dans chaque case, et échéances affichées. */
    public const PER_CELL = 3;
    public const DEADLINES = 8;

    /** Champs de recherche de Ticket (CommonITILObject::getSearchOptionsMain() et getSearchOptionsActors()). */
    private const FIELD_STATUS = 12;
    private const FIELD_URGENCY = 10;
    private const FIELD_IMPACT = 11;
    private const FIELD_TECHNICIAN = 5;
    private const FIELD_GROUP = 8;
    private const FIELD_TIME_TO_RESOLVE = 18;

    /** Les cases, dans l'ordre d'affichage : clé => [urgent, important]. */
    public const CELLS = [
        'now'      => [true, true],
        'plan'     => [false, true],
        'delegate' => [true, false],
        'later'    => [false, false],
    ];

    /** Droit de lire les tickets qui lui sont attribués (les mêmes que Ticket::canViewItem()). */
    public static function canView(): bool
    {
        return (bool) Session::haveRightsOr(Ticket::$rightname, [Ticket::READALL, Ticket::READASSIGN]);
    }

    /** Case d'un ticket. */
    public static function cell(int $urgency, int $impact): string
    {
        return (string) array_search([$urgency >= self::HIGH, $impact >= self::HIGH], self::CELLS, true);
    }

    /**
     * @return list<int>
     */
    private static function groups(): array
    {
        return array_values(array_map('intval', (array) ($_SESSION['glpigroups'] ?? [])));
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function where(): array
    {
        $table = Ticket::getTable();
        $actors = [[$table . '.id' => new QuerySubQuery([
            'SELECT' => 'tickets_id',
            'FROM'   => 'glpi_tickets_users',
            'WHERE'  => ['users_id' => (int) Session::getLoginUserID(), 'type' => CommonITILActor::ASSIGN],
        ])]];
        if (self::groups() !== []) {
            $actors[] = [$table . '.id' => new QuerySubQuery([
                'SELECT' => 'tickets_id',
                'FROM'   => 'glpi_groups_tickets',
                'WHERE'  => ['groups_id' => self::groups(), 'type' => CommonITILActor::ASSIGN],
            ])];
        }

        return [
            $table . '.is_deleted' => 0,
            $table . '.status'     => Ticket::getNotSolvedStatusArray(),
            ['OR' => $actors],
        ] + getEntitiesRestrictCriteria($table);
    }

    /**
     * Adresse de la liste des tickets de GLPI, limitée aux mêmes tickets que where().
     *
     * @param list<array<string, mixed>> $extra critères ajoutés
     */
    private static function listUrl(array $extra = []): string
    {
        $actors = [['link' => 'AND', 'field' => self::FIELD_TECHNICIAN, 'searchtype' => 'equals', 'value' => 'myself']];
        if (self::groups() !== []) {
            $actors[] = ['link' => 'OR', 'field' => self::FIELD_GROUP, 'searchtype' => 'equals', 'value' => 'mygroups'];
        }

        return Ticket::getSearchURL() . '?' . http_build_query([
            'is_deleted' => 0,
            'criteria'   => array_merge([
                ['link' => 'AND', 'field' => self::FIELD_STATUS, 'searchtype' => 'equals', 'value' => 'notold'],
                ['link' => 'AND', 'criteria' => $actors],
            ], $extra),
            'reset'      => 'reset',
        ]);
    }

    /** Liste d'une case. Valeur négative : « au moins ce niveau » dans la recherche de GLPI. */
    public static function cellUrl(string $cell): string
    {
        [$urgent, $important] = self::CELLS[$cell];

        return self::listUrl([
            ['link' => $urgent ? 'AND' : 'AND NOT', 'field' => self::FIELD_URGENCY, 'searchtype' => 'equals', 'value' => -self::HIGH],
            ['link' => $important ? 'AND' : 'AND NOT', 'field' => self::FIELD_IMPACT, 'searchtype' => 'equals', 'value' => -self::HIGH],
        ]);
    }

    /** Liste des tickets hors attente dont l'échéance est dépassée ou arrive dans ce délai. */
    public static function deadlinesUrl(int $hours): string
    {
        return self::listUrl([
            ['link' => 'AND NOT', 'field' => self::FIELD_STATUS, 'searchtype' => 'equals', 'value' => Ticket::WAITING],
            ['link' => 'AND', 'field' => self::FIELD_TIME_TO_RESOLVE, 'searchtype' => 'lessthan', 'value' => $hours . 'HOUR'],
        ]);
    }

    /** Liste des tickets en attente. */
    public static function waitingUrl(): string
    {
        return self::listUrl([
            ['link' => 'AND', 'field' => self::FIELD_STATUS, 'searchtype' => 'equals', 'value' => Ticket::WAITING],
        ]);
    }

    /**
     * Les quatre cases : nombre de tickets, dont en attente, et les premiers à prendre (priorité la plus
     * haute d'abord, puis les plus anciens).
     *
     * @return array<string, array{count: int, waiting: int, url: string, tickets: list<array<string, mixed>>}>
     */
    public static function priorities(): array
    {
        global $DB;

        $table = Ticket::getTable();
        $where = self::where();
        $cells = [];
        foreach (array_keys(self::CELLS) as $key) {
            $cells[$key] = ['count' => 0, 'waiting' => 0, 'url' => self::cellUrl($key), 'tickets' => []];
        }
        $counts = $DB->request([
            'SELECT'  => [$table . '.urgency', $table . '.impact', $table . '.status', QueryFunction::count($table . '.id', false, 'nb')],
            'FROM'    => $table,
            'WHERE'   => $where,
            'GROUPBY' => [$table . '.urgency', $table . '.impact', $table . '.status'],
        ]);
        foreach ($counts as $row) {
            $key = self::cell((int) $row['urgency'], (int) $row['impact']);
            $cells[$key]['count'] += (int) $row['nb'];
            $cells[$key]['waiting'] += (int) $row['status'] === Ticket::WAITING ? (int) $row['nb'] : 0;
        }
        foreach (self::CELLS as $key => [$urgent, $important]) {
            if ($cells[$key]['count'] === 0) {
                continue;
            }
            $rows = $DB->request([
                'SELECT' => [$table . '.id', $table . '.name', $table . '.status', $table . '.priority'],
                'FROM'   => $table,
                'WHERE'  => [
                    $table . '.urgency' => [$urgent ? '>=' : '<', self::HIGH],
                    $table . '.impact'  => [$important ? '>=' : '<', self::HIGH],
                ] + $where,
                'ORDER'  => [$table . '.priority DESC', $table . '.date ASC', $table . '.id ASC'],
                'LIMIT'  => self::PER_CELL,
            ]);
            foreach ($rows as $row) {
                $cells[$key]['tickets'][] = self::ticket($row) + ['priority' => Ticket::getPriorityName((int) $row['priority'])];
            }
        }

        return $cells;
    }

    /**
     * Prochaines échéances de résolution, la plus proche (ou la plus en retard) d'abord.
     *
     * L'échéance est celle que GLPI a enregistrée : elle tient déjà compte du calendrier du SLA et des
     * attentes passées. Pendant une attente, GLPI garde l'ancienne date et ne la recalcule qu'à la reprise
     * (CommonITILObject::pre_updateInDB()) ; sa propre liste n'affiche alors aucune échéance. Les tickets en
     * attente sont donc écartés d'ici et seulement comptés.
     *
     * @return list<array<string, mixed>>
     */
    public static function deadlines(int $now, int $alertHours): array
    {
        global $DB;

        $table = Ticket::getTable();
        $rows = $DB->request([
            'SELECT' => [$table . '.id', $table . '.name', $table . '.status', $table . '.time_to_resolve'],
            'FROM'   => $table,
            // Clés nommées seulement : une clé numérique remplacerait celle du filtre des acteurs de where().
            'WHERE'  => [
                'NOT'              => [$table . '.time_to_resolve' => null],
                $table . '.status' => array_values(array_diff(Ticket::getNotSolvedStatusArray(), [Ticket::WAITING])),
            ] + self::where(),
            'ORDER'  => [$table . '.time_to_resolve ASC', $table . '.id ASC'],
            'LIMIT'  => self::DEADLINES,
        ]);
        $deadlines = [];
        foreach ($rows as $row) {
            $due = (int) strtotime((string) $row['time_to_resolve']);
            $deadlines[] = self::ticket($row) + [
                'due'       => $due,
                'due_label' => (string) \Html::convDateTime($row['time_to_resolve']),
                'state'     => RemainingTime::state($due - $now, $alertHours),
                'remaining' => RemainingTime::describe($due - $now, RemainingTime::labels()),
            ];
        }

        return $deadlines;
    }

    /** Tickets en attente, dont GLPI a suspendu l'échéance. */
    public static function countWaiting(): int
    {
        return countElementsInTable(Ticket::getTable(), [Ticket::getTable() . '.status' => Ticket::WAITING] + self::where());
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, name: string, url: string, status: string, waiting: bool}
     */
    private static function ticket(array $row): array
    {
        $name = trim((string) $row['name']);

        return [
            'id'      => (int) $row['id'],
            'name'    => $name !== '' ? $name : __('Sans titre', 'configurationglpiauto'),
            'url'     => Ticket::getFormURLWithID((int) $row['id']),
            'status'  => (string) Ticket::getStatus((int) $row['status']),
            'waiting' => (int) $row['status'] === Ticket::WAITING,
        ];
    }
}
