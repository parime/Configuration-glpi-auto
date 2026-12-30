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

use CommonDBTM;
use Computer;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImporter;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetTableParser;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use GlpiPlugin\Configurationglpiauto\Import\ImportTransaction;
use Manufacturer;
use Session;
use Software;
use SoftwareVersion;

/**
 * Issue #617 : éléments de configuration d'iTop. Serveurs et PC passent par l'import de parc
 * (AssetImporter : droits, matériel déjà présent reconnu, historique annulable) ; les logiciels, que
 * cet import ne connaît pas, sont créés ici avec leur version. Rien d'existant n'est modifié.
 */
final class ItopAssets
{
    public static function canImportComputers(): bool
    {
        return (bool) Computer::canCreate();
    }

    public static function canImportSoftware(): bool
    {
        return (bool) Software::canCreate();
    }

    /**
     * Ce que ferait l'import, sans rien écrire.
     *
     * @param list<array{organization: string, cells: array<string, string>}> $assets
     * @param array<string, array{entities_id: int, itilcategories_id: int}> $entityMap
     * @return array{create: int, same: int, refused: list<string>}
     */
    public static function preview(array $assets, array $entityMap, int $defaultEntity): array
    {
        $result = ['create' => 0, 'same' => 0, 'refused' => []];
        foreach (self::byEntity($assets, $entityMap, $defaultEntity) as $entitiesId => $rows) {
            foreach (AssetImporter::preview($rows, self::options($entitiesId)) as $row) {
                match ($row['action']) {
                    AssetImporter::ACTION_CREATE => $result['create']++,
                    AssetImporter::ACTION_SAME   => $result['same']++,
                    default                      => $result['refused'][] = (string) $row['cells']['name'],
                };
            }
        }

        return $result;
    }

    /**
     * @param list<array{organization: string, cells: array<string, string>}> $assets
     * @param array<string, array{entities_id: int, itilcategories_id: int}> $entityMap
     * @return array{created: int, unchanged: int, errors: list<string>}
     */
    public static function import(array $assets, array $entityMap, int $defaultEntity): array
    {
        $result = ['created' => 0, 'unchanged' => 0, 'errors' => []];
        foreach (self::byEntity($assets, $entityMap, $defaultEntity) as $entitiesId => $rows) {
            $imported = AssetImporter::import($rows, self::options($entitiesId));
            $result['created'] += $imported['created'];
            $result['unchanged'] += $imported['unchanged'];
            $result['errors'] = array_merge($result['errors'], $imported['errors']);
        }

        return $result;
    }

    /** @return array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} */
    private static function options(int $entitiesId): array
    {
        return AssetImporter::options($entitiesId, true, Computer::class, [
            'Server' => Computer::class, 'PC' => Computer::class, 'Laptop' => Computer::class, 'Desktop' => Computer::class,
        ]);
    }

    /**
     * Lignes au format d'AssetTableParser, par entité d'arrivée.
     *
     * @param list<array{organization: string, cells: array<string, string>}> $assets
     * @param array<string, array{entities_id: int, itilcategories_id: int}> $entityMap
     * @return array<int, list<array<string, mixed>>>
     */
    private static function byEntity(array $assets, array $entityMap, int $defaultEntity): array
    {
        $empty = array_fill_keys(array_keys(AssetTableParser::COLUMNS), '');
        $rows = [];
        foreach ($assets as $index => $asset) {
            $entitiesId = $entityMap[$asset['organization']]['entities_id'] ?? $defaultEntity;
            $rows[$entitiesId][] = [
                'line'   => $index + 1,
                'values' => [],
                'cells'  => $asset['cells'] + $empty,
                'errors' => [],
            ];
        }

        return $rows;
    }

    /**
     * Logiciels et versions absents, créés dans l'entité de l'import.
     *
     * @param list<array{name: string, vendor: string, version: string}> $software
     * @return array{created: int, unchanged: int, refused: list<string>}
     */
    public static function importSoftware(array $software, int $entitiesId): array
    {
        return ImportTransaction::run(static function () use ($software, $entitiesId): array {
            $result = ['created' => 0, 'unchanged' => 0, 'refused' => []];
            foreach ($software as $entry) {
                if ($entry['name'] === '') {
                    continue;
                }
                [$softwareId, $new] = self::findOrCreate(Software::class, [
                    'name'             => $entry['name'],
                    'entities_id'      => $entitiesId,
                    'is_recursive'     => Session::haveRecursiveAccessToEntity($entitiesId) ? 1 : 0,
                    'manufacturers_id' => $entry['vendor'] === '' ? 0 : self::findOrCreate(Manufacturer::class, ['name' => $entry['vendor']])[0],
                    'comment'          => __('Logiciel importé d\'iTop', 'configurationglpiauto'),
                ], getEntitiesRestrictCriteria(Software::getTable(), '', $entitiesId, true) + ['is_deleted' => 0, 'is_template' => 0]);
                if ($softwareId > 0 && $entry['version'] !== '') {
                    [$versionId, $newVersion] = self::findOrCreate(
                        SoftwareVersion::class,
                        ['name' => $entry['version'], 'softwares_id' => $softwareId],
                        ['softwares_id' => $softwareId]
                    );
                    $new = $new || $newVersion;
                    $softwareId = $versionId;
                }
                if ($softwareId === 0) {
                    $result['refused'][] = $entry['name'];
                } else {
                    $result[$new ? 'created' : 'unchanged']++;
                }
            }

            return $result;
        });
    }

    /**
     * Objet du même nom (sans tenir compte de la casse ni des accents), sinon créé si la personne en a
     * le droit.
     *
     * @param class-string<CommonDBTM> $class
     * @param array<string, mixed> $input
     * @param array<array-key, mixed> $scope
     * @return array{0: int, 1: bool} identifiant (0 : refusé), et vrai s'il vient d'être créé
     */
    private static function findOrCreate(string $class, array $input, array $scope = []): array
    {
        global $DB;

        $slug = CsvReader::slug((string) $input['name']);
        foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => $class::getTable(), 'WHERE' => ['name' => $input['name']] + $scope]) as $row) {
            if (CsvReader::slug((string) $row['name']) === $slug) {
                return [(int) $row['id'], false];
            }
        }
        $item = new $class();
        $id = $item->can(-1, CREATE, $input) ? (int) $item->add($input) : 0;

        return [$id, $id > 0];
    }
}
