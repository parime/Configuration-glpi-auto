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
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;

/**
 * Issue #583 : lecture d'un tableau de référentiels (entités, lieux, groupes, catégories de
 * tickets, catégories de la base de connaissances, fabricants) exporté d'un tableur en CSV, sans
 * base ni GLPI (testée unitairement).
 *
 * Les colonnes sont reconnues par leur titre (français ou anglais, accents et casse ignorés).
 * L'arborescence s'écrit soit avec une colonne « parent » (chemin complet du parent, niveaux
 * séparés par « > »), soit avec une seule colonne « nom complet ». Chaque ligne est validée une
 * par une ; rien n'est deviné.
 */
final class ReferentialParser
{
    public const MAX_ROWS = 2000;

    public const MAX_BYTES = 2 * 1024 * 1024;

    public const SEPARATOR = ' > ';

    /** Longueur maximale des champs texte courts de GLPI (varchar(255)). */
    private const MAX_LENGTH = 255;

    /** Titres de colonne reconnus pour chaque champ (comparés après CsvReader::slug()). */
    private const ALIASES = [
        'name'                => ['nom', 'name', 'libelle', 'intitule', 'designation'],
        'completename'        => ['nom complet', 'chemin', 'chemin complet', 'complete name', 'completename', 'full name', 'path'],
        'parent'              => ['parent', 'rattachement', 'parent complet', 'entite parente', 'lieu parent', 'groupe parent', 'categorie parente'],
        'code'                => ['code', 'reference', 'ref'],
        'comment'             => ['commentaire', 'commentaires', 'comment', 'comments', 'description', 'notes', 'note'],
        'address'             => ['adresse', 'address', 'rue', 'street'],
        'postcode'            => ['code postal', 'cp', 'postcode', 'postal code', 'zip', 'zip code'],
        'town'                => ['ville', 'commune', 'town', 'city'],
        'state'               => ['region', 'departement', 'state', 'province'],
        'country'             => ['pays', 'country'],
        'building'            => ['batiment', 'building'],
        'room'                => ['salle', 'piece', 'room'],
        'latitude'            => ['latitude', 'lat'],
        'longitude'           => ['longitude', 'lon', 'lng', 'long'],
        'phonenumber'         => ['telephone', 'tel', 'phone', 'phone number', 'phonenumber'],
        'email'               => ['email', 'e mail', 'courriel', 'mail', 'adresse electronique'],
        'website'             => ['site web', 'site internet', 'website', 'web'],
        'registration_number' => ['siret', 'siren', 'numero d enregistrement', 'registration number', 'immatriculation'],
    ];

    /** Titres des colonnes du modèle téléchargeable (reconnus à l'import comme les alias). */
    private const HEADERS = [
        'name' => 'nom', 'parent' => 'parent', 'code' => 'code', 'comment' => 'commentaire', 'address' => 'adresse',
        'postcode' => 'code postal', 'town' => 'ville', 'state' => 'région', 'country' => 'pays',
        'building' => 'bâtiment', 'room' => 'salle', 'latitude' => 'latitude', 'longitude' => 'longitude',
        'phonenumber' => 'téléphone', 'email' => 'courriel', 'website' => 'site web', 'registration_number' => 'siret',
    ];

    /**
     * Types importables : clé => [classe GLPI, arborescence, rattachée à une entité, champs
     * reconnus en plus du nom]. Seuls les référentiels que l'assistant crée déjà par ses étapes.
     */
    public const TYPES = [
        'entity'           => ['Entity', true, false, ['comment', 'address', 'postcode', 'town', 'state', 'country', 'phonenumber', 'email', 'website', 'registration_number']],
        'location'         => ['Location', true, true, ['code', 'comment', 'address', 'postcode', 'town', 'state', 'country', 'building', 'room', 'latitude', 'longitude']],
        'group'            => ['Group', true, true, ['code', 'comment']],
        'itilcategory'     => ['ITILCategory', true, true, ['code', 'comment']],
        'knowbasecategory' => ['KnowbaseItemCategory', true, true, ['comment']],
        'manufacturer'     => ['Manufacturer', false, false, ['comment']],
    ];

