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

namespace GlpiPlugin\Configurationglpiauto\Audit\Database;

use Closure;
use DBmysql;
use Glpi\System\Requirement\DbEngine;

/**
 * Issues #607 et #613 : lecture seule de l'état de la base. Tout vient d'information_schema et des
 * méthodes du cœur utilisées par les commandes « migration:* » : aucune ligne des tables n'est
 * comptée ni lue, même sur une très grosse base (les nombres de lignes sont des estimations du
 * serveur).
 *
 * Chaque lecture est indépendante : si le compte SQL n'a pas le droit ou si le serveur refuse, la
 * partie concernée vaut null et le contrôle devient « non vérifiable ».
 *
 * @phpstan-import-type Table from DatabaseRules
 * @phpstan-type Server array{server: string, version: string, supported: bool}
 * @phpstan-type Counter array{table: string, type: string, unsigned: bool}
 * @phpstan-type State array{server: Server|null, tables: list<Table>|null, migrations: array<string, list<string>|null>, primary: list<string>|null, counters: list<Counter>|null}
 */
final class DatabaseReader
{
    /** Table toujours présente : si elle n'est pas visible, la liste des tables n'est pas fiable. */
    private const WITNESS_TABLE = 'glpi_configs';

    /** @var State|null */
    private static ?array $state = null;

    public function __construct(private readonly DBmysql $db)
    {
    }

    /**
     * État lu une seule fois par page : le constat, la section et l'historique s'en servent.
     *
     * @return State
     */
    public static function state(): array
    {
        global $DB;

        return self::$state ??= (new self($DB))->read();
    }

    /**
     * Remplace l'état gardé, ou l'oublie (null) pour le relire.
     *
     * @param State|null $state
     */
    public static function remember(?array $state): void
    {
        self::$state = $state;
    }

    /** @return State */
    public function read(): array
    {
        $tables = $this->attempt($this->tables(...));
        $visible = $tables !== null && in_array(self::WITNESS_TABLE, array_column($tables, 'name'), true);
        $migrations = [];
        foreach (array_keys(DatabaseRules::MIGRATIONS) as $key) {
            $migrations[$key] = $visible ? $this->attempt(fn (): array => $this->pending($key)) : null;
        }

        return [
            'server'     => $this->attempt($this->server(...)),
            'tables'     => $visible ? $tables : null,
            'migrations' => $migrations,
            'primary'    => $visible ? $this->attempt($this->tablesWithPrimaryKey(...)) : null,
            'counters'   => $visible ? $this->attempt($this->counters(...)) : null,
        ];
    }

    /**
     * @template T
     * @param Closure(): T $read
     * @return T|null
     */
    private function attempt(Closure $read): mixed
    {
        try {
            return $read();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return Server */
    private function server(): array
    {
        $info = $this->db->getVersionAndServer();

        return [
            'server'    => $info['server'],
            'version'   => $info['version'],
            // Version minimale exigée par le GLPI installé : règle du cœur.
            'supported' => (new DbEngine($this->db))->isValidated(),
        ];
    }

    /** @return array<string, mixed> */
    private function schemaCriteria(): array
    {
        return ['table_schema' => $this->db->dbdefault, 'table_name' => ['LIKE', 'glpi\_%']];
    }

    /** @return list<Table> */
    private function tables(): array
    {
        $tables = [];
        $rows = $this->db->request([
            'SELECT' => [
                'table_name as TABLE_NAME', 'table_rows as TABLE_ROWS', 'data_length as DATA_LENGTH',
                'index_length as INDEX_LENGTH', 'auto_increment as NEXT_ID',
            ],
            'FROM'   => 'information_schema.tables',
            'WHERE'  => $this->schemaCriteria() + ['table_type' => 'BASE TABLE'],
        ]);
        foreach ($rows as $row) {
            $tables[] = [
                'name' => (string) $row['TABLE_NAME'],
                'rows' => $row['TABLE_ROWS'] === null ? null : (int) $row['TABLE_ROWS'],
                'size' => $row['DATA_LENGTH'] === null ? null : (int) $row['DATA_LENGTH'] + (int) $row['INDEX_LENGTH'],
                'next' => $row['NEXT_ID'] === null ? null : (int) $row['NEXT_ID'],
            ];
        }

        return $tables;
    }

    /**
     * Tables qu'une commande « migration:* » modifierait, avec les mêmes requêtes qu'elle.
     *
     * @return list<string>
     */
    private function pending(string $key): array
    {
        $rows = match ($key) {
            'db_innodb'     => $this->db->getMyIsamTables(),
            'db_row_format' => $this->db->listTables('glpi\_%', ['row_format' => ['COMPACT', 'REDUNDANT']]),
            'db_timestamps' => $this->db->getTzIncompatibleTables(),
            'db_utf8mb4'    => $this->db->getNonUtf8mb4Tables(),
            default         => $this->db->getSignedKeysColumns(),
        };
        $names = [];
        foreach ($rows as $row) {
            $names[(string) $row['TABLE_NAME']] = true;
        }
        ksort($names);

        return array_keys($names);
    }

    /** @return list<string> */
    private function tablesWithPrimaryKey(): array
    {
        $names = [];
        $rows = $this->db->request([
            'SELECT'   => ['table_name as TABLE_NAME'],
            'DISTINCT' => true,
            'FROM'     => 'information_schema.columns',
            'WHERE'    => $this->schemaCriteria() + ['column_key' => 'PRI'],
        ]);
        foreach ($rows as $row) {
            $names[] = (string) $row['TABLE_NAME'];
        }

        return $names;
    }

    /** @return list<Counter> */
    private function counters(): array
    {
        $counters = [];
        $rows = $this->db->request([
            'SELECT' => ['table_name as TABLE_NAME', 'data_type as DATA_TYPE', 'column_type as COLUMN_TYPE'],
            'FROM'   => 'information_schema.columns',
            'WHERE'  => $this->schemaCriteria() + ['extra' => ['LIKE', '%auto_increment%']],
        ]);
        foreach ($rows as $row) {
            $counters[] = [
                'table'    => (string) $row['TABLE_NAME'],
                'type'     => (string) $row['DATA_TYPE'],
                'unsigned' => str_contains(strtolower((string) $row['COLUMN_TYPE']), 'unsigned'),
            ];
        }

        return $counters;
    }
}
