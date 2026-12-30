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

namespace GlpiPlugin\Configurationglpiauto\Referential;

/**
 * Issue #595 : référentiels importés gardés dans un Blueprint, sans dépendance à GLPI. Un lot regroupe
 * les lignes d'un type pour une entité cible, désignée par son chemin sous l'entité racine ('' pour la
 * racine) : aucun identifiant propre à une instance.
 *
 * @phpstan-type ReferentialSet array{type: string, entity: string, recursive: bool, rows: list<array<string, string>>}
 */
final class ReferentialSets
{
    /** Champ de Config, donc du Blueprint. */
    public const FIELD = 'referentials';

    private const MAX_SETS = 200;

    /**
     * Lots réduits aux types, champs et valeurs connus (Blueprint importé, formulaire, base).
     *
     * @param mixed $value tableau, ou sa forme JSON
     * @return list<ReferentialSet>
     */
    public static function sanitize(mixed $value): array
    {
        $value = is_string($value) ? json_decode($value, true) : $value;
        $sets = [];
        foreach (is_array($value) ? $value : [] as $set) {
            $type = is_array($set) && is_string($set['type'] ?? null) ? $set['type'] : '';
            if (!ReferentialParser::isType($type) || !is_array($set['rows'] ?? null) || count($sets) >= self::MAX_SETS) {
                continue;
            }
            $sets = self::merge($sets, [
                'type'      => $type,
                'entity'    => is_string($set['entity'] ?? null) ? ReferentialParser::normalizePath($set['entity']) : '',
                'recursive' => !empty($set['recursive']),
                'rows'      => self::rows($type, $set['rows']),
            ]);
        }

        return $sets;
    }

    /**
     * Ajoute un lot. Une ligne de même chemin remplace la précédente ; au-delà de la limite d'un import
     * (ReferentialParser::MAX_ROWS), les lignes en trop sont écartées : voir fits().
     *
     * @param list<ReferentialSet> $sets
     * @param ReferentialSet $added
     * @return list<ReferentialSet>
     */
    public static function merge(array $sets, array $added): array
    {
        $index = self::position($sets, $added);
        $rows = array_slice(self::union($index === null ? [] : $sets[$index]['rows'], $added['rows']), 0, ReferentialParser::MAX_ROWS);
        if ($rows === []) {
            return $sets;
        }
        $sets[$index ?? count($sets)] = ['rows' => $rows] + $added;

        return $sets;
    }

    /**
     * Vrai si toutes les lignes du lot tiennent une fois ajoutées.
     *
     * @param list<ReferentialSet> $sets
     * @param ReferentialSet $added
     */
    public static function fits(array $sets, array $added): bool
    {
        $index = self::position($sets, $added);

        return $index === null
            ? count($sets) < self::MAX_SETS
            : count(self::union($sets[$index]['rows'], $added['rows'])) <= ReferentialParser::MAX_ROWS;
    }

    /**
     * Ordre de création : les entités d'abord, les moins profondes en premier.
     *
     * @param list<ReferentialSet> $sets
     * @return list<ReferentialSet>
     */
    public static function ordered(array $sets): array
    {
        $rank = static fn (array $set): array => [$set['type'] === 'entity' ? 0 : 1, $set['entity'] === '' ? 0 : substr_count($set['entity'], '>') + 1];
        usort($sets, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));

        return $sets;
    }

    /**
     * Nombre de lignes par type.
     *
     * @param list<ReferentialSet> $sets
     * @return array<string, int>
     */
    public static function counts(array $sets): array
    {
        $counts = [];
        foreach ($sets as $set) {
            $counts[$set['type']] = ($counts[$set['type']] ?? 0) + count($set['rows']);
        }

        return $counts;
    }

    /** Chemin complet d'une ligne, pour comparer deux lignes. */
    public static function path(string $parent, string $name): string
    {
        return $parent === '' ? $name : $parent . ReferentialParser::SEPARATOR . $name;
    }

    /**
     * @param list<ReferentialSet> $sets
     * @param ReferentialSet $wanted
     */
    private static function position(array $sets, array $wanted): ?int
    {
        foreach ($sets as $index => $set) {
            if ($set['type'] === $wanted['type'] && mb_strtolower($set['entity']) === mb_strtolower($wanted['entity'])) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<array<string, string>> $rows
     * @param list<array<string, string>> $added
     * @return list<array<string, string>>
     */
    private static function union(array $rows, array $added): array
    {
        $byPath = [];
        foreach ([...$rows, ...$added] as $row) {
            $key = '/' . mb_strtolower(self::path($row['parent'] ?? '', $row['name']));
            $byPath[$key] = $row + ($byPath[$key] ?? []);
        }

        return array_values($byPath);
    }

    /**
     * @param array<mixed> $rows
     * @return list<array<string, string>>
     */
    private static function rows(string $type, array $rows): array
    {
        $fields = array_flip(ReferentialParser::fields($type));
        $clean = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? array_filter(array_intersect_key($row, $fields), is_scalar(...)) : [];
            $row = array_filter(array_map(static fn (bool|float|int|string $cell): string => trim((string) $cell), $row), static fn (string $cell): bool => $cell !== '');
            if (isset($row['name'])) {
                $clean[] = $row;
            }
        }

        return $clean;
    }
}
