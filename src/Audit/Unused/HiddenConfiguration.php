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

namespace GlpiPlugin\Configurationglpiauto\Audit\Unused;

use CommonDBTM;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\Import\ImportTransaction;
use Group;
use ITILCategory;

/**
 * Issue #616 : masquer, après confirmation, ce qui ne sert plus, et le rétablir.
 *
 * Seuls les catégories et les groupes ont dans GLPI des réglages « proposé dans... » : les mettre tous
 * à « Non » retire l'élément des listes de choix, sans toucher à ses données. Les anciennes valeurs
 * sont gardées dans l'historique du plugin, d'où l'élément est rétabli tel qu'il était.
 *
 * @phpstan-type Entry array{itemtype: class-string<CommonDBTM>, id: int, before: array<string, int>}
 */
final class HiddenConfiguration
{
    public const STATE_HIDDEN = 'hidden';

    /** Un réglage « proposé dans... » a été remis à « Oui » : rétabli ici ou depuis la fiche. */
    public const STATE_SHOWN = 'shown';

    public const STATE_GONE = 'gone';

    private const FORMAT = 'configurationglpiauto-hidden-items';

    /** Réglages « proposé dans... », par type. */
    private const FLAGS = [
        ITILCategory::class => ['is_helpdeskvisible', 'is_incident', 'is_request', 'is_problem', 'is_change'],
        Group::class        => ['is_requester', 'is_watcher', 'is_assign', 'is_task', 'is_notify', 'is_itemgroup', 'is_usergroup', 'is_manager'],
    ];

    /** Vrai si GLPI permet de masquer ce type d'élément sans rien perdre. */
    public static function supports(?string $class): bool
    {
        return isset(self::FLAGS[$class ?? '']);
    }

    /** @return array<string, int> critères d'un élément proposé nulle part */
    public static function criteria(string $class): array
    {
        return array_fill_keys(self::FLAGS[$class] ?? [], 0);
    }

    /**
     * Masque des éléments, seulement ceux que l'audit, refait à cet instant, dit encore inutilisés.
     * Le droit de modifier la configuration est vérifié par l'appelant, celui sur chaque élément ici.
     *
     * @phpstan-impure
     * @param list<int> $ids
     * @return array{hidden: int, refused: int, journal: int}
     */
    public static function hide(string $key, array $ids): array
    {
        $class = UnusedTypes::all()[$key]['class'] ?? null;
        $ids   = array_values(array_unique($ids));
        if ($class === null || !self::supports($class)) {
            return ['hidden' => 0, 'refused' => count($ids), 'journal' => 0];
        }
        $proven = array_intersect($ids, UnusedConfiguration::provenUnused($key));

        $entries = ImportTransaction::run(static function () use ($class, $proven, &$journal): array {
            $entries = [];
            foreach (self::load($class, $proven) as $id => $item) {
                $before = self::flags($item);
                if ($item->can($id, UPDATE) && $item->update(['id' => $id] + self::criteria($class))) {
                    $entries[] = ['itemtype' => $class, 'id' => $id, 'before' => $before];
                }
            }
            $journal = $entries === [] ? 0 : self::record($class, $entries);

            return $entries;
        });
        UnusedConfiguration::reset();

        return ['hidden' => count($entries), 'refused' => count($ids) - count($entries), 'journal' => (int) $journal];
    }

    /**
     * Entrée « manuelle » : jamais purgée automatiquement, et sans effet sur le suivi des écarts.
     *
     * @param class-string<CommonDBTM> $class
     * @param list<Entry>              $entries
     */
    private static function record(string $class, array $entries): int
    {
        $id = (int) (new ConfigHistory())->add([
            'is_manual' => 1,
            'label'     => sprintf(__('Éléments masqués : %1$s (%2$d)', 'configurationglpiauto'), $class::getTypeName(count($entries)), count($entries)),
            'snapshot'  => json_encode(['format' => self::FORMAT, 'items' => $entries]),
        ]);
        if ($id <= 0) {
            // Sans trace, rien ne pourrait être rétabli : la transaction est annulée.
            throw new \RuntimeException('Hidden items could not be recorded in the history');
        }

        return $id;
    }

