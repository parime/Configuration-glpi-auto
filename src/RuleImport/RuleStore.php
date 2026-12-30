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

namespace GlpiPlugin\Configurationglpiauto\RuleImport;

use Rule;
use RuleAction;
use RuleCriteria;
use RuleImportEntity;
use RuleRight;
use RuleTicket;

/**
 * Issue #609 : règles natives d'un type, lues en trois requêtes quel que soit leur nombre, avec une
 * empreinte de leur contenu (critères et actions). Elle sert à ne pas créer deux fois la même règle et
 * à savoir si une règle importée a été modifiée depuis.
 */
final class RuleStore
{
    public static function newRule(string $type): ?Rule
    {
        return match ($type) {
            'right'  => new RuleRight(),
            'ticket' => new RuleTicket(),
            'entity' => new RuleImportEntity(),
            default  => null,
        };
    }

    /**
     * @return array<int, array{fields: array<string, mixed>, signature: string}> identifiant => règle
     */
    public static function load(string $type): array
    {
        global $DB;

        $subType = RuleTableParser::itemtype($type);
        $criteria = self::children(RuleCriteria::getTable(), $subType, static fn (array $row): string => self::criterion(
            (string) $row['criteria'],
            (int) $row['condition'],
            (string) $row['pattern']
        ));
        $actions = self::children(RuleAction::getTable(), $subType, static fn (array $row): string => self::action(
            (string) $row['action_type'],
            (string) $row['field'],
            (string) $row['value']
        ));
        $rules = [];
        foreach ($DB->request(['FROM' => Rule::getTable(), 'WHERE' => ['sub_type' => $subType]]) as $row) {
            $id = (int) $row['id'];
            $rules[$id] = [
                'fields'    => $row,
                'signature' => self::signature(self::scope($type, (int) $row['entities_id']), $criteria[$id] ?? [], $actions[$id] ?? []),
            ];
        }

        return $rules;
    }

    /**
     * Portée d'une règle : son entité pour les règles de tickets, aucune pour les autres types
     * (communes à toute l'instance).
     */
    public static function scope(string $type, int $entitiesId): string
    {
        return $type === 'ticket' ? (string) $entitiesId : '';
    }

    public static function criterion(string $criterion, int $condition, string $pattern): string
    {
        // GLPI compare sans tenir compte de la casse, sauf dans une expression régulière (\d et \D).
        $isRegex = in_array($condition, [Rule::REGEX_MATCH, Rule::REGEX_NOT_MATCH], true);

        return implode("\0", [$criterion, (string) $condition, $isRegex ? $pattern : mb_strtolower($pattern)]);
    }

    public static function action(string $actionType, string $field, string $value): string
    {
        return implode("\0", [$actionType, $field, $value]);
    }

    /**
     * @param list<string> $criteria
     * @param list<string> $actions
     */
    public static function signature(string $scope, array $criteria, array $actions): string
    {
        sort($criteria);
        sort($actions);

        return hash('sha256', (string) json_encode([$scope, $criteria, $actions], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @param callable(array<string, mixed>): string $describe
     * @return array<int, list<string>>
     */
    private static function children(string $table, string $subType, callable $describe): array
    {
        global $DB;

        $children = [];
        $rows = $DB->request([
            'SELECT'     => [$table . '.*'],
            'FROM'       => $table,
            'INNER JOIN' => [Rule::getTable() => ['ON' => [$table => 'rules_id', Rule::getTable() => 'id']]],
            'WHERE'      => [Rule::getTable() . '.sub_type' => $subType],
        ]);
        foreach ($rows as $row) {
            $children[(int) $row['rules_id']][] = $describe($row);
        }

        return $children;
    }
}
