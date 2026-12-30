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

namespace GlpiPlugin\Configurationglpiauto\Import;

/**
 * Correspondances de colonnes enregistrées, par type d'import (tickets, puis chaque type de
 * référentiel, issue #595). Un nom ne sert qu'une fois par type : l'enregistrer de nouveau le remplace.
 */
final class SavedMapping
{
    public const TABLE = 'glpi_plugin_configurationglpiauto_csvimportprofiles';

    public const MAX_NAME = 255;

    /**
     * @param list<string> $types
     * @return list<array{id: int, type: string, name: string, settings: array<mixed>}>
     */
    public static function all(array $types): array
    {
        global $DB;

        $mappings = [];
        foreach ($types === [] ? [] : $DB->request(['FROM' => self::TABLE, 'WHERE' => ['type' => $types], 'ORDER' => ['type', 'name']]) as $row) {
            $mappings[] = [
                'id'       => (int) $row['id'],
                'type'     => (string) $row['type'],
                'name'     => (string) $row['name'],
                'settings' => (array) json_decode((string) $row['settings'], true),
            ];
        }

        return $mappings;
    }

    /**
     * @param array<mixed> $settings
     * @return int identifiant, 0 si le nom est vide
     */
    public static function save(string $type, string $name, array $settings): int
    {
        global $DB;

        $name = mb_substr(trim($name), 0, self::MAX_NAME);
        if ($name === '') {
            return 0;
        }
        $key = ['type' => $type, 'name' => $name];
        $values = ['settings' => (string) json_encode($settings, JSON_UNESCAPED_UNICODE), 'date_mod' => date('Y-m-d H:i:s')];
        $existing = $DB->request(['SELECT' => ['id'], 'FROM' => self::TABLE, 'WHERE' => $key])->current();
        if ($existing !== null) {
            $DB->update(self::TABLE, $values, ['id' => $existing['id']]);

            return (int) $existing['id'];
        }
        $DB->insert(self::TABLE, $key + $values + ['date_creation' => date('Y-m-d H:i:s')]);

        return (int) $DB->insertId();
    }

    /**
     * @param list<string> $types types que l'écran a le droit de supprimer
     */
    public static function delete(int $id, array $types): void
    {
        global $DB;

        if ($types !== []) {
            $DB->delete(self::TABLE, ['id' => $id, 'type' => $types]);
        }
    }
}