    /** Lignes d'exemple du modèle téléchargeable (données fictives). */
    private const EXAMPLES = [
        'entity' => [
            ['Client Exemple', '', 'Client fictif', '1 rue de l\'Exemple', '75000', 'Paris', '', 'France', '01 00 00 00 00', 'contact@exemple.invalid', '', ''],
            ['Agence Nord', 'Client Exemple', '', '', '59000', 'Lille', '', 'France', '', '', '', ''],
        ],
        'location' => [
            ['Siège', '', 'SIE', '', '1 rue de l\'Exemple', '75000', 'Paris', '', 'France', '', '', '48.8566', '2.3522'],
            ['Bâtiment A', 'Siège', 'SIE-A', '', '', '', '', '', '', 'A', '', '', ''],
            ['Salle 101', 'Siège > Bâtiment A', '', '', '', '', '', '', '', 'A', '101', '', ''],
        ],
        'group' => [
            ['Support', '', 'SUP', 'Équipe d\'assistance'],
            ['Niveau 1', 'Support', 'SUP-N1', ''],
        ],
        'itilcategory' => [
            ['Matériel', '', 'MAT', ''],
            ['Imprimante', 'Matériel', 'MAT-IMP', 'Panne ou consommable'],
        ],
        'knowbasecategory' => [
            ['Procédures', '', ''],
            ['Messagerie', 'Procédures', 'Configuration des postes'],
        ],
        'manufacturer' => [
            ['Fabricant Exemple', 'Fabricant fictif'],
        ],
    ];

    public static function isType(string $type): bool
    {
        return array_key_exists($type, self::TYPES);
    }

    public static function itemtype(string $type): string
    {
        return self::TYPES[$type][0] ?? '';
    }

    public static function isTree(string $type): bool
    {
        return (bool) (self::TYPES[$type][1] ?? false);
    }

    public static function hasEntity(string $type): bool
    {
        return (bool) (self::TYPES[$type][2] ?? false);
    }

    /**
     * Champs reconnus pour un type, dans l'ordre du modèle : nom, parent (arborescence), puis les
     * autres champs.
     *
     * @return list<string>
     */
    public static function fields(string $type): array
    {
        if (!self::isType($type)) {
            return [];
        }

        return array_merge(['name'], self::isTree($type) ? ['parent'] : [], self::TYPES[$type][3]);
    }

    /**
     * Modèle téléchargeable : ligne de titres (premier alias français de chaque champ) puis lignes
     * d'exemple fictives.
     *
     * @return list<list<string>>
     */
    public static function template(string $type): array
    {
        $header = array_map(static fn (string $field): string => self::HEADERS[$field], self::fields($type));

        return array_merge([$header], self::EXAMPLES[$type] ?? []);
    }

    /**
     * Champs que l'on peut relier à une colonne, avec leurs titres reconnus.
     *
     * @return array<string, list<string>>
     */
    public static function mappable(string $type): array
    {
        $fields = array_merge(self::fields($type), self::isTree($type) ? ['completename'] : []);

        return array_intersect_key(self::ALIASES, array_flip($fields));
    }

