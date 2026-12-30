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

use Entity;
use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use Session;

/**
 * Issue #595 : reprise d'un import de référentiels dans un Blueprint, puis création de ces référentiels
 * au déploiement du Blueprint, avec les mêmes contrôles que l'import (droits, entités, doublons).
 *
 * @phpstan-import-type ReferentialSet from ReferentialSets
 */
final class ReferentialBlueprint
{
    /**
     * Lot à garder : les lignes de l'aperçu qui existent dans GLPI. Les niveaux supérieurs absents du
     * tableau sont ajoutés par leur nom, sinon le lot ne pourrait pas être rejoué ailleurs.
     *
     * @param list<array<string, mixed>> $rows Lignes de ReferentialImporter::preview().
     * @return ReferentialSet|null null si rien n'est à garder ou si l'entité est introuvable
     */
    public static function carry(string $type, array $rows, int $entitiesId, bool $recursive): ?array
    {
        $entity = self::entityPath($entitiesId);
        $records = [];
        foreach ($rows as $row) {
            if ($row['errors'] !== [] || $row['existing_id'] === null) {
                continue;
            }
            $records = self::withParents($records, (string) $row['parent']);
            $records[mb_strtolower((string) $row['path'])] = array_filter(['name' => $row['name'], 'parent' => $row['parent']]) + $row['fields'];
        }

        return $entity === null || $records === []
            ? null
            : ['type' => $type, 'entity' => $entity, 'recursive' => $recursive, 'rows' => array_values($records)];
    }

    /**
     * Blueprints que la personne peut compléter.
     *
     * @return array<int, string> identifiant => nom
     */
    public static function choices(): array
    {
        global $DB;

        $choices = [];
        $profile = new ConfigurationProfile();
        foreach ($DB->request(['FROM' => ConfigurationProfile::getTable(), 'ORDER' => 'name']) as $row) {
            if (!empty($row['snapshot']) && $profile->can((int) $row['id'], UPDATE)) {
                $choices[(int) $row['id']] = ConfigurationProfile::translateDefaultText((string) $row['name']);
            }
        }

        return $choices;
    }

    public static function canCreate(): bool
    {
        return (bool) ConfigurationProfile::canCreate();
    }

    /**
     * Ajoute le lot à un Blueprint existant, ou à un nouveau qui reprend la configuration actuelle du
     * plugin. Rien d'autre n'est modifié dans le Blueprint.
     *
     * @param ReferentialSet $set
     * @return array{id: int, error: string} `error` : '', 'denied', 'unusable' ou 'full'
     */
    public static function store(array $set, int $profilesId, string $name): array
    {
        $profile = new ConfigurationProfile();
        $input = ['name' => $name, 'type' => 'custom'];
        if (!($profilesId > 0 ? $profile->can($profilesId, UPDATE) : $profile->can(-1, CREATE, $input))) {
            return ['id' => 0, 'error' => 'denied'];
        }
        $blueprint = $profilesId > 0
            ? json_decode((string) $profile->fields['snapshot'], true)
            : BlueprintSerializer::export(Config::getConfig()->fields, $name, PLUGIN_CONFIGURATIONGLPIAUTO_VERSION);
        if (!is_array($blueprint) || !is_array($blueprint['config'] ?? null)) {
            return ['id' => 0, 'error' => 'unusable'];
        }
        $sets = ReferentialSets::sanitize($blueprint['config'][ReferentialSets::FIELD] ?? []);
        if (!ReferentialSets::fits($sets, $set)) {
            return ['id' => 0, 'error' => 'full'];
        }
        $blueprint['config'][ReferentialSets::FIELD] = ReferentialSets::merge($sets, $set);
        $snapshot = (string) json_encode($blueprint, JSON_PRETTY_PRINT);
        $done = $profilesId > 0
            ? $profile->update(['id' => $profilesId, 'snapshot' => $snapshot])
            : (int) $profile->add($input + ['snapshot' => $snapshot]) > 0;

        return $done ? ['id' => (int) $profile->getID(), 'error' => ''] : ['id' => 0, 'error' => 'denied'];
    }

    /**
     * Ce que le déploiement ferait, sans rien écrire.
     *
     * @param list<ReferentialSet> $sets
     * @return list<array{type: string, entity: string, create: int, update: int, same: int, errors: list<string>}>
     */
    public static function preview(array $sets): array
    {
        $planned = self::plannedEntities($sets);
        $preview = [];
        foreach (ReferentialSets::ordered($sets) as $set) {
            $summary = ['type' => self::label($set), 'entity' => self::entityLabel($set), 'create' => 0, 'update' => 0, 'same' => 0, 'errors' => []];
            $entity = self::findEntity($set['entity']);
            // Entité créée par ce même déploiement : tout y est à créer.
            $isPlanned = $entity === null && isset($planned[mb_strtolower($set['entity'])]);
            $refusal = $isPlanned ? self::typeRefusal($set) : self::refusal($set, $entity);
            if ($refusal !== '') {
                $preview[] = ['errors' => [$refusal]] + $summary;
                continue;
            }
            foreach (self::rows($set, $entity ?? -1) as $row) {
                match (true) {
                    $row['errors'] !== []                                  => $summary['errors'][] = $row['path'] . ' : ' . implode(' ', $row['messages']),
                    $row['action'] === ReferentialImporter::ACTION_CREATE => $summary['create']++,
                    $row['action'] === ReferentialImporter::ACTION_UPDATE => $summary['update']++,
                    default                                               => $summary['same']++,
                };
            }
            $preview[] = $summary;
        }

        return $preview;
    }

