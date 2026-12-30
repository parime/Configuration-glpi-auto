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

use Entity;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use GlpiPlugin\Configurationglpiauto\Import\GenericSource;
use GlpiPlugin\Configurationglpiauto\Import\TicketImporter;
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;

/**
 * Issue #617 : import des demandes et incidents d'iTop, lus par ItopApiClient, en tickets GLPI. Le
 * moteur (aperçu, lots, journal, réimport sans doublon) est commun à tous les imports de tickets ;
 * seules les organisations, proposées en entités, sont propres à iTop.
 */
final class ItopImporter extends TicketImporter
{
    use GenericSource;

    protected const SESSION_KEY = 'plugin_configurationglpiauto_itop_import';

    protected const LAST_KEY = 'plugin_configurationglpiauto_itop_import_last';

    protected const FILE_PREFIX = 'itop-import';

    private readonly string $baseUrl;

    /** @param string|null $baseUrl adresse d'iTop ; celle de l'import en attente par défaut */
    public function __construct(?string $baseUrl = null)
    {
        $this->sourceName = 'iTop';
        $this->baseUrl = $baseUrl ?? (string) (self::pending()['base_url'] ?? '');
    }

    /** Une source par iTop : deux installations peuvent porter les mêmes références de tickets. */
    public function source(): string
    {
        $address = (string) preg_replace('#^https?://#i', '', $this->baseUrl);

        return 'itop:' . mb_substr(mb_strtolower($address), 0, 200);
    }

    /** Les tickets d'iTop viennent toujours de l'API (storePendingIssues()), jamais d'un fichier. */
    protected static function parseFile(string $content, array $pending): array
    {
        return ['issues' => [], 'errors' => []];
    }

    /**
     * Éléments de configuration lus avec les tickets.
     *
     * @return array{assets: list<array{organization: string, cells: array<string, string>}>,
     *     software: list<array{name: string, vendor: string, version: string}>}
     */
    public static function pendingAssets(): array
    {
        $data = self::pendingData();

        return [
            'assets'   => array_values((array) ($data['assets'] ?? [])),
            'software' => array_values((array) ($data['software'] ?? [])),
        ];
    }

    public function preview(array $issues, ?int $entitiesId = null): array
    {
        $preview = parent::preview($issues, $entitiesId);
        foreach (array_keys($preview['statuses']) as $status) {
            $preview['statuses'][$status] = ItopMapper::defaultStatus((string) $status);
        }

        return $preview;
    }

    /**
     * Statuts choisis dans l'aperçu ; un état absent du formulaire garde le statut proposé pour iTop.
     *
     * @param list<string> $statuses
     * @param array<mixed> $posted
     * @return array<string, mixed>
     */
    public static function statusMap(array $statuses, array $posted): array
    {
        $map = self::valueMap($statuses, $posted);
        foreach ($statuses as $status) {
            $map[$status] ??= ItopMapper::defaultStatus($status);
        }

        return $map;
    }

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
     * Organisations des tickets et du matériel, avec l'entité proposée : celle du même nom si elle est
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
        $input = ['name' => 'iTop', 'entities_id' => $parent];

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
        $input = ['name' => $name, 'entities_id' => $parent, 'comment' => __('Organisation importée d\'iTop', 'configurationglpiauto')];

        return $entity->can(-1, CREATE, $input) ? (int) $entity->add($input) : 0;
    }
}
