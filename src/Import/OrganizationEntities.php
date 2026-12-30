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

use Entity;

/**
 * Issues #617 et #575 : organisations de l'outil d'origine proposées en entités GLPI. Commun aux imports
 * lus par une API (iTop, Zendesk, Freshdesk, Znuny) ; à utiliser dans une classe TicketImporter.
 */
trait OrganizationEntities
{
    /**
     * Suivis publics et privés à reprendre.
     *
     * @param list<array<string, mixed>> $issues
     * @return array{public: int, private: int}
     */
    public static function countComments(array $issues): array
    {
        $count = ['public' => 0, 'private' => 0];
        foreach ($issues as $issue) {
            foreach ((array) $issue['comments'] as $comment) {
                $count[empty($comment['private']) ? 'public' : 'private']++;
            }
        }

        return $count;
    }

    /**
     * Organisations des tickets (et du matériel d'iTop), avec l'entité proposée : celle du même nom si elle est
     * accessible et unique, sinon l'entité de l'import.
     *
     * @param list<array<string, mixed>> $issues
     * @param list<array{organization: string, cells: array<string, string>}> $assets
     * @return array<string, array{tickets: int, assets: int, entity: int, found: bool}>
     */
    public static function organizations(array $issues, array $assets, int $defaultEntity): array
    {
        $organizations = [];
        $empty = ['tickets' => 0, 'assets' => 0, 'entity' => $defaultEntity, 'found' => false];
        foreach ($issues as $issue) {
            $name = (string) $issue['project'];
            $organizations[$name] ??= $empty;
            $organizations[$name]['tickets']++;
        }
        foreach ($assets as $asset) {
            $organizations[$asset['organization']] ??= $empty;
            $organizations[$asset['organization']]['assets']++;
        }
        unset($organizations['']);
        ksort($organizations, SORT_NATURAL | SORT_FLAG_CASE);
        $entities = self::entitiesByName();
        foreach (array_keys($organizations) as $name) {
            $ids = $entities[CsvReader::slug((string) $name)] ?? [];
            if (count($ids) === 1) {
                $organizations[$name]['entity'] = $ids[0];
                $organizations[$name]['found'] = true;
            }
        }

        return $organizations;
    }

    /** @return array<string, list<int>> nom normalisé => entités accessibles à la personne */
    private static function entitiesByName(): array
    {
        global $DB;

        $entities = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => Entity::getTable(),
                'WHERE'  => ['id' => array_values(array_map(intval(...), $_SESSION['glpiactiveentities'] ?? [])) ?: [-1]],
            ]) as $row
        ) {
            $entities[CsvReader::slug((string) $row['name'])][] = (int) $row['id'];
        }

        return $entities;
    }

    /** La personne peut-elle créer une entité sous celle de l'import ? */
    public static function canCreateEntity(int $parent): bool
    {
        $input = ['name' => 'import', 'entities_id' => $parent];

        return (bool) (new Entity())->can(-1, CREATE, $input);
    }

    /**
     * Entité retenue pour chaque organisation, créée si c'est demandé. Un choix hors des entités
     * accessibles revient à l'entité de l'import.
     *
     * @param array<string, array{tickets: int, assets: int, entity: int, found: bool}> $organizations
     * @param array<mixed> $entities TicketMapping::projectKey() => entité choisie
     * @param array<mixed> $create TicketMapping::projectKey() => créer l'entité
     * @return array{map: array<string, array{entities_id: int, itilcategories_id: int}>, created: list<string>,
     *     refused: list<string>}
     */
    public static function entityMap(array $organizations, array $entities, array $create, int $defaultEntity): array
    {
        $result = ['map' => [], 'created' => [], 'refused' => []];
        foreach ($organizations as $name => $organization) {
            $name = (string) $name;
            $key = TicketMapping::projectKey($name);
            $entity = is_numeric($entities[$key] ?? null) ? (int) $entities[$key] : $organization['entity'];
            if (!$organization['found'] && !empty($create[$key])) {
                $created = self::createEntity($name, $defaultEntity);
                $result[$created > 0 ? 'created' : 'refused'][] = $name;
                $entity = $created > 0 ? $created : $entity;
            }
            $result['map'][$name] = [
                'entities_id'       => \Session::haveAccessToEntity($entity) ? $entity : $defaultEntity,
                'itilcategories_id' => 0,
            ];
        }

        return $result;
    }

    private static function createEntity(string $name, int $parent): int
    {
        $entity = new Entity();
        $input = [
            'name'        => $name,
            'entities_id' => $parent,
            'comment'     => sprintf(__('Organisation importée de %s', 'configurationglpiauto'), (new static())->sourceName()),
        ];

        return $entity->can(-1, CREATE, $input) ? (int) $entity->add($input) : 0;
    }
}
