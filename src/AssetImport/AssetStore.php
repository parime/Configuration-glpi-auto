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

use Change_Item;
use CommonDBTM;
use Contract_Item;
use Document_Item;
use Group_Item;
use Infocom;
use Item_Problem;
use Item_Ticket;
use NetworkPort;
use ReservationItem;

/**
 * Issue #608 : lecture groupée des matériels de GLPI, une requête par type quel que soit le nombre de
 * lignes : matériels déjà présents, et état des matériels créés par un import.
 */
final class AssetStore
{
    /** Éléments liés à un matériel : en ajouter un compte comme une modification. */
    private const LINKS = [
        Item_Ticket::class, Item_Problem::class, Change_Item::class, Contract_Item::class, Document_Item::class,
        Group_Item::class, NetworkPort::class, ReservationItem::class,
    ];

    /**
     * Matériels des entités de la session (corbeille comprise) qui ont un des numéros ou des noms
     * cherchés. Un matériel que la personne ne peut pas consulter n'est ni nommé ni lié.
     *
     * @param list<string> $serials numéros de série, cherchés dans tous les types
     * @param list<string> $tags numéros d'inventaire, cherchés dans tous les types
     * @param array<string, list<string>> $names type => noms des lignes sans aucun numéro
     * @return array<string, array{type: string, name: string, url: string, deleted: bool}> par clé (key())
     */
    public static function findExisting(array $serials, array $tags, array $names): array
    {
        $found = [];
        foreach (AssetTypes::all() as $itemtype => $label) {
            $or = array_filter([
                'serial'      => $serials,
                'otherserial' => $tags,
                'name'        => $names[$itemtype] ?? [],
            ], static fn (array $values): bool => $values !== []);
            $item = getItemForItemtype($itemtype);
            if ($or === [] || !$item instanceof CommonDBTM) {
                continue;
            }
            $restrict = getEntitiesRestrictCriteria($itemtype::getTable(), '', '', $item->maybeRecursive());
            foreach (self::rows($itemtype, [['OR' => $or], ['is_template' => 0], $restrict]) as $fields) {
                $item->fields = $fields;
                $visible = (bool) $item->can((int) $fields['id'], READ);
                $match = [
                    'type'    => $label,
                    'name'    => $visible ? (string) $fields['name'] : '',
                    'url'     => $visible ? (string) $itemtype::getFormURLWithID((int) $fields['id']) : '',
                    'deleted' => (int) $fields['is_deleted'] === 1,
                ];
                $found[self::key('serial', (string) $fields['serial'])] ??= $match;
                $found[self::key('asset_tag', (string) $fields['otherserial'])] ??= $match;
                $found[self::key('name', (string) $fields['name'], $itemtype)] ??= $match;
            }
        }

        return $found;
    }

    /** Clé de comparaison d'un numéro (tous types confondus) ou d'un nom (dans son type). */
    public static function key(string $field, string $value, string $itemtype = ''): string
    {
        return $field . ':' . $itemtype . ':' . mb_strtolower(trim($value));
    }

    /**
     * Matériels par identifiant, avec une signature de leur contenu, de leurs données d'achat et de
     * leurs liens.
     *
     * @param list<int> $ids
     * @return array<int, array{fields: array<string, mixed>, signature: string}>
     */
    public static function load(string $itemtype, array $ids): array
    {
        $assets = [];
        if ($ids === [] || !is_a($itemtype, CommonDBTM::class, true)) {
            return $assets;
        }
        $extra = self::infocoms($itemtype, $ids);
        foreach (self::LINKS as $link) {
            foreach (self::linkIds($link::getTable(), $itemtype, $ids) as $id => $links) {
                $extra[$id][$link] = $links;
            }
        }
        foreach (self::rows($itemtype, [['id' => $ids]]) as $fields) {
            $id = (int) $fields['id'];
            $content = array_diff_key($fields, ['date_mod' => true]);
            $assets[$id] = [
                'fields'    => $fields,
                'signature' => hash('sha256', (string) json_encode([$content, $extra[$id] ?? []], JSON_INVALID_UTF8_SUBSTITUTE)),
            ];
        }

        return $assets;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    private static function infocoms(string $itemtype, array $ids): array
    {
        global $DB;

        $infocoms = [];
        foreach ($DB->request(['FROM' => Infocom::getTable(), 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $ids]]) as $row) {
            $infocoms[(int) $row['items_id']]['infocom'] = array_diff_key($row, ['date_mod' => true]);
        }

        return $infocoms;
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<int>>
     */
    private static function linkIds(string $table, string $itemtype, array $ids): array
    {
        global $DB;

        $links = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'items_id'],
            'FROM'   => $table,
            'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $ids],
            'ORDER'  => 'id',
        ]) as $row) {
            $links[(int) $row['items_id']][] = (int) $row['id'];
        }

        return $links;
    }

    /**
     * Les actifs personnalisés partagent une table : le critère du cœur les limite à leur définition.
     *
     * @param class-string<CommonDBTM> $itemtype
     * @param list<array<array-key, mixed>> $where
     * @return iterable<array<string, mixed>>
     */
    private static function rows(string $itemtype, array $where): iterable
    {
        global $DB;

        $where[] = $itemtype::getSystemSQLCriteria();

        return $DB->request([
            'FROM'  => $itemtype::getTable(),
            'WHERE' => array_values(array_filter($where, static fn (array $criteria): bool => $criteria !== [])),
        ]);
    }
}
