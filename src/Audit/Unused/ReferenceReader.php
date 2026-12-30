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

use DBmysql;
use Glpi\DBAL\QueryFunction;
use Log;
use Notification;

/**
 * Issue #616 : lecture seule de ce qui cite un élément de configuration. Les colonnes viennent
 * d'information_schema (cœur et plugins, noms de clés étrangères imposés par GLPI) : une table ajoutée
 * par un plugin ou une nouvelle version est donc regardée sans rien changer ici.
 *
 * Grosses bases : une requête par colonne (jamais une par élément), sur l'index de la clé étrangère,
 * et seulement pour les éléments que rien n'a encore cités.
 *
 * @phpstan-import-type Node from UnusedRules
 */
final class ReferenceReader
{
    /** Au-delà, la liste des identifiants n'est plus écrite dans la requête. */
    private const CHUNK = 1000;

    /**
     * Tables dont chaque ligne est datée : seule une ligne récente prouve un usage. Une table de
     * liaison prend la date de l'objet lié : [table, colonne].
     */
    public const DATED = [
        'glpi_tickets'         => null,
        'glpi_changes'         => null,
        'glpi_problems'        => null,
        'glpi_tickettasks'     => null,
        'glpi_changetasks'     => null,
        'glpi_problemtasks'    => null,
        'glpi_groups_tickets'  => ['glpi_tickets', 'tickets_id'],
        'glpi_changes_groups'  => ['glpi_changes', 'changes_id'],
        'glpi_groups_problems' => ['glpi_problems', 'problems_id'],
        // GLPI 12, tickets seulement (Item_Ola).
        'glpi_items_olas'      => ['glpi_tickets', 'items_id'],
    ];

    /** Couples type d'objet et identifiant du cœur qui prouvent un usage. */
    private const POLYMORPHIC = [
        'glpi_dashboards_rights'               => ['itemtype', 'items_id'],
        'glpi_helpdesks_tiles_items_tiles'     => ['itemtype_item', 'items_id_item'],
        'glpi_itilvalidationtemplates_targets' => ['itemtype', 'items_id'],
        'glpi_projectteams'                    => ['itemtype', 'items_id'],
        'glpi_projecttaskteams'                => ['itemtype', 'items_id'],
        'glpi_ticketvalidations'               => ['itemtype_target', 'items_id_target'],
        'glpi_changevalidations'               => ['itemtype_target', 'items_id_target'],
    ];

    /** Le journal de ce plugin note ce qu'il crée : ce n'est pas un usage. */
    private const OWN_PREFIX = 'glpi_plugin_configurationglpiauto_';

    /** @var array<string, list<string>>|null table => colonnes entières utiles */
    private ?array $columns = null;

    /** @var array<string, array<int, true>>|null */
    private ?array $written = null;

    /** @var array<string, true>|null */
    private ?array $dynamic = null;

    /** @param array<string, string> $classes type d'objet GLPI => table */
    public function __construct(private readonly DBmysql $db, private readonly array $classes)
    {
    }

    /**
     * Colonnes entières « ..._id » de toutes les tables, lues une fois.
     *
     * @return array<string, list<string>>
     */
    private function columns(): array
    {
        if ($this->columns !== null) {
            return $this->columns;
        }
        $columns = [];
        $rows = $this->db->request([
            'SELECT' => ['table_name as TABLE_NAME', 'column_name as COLUMN_NAME'],
            'FROM'   => 'information_schema.columns',
            'WHERE'  => [
                'table_schema' => $this->db->dbdefault,
                'table_name'   => ['LIKE', 'glpi\_%'],
                'OR'           => [
                    ['column_name' => ['LIKE', '%\_id%'], 'data_type' => ['int', 'bigint', 'mediumint', 'smallint']],
                    ['column_name' => 'itemtype'],
                ],
            ],
        ]);
        foreach ($rows as $row) {
            $columns[(string) $row['TABLE_NAME']][] = (string) $row['COLUMN_NAME'];
        }
        if (!isset($columns['glpi_tickets'])) {
            // Compte SQL qui ne voit pas le schéma : rien ne peut être conclu.
            throw new \RuntimeException('information_schema is not readable');
        }

        return $this->columns = $columns;
    }

    /**
     * Colonnes qui désignent une table.
     *
     * @param list<string> $ignored tables qui font partie de l'élément lui-même
     * @return list<array{0: string, 1: string}>
     */
    public function columnsTo(string $target, array $ignored): array
    {
        $found = [];
        foreach ($this->columns() as $table => $names) {
            foreach (in_array($table, $ignored, true) ? [] : $names as $name) {
                // Le parent d'un élément d'arbre n'est pas un usage de ce parent.
                $isParent = $table === $target && isset(UnusedRules::TABLES[$name]);
                if (!$isParent && UnusedRules::tableForField($name) === $target) {
                    $found[] = [$table, $name];
                }
            }
        }

        return $found;
    }

