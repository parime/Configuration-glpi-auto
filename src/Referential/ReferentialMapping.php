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

use GlpiPlugin\Configurationglpiauto\Import\CsvColumns;
use GlpiPlugin\Configurationglpiauto\Import\SavedMapping;

/**
 * Issue #595 : correspondances de colonnes de l'import des référentiels, gardées par type (lieux,
 * groupes...) pour le fichier suivant. Une colonne est retenue par son titre, pas par sa position.
 */
final class ReferentialMapping
{
    private const PREFIX = 'referential:';

    /**
     * @param list<string> $types types que la personne peut importer
     * @return list<array{id: int, type: string, name: string, columns: array<string, string>}>
     */
    public static function all(array $types): array
    {
        $mappings = [];
        foreach (SavedMapping::all(self::keys($types)) as $saved) {
            $type = substr($saved['type'], strlen(self::PREFIX));
            $columns = self::columns($type, $saved['settings']);
            if ($columns !== []) {
                $mappings[] = ['id' => $saved['id'], 'type' => $type, 'name' => $saved['name'], 'columns' => $columns];
            }
        }

        return $mappings;
    }

    /**
     * @param list<string> $header
     * @param array<string, int> $columns
     */
    public static function save(string $type, string $name, array $header, array $columns): int
    {
        return SavedMapping::save(self::PREFIX . $type, $name, self::columns($type, CsvColumns::toLabels($columns, $header)));
    }

    /**
     * @param list<string> $types
     */
    public static function delete(int $id, array $types): void
    {
        SavedMapping::delete($id, self::keys($types));
    }

    /**
     * @param array<mixed> $columns
     * @return array<string, string> champs connus du type => titre
     */
    private static function columns(string $type, array $columns): array
    {
        return array_filter(
            array_map(strval(...), array_filter(array_intersect_key($columns, ReferentialParser::mappable($type)), is_scalar(...))),
            static fn (string $label): bool => $label !== ''
        );
    }

    /**
     * @param list<string> $types
     * @return list<string>
     */
    private static function keys(array $types): array
    {
        return array_map(static fn (string $type): string => self::PREFIX . $type, $types);
    }
}
