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

use GlpiPlugin\Configurationglpiauto\Import\CsvColumns;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;

/**
 * Issue #608 : lecture d'un tableau de matériels (une ligne = un matériel), sans base ni GLPI
 * (testée unitairement). Une date, un prix ou une garantie illisible refuse la ligne : rien n'est
 * deviné. Les noms (modèle, lieu, utilisateur...) sont résolus ensuite par AssetImporter.
 */
final class AssetTableParser
{
    public const MAX_ROWS = 1000;

    public const MAX_BYTES = ReferentialParser::MAX_BYTES;

    public const PRESET_SNIPEIT = 'snipeit';

    public const PRESET_GENERIC = 'generic';

    /** Ordre des dates écrites avec des barres : jour ou mois en premier. */
    public const DATE_DMY = 'dmy';

    public const DATE_MDY = 'mdy';

    /** Durée maximale d'une garantie en mois (50 ans). */
    private const MAX_WARRANTY = 600;

    private const MAX_LENGTH = 255;

    /** Champs reconnus et titres acceptés d'un tableau quelconque (CsvReader::slug()). */
    public const COLUMNS = [
        'name'             => ['nom', 'name', 'nom du materiel', 'hostname', 'asset name'],
        'serial'           => ['numero de serie', 'serial number', 'serial', 'n de serie', 'sn'],
        'asset_tag'        => ['numero d inventaire', 'inventory number', 'asset tag', 'etiquette d inventaire'],
        'category'         => ['categorie', 'category', 'type de materiel', 'type'],
        'manufacturer'     => ['fabricant', 'manufacturer', 'marque', 'brand', 'constructeur'],
        'model'            => ['modele', 'model', 'model name'],
        'model_number'     => ['reference du modele', 'numero de modele', 'model number', 'part number'],
        'state'            => ['statut', 'status', 'state', 'etat'],
        'location'         => ['lieu', 'location', 'emplacement', 'site'],
        'default_location' => ['lieu par defaut', 'default location'],
        'user'             => ['utilisateur', 'user', 'username', 'login', 'identifiant'],
        'user_email'       => ['courriel', 'email', 'e mail', 'mail'],
        'contact'          => ['usager', 'contact'],
        'checkout_type'    => ['checkout type'],
        'group'            => ['groupe', 'group'],
        'supplier'         => ['fournisseur', 'supplier', 'vendor'],
        'order_number'     => ['numero de commande', 'order number'],
        'purchase_date'    => ['date d achat', 'purchase date', 'buy date'],
        'purchase_cost'    => ['prix d achat', 'prix', 'purchase cost', 'cost', 'cout'],
        'warranty'         => ['garantie mois', 'garantie', 'warranty months', 'warranty'],
        'comment'          => ['commentaire', 'comment', 'comments', 'notes', 'remarques'],
    ];

    /** Champs dont la valeur est un chemin d'arborescence (« Siège > Bâtiment A »). */
    private const PATHS = ['state', 'location', 'default_location', 'group'];

    /**
     * Colonnes proposées d'après les titres du fichier : champ => position.
     *
     * @param list<string> $header
     * @return array<string, int>
     */
    public static function suggest(array $header, string $preset): array
    {
        return CsvColumns::match($header, $preset === self::PRESET_SNIPEIT ? SnipeItPreset::COLUMNS : self::COLUMNS, false);
    }

    /**
     * @param array<array-key, mixed>|null $columns colonnes choisies (champ => position), ou null pour
     *        reprendre celles du modèle enregistré, à défaut celles proposées
     * @param array<string, string> $saved colonnes d'un modèle enregistré (champ => titre)
     * @return array{
     *     header: list<string>,
     *     columns: array<string, int>,
     *     ignored: list<string>,
     *     truncated: bool,
     *     rows: list<array{line: int, values: list<string>, cells: array<string, string>, errors: list<string>}>
     * }
     */
    public static function parse(string $content, string $preset, string $dateOrder, ?array $columns = null, array $saved = []): array
    {
        $read = CsvReader::read($content, self::MAX_ROWS + 1);
        $header = $read['header'];
        if ($columns !== null) {
            $columns = CsvColumns::normalize($columns, count($header), self::COLUMNS);
        } else {
            $columns = $saved === [] ? self::suggest($header, $preset) : CsvColumns::fromProfile($header, $saved, self::COLUMNS);
        }
        $rows = [];
        foreach (array_slice($read['rows'], 0, self::MAX_ROWS) as $raw) {
            if ($columns !== [] && trim(implode('', $raw['values'])) !== '') {
                $rows[] = self::row($raw, $columns, $preset, $dateOrder);
            }
        }

        return [
            'header'    => $header,
            'columns'   => $columns,
            'ignored'   => array_values(array_unique(array_filter(
                array_diff_key($header, array_flip($columns)),
                static fn (string $label): bool => $label !== ''
            ))),
            'truncated' => count($read['rows']) > self::MAX_ROWS,
            'rows'      => $rows,
        ];
    }