    /**
     * Éléments d'un type : parent et date de création (la plus ancienne date connue).
     *
     * @param array<int|string, mixed> $criteria
     * @return array<int, Node>
     */
    public function nodes(string $table, array $criteria): array
    {
        $fields = array_keys($this->db->listFields($table) ?: []);
        $parent = (string) array_search($table, UnusedRules::TABLES, true);
        $select = array_values(array_intersect(['id', 'date_creation', $parent], $fields));

        $nodes = [];
        // L'identifiant 0 (entité racine) n'est jamais proposé.
        foreach ($this->db->request(['SELECT' => $select, 'FROM' => $table, 'WHERE' => $criteria + ['id' => ['>', 0]]]) as $row) {
            $nodes[(int) $row['id']] = ['parent' => (int) ($row[$parent] ?? 0), 'created' => $row['date_creation'] ?? null];
        }

        return $nodes;
    }

    /**
     * Première trace dans l'historique, pour les éléments sans date de création (modèles de GLPI 11).
     *
     * @param list<int> $ids
     * @return array<int, array{date: string, created: bool}>
     */
    public function firstLogs(string $itemtype, array $ids): array
    {
        $logs = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $where = ['itemtype' => $itemtype, 'items_id' => $chunk];
            $first = QueryFunction::min('date_mod', 'first_date');
            foreach ($this->db->request(['SELECT' => ['items_id', $first], 'FROM' => 'glpi_logs', 'WHERE' => $where, 'GROUPBY' => ['items_id']]) as $row) {
                if ($row['first_date'] !== null) {
                    $logs[(int) $row['items_id']] = ['date' => (string) $row['first_date'], 'created' => false];
                }
            }
            foreach ($this->db->request(['SELECT' => ['items_id'], 'FROM' => 'glpi_logs', 'WHERE' => $where + ['linked_action' => Log::HISTORY_CREATE_ITEM]]) as $row) {
                if (isset($logs[(int) $row['items_id']])) {
                    $logs[(int) $row['items_id']]['created'] = true;
                }
            }
        }

