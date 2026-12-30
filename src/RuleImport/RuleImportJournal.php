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

namespace GlpiPlugin\Configurationglpiauto\RuleImport;

use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use Throwable;

/**
 * Issue #609 : trace d'un import de règles dans l'historique du plugin, et son annulation.
 *
 * L'entrée ne contient pas une configuration mais la liste des règles créées. Annuler ne supprime
 * que ces règles-là, reconnues par leur identifiant et leur identifiant unique (uuid), et seulement
 * si leurs critères et leurs actions n'ont pas changé depuis : une règle retravaillée par
 * l'administrateur est gardée et signalée.
 */
final class RuleImportJournal
{
    public const STATE_PRESENT = 'present';

    public const STATE_MODIFIED = 'modified';

    public const STATE_GONE = 'gone';

    private const FORMAT = 'configurationglpiauto-rule-import';

    /**
     * @param list<array{id: int, uuid: string, signature: string}> $rules
     * @return int Identifiant de l'entrée d'historique.
     */
    public static function record(string $type, array $rules): int
    {
        // Entrée « manuelle » : jamais purgée automatiquement, et sans effet sur le suivi des écarts,
        // qui ne regarde que les sauvegardes automatiques.
        return (int) (new ConfigHistory())->add([
            'is_manual' => 1,
            'label'     => sprintf(
                __('Import de règles : %1$s (%2$d)', 'configurationglpiauto'),
                RuleImportLabels::shortType($type),
                count($rules)
            ),
            'snapshot'  => json_encode(['format' => self::FORMAT, 'type' => $type, 'rules' => $rules]),
        ]);
    }

    /**
     * Contenu d'une entrée d'historique si c'est un import de règles, null si c'est une configuration.
     *
     * @param array<array-key, mixed> $snapshot
     * @return array{type: string, rules: list<array{id: int, uuid: string, signature: string}>}|null
     */
    public static function decode(array $snapshot): ?array
    {
        $type = $snapshot['type'] ?? null;
        if (($snapshot['format'] ?? null) !== self::FORMAT || !is_string($type) || !RuleTableParser::isType($type)) {
            return null;
        }
        $rules = [];
        foreach ((array) ($snapshot['rules'] ?? []) as $rule) {
            if (is_array($rule) && isset($rule['id'], $rule['uuid'], $rule['signature'])) {
                $rules[] = ['id' => (int) $rule['id'], 'uuid' => (string) $rule['uuid'], 'signature' => (string) $rule['signature']];
            }
        }

        return ['type' => $type, 'rules' => $rules];
    }

    /**
     * État actuel de chaque règle créée. Une règle que la personne ne peut pas consulter n'est pas
     * nommée.
     *
     * @param array{type: string, rules: list<array{id: int, uuid: string, signature: string}>} $journal
     * @return list<array{id: int, state: string, name: string, active: bool, url: string}>
     */
    public static function status(array $journal): array
    {
        $existing = RuleStore::load($journal['type']);
        $status = [];
        foreach ($journal['rules'] as $entry) {
            $current = $existing[$entry['id']] ?? null;
            $line = ['id' => $entry['id'], 'state' => self::state($entry, $current), 'name' => '', 'active' => false, 'url' => ''];
            if ($current !== null && $line['state'] !== self::STATE_GONE && self::can($journal['type'], $current['fields'], READ)) {
                $line['name'] = (string) $current['fields']['name'];
                $line['active'] = (int) $current['fields']['is_active'] === 1;
                $line['url'] = (string) (RuleStore::newRule($journal['type']))?->getFormURLWithID($entry['id']);
            }
            $status[] = $line;
        }

        return $status;
    }

    /**
     * Supprime les règles de cet import encore présentes et inchangées.
     *
     * @param array{type: string, rules: list<array{id: int, uuid: string, signature: string}>} $journal
     * @return array{deleted: int, modified: int, gone: int, denied: int}
     */
    public static function undo(array $journal): array
    {
        global $DB;

        // Une seule écriture sur disque au lieu d'une par règle, et rien de fait à moitié.
        $DB->beginTransaction();
        try {
            $result = self::deleteUnchanged($journal);
            $DB->commit();
        } catch (Throwable $e) {
            $DB->rollBack();
            throw $e;
        }

        return $result;
    }

    /**
     * @param array{type: string, rules: list<array{id: int, uuid: string, signature: string}>} $journal
     * @return array{deleted: int, modified: int, gone: int, denied: int}
     */
    private static function deleteUnchanged(array $journal): array
    {
        $result = ['deleted' => 0, 'modified' => 0, 'gone' => 0, 'denied' => 0];
        $existing = RuleStore::load($journal['type']);
        foreach ($journal['rules'] as $entry) {
            $current = $existing[$entry['id']] ?? null;
            $state = self::state($entry, $current);
            if ($current === null || $state !== self::STATE_PRESENT) {
                $result[$state === self::STATE_MODIFIED ? 'modified' : 'gone']++;
                continue;
            }
            $rule = RuleStore::newRule($journal['type']);
            $deleted = $rule !== null
                && self::can($journal['type'], $current['fields'], PURGE)
                && $rule->delete(['id' => $entry['id']], true);
            $result[$deleted ? 'deleted' : 'denied']++;
        }

        return $result;
    }

    /**
     * @param array{id: int, uuid: string, signature: string} $entry
     * @param array{fields: array<string, mixed>, signature: string}|null $current
     */
    private static function state(array $entry, ?array $current): string
    {
        if ($current === null || (string) $current['fields']['uuid'] !== $entry['uuid']) {
            return self::STATE_GONE;
        }

        return $current['signature'] === $entry['signature'] ? self::STATE_PRESENT : self::STATE_MODIFIED;
    }

    /**
     * Droit sur une règle déjà lue : can() ne refait pas de requête.
     *
     * @param array<string, mixed> $fields
     */
    private static function can(string $type, array $fields, int $right): bool
    {
        $rule = RuleStore::newRule($type);
        if ($rule === null) {
            return false;
        }
        $rule->fields = $fields;

        return (bool) $rule->can((int) $fields['id'], $right);
    }
}
