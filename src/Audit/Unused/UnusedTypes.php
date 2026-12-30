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

namespace GlpiPlugin\Configurationglpiauto\Audit\Unused;

use Calendar;
use ChangeTemplate;
use Entity;
use Group;
use ITILCategory;
use ITILFollowupTemplate;
use OLA;
use ProblemTemplate;
use Profile;
use Session;
use SLA;
use SolutionTemplate;
use TaskTemplate;
use TicketTemplate;

/**
 * Issue #616 : types de configuration regardés, et ce qui leur est propre.
 *
 * @phpstan-type Type array{class: class-string<\CommonDBTM>, icon: string, ignored: list<string>, history: ?string, recorded: bool}
 */
final class UnusedTypes
{
    public const RULES = 'unused_rules';

    /**
     * Éléments créés par l'installation de GLPI 11 et 12 (install/empty_data.php), sans date de création :
     * un profil ou un calendrier d'origine jamais utilisé est un état normal.
     */
    public const SHIPPED = [
        Calendar::class        => [1],
        ChangeTemplate::class  => [1],
        ProblemTemplate::class => [1],
        Profile::class         => [1, 2, 3, 4, 5, 6, 7, 8],
        TicketTemplate::class  => [1],
    ];

    /**
     * - ignored : tables qui font partie de l'élément (champs d'un modèle, plages d'un calendrier...) ;
     * - history : table dont les lignes anciennes prouvent que la période est couverte ; null si seul
     *   l'état actuel compte (un calendrier, un profil ou une entité est cité ou ne l'est pas) ;
     * - recorded : faux si GLPI ne note nulle part l'utilisation (gabarits de solution et de suivi).
     *
     * @return array<string, Type>
     */
    public static function all(): array
    {
        return [
            'unused_categories'         => self::type(ITILCategory::class, 'ti-category', [], 'glpi_tickets'),
            'unused_groups'             => self::type(Group::class, 'ti-users-group', ['glpi_groups_users'], 'glpi_tickets'),
            'unused_ticket_templates'   => self::type(TicketTemplate::class, 'ti-template', self::templateFields('ticket'), 'glpi_tickets'),
            'unused_change_templates'   => self::type(ChangeTemplate::class, 'ti-template', self::templateFields('change'), 'glpi_changes'),
            'unused_problem_templates'  => self::type(ProblemTemplate::class, 'ti-template', self::templateFields('problem'), 'glpi_problems'),
            'unused_task_templates'     => self::type(TaskTemplate::class, 'ti-list-check', [], 'glpi_tickets'),
            'unused_solution_templates' => self::type(SolutionTemplate::class, 'ti-bulb', [], null, false),
            'unused_followup_templates' => self::type(ITILFollowupTemplate::class, 'ti-message', [], null, false),
            'unused_profiles'           => self::type(Profile::class, 'ti-user-shield', ['glpi_profilerights'], null),
            'unused_slas'               => self::type(SLA::class, 'ti-clock-check', ['glpi_slalevels'], 'glpi_tickets'),
            'unused_olas'               => self::type(OLA::class, 'ti-clock-share', ['glpi_olalevels'], 'glpi_tickets'),
            'unused_calendars'          => self::type(Calendar::class, 'ti-calendar', ['glpi_calendarsegments', 'glpi_calendars_holidays'], null),
            'unused_entities'           => self::type(Entity::class, 'ti-building', [], null),
        ];
    }

    /** @return list<string> tous les contrôles, règles comprises ; chacun accepte une exception justifiée */
    public static function keys(): array
    {
        return [...array_keys(self::all()), self::RULES];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        $labels = array_map(static fn (array $type): string => $type['class']::getTypeName(Session::getPluralNumber()), self::all());

        return $labels + [self::RULES => __('Règles désactivées', 'configurationglpiauto')];
    }

    /** @return array<string, string> type d'objet GLPI => table */
    public static function classes(): array
    {
        $classes = [];
        foreach (self::all() as $type) {
            $classes[$type['class']] = $type['class']::getTable();
        }

        return $classes;
    }

    /**
     * @param class-string<\CommonDBTM> $class
     * @param list<string>              $ignored
     * @return Type
     */
    private static function type(string $class, string $icon, array $ignored, ?string $history, bool $recorded = true): array
    {
        return ['class' => $class, 'icon' => $icon, 'ignored' => $ignored, 'history' => $history, 'recorded' => $recorded];
    }

    /** @return list<string> */
    private static function templateFields(string $itil): array
    {
        return array_map(static fn (string $kind): string => "glpi_{$itil}template{$kind}fields", ['hidden', 'mandatory', 'predefined', 'readonly']);
    }
}
