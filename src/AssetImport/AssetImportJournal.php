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

use CommonDBTM;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\Import\ImportTransaction;

/**
 * Issue #608 : trace d'un import de matériels dans l'historique du plugin, et son annulation.
 *
 * Annuler ne supprime que les matériels créés par l'import et inchangés depuis : un matériel modifié,
 * inventorié, ou lié à un ticket, un contrat ou un document est gardé et signalé. Les intitulés créés
 * avec l'import restent en place.
 */
final class AssetImportJournal
{
    public const STATE_PRESENT = 'present';

    public const STATE_MODIFIED = 'modified';

    public const STATE_GONE = 'gone';

    private const FORMAT = 'configurationglpiauto-asset-import';

    /**
     * @param array<string, list<int>> $created type => identifiants
     * @return int Identifiant de l'entrée d'historique.
     */
    public static function record(array $created): int
    {
        $assets = [];
        $total = 0;
        foreach ($created as $itemtype => $ids) {
            foreach (AssetStore::load($itemtype, $ids) as $id => $asset) {
                $assets[$itemtype][$id] = $asset['signature'];
                $total++;
            }
        }

        // Entrée « manuelle » : jamais purgée automatiquement, et sans effet sur le suivi des écarts.
        return (int) (new ConfigHistory())->add([
            'is_manual' => 1,
            'label'     => sprintf(__('Import de matériels (%d)', 'configurationglpiauto'), $total),
            'snapshot'  => json_encode(['format' => self::FORMAT, 'assets' => $assets]),
        ]);
    }

    /**
     * Matériels d'une entrée d'historique (type => identifiant => signature), null si ce n'est pas un
     * import de matériels.
     *
     * @param array<array-key, mixed> $snapshot
     * @return array<string, array<int, string>>|null
     */
    public static function decode(array $snapshot): ?array
    {
        if (($snapshot['format'] ?? null) !== self::FORMAT) {
            return null;
        }
        $journal = [];
        foreach ((array) ($snapshot['assets'] ?? []) as $itemtype => $assets) {
            foreach (is_array($assets) ? $assets : [] as $id => $signature) {
                $journal[(string) $itemtype][(int) $id] = (string) $signature;
            }
        }

        return $journal;
    }

    /**
     * État actuel de chaque matériel créé. Un matériel que la personne ne peut pas consulter n'est pas
     * nommé.
     *
     * @param array<string, array<int, string>> $journal
     * @return list<array{id: int, type: string, state: string, name: string, url: string, can_undo: bool}>
     */
    public static function status(array $journal): array
    {
        $types = AssetTypes::all();
        $status = [];
        foreach (self::entries($journal) as [$itemtype, $id, $state, $item]) {
            $visible = $item !== null && $item->can($id, READ);
            $status[] = [
                'id'       => $id,
                'type'     => $types[$itemtype] ?? '',
                'state'    => $state,
                'name'     => $visible ? (string) $item->fields['name'] : '',
                'url'      => $visible ? (string) $item::getFormURLWithID($id) : '',
                'can_undo' => $state === self::STATE_PRESENT && $item !== null && (bool) $item->can($id, PURGE),
            ];
        }

        return $status;
    }

    /**
     * Supprime les matériels de cet import encore présents et inchangés.
     *
     * @param array<string, array<int, string>> $journal
     * @return array{deleted: int, modified: int, gone: int, denied: int}
     */
    public static function undo(array $journal): array
    {
        return ImportTransaction::run(static function () use ($journal): array {
            $result = ['deleted' => 0, 'modified' => 0, 'gone' => 0, 'denied' => 0];
            foreach (self::entries($journal) as [, $id, $state, $item]) {
                if ($item === null || $state !== self::STATE_PRESENT) {
                    $result[$state === self::STATE_MODIFIED ? 'modified' : 'gone']++;
                    continue;
                }
                $deleted = $item->can($id, PURGE) && $item->delete(['id' => $id], true);
                $result[$deleted ? 'deleted' : 'denied']++;
            }

            return $result;
        });
    }

    /**
     * Matériels du journal avec leur état et leur objet déjà lu : can() ne refait pas de requête.
     *
     * @param array<string, array<int, string>> $journal
     * @return iterable<array{0: string, 1: int, 2: string, 3: CommonDBTM|null}>
     */
    private static function entries(array $journal): iterable
    {
        $types = AssetTypes::all();
        foreach ($journal as $itemtype => $assets) {
            $current = isset($types[$itemtype]) ? AssetStore::load($itemtype, array_keys($assets)) : [];
            foreach ($assets as $id => $signature) {
                $item = isset($current[$id]) ? getItemForItemtype($itemtype) : null;
                if (!$item instanceof CommonDBTM) {
                    yield [$itemtype, $id, self::STATE_GONE, null];
                    continue;
                }
                $item->fields = $current[$id]['fields'];
                yield [$itemtype, $id, $current[$id]['signature'] === $signature ? self::STATE_PRESENT : self::STATE_MODIFIED, $item];
            }
        }
    }
}