    /**
     * @param array<array-key, mixed>|null $chosen colonnes choisies à l'écran (champ => position), ou
     *        null pour reprendre la correspondance enregistrée, à défaut les titres reconnus
     * @param array<string, string> $saved correspondance enregistrée (champ => titre)
     * @return array{
     *     header: list<string>,
     *     columns: array<string, int>,
     *     samples: list<string>,
     *     ignored: list<string>,
     *     duplicates: list<string>,
     *     missing_name: bool,
     *     unclosed_quote: bool,
     *     truncated: bool,
     *     rows: list<array{line: int, name: string, parent: string, path: string, depth: int,
     *         fields: array<string, string>, values: list<string>, errors: list<string>}>
     * }
     */
    public static function parse(string $content, string $type, ?array $chosen = null, array $saved = []): array
    {
        $read = CsvReader::read($content, self::MAX_ROWS + 1);
        $header = $read['header'];
        $fields = self::mappable($type);
        $columns = match (true) {
            $chosen !== null => CsvColumns::normalize($chosen, count($header), $fields),
            $saved !== []    => CsvColumns::fromProfile($header, $saved, $fields),
            default          => self::suggest($header, $fields),
        };
        $missingName = !isset($columns['name']) && !isset($columns['completename']);
        // Guillemet ouvert et jamais refermé : tout ce qui suit est lu comme une seule cellule.
        $unclosed = substr_count(CsvReader::toUtf8($content), '"') % 2 === 1;
        $rows = [];
        foreach ($missingName ? [] : array_slice($read['rows'], 0, self::MAX_ROWS) as $raw) {
            $row = self::row($raw['line'], $raw['values'], $columns, $type);
            if ($row === null) {
                continue;
            }
            if (trim(implode('', array_slice($raw['values'], count($header)))) !== '') {
                $row['errors'][] = 'too_many_cells';
            }
            if ($unclosed && str_contains(implode('', $raw['values']), "\n")) {
                $row['errors'][] = 'unclosed_quote';
            }
            $rows[] = $row;
        }
        $slugs = array_map([CsvReader::class, 'slug'], $header);
        $repeated = array_filter(array_count_values(array_filter($slugs)), static fn (int $count): bool => $count > 1);

        return [
            'header'         => $header,
            'columns'        => $columns,
            'samples'        => CsvColumns::samples($header, array_slice($read['rows'], 0, 50), 2),
            'ignored'        => array_values(array_filter(array_diff_key($header, array_flip($columns)), static fn (string $label): bool => $label !== '')),
            'duplicates'     => array_values(array_intersect_key($header, array_unique(array_intersect($slugs, array_keys($repeated))))),
            'missing_name'   => $missingName,
            'unclosed_quote' => $unclosed && str_contains(implode('', $header), "\n"),
            'truncated'      => count($read['rows']) > self::MAX_ROWS,
            'rows'           => self::markDuplicates($rows),
        ];
    }

    /**
     * Colonnes choisies dont le titre est vide ou porté par plusieurs colonnes : enregistrées par leur
     * titre, elles ne pourraient pas être retrouvées dans le fichier suivant.
     *
     * @param list<string> $header
     * @param array<string, int> $columns
     * @return list<int> positions
     */
    public static function unsavable(array $header, array $columns): array
    {
        $slugs = array_map([CsvReader::class, 'slug'], $header);

        return array_values(array_unique(array_filter(
            $columns,
            static fn (int $position): bool => $slugs[$position] === '' || count(array_keys($slugs, $slugs[$position], true)) > 1
        )));
    }

    /**
     * Lignes gardées dans un Blueprint (champ => valeur), revérifiées comme celles d'un tableau.
     *
     * @param list<array<string, string>> $records
     * @return list<array{line: int, name: string, parent: string, path: string, depth: int,
     *     fields: array<string, string>, values: list<string>, errors: list<string>}>
     */
    public static function fromRecords(string $type, array $records): array
    {
        $columns = array_flip(self::fields($type));
        $rows = [];
        foreach ($records as $index => $record) {
            $values = array_map(static fn (string $field): string => $record[$field] ?? '', array_keys($columns));
            $row = self::row($index + 1, $values, $columns, $type);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return self::markDuplicates($rows);
    }

    /** Chemin normalisé : niveaux séparés par « > », espaces superflues retirées. */
    public static function normalizePath(string $path): string
    {
        $parts = array_filter(
            array_map(static fn (string $part): string => trim((string) preg_replace('/\s+/u', ' ', $part)), explode('>', $path)),
            static fn (string $part): bool => $part !== ''
        );

        return implode(self::SEPARATOR, $parts);
    }

    /**
     * Valeur d'une cellule : espaces retirées, apostrophe de protection retirée (ajoutée par
     * CsvCell devant une valeur qui commence par = + - @, pour qu'une ligne exportée puisse être
     * corrigée puis réimportée telle quelle).
     */
    public static function cleanCell(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\'[=+\-@]/', $value) === 1) {
            $value = substr($value, 1);
        }

