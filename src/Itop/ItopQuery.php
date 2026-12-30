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

namespace GlpiPlugin\Configurationglpiauto\Itop;

/**
 * Issue #617 : requêtes OQL envoyées à iTop. Aucun texte saisi n'y entre : seulement des dates
 * vérifiées et des identifiants numériques.
 * Syntaxe : https://www.itophub.io/wiki/page?id=latest:oql:start
 */
final class ItopQuery
{
    /** Bornes facultatives : nom => [attribut du ticket, opérateur, heure ajoutée à la date]. */
    private const BOUNDS = [
        'opened_from'   => ['start_date', '>=', '00:00:00'],
        'opened_to'     => ['start_date', '<=', '23:59:59'],
        'updated_since' => ['last_update', '>=', '00:00:00'],
    ];

    /**
     * Dates du formulaire, ou null si l'une n'est pas une date AAAA-MM-JJ.
     *
     * @param array<array-key, mixed> $posted
     * @return array{opened_from: string, opened_to: string, updated_since: string}|null
     */
    public static function dates(array $posted): ?array
    {
        $dates = ['opened_from' => '', 'opened_to' => '', 'updated_since' => ''];
        foreach (array_keys($dates) as $name) {
            $value = is_string($posted[$name] ?? null) ? trim($posted[$name]) : '';
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($value !== '' && ($date === false || $date->format('Y-m-d') !== $value)) {
                return null;
            }
            $dates[$name] = $value;
        }

        return $dates;
    }

    /** @param array<string, string> $dates voir dates() */
    public static function tickets(string $class, array $dates): string
    {
        $conditions = [];
        foreach (self::BOUNDS as $name => [$attribute, $operator, $time]) {
            if (($dates[$name] ?? '') !== '') {
                $conditions[] = sprintf("%s %s '%s %s'", $attribute, $operator, $dates[$name], $time);
            }
        }

        return 'SELECT ' . $class . ($conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions));
    }

    /** @param list<int> $ids */
    public static function persons(array $ids): string
    {
        return 'SELECT Person WHERE id IN (' . implode(',', array_map(intval(...), $ids)) . ')';
    }

    /**
     * Personnes des comptes qui ont écrit dans un journal.
     *
     * @param list<int> $ids
     */
    public static function personsOfUsers(array $ids): string
    {
        return 'SELECT Person AS p JOIN User AS u ON u.contactid = p.id WHERE u.id IN ('
            . implode(',', array_map(intval(...), $ids)) . ')';
    }
}