    /**
     * Modèle téléchargeable du mode générique : titres reconnus et lignes d'exemple fictives.
     *
     * @return list<list<string>>
     */
    public static function template(): array
    {
        return [
            ['nom', 'numéro de série', 'numéro d\'inventaire', 'catégorie', 'fabricant', 'modèle', 'statut', 'lieu', 'utilisateur',
                'groupe', 'fournisseur', 'numéro de commande', 'date d\'achat', 'prix d\'achat', 'garantie (mois)', 'commentaire'],
            ['PC-EXEMPLE-01', 'SN-EXEMPLE-01', 'INV-0001', 'Ordinateur portable', 'Fabricant exemple', 'Modèle A', 'En service',
                'Siège > Bâtiment A', 'jdupont', '', 'Fournisseur exemple', 'CMD-001', '2025-09-01', '899.90', '36', 'Ligne d\'exemple à remplacer'],
            ['', 'SN-EXEMPLE-02', 'INV-0002', 'Écran', 'Fabricant exemple', 'Écran 24', 'En stock', 'Siège', '', '', '', '', '', '', '', ''],
        ];
    }

    /**
     * Prix lu quel que soit le séparateur, ou null. « 1,234 » peut valoir 1,234 ou 1234 : refusé.
     */
    public static function parseCost(string $value): ?string
    {
        $number = (string) preg_replace('/[\s\x{00A0}\x{202F}]|^\D+|[^\d.,]+$/u', '', trim($value));
        if (str_starts_with(trim($value), '-') || preg_match('/^\d[\d.,]*$/', $number) !== 1) {
            return null;
        }
        $last = max((int) strrpos($number, ','), (int) strrpos($number, '.'));
        if ($last === 0) {
            return $number;
        }
        $separator = $number[$last];
        $integer = substr($number, 0, $last);
        $decimals = substr($number, $last + 1);
        $thousands = $separator === ',' ? '.' : ',';
        if (str_contains($integer, $separator)) {
            // Le même signe revient : ce sont des milliers (« 1.234.567 »).
            return preg_match('/^\d{1,3}(?:' . preg_quote($separator, '/') . '\d{3})+$/', $number) === 1
                ? str_replace($separator, '', $number)
                : null;
        }
        if (str_contains($integer, $thousands)) {
            if (preg_match('/^\d{1,3}(?:' . preg_quote($thousands, '/') . '\d{3})+$/', $integer) !== 1) {
                return null;
            }
        } elseif (strlen($decimals) === 3) {
            return null;
        }

        return str_replace($thousands, '', $integer) . ($decimals === '' ? '' : '.' . $decimals);
    }

    /** Date au format AAAA-MM-JJ, ou null. */
    public static function parseDate(string $value, string $dateOrder): ?string
    {
        if ($dateOrder === self::DATE_MDY) {
            $value = (string) preg_replace('#^(\d{1,2})/(\d{1,2})/(?=\d)#', '$2/$1/', trim($value));
        }
        $date = CsvReader::parseDate($value);

        return $date === null ? null : substr($date, 0, 10);
    }

    /**
     * @param array{line: int, values: list<string>} $raw
     * @param array<string, int> $columns
     * @return array{line: int, values: list<string>, cells: array<string, string>, errors: list<string>}
     */
    private static function row(array $raw, array $columns, string $preset, string $dateOrder): array
    {
        $cells = [];
        $errors = [];
        foreach (array_keys(self::COLUMNS) as $field) {
            $value = isset($columns[$field]) ? ReferentialParser::cleanCell($raw['values'][$columns[$field]] ?? '') : '';
            if ($preset === self::PRESET_SNIPEIT) {
                $value = SnipeItPreset::cell($value);
                $value = $field === 'state' ? SnipeItPreset::status($value) : $value;
            }
            if (in_array($field, self::PATHS, true)) {
                $value = ReferentialParser::normalizePath($value);
            }
            if ($field !== 'comment' && mb_strlen($value) > self::MAX_LENGTH) {
                $errors[] = 'too_long:' . $field;
            }
            $cells[$field] = $value;
        }
        foreach (['purchase_date', 'purchase_cost', 'warranty'] as $field) {
            if ($cells[$field] === '') {
                continue;
            }
            $parsed = match ($field) {
                'purchase_date' => self::parseDate($cells[$field], $dateOrder),
                'purchase_cost' => self::parseCost($cells[$field]),
                'warranty'      => self::parseWarranty($cells[$field]),
            };
            if ($parsed === null) {
                $errors[] = $field . '_invalid:' . $cells[$field];
            }
            $cells[$field] = $parsed ?? $cells[$field];
        }
        if ($cells['name'] . $cells['serial'] . $cells['asset_tag'] === '') {
            $errors[] = 'identity_missing';
        }

        return ['line' => $raw['line'], 'values' => $raw['values'], 'cells' => $cells, 'errors' => $errors];
    }

    /** Nombre de mois : « 36 », « 36 mois », « 36 months ». */
    private static function parseWarranty(string $value): ?string
    {
        if (preg_match('/^(\d{1,4})(?:\s*(?:mois|months?))?$/iu', $value, $match) !== 1 || (int) $match[1] > self::MAX_WARRANTY) {
            return null;
        }

        return (string) (int) $match[1];
    }
}