        return $value;
    }

    /**
     * Première colonne dont le titre est reconnu, pour chaque champ.
     *
     * @param list<string> $header
     * @param array<string, list<string>> $fields
     * @return array<string, int>
     */
    private static function suggest(array $header, array $fields): array
    {
        $columns = [];
        foreach ($header as $position => $label) {
            $slug = CsvReader::slug($label);
            foreach ($fields as $field => $aliases) {
                if (in_array($slug, $aliases, true)) {
                    $columns[$field] ??= $position;
                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * @param list<string> $values
     * @param array<string, int> $columns
     * @return array{line: int, name: string, parent: string, path: string, depth: int,
     *     fields: array<string, string>, values: list<string>, errors: list<string>}|null
     */
    private static function row(int $line, array $values, array $columns, string $type): ?array
    {
        $get = static fn (string $field): string => isset($columns[$field]) ? self::cleanCell((string) ($values[$columns[$field]] ?? '')) : '';
        if (implode('', array_map('trim', $values)) === '') {
            return null;
        }
        $errors = [];
        $name = $get('name');
        $parent = self::isTree($type) ? self::normalizePath($get('parent')) : '';
        $complete = $get('completename');
        if ($complete !== '' && $name === '') {
            $parts = explode(self::SEPARATOR, self::normalizePath($complete));
            $name = (string) array_pop($parts);
            $parent = $parent !== '' ? $parent : implode(self::SEPARATOR, $parts);
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '') {
            $errors[] = 'name_missing';
        } elseif (str_contains($name, '>')) {
            $errors[] = 'name_separator';
        }

        $fields = [];
        foreach (self::TYPES[$type][3] as $field) {
            $value = $get($field);
            if ($value === '') {
                continue;
            }
            $fields[$field] = $value;
            if (!in_array($field, ['comment', 'address'], true) && mb_strlen($value) > self::MAX_LENGTH) {
                $errors[] = 'too_long:' . $field;
            }
        }
        if (mb_strlen($name) > self::MAX_LENGTH) {
            $errors[] = 'too_long:name';
        }
        foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
            if (isset($fields[$field])) {
                $number = str_replace(',', '.', $fields[$field]);
                if (!is_numeric($number) || abs((float) $number) > $limit) {
                    $errors[] = 'coordinate:' . $field;
                } else {
                    $fields[$field] = $number;
                }
            }
        }
        if (isset($fields['email']) && filter_var($fields['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'email';
        }

        $path = $parent !== '' ? $parent . self::SEPARATOR . $name : $name;

        return [
            'line'   => $line,
            'name'   => $name,
            'parent' => $parent,
            'path'   => $path,
            'depth'  => substr_count($path, self::SEPARATOR),
            'fields' => $fields,
            'values' => $values,
            'errors' => $errors,
        ];
    }

    /**
     * Deux lignes du même tableau pour le même chemin : la seconde est en erreur.
     *
     * @param list<array{line: int, name: string, parent: string, path: string, depth: int,
     *     fields: array<string, string>, values: list<string>, errors: list<string>}> $rows
     * @return list<array{line: int, name: string, parent: string, path: string, depth: int,
     *     fields: array<string, string>, values: list<string>, errors: list<string>}>
     */
    private static function markDuplicates(array $rows): array
    {
        $seen = [];
        foreach ($rows as $index => $row) {
            if ($row['name'] === '') {
                continue;
            }
            $key = mb_strtolower($row['path']);
            if (isset($seen[$key])) {
                $rows[$index]['errors'][] = 'duplicate_in_file:' . $seen[$key];
                continue;
            }
            $seen[$key] = $row['line'];
        }

        return $rows;
    }
}
