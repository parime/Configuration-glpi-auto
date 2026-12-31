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
use CommonITILObject_CommonITILObject;
use CommonITILValidation;
use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use Ticket;

/**
 * Issue #337 : indicateurs d'un défi d'équipe, tous lus dans ce que GLPI enregistre déjà.
 *
 * Périmètre commun (scope()) : tickets hors corbeille, dans les entités du défi, attribués au groupe ou à
 * l'un de ses membres actuels. Un ticket attribué à plusieurs d'entre eux n'est compté qu'une fois : les
 * attributions sont des sous-requêtes, jamais des jointures. Un ticket fusionné est mis à la corbeille par
 * GLPI (Ticket::merge()), un ticket « doublon de » un autre reçoit la solution de cet autre : ni l'un ni
 * l'autre ne compte.
 *
 * Réouverture : à chaque passage de « résolu » ou « clos » à un état non résolu, GLPI marque la dernière
 * solution « refusée » (CommonITILObject::post_updateItem()). C'est cette trace qui est lue.
 *
 * Deux requêtes au plus par défi, quel que soit le nombre de tickets.
 */
final class Indicator
{
    public const DEADLINE = 'deadline';
    public const LASTING = 'lasting';
    public const SATISFACTION = 'satisfaction';
    public const OLD = 'old';

    public const ALL = [self::DEADLINE, self::LASTING, self::SATISFACTION, self::OLD];

    /** Valeurs possibles de l'objectif : note de 1 à 5 pour la satisfaction, pourcentage sinon. */
    public static function max(string $indicator): int
    {
        return $indicator === self::SATISFACTION ? 5 : 100;
    }

    /**
     * Libellé, règle de calcul et limite de chaque indicateur, affichés tels quels.
     *
     * @return array<string, array{label: string, icon: string, rule: string, limit: string, unit: string}>
     */
    public static function descriptions(): array
    {
        $tickets = __('tickets', 'configurationglpiauto');

        return [
            self::DEADLINE => [
                'label' => __('Tickets résolus dans les délais', 'configurationglpiauto'),
                'icon'  => 'ti ti-clock-check',
                'rule'  => __('Parmi les tickets résolus pendant la période et qui ont une échéance de résolution (SLA), part de ceux résolus avant cette échéance.', 'configurationglpiauto'),
                'limit' => __('Un ticket en retard et toujours ouvert ne compte pas encore : surveillez aussi les tickets anciens.', 'configurationglpiauto'),
                'unit'  => $tickets,
            ],
            self::LASTING => [
                'label' => __('Tickets sans réouverture', 'configurationglpiauto'),
                'icon'  => 'ti ti-circle-check',
                'rule'  => __('Parmi les tickets résolus pendant la période, y compris ceux rouverts depuis, part de ceux qui n\'ont jamais été rouverts.', 'configurationglpiauto'),
                'limit' => __('Une réouverture peut venir d\'un nouveau besoin du demandeur. Un ticket résolu sans solution écrite ne garde aucune trace de réouverture.', 'configurationglpiauto'),
                'unit'  => $tickets,
            ],
            self::SATISFACTION => [
                'label' => __('Satisfaction moyenne', 'configurationglpiauto'),
                'icon'  => 'ti ti-mood-smile',
                'rule'  => __('Moyenne sur 5 des enquêtes de satisfaction auxquelles les demandeurs ont répondu pendant la période.', 'configurationglpiauto'),
                'limit' => __('Seuls certains demandeurs répondent, et la note juge aussi des choses que l\'équipe ne maîtrise pas. GLPI efface l\'enquête d\'un ticket rouvert.', 'configurationglpiauto'),
                'unit'  => __('réponses', 'configurationglpiauto'),
            ],
            self::OLD => [
                'label' => __('Tickets anciens traités', 'configurationglpiauto'),
                'icon'  => 'ti ti-archive',
                'rule'  => __('Parmi les tickets déjà ouverts depuis longtemps au premier jour du défi, part de ceux résolus pendant la période. La liste de départ est fixe : laisser vieillir un ticket ne rapporte rien.', 'configurationglpiauto'),
                'limit' => __('Certains tickets anciens attendent un tiers ou une livraison. Un ticket attribué à l\'équipe en cours de route rejoint la liste.', 'configurationglpiauto'),
                'unit'  => $tickets,
            ],
        ];
    }

