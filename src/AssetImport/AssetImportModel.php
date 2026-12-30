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

namespace GlpiPlugin\Configurationglpiauto\AssetImport;

/**
 * Issue #608 : correspondance d'un import (colonnes, types par catégorie, format des dates) gardée
 * dans un fichier JSON, à reprendre pour le fichier suivant ou sur une autre instance.
 */
final class AssetImportModel
{
    public const FORMAT = 'configurationglpiauto-asset-import-model';

    public const MAX_BYTES = 256 * 1024;

    /**
     * @param array<string, string> $columns champ => titre de colonne
     * @param array<array-key, string> $types catégorie => classe GLPI ou AssetTypes::NONE
     */
    public static function export(string $preset, string $dateOrder, array $columns, array $types, string $defaultType): string
    {
        return (string) json_encode([
            'format'       => self::FORMAT,
            'version'      => 1,
            'preset'       => $preset,
            'date_order'   => $dateOrder,
            'columns'      => $columns,
            'types'        => $types,
            'default_type' => $defaultType,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Contenu d'un fichier exporté, réduit aux valeurs connues ; null si ce n'est pas un modèle. Les
     * types sont contrôlés à l'usage, selon les droits de la personne (AssetImporter::options()).
     *
     * @return array{preset: string, date_order: string, columns: array<string, string>, types: array<string, string>, default_type: string}|null
     */
    public static function parse(string $json): ?array
    {
        $data = json_decode($json, true);
        if (!is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            return null;
        }
        $columns = array_intersect_key(self::strings($data['columns'] ?? null), AssetTableParser::COLUMNS);
        if ($columns === []) {
            return null;
        }

        return [
            'preset'       => self::preset($data['preset'] ?? null),
            'date_order'   => self::dateOrder($data['date_order'] ?? null),
            'columns'      => $columns,
            'types'        => self::strings($data['types'] ?? null),
            'default_type' => is_string($data['default_type'] ?? null) ? $data['default_type'] : '',
        ];
    }

    public static function preset(mixed $value): string
    {
        return $value === AssetTableParser::PRESET_GENERIC ? AssetTableParser::PRESET_GENERIC : AssetTableParser::PRESET_SNIPEIT;
    }

    public static function dateOrder(mixed $value): string
    {
        return $value === AssetTableParser::DATE_MDY ? AssetTableParser::DATE_MDY : AssetTableParser::DATE_DMY;
    }

    /**
     * @return array<string, string>
     */
    private static function strings(mixed $values): array
    {
        $strings = [];
        foreach (is_array($values) ? $values : [] as $key => $value) {
            if (is_string($value) && $value !== '') {
                $strings[(string) $key] = $value;
            }
        }

        return $strings;
    }
}
