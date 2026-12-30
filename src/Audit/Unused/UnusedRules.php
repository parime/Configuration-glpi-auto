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

/**
 * Issue #616 : règles du contrôle « Configuration inutilisée ». Calcul pur, sans GLPI ni base de
 * données, testable seul : ReferenceReader lit l'état réel, UnusedConfiguration met en forme.
 *
 * Règle commune : un élément cité quelque part est utilisé ; ce que GLPI ne permet pas de prouver est
 * « à vérifier », jamais « inutilisé ».
 *
 * @phpstan-type Node array{parent: int, created: ?string}
 */
final class UnusedRules
{
    /** Période regardée, en mois ; 0 : contrôle désactivé. */
    public const DEFAULT_MONTHS = 12;
    public const MAX_MONTHS     = 120;

    /** Éléments affichés par type ; le nombre total est toujours donné. */
    public const MAX_SHOWN = 50;

    /** Clé étrangère => table, pour les types contrôlés. */
    public const TABLES = [
        'itilcategories_id'        => 'glpi_itilcategories',
        'groups_id'                => 'glpi_groups',
        'tickettemplates_id'       => 'glpi_tickettemplates',
        'changetemplates_id'       => 'glpi_changetemplates',
        'problemtemplates_id'      => 'glpi_problemtemplates',
        'tasktemplates_id'         => 'glpi_tasktemplates',
        'solutiontemplates_id'     => 'glpi_solutiontemplates',
        'itilfollowuptemplates_id' => 'glpi_itilfollowuptemplates',
        'profiles_id'              => 'glpi_profiles',
        'slas_id'                  => 'glpi_slas',
        'olas_id'                  => 'glpi_olas',
        'calendars_id'             => 'glpi_calendars',
        'entities_id'              => 'glpi_entities',
    ];

    /**
     * Champs de règles et réglages de GLPI 11 et 12 dont le nom ne contient pas la clé étrangère
     * (RuleCommonITILObject, RuleRight, RuleMailCollector et RuleImportEntity ; Config).
     */
    private const FIELDS = [
        'task_template'                 => 'glpi_tasktemplates',
        'solution_template'             => 'glpi_solutiontemplates',
        'itilfollowup_template'         => 'glpi_itilfollowuptemplates',
        '_affect_itilcategory_by_code'  => 'glpi_itilcategories',
        '_affect_entity_by_dn'          => 'glpi_entities',
        '_affect_entity_by_tag'         => 'glpi_entities',
        '_affect_entity_by_domain'      => 'glpi_entities',
        '_affect_entity_by_completename' => 'glpi_entities',
        'PROFILES'                      => 'glpi_profiles',
        'UNIQUE_PROFILE'                => 'glpi_profiles',
        'lock_lockprofile_id'           => 'glpi_profiles',
    ];

    /** Clés des réglages de formulaires (classes *Config de Glpi\Form) => tables. */
    private const FORM_KEYS = [
        'specific_itilcategory_id' => ['glpi_itilcategories'],
        'template_id'              => ['glpi_tickettemplates', 'glpi_changetemplates', 'glpi_problemtemplates'],
        'tasktemplate_ids'         => ['glpi_tasktemplates'],
        'itilfollowuptemplate_ids' => ['glpi_itilfollowuptemplates'],
        'specific_entity_id'       => ['glpi_entities'],
        'group_ids'                => ['glpi_groups'],
        'groups_ids'               => ['glpi_groups'],
        'profile_ids'              => ['glpi_profiles'],
    ];

    /** Actions de règles qui choisissent l'élément d'après un texte : aucun identifiant n'est écrit. */
    public const DYNAMIC_ACTIONS = ['regex_result', 'append_regex_result'];