    /**
     * Mesure d'un défi sur sa période.
     *
     * @param list<int> $entities
     * @return array{total: int, good: int, value: float|null} valeur arrondie au dixième inférieur, null sans ticket
     */
    public static function measure(string $indicator, int $groupId, array $entities, ChallengePeriod $period, int $oldDays): array
    {
        global $DB;

        $table = Ticket::getTable();
        $scope = self::scope($groupId, $entities);
        $during = self::between($table . '.solvedate', $period);
        $solved = [$table . '.status' => self::solvedStatuses()];

        if ($indicator === self::SATISFACTION) {
            $row = $DB->request([
                'SELECT'     => ['COUNT' => 'glpi_ticketsatisfactions.id AS nb', 'AVG' => 'glpi_ticketsatisfactions.satisfaction_scaled_to_5 AS average'],
                'FROM'       => 'glpi_ticketsatisfactions',
                'INNER JOIN' => [$table => ['ON' => ['glpi_ticketsatisfactions' => 'tickets_id', $table => 'id']]],
                'WHERE'      => [$scope, self::between('glpi_ticketsatisfactions.date_answered', $period), ['NOT' => ['glpi_ticketsatisfactions.satisfaction_scaled_to_5' => null]]],
            ])->current();
            $total = (int) ($row['nb'] ?? 0);

            return ['total' => $total, 'good' => 0, 'value' => $total > 0 ? self::floorTenth((float) $row['average']) : null];
        }

        [$base, $success] = match ($indicator) {
            self::DEADLINE => [
                [$solved, $during, ['NOT' => [$table . '.time_to_resolve' => null]]],
                [[$table . '.solvedate' => ['<=', new QueryExpression($DB::quoteName($table . '.time_to_resolve'))]]],
            ],
            self::LASTING => [
                [['OR' => [
                    ['AND' => [$solved, $during]],
                    [$table . '.id' => self::refusedSolutions($period)],
                ]]],
                [$solved, ['NOT' => [$table . '.id' => self::refusedSolutions()]]],
            ],
            // Anciens au premier jour, et pas encore résolus ce jour-là.
            default => [
                [
                    [$table . '.date' => ['<=', ChallengePeriod::sql($period->from - $oldDays * DAY_TIMESTAMP)]],
                    ['OR' => [
                        [$table . '.status' => Ticket::getNotSolvedStatusArray()],
                        [$table . '.solvedate' => ['>=', ChallengePeriod::sql($period->from)]],
                    ]],
                ],
                [$solved, $during],
            ],
        };
        $total = countElementsInTable($table, [$scope, ...$base]);
        $good = $total > 0 ? countElementsInTable($table, [$scope, ...$base, ...$success]) : 0;

        return ['total' => $total, 'good' => $good, 'value' => self::percent($good, $total)];
    }

    /** Pourcentage au dixième inférieur : 89,96 % n'atteint pas 90 %. */
    public static function percent(int $good, int $total): ?float
    {
        return $total > 0 ? intdiv($good * 1000, $total) / 10 : null;
    }

    public static function floorTenth(float $value): float
    {
        return floor($value * 10 + 1e-6) / 10;
    }

    /** @return list<int> */
    public static function solvedStatuses(): array
    {
        return array_values(array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray()));
    }

    /** Tickets marqués comme doublon d'un autre. */
    public static function duplicates(): QuerySubQuery
    {
        return new QuerySubQuery([
            'SELECT' => 'tickets_id_1',
            'FROM'   => 'glpi_tickets_tickets',
            'WHERE'  => ['link' => CommonITILObject_CommonITILObject::DUPLICATE_WITH],
        ]);
    }

    /** Tickets rouverts au moins une fois ; avec une période, ceux dont la solution refusée y a été écrite. */
    public static function refusedSolutions(?ChallengePeriod $period = null): QuerySubQuery
    {
        return new QuerySubQuery([
            'SELECT' => 'items_id',
            'FROM'   => 'glpi_itilsolutions',
            'WHERE'  => ['itemtype' => Ticket::class, 'status' => CommonITILValidation::REFUSED]
                + ($period === null ? [] : self::between('date_creation', $period)),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    private static function between(string $field, ChallengePeriod $period): array
    {
        return ['AND' => [
            [$field => ['>=', ChallengePeriod::sql($period->from)]],
            [$field => ['<', ChallengePeriod::sql($period->to)]],
        ]];
    }

    /**
     * @param list<int> $entities
     * @return array<string, mixed>
     */
    private static function scope(int $groupId, array $entities): array
    {
        $table = Ticket::getTable();

        return [
            $table . '.is_deleted'  => 0,
            // Liste vide : aucune entité, et non toutes.
            $table . '.entities_id' => $entities === [] ? [-1] : $entities,
            'NOT'                   => [$table . '.id' => self::duplicates()],
            'OR'                    => [
                [$table . '.id' => new QuerySubQuery([
                    'SELECT' => 'tickets_id',
                    'FROM'   => 'glpi_groups_tickets',
                    'WHERE'  => ['groups_id' => $groupId, 'type' => CommonITILActor::ASSIGN],
                ])],
                [$table . '.id' => new QuerySubQuery([
                    'SELECT' => 'tickets_id',
                    'FROM'   => 'glpi_tickets_users',
                    'WHERE'  => [
                        'type'     => CommonITILActor::ASSIGN,
                        'users_id' => new QuerySubQuery([
                            'SELECT' => 'users_id',
                            'FROM'   => 'glpi_groups_users',
                            'WHERE'  => ['groups_id' => $groupId],
                        ]),
                    ],
                ])],
            ],
        ];
    }
}