    /**
     * Crée ou complète les référentiels, entités d'abord. Rejouable : un élément déjà présent n'est pas
     * recréé. Chaque droit est vérifié par ReferentialImporter::import().
     *
     * @param list<ReferentialSet> $sets
     * @return array{created: int, updated: int, unchanged: int, errors: list<string>}
     */
    public static function deploy(array $sets): array
    {
        $total = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];
        foreach (ReferentialSets::ordered($sets) as $set) {
            $entity = self::findEntity($set['entity']);
            $refusal = self::refusal($set, $entity);
            if ($refusal !== '' || $entity === null) {
                $total['errors'][] = self::label($set) . ' : ' . $refusal;
                continue;
            }
            $rows = self::rows($set, $entity);
            $result = ReferentialImporter::import($set['type'], $rows, $entity, $set['recursive']);
            $total['created'] += $result['created'];
            $total['updated'] += $result['updated'];
            $total['unchanged'] += $result['unchanged'];
            foreach ($result['errors'] as $error) {
                $total['errors'][] = self::label($set) . ' : ' . $error;
            }
            foreach ($rows as $row) {
                if ($row['errors'] !== []) {
                    $total['errors'][] = self::label($set) . ' : ' . $row['path'] . ' : ' . implode(' ', $row['messages']);
                }
            }
        }

        return $total;
    }

    /** Référentiels gardés dans un Blueprint enregistré, '' s'il n'en contient pas. */
    public static function describeSnapshot(?string $snapshot): string
    {
        $blueprint = json_decode((string) $snapshot, true);
        $sets = ReferentialSets::sanitize(is_array($blueprint) ? $blueprint['config'][ReferentialSets::FIELD] ?? [] : []);

        return $sets === [] ? '' : str_replace("\n", ', ', self::describe($sets));
    }

    /**
     * Résumé lisible : « Lieux (12), Groupes (3) ».
     *
     * @param mixed $value valeur du champ, tableau ou JSON
     */
    public static function describe(mixed $value): string
    {
        $labels = ReferentialImporter::typeLabels();
        $parts = [];
        foreach (ReferentialSets::counts(ReferentialSets::sanitize($value)) as $type => $count) {
            $parts[] = $labels[$type] . ' : ' . $count;
        }

        return $parts === [] ? __('Aucun', 'configurationglpiauto') : implode("\n", $parts);
    }

    /**
     * @param array<string, array<string, string>> $records
     * @return array<string, array<string, string>>
     */
    private static function withParents(array $records, string $path): array
    {
        $parent = '';
        foreach ($path === '' ? [] : explode(ReferentialParser::SEPARATOR, $path) as $name) {
            $current = ReferentialSets::path($parent, $name);
            $records[mb_strtolower($current)] ??= array_filter(['name' => $name, 'parent' => $parent]);
            $parent = $current;
        }

        return $records;
    }

    /**
     * @param ReferentialSet $set
     * @return list<array<string, mixed>>
     */
    private static function rows(array $set, int $entitiesId): array
    {
        return ReferentialImporter::withMessages(
            ReferentialImporter::preview($set['type'], ReferentialParser::fromRecords($set['type'], $set['rows']), $entitiesId)
        );
    }

    /**
     * Entités que ces lots créent, en minuscules.
     *
     * @param list<ReferentialSet> $sets
     * @return array<string, true>
     */
    private static function plannedEntities(array $sets): array
    {
        $planned = [];
        foreach ($sets as $set) {
            foreach ($set['type'] === 'entity' ? $set['rows'] : [] as $row) {
                $planned[mb_strtolower(ReferentialSets::path($set['entity'], ReferentialSets::path($row['parent'] ?? '', $row['name'])))] = true;
            }
        }

        return $planned;
    }

    /**
     * @param ReferentialSet $set
     */
    private static function refusal(array $set, ?int $entity): string
    {
        if ($entity === null) {
            return sprintf(__('l\'entité « %s » n\'existe pas sur cette instance. Créez-la, puis relancez.', 'configurationglpiauto'), $set['entity']);
        }

        return Session::haveAccessToEntity($entity) ? self::typeRefusal($set) : __('vous n\'avez pas accès à cette entité.', 'configurationglpiauto');
    }

    /**
     * @param ReferentialSet $set
     */
    private static function typeRefusal(array $set): string
    {
        return match (true) {
            !ReferentialImporter::exists($set['type'])    => __('ce type n\'existe pas dans cette version de GLPI.', 'configurationglpiauto'),
            !ReferentialImporter::canImport($set['type']) => __('vous n\'avez pas le droit de créer ces éléments.', 'configurationglpiauto'),
            default                                       => '',
        };
    }

    /**
     * @param ReferentialSet $set
     */
    private static function label(array $set): string
    {
        return ReferentialImporter::typeLabels()[$set['type']];
    }

    /**
     * @param ReferentialSet $set
     */
    private static function entityLabel(array $set): string
    {
        return $set['entity'] === '' ? __('Entité racine', 'configurationglpiauto') : $set['entity'];
    }

    /** Chemin d'une entité sous la racine ('' pour la racine), null si elle n'existe pas. */
    private static function entityPath(int $entitiesId): ?string
    {
        if ($entitiesId === 0) {
            return '';
        }
        $root = new Entity();
        $entity = new Entity();
        if (!$root->getFromDB(0) || !$entity->getFromDB($entitiesId)) {
            return null;
        }

        return substr((string) $entity->fields['completename'], strlen($root->fields['completename'] . ReferentialParser::SEPARATOR));
    }

    private static function findEntity(string $path): ?int
    {
        return $path === '' ? 0 : (ReferentialImporter::find('entity', $path, 0)['id'] ?? null);
    }
}