    /**
     * Table désignée par un champ (colonne, champ de règle, réglage), ou null. « groups_id_tech » et
     * « _groups_id_assign » désignent un groupe ; « plugin_x_groups_id » une table du plugin x.
     */
    public static function tableForField(string $field): ?string
    {
        if (isset(self::FIELDS[$field])) {
            return self::FIELDS[$field];
        }
        if (str_starts_with($field, 'plugin_')) {
            return null;
        }
        foreach (self::TABLES as $key => $table) {
            if (preg_match('/(^|_)' . $key . '(_|$)/', $field) === 1) {
                return $table;
            }
        }

        return null;
    }

    /**
     * Identifiants cités dans un réglage de formulaire (JSON décodé), par table.
     *
     * @param array<string, string> $classes type d'objet GLPI => table
     * @return array<string, array<int, true>>
     */
    public static function formReferences(mixed $data, array $classes, string $path = ''): array
    {
        if (is_string($data)) {
            // Acteurs : « groups_id-12 ».
            if (preg_match('/^([\w\\\\]+)-(\d+)$/', $data, $parts) === 1) {
                $table = self::TABLES[$parts[1]] ?? $classes[$parts[1]] ?? null;

                return $table === null ? [] : [$table => self::ids($parts[2])];
            }

            return [];
        }
        if (!is_array($data)) {
            return [];
        }

        $found = [];
        $itemtype = $data['itemtype'] ?? null;
        if (is_string($itemtype) && isset($classes[$itemtype])) {
            $found[] = [$classes[$itemtype] => self::ids($data['items_id'] ?? null) + self::ids($data['root_items_id'] ?? null)];
        }
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $tables = self::FORM_KEYS[$key] ?? array_filter([self::TABLES[$key] ?? $classes[$key] ?? null]);
            if ($key === 'slm_id') {
                // Le champ parent dit s'il s'agit d'un SLA ou d'un OLA (« ...-slattofield »).
                $tables = match (true) {
                    preg_match('/sla[a-z]*field/i', $path) === 1 => ['glpi_slas'],
                    preg_match('/ola[a-z]*field/i', $path) === 1 => ['glpi_olas'],
                    default => ['glpi_slas', 'glpi_olas'],
                };
            }
            foreach ($tables as $table) {
                $found[] = [$table => self::ids($value)];
            }
            $found[] = self::formReferences($value, $classes, $path . '/' . $key);
        }

        return self::merge(...$found);
    }

    /**
     * @param array<string, array<int, true>> ...$maps
     * @return array<string, array<int, true>>
     */
    public static function merge(array ...$maps): array
    {
        $merged = [];
        foreach ($maps as $map) {
            foreach ($map as $table => $ids) {
                if ($ids !== []) {
                    $merged[$table] = ($merged[$table] ?? []) + $ids;
                }
            }
        }

        return $merged;
    }

    /**
     * Identifiants positifs d'une valeur ou d'une liste ; 0 et les textes sont ignorés.
     *
     * @return array<int, true>
     */
    public static function ids(mixed $value): array
    {
        $ids = [];
        foreach (is_array($value) ? $value : [$value] as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                $ids[(int) $id] = true;
            }
        }

        return $ids;
    }

    /**
     * Retire les parents d'un élément gardé : une branche n'est inutilisée que si tout l'est dessous.
     *
     * @param array<int, true> $unused
     * @param array<int, Node> $nodes tous les éléments du type
     * @return array<int, true>
     */
    public static function withoutParentsOfUsed(array $unused, array $nodes): array
    {
        foreach ($nodes as $id => $node) {
            if (isset($unused[$id])) {
                continue;
            }
            // S'arrête au premier parent déjà gardé : ses propres parents sont traités par ailleurs.
            for ($parent = $node['parent']; isset($unused[$parent]); $parent = $nodes[$parent]['parent'] ?? 0) {
                unset($unused[$parent]);
            }
        }

        return $unused;
    }

    /** Début de la période regardée. */
    public static function since(int $months, int $now): string
    {
        return (new \DateTimeImmutable('@' . $now))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->modify(sprintf('-%d months', $months))
            ->format('Y-m-d 00:00:00');
    }
}