    /**
     * Contenu d'une entrée d'historique, null si ce ne sont pas des éléments masqués.
     *
     * @param array<array-key, mixed> $snapshot
     * @return list<Entry>|null
     */
    public static function decode(array $snapshot): ?array
    {
        if (($snapshot['format'] ?? null) !== self::FORMAT) {
            return null;
        }
        $entries = [];
        foreach ((array) ($snapshot['items'] ?? []) as $item) {
            $class = is_array($item) ? $item['itemtype'] ?? null : null;
            if (!in_array($class, array_keys(self::FLAGS), true)) {
                continue;
            }
            $before    = array_intersect_key((array) ($item['before'] ?? []), self::criteria($class));
            $entries[] = ['itemtype' => $class, 'id' => (int) ($item['id'] ?? 0), 'before' => array_map(intval(...), $before)];
        }

        return $entries;
    }

    /**
     * État actuel de chaque élément masqué. Un élément que la personne ne peut pas consulter n'est pas
     * nommé.
     *
     * @param list<Entry> $journal
     * @return list<array{id: int, type: string, state: string, name: string, url: string, can_restore: bool, confirm_url: string}>
     */
    public static function status(array $journal): array
    {
        $status = [];
        foreach (self::items($journal) as [$entry, $state, $item]) {
            $class    = $entry['itemtype'];
            $id       = $entry['id'];
            $visible  = $item !== null && $item->can($id, READ);
            $status[] = [
                'id'          => $id,
                'type'        => $class::getTypeName(1),
                'state'       => $state,
                'name'        => $visible ? (string) ($item->fields['completename'] ?? $item->fields['name']) : '',
                'url'         => $visible ? (string) $class::getFormURLWithID($id) : '',
                'can_restore' => $state === self::STATE_HIDDEN && $item !== null && (bool) $item->can($id, UPDATE),
                'confirm_url' => $item !== null && !$visible ? UnusedConfiguration::confirmUrl($class) : '',
            ];
        }

        return $status;
    }

    /**
     * Rend à chaque élément encore masqué ses réglages d'avant.
     *
     * @phpstan-impure
     * @param list<Entry> $journal
     * @return array{restored: int, shown: int, gone: int, denied: int}
     */
    public static function restore(array $journal): array
    {
        $result = ImportTransaction::run(static function () use ($journal): array {
            $result = ['restored' => 0, 'shown' => 0, 'gone' => 0, 'denied' => 0];
            foreach (self::items($journal) as [$entry, $state, $item]) {
                if ($item === null || $state !== self::STATE_HIDDEN) {
                    $result[$state === self::STATE_SHOWN ? 'shown' : 'gone']++;
                    continue;
                }
                $done = $item->can($entry['id'], UPDATE) && $item->update(['id' => $entry['id']] + $entry['before']);
                $result[$done ? 'restored' : 'denied']++;
            }

            return $result;
        });
        UnusedConfiguration::reset();

        return $result;
    }

    /**
     * @param list<Entry> $journal
     * @return iterable<array{0: Entry, 1: string, 2: CommonDBTM|null}>
     */
    private static function items(array $journal): iterable
    {
        $loaded = [];
        foreach (array_keys(self::FLAGS) as $class) {
            $ids            = array_column(array_filter($journal, static fn (array $entry): bool => $entry['itemtype'] === $class), 'id');
            $loaded[$class] = self::load($class, $ids);
        }
        foreach ($journal as $entry) {
            $item  = $loaded[$entry['itemtype']][$entry['id']] ?? null;
            $state = match (true) {
                $item === null                      => self::STATE_GONE,
                array_sum(self::flags($item)) === 0 => self::STATE_HIDDEN,
                default                             => self::STATE_SHOWN,
            };
            yield [$entry, $state, $item];
        }
    }

    /**
     * Éléments lus en une requête : can() ne les relit pas.
     *
     * @param class-string<CommonDBTM> $class
     * @param array<int>               $ids
     * @return array<int, CommonDBTM>
     */
    private static function load(string $class, array $ids): array
    {
        global $DB;

        $items = [];
        foreach ($ids === [] ? [] : $DB->request(['FROM' => $class::getTable(), 'WHERE' => ['id' => array_values($ids)]]) as $row) {
            $item = new $class();
            $item->getFromResultSet($row);
            $items[(int) $row['id']] = $item;
        }

        return $items;
    }

    /** @return array<string, int> */
    private static function flags(CommonDBTM $item): array
    {
        return array_map(intval(...), array_intersect_key($item->fields, self::criteria($item::class)));
    }
}