        return $logs;
    }

    /**
     * Identifiants cités par une colonne, parmi ceux demandés.
     *
     * @param array<int, true> $wanted
     * @return array<int, true>
     */
    public function used(string $table, string $column, array $wanted): array
    {
        return $this->distinct(['SELECT' => [$column], 'DISTINCT' => true, 'FROM' => $table, 'WHERE' => [$column => $this->among($wanted)]], $column);
    }

    /**
     * Identifiants cités par une ligne récente d'une table datée. Pour chacun, la dernière ligne ajoutée
     * suffit presque toujours ; les autres dates ne sont lues que pour ce qui reste.
     *
     * @param array<int, true> $wanted
     * @return array<int, true>
     */
    public function usedSince(string $table, string $column, array $wanted, string $since): array
    {
        $last = [];
        foreach ($this->db->request([
            'SELECT'  => [$column, QueryFunction::max('id', 'last_id')],
            'FROM'    => $table,
            'WHERE'   => [$column => $this->among($wanted)],
            'GROUPBY' => [$column],
        ]) as $row) {
            if (isset($wanted[(int) $row[$column]])) {
                $last[(int) $row['last_id']] = (int) $row[$column];
            }
        }
        $used = $this->recent($table, $column, ["$table.id" => array_keys($last)], $since);
        $rest = array_diff_key(array_flip($last), $used);

        return $used + $this->recent($table, $column, ["$table.$column" => array_keys($rest)], $since);
    }

    /**
     * @param array<string, list<int>> $in une colonne et ses valeurs
     * @return array<int, true>
     */
    private function recent(string $table, string $column, array $in, string $since): array
    {
        $found = [];
        $field = (string) array_key_first($in);
        foreach (array_chunk($in[$field], self::CHUNK) as $chunk) {
            $dated = self::DATED[$table][0] ?? $table;
            $found += $this->distinct([
                'SELECT'   => ["$table.$column"],
                'DISTINCT' => true,
                'WHERE'    => [
                    $field => $chunk,
                    // Une ligne sans date ne prouve pas un usage ancien : elle compte comme récente.
                    'OR'   => [["$dated.date_creation" => ['>=', $since]], ["$dated.date_creation" => null]],
                ],
            ] + $this->datedFrom($table), $column);
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private function datedFrom(string $table): array
    {
        $link = self::DATED[$table] ?? null;

        return ['FROM' => $table] + ($link === null ? [] : ['INNER JOIN' => [$link[0] => ['ON' => [$link[0] => 'id', $table => $link[1]]]]]);
    }

    /**
     * Dernier usage daté des éléments affichés.
     *
     * @param list<array{0: string, 1: string}> $columns
     * @param list<int>                         $ids
     * @return array<int, string>
     */
    public function lastUses(array $columns, array $ids): array
    {
        $last = [];
        foreach ($ids === [] ? [] : $columns as [$table, $column]) {
            $dated = self::DATED[$table][0] ?? $table;
            foreach ($this->db->request([
                'SELECT'  => ["$table.$column", QueryFunction::max("$dated.date_creation", 'last_date')],
                'WHERE'   => ["$table.$column" => $ids],
                'GROUPBY' => ["$table.$column"],
            ] + $this->datedFrom($table)) as $row) {
                $id = (int) $row[$column];
                $last[$id] = max($last[$id] ?? '', (string) $row['last_date']);
            }
        }

        return array_filter($last);
    }

    public function oldest(string $table): ?string
    {
        $row = $this->db->request(['SELECT' => [QueryFunction::min('date_creation', 'oldest')], 'FROM' => $table])->current();

        return $row['oldest'] ?? null;
    }

    /** Vrai si une entité supprime ses tickets fermés avant la fin de la période regardée. */
    public function purgesTicketsBefore(int $days): bool
    {
        return countElementsInTable('glpi_entities', [['autopurge_delay' => ['>=', 0]], ['autopurge_delay' => ['<', $days]]]) > 0;
    }

    /**
     * Identifiants écrits ailleurs que dans une clé étrangère : règles, niveaux d'escalade, champs
     * prédéfinis des modèles, formulaires, destinataires de notifications, configuration, couples
     * « type d'objet et identifiant ». Lus une fois pour tous les types.
     *
     * @return array<string, array<int, true>>
     */
    public function written(): array
    {
        return $this->written ??= UnusedRules::merge(
            $this->fromRules(),
            $this->fromTemplates(),
            $this->fromForms(),
            $this->fromNotifications(),
            $this->fromConfig(),
            $this->fromPolymorphicTables()
        );
    }

    /**
     * Tables dont une règle active choisit l'élément d'après un texte (expression régulière).
     *
     * @return array<string, true>
     */
    public function dynamic(): array
    {
        if ($this->dynamic !== null) {
            return $this->dynamic;
        }
        $this->dynamic = [];
        foreach ($this->db->request([
            'SELECT'     => ['glpi_ruleactions.field'],
            'DISTINCT'   => true,
            'FROM'       => 'glpi_ruleactions',
            'INNER JOIN' => ['glpi_rules' => ['ON' => ['glpi_rules' => 'id', 'glpi_ruleactions' => 'rules_id']]],
            'WHERE'      => ['glpi_rules.is_active' => 1, 'glpi_ruleactions.action_type' => UnusedRules::DYNAMIC_ACTIONS],
        ]) as $row) {
            $table = UnusedRules::tableForField((string) $row['field']);
            if ($table !== null) {
                $this->dynamic[$table] = true;
            }
        }

        return $this->dynamic;
    }

    /** @return array<string, array<int, true>> */
    private function fromRules(): array
    {
        $found = [];
        foreach ([
            'glpi_ruleactions'       => ['field', 'value'],
            'glpi_rulecriterias'     => ['criteria', 'pattern'],
            'glpi_slalevelactions'   => ['field', 'value'],
            'glpi_slalevelcriterias' => ['criteria', 'pattern'],
            'glpi_olalevelactions'   => ['field', 'value'],
            'glpi_olalevelcriterias' => ['criteria', 'pattern'],
        ] as $table => [$field, $value]) {
            foreach ($this->db->request(['SELECT' => [$field, $value], 'DISTINCT' => true, 'FROM' => $table]) as $row) {
                $target = UnusedRules::tableForField((string) $row[$field]);
                if ($target !== null) {
                    $found[] = [$target => UnusedRules::ids($row[$value])];
                }
            }
        }

        return UnusedRules::merge(...$found);
    }

    /** @return array<string, array<int, true>> */
    private function fromTemplates(): array
    {
        $found = [];
        foreach ([\TicketTemplate::class, \ChangeTemplate::class, \ProblemTemplate::class] as $class) {
            $fields = $class::getAllowedFields(true, true);
            foreach ($this->db->request(['SELECT' => ['num', 'value'], 'DISTINCT' => true, 'FROM' => strtolower('glpi_' . $class) . 'predefinedfields']) as $row) {
                $field  = $fields[(int) $row['num']] ?? '';
                $target = is_string($field) ? UnusedRules::tableForField($field) : null;
                if ($target !== null) {
                    $value = json_decode((string) $row['value'], true);
                    $found[] = [$target => UnusedRules::ids(is_array($value) ? $value : $row['value'])];
                }
            }
        }

        return UnusedRules::merge(...$found);
    }

    /** @return array<string, array<int, true>> */
    private function fromForms(): array
    {
        $found = [];
        foreach ([
            'glpi_forms_destinations_formdestinations'       => ['config', 'conditions'],
            'glpi_forms_accesscontrols_formaccesscontrols'   => ['config'],
            'glpi_forms_questions'                           => ['extra_data', 'default_value', 'conditions', 'validation_conditions'],
        ] as $table => $columns) {
            foreach ($this->db->request(['SELECT' => $columns, 'FROM' => $table]) as $row) {
                $values = array_map(static fn (mixed $value): mixed => json_decode((string) $value, true), $row);
                // Le type d'objet d'une question est dans ses options, l'élément choisi dans sa valeur
                // par défaut.
                if (is_array($values['extra_data'] ?? null) && is_array($values['default_value'] ?? null)) {
                    $values['default_value'] += array_intersect_key($values['extra_data'], ['itemtype' => true]);
                }
                $found[] = UnusedRules::formReferences($values, $this->classes);
            }
        }

        return UnusedRules::merge(...$found);
    }

    /** @return array<string, array<int, true>> */
    private function fromNotifications(): array
    {
        $targets = [
            Notification::PROFILE_TYPE                  => 'glpi_profiles',
            Notification::GROUP_TYPE                    => 'glpi_groups',
            Notification::SUPERVISOR_GROUP_TYPE         => 'glpi_groups',
            Notification::GROUP_WITHOUT_SUPERVISOR_TYPE => 'glpi_groups',
        ];
        $found = [];
        foreach ($this->db->request(['SELECT' => ['type', 'items_id'], 'DISTINCT' => true, 'FROM' => 'glpi_notificationtargets', 'WHERE' => ['type' => array_keys($targets)]]) as $row) {
            $found[] = [$targets[(int) $row['type']] => UnusedRules::ids($row['items_id'])];
        }

        return UnusedRules::merge(...$found);
    }

    /** @return array<string, array<int, true>> */
    private function fromConfig(): array
    {
        $found = [];
        foreach ($this->db->request(['SELECT' => ['name', 'value'], 'FROM' => 'glpi_configs', 'WHERE' => ['name' => ['LIKE', '%\_id%']]]) as $row) {
            $target = UnusedRules::tableForField((string) $row['name']);
            if ($target !== null) {
                $value = json_decode((string) $row['value'], true);
                $found[] = [$target => UnusedRules::ids(is_array($value) ? $value : $row['value'])];
            }
        }

        return UnusedRules::merge(...$found);
    }

    /** @return array<string, array<int, true>> */
    private function fromPolymorphicTables(): array
    {
        $pairs = array_intersect_key(self::POLYMORPHIC, $this->columns());
        foreach ($this->columns() as $table => $columns) {
            if (str_starts_with($table, 'glpi_plugin_') && !str_starts_with($table, self::OWN_PREFIX)
                && array_diff(['itemtype', 'items_id'], $columns) === []) {
                $pairs[$table] = ['itemtype', 'items_id'];
            }
        }
        $found = [];
        foreach ($pairs as $table => [$type, $id]) {
            foreach ($this->db->request(['SELECT' => [$type, $id], 'DISTINCT' => true, 'FROM' => $table, 'WHERE' => [$type => array_keys($this->classes)]]) as $row) {
                $found[] = [$this->classes[(string) $row[$type]] ?? '' => UnusedRules::ids($row[$id])];
            }
        }

        return UnusedRules::merge(...$found);
    }

    /**
     * @param array<int, true> $wanted
     * @return array<int|string, mixed>
     */
    private function among(array $wanted): array
    {
        return count($wanted) <= self::CHUNK ? array_keys($wanted) : ['>', 0];
    }

    /**
     * @param array<string, mixed> $query
     * @return array<int, true>
     */
    private function distinct(array $query, string $column): array
    {
        $ids = [];
        foreach ($this->db->request($query) as $row) {
            $ids[(int) $row[$column]] = true;
        }

        return $ids;
    }
}
