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

use CommonDBTM;
use Entity;

/**
 * Issue #583 : simulation puis création des référentiels lus par ReferentialParser, avec les
 * classes du cœur de GLPI (`add()` et `update()` : droits, historique et règles respectés).
 *
 * Idempotent : un objet existe déjà s'il a le même nom complet (« Siège > Bâtiment A ») dans
 * l'entité cible (le même nom pour un fabricant). Relancer l'import ne crée aucun doublon : la
 * ligne est ignorée, ou l'objet est complété si le tableau apporte des valeurs nouvelles (les
 * cellules vides ne vident jamais un champ).
 */
final class ReferentialImporter
{
    public const ACTION_CREATE = 'create';

    public const ACTION_UPDATE = 'update';

    public const ACTION_SAME = 'same';

    /** Objet existant à compléter, sans droit de modification : ligne ignorée. */
    public const ACTION_LOCKED = 'locked';

    /**
     * Types proposés, dans la langue de la personne connectée : clé => libellé.
     *
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            'entity'           => __('Entités et sous-entités', 'configurationglpiauto'),
            'location'         => __('Lieux (adresse, coordonnées)', 'configurationglpiauto'),
            'group'            => __('Groupes', 'configurationglpiauto'),
            'itilcategory'     => __('Catégories de tickets', 'configurationglpiauto'),
            'knowbasecategory' => __('Catégories de la base de connaissances', 'configurationglpiauto'),
            'manufacturer'     => __('Fabricants', 'configurationglpiauto'),
        ];
    }

    /**
     * Types que la personne connectée a le droit de créer.
     *
     * @return array<string, string>
     */
    public static function importableTypes(): array
    {
        return array_filter(
            self::typeLabels(),
            static fn (string $type): bool => self::canImport($type),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Droit de créer le type. GLPI 12 n'a plus de catégories de la base de connaissances (elles
     * deviennent des articles conteneurs) : ce type n'y est pas proposé.
     */
    public static function canImport(string $type): bool
    {
        return self::exists($type) && (bool) ReferentialParser::itemtype($type)::canCreate();
    }

    /** Classe GLPI du type présente dans cette version de GLPI. */
    public static function exists(string $type): bool
    {
        $itemtype = ReferentialParser::itemtype($type);

        return $itemtype !== '' && class_exists($itemtype);
    }

    /** Libellé lisible d'un champ reconnu (en-têtes de l'aperçu). */
    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'name'                => __('Nom', 'configurationglpiauto'),
            'parent'              => __('Parent', 'configurationglpiauto'),
            'completename'        => __('Nom complet', 'configurationglpiauto'),
            'code'                => __('Code', 'configurationglpiauto'),
            'comment'             => __('Commentaire', 'configurationglpiauto'),
            'address'             => __('Adresse', 'configurationglpiauto'),
            'postcode'            => __('Code postal', 'configurationglpiauto'),
            'town'                => __('Ville', 'configurationglpiauto'),
            'state'               => __('Région', 'configurationglpiauto'),
            'country'             => __('Pays', 'configurationglpiauto'),
            'building'            => __('Bâtiment', 'configurationglpiauto'),
            'room'                => __('Salle', 'configurationglpiauto'),
            'latitude'            => __('Latitude', 'configurationglpiauto'),
            'longitude'           => __('Longitude', 'configurationglpiauto'),
            'phonenumber'         => __('Téléphone', 'configurationglpiauto'),
            'email'               => __('Courriel', 'configurationglpiauto'),
            'website'             => __('Site web', 'configurationglpiauto'),
            'registration_number' => __('Numéro d\'enregistrement (SIRET)', 'configurationglpiauto'),
            default               => $field,
        };
    }

    /**
     * Ajoute à chaque ligne l'action prévue (création, mise à jour, déjà à jour) et les erreurs
     * qui dépendent de la base : parent inconnu, parent en erreur dans le tableau.
     *
     * @param list<array<string, mixed>> $rows Lignes de ReferentialParser::parse().
     * @return list<array<string, mixed>>
     */
    public static function preview(string $type, array $rows, int $entitiesId): array
    {
        $tree = ReferentialParser::isTree($type);
        $itemtype = ReferentialParser::itemtype($type);
        $canUpdate = self::exists($type) && (bool) $itemtype::canUpdate();
        $byPath = [];
        foreach ($rows as $row) {
            $byPath[mb_strtolower((string) $row['path'])] ??= (int) $row['line'];
        }
        $existingParents = [];
        foreach ($rows as $index => $row) {
            $row['action'] = null;
            $row['parent_line'] = null;
            $row['existing_id'] = null;
            if ($row['errors'] === [] && $tree && $row['parent'] !== '') {
                $key = mb_strtolower((string) $row['parent']);
                $existingParents[$key] ??= self::find($type, (string) $row['parent'], $entitiesId) !== null;
                if (!$existingParents[$key]) {
                    if (isset($byPath[$key])) {
                        $row['parent_line'] = $byPath[$key];
                    } else {
                        $row['errors'][] = 'parent_unknown:' . $row['parent'];
                    }
                }
            }
            $rows[$index] = $row;
        }

        // Un parent qui n'est créé que par une ligne en erreur ne le sera pas : ses enfants non plus
        // (en cascade, d'où la boucle jusqu'à stabilité).
        do {
            $changed = false;
            $failed = [];
            foreach ($rows as $row) {
                if ($row['errors'] !== []) {
                    $failed[(int) $row['line']] = true;
                }
            }
            foreach ($rows as $index => $row) {
                if ($row['errors'] === [] && $row['parent_line'] !== null && isset($failed[$row['parent_line']])) {
                    $rows[$index]['errors'][] = 'parent_in_error:' . $row['parent_line'];
                    $changed = true;
                }
            }
        } while ($changed);

        foreach ($rows as $index => $row) {
            if ($row['errors'] !== []) {
                continue;
            }
            $existing = self::find($type, (string) $row['path'], $entitiesId);
            if ($existing === null) {
                $rows[$index]['action'] = self::ACTION_CREATE;
                continue;
            }
            $rows[$index]['existing_id'] = $existing['id'];
            $changes = self::changes($row['fields'], $existing['fields']);
            $rows[$index]['action'] = $changes === [] ? self::ACTION_SAME : ($canUpdate ? self::ACTION_UPDATE : self::ACTION_LOCKED);
        }

        return $rows;
    }

    /**
     * Empreinte d'un aperçu : l'import n'est accepté que si le résultat est encore celui qui a été
     * montré (colonnes, entité, données de GLPI).
     *
     * @param list<array<string, mixed>> $rows Lignes issues de preview().
     */
    public static function fingerprint(string $type, array $rows, int $entitiesId, bool $recursive): string
    {
        $seen = array_map(static fn (array $row): array => [$row['line'], $row['path'], $row['fields'], $row['action'], $row['errors']], $rows);

        return hash('sha256', (string) json_encode([$type, $entitiesId, $recursive, $seen], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Crée ou complète les objets des lignes valides, parents d'abord.
     *
     * @param list<array<string, mixed>> $rows Lignes issues de preview().
     * @return array{created: int, updated: int, unchanged: int, errors: list<string>}
     */
    public static function import(string $type, array $rows, int $entitiesId, bool $recursive): array
    {
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];
        $itemtype = ReferentialParser::itemtype($type);
        if (!self::canImport($type)) {
            return $result;
        }
        $valid = array_values(array_filter($rows, static fn (array $row): bool => $row['errors'] === []));
        usort($valid, static fn (array $a, array $b): int => [$a['depth'], $a['line']] <=> [$b['depth'], $b['line']]);

        foreach ($valid as $row) {
            if (in_array($row['action'], [self::ACTION_SAME, self::ACTION_LOCKED], true)) {
                $result['unchanged']++;
                continue;
            }
            /** @var CommonDBTM $item */
            $item = new $itemtype();
            $existing = self::find($type, (string) $row['path'], $entitiesId);
            if ($existing !== null) {
                $changes = self::changes($row['fields'], $existing['fields']);
                if ($changes === []) {
                    $result['unchanged']++;
                    continue;
                }
                $input = ['id' => $existing['id']] + $changes;
                if (!$item->can($existing['id'], UPDATE, $input) || !$item->update($input)) {
                    $result['errors'][] = self::lineError((int) $row['line'], __('modification refusée par GLPI (droits ou valeur invalide).', 'configurationglpiauto'));
                    continue;
                }
                $result['updated']++;
                continue;
            }

            $input = ['name' => $row['name']] + $row['fields'];
            if (ReferentialParser::isTree($type)) {
                $parentId = $type === 'entity' ? $entitiesId : 0;
                if ($row['parent'] !== '') {
                    $parent = self::find($type, (string) $row['parent'], $entitiesId);
                    if ($parent === null) {
                        $result['errors'][] = self::lineError((int) $row['line'], sprintf(__('parent « %s » introuvable.', 'configurationglpiauto'), $row['parent']));
                        continue;
                    }
                    $parentId = $parent['id'];
                }
                $input[$item->getForeignKeyField()] = $parentId;
            }
            if (ReferentialParser::hasEntity($type)) {
                $input['entities_id'] = $entitiesId;
                $input['is_recursive'] = $recursive ? 1 : 0;
            }
            if (!$item->can(-1, CREATE, $input)) {
                $result['errors'][] = self::lineError((int) $row['line'], __('vous n\'avez pas le droit de créer cet objet dans cette entité.', 'configurationglpiauto'));
                continue;
            }
            if ((int) $item->add($input) <= 0) {
                $result['errors'][] = self::lineError((int) $row['line'], __('création refusée par GLPI.', 'configurationglpiauto'));
                continue;
            }
            $result['created']++;
        }

        return $result;
    }

    /**
     * Objet existant pour un chemin : nom complet dans l'entité cible (arborescences rattachées à
     * une entité), nom complet sous l'entité cible (entités), nom (fabricants).
     *
     * @return array{id: int, fields: array<string, mixed>}|null
     */
    public static function find(string $type, string $path, int $entitiesId): ?array
    {
        global $DB;

        $itemtype = ReferentialParser::itemtype($type);
        if (!self::exists($type) || $path === '') {
            return null;
        }
        $table = $itemtype::getTable();
        if ($type === 'entity') {
            $root = new Entity();
            if (!$root->getFromDB($entitiesId)) {
                return null;
            }
            $where = ['completename' => $root->fields['completename'] . ReferentialParser::SEPARATOR . $path];
        } elseif (ReferentialParser::isTree($type)) {
            $where = ['completename' => $path];
        } else {
            $where = ['name' => $path];
        }
        if (ReferentialParser::hasEntity($type)) {
            $where['entities_id'] = $entitiesId;
        }
        $found = $DB->request(['FROM' => $table, 'WHERE' => $where, 'LIMIT' => 1])->current();
        if (!is_array($found)) {
            return null;
        }

        return ['id' => (int) $found['id'], 'fields' => $found];
    }

    /**
     * Champs du tableau qui diffèrent de l'objet existant (les cellules vides sont absentes).
     *
     * @param array<string, string> $fields
     * @param array<string, mixed> $existing
     * @return array<string, string>
     */
    public static function changes(array $fields, array $existing): array
    {
        return array_filter(
            $fields,
            static fn (string $value, string $field): bool => array_key_exists($field, $existing) && trim((string) $existing[$field]) !== $value,
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Ajoute à chaque ligne ses messages d'erreur lisibles.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function withMessages(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index]['messages'] = array_map([self::class, 'errorMessage'], $row['errors']);
        }

        return $rows;
    }

    public static function errorMessage(string $code): string
    {
        [$key, $detail] = array_pad(explode(':', $code, 2), 2, '');

        return match ($key) {
            'name_missing'      => __('Nom manquant.', 'configurationglpiauto'),
            'name_separator'    => __('Le nom ne peut pas contenir « > » : indiquez le niveau supérieur dans la colonne « parent ».', 'configurationglpiauto'),
            'too_long'          => sprintf(__('Valeur trop longue (255 caractères au plus) : %s.', 'configurationglpiauto'), self::fieldLabel($detail)),
            'coordinate'        => sprintf(__('%s illisible : nombre décimal attendu, par exemple 48.8566.', 'configurationglpiauto'), self::fieldLabel($detail)),
            'email'             => __('Adresse de courriel invalide.', 'configurationglpiauto'),
            'too_many_cells'    => __('Plus de valeurs que de titres : une valeur contient sans doute le séparateur. Mettez-la entre guillemets.', 'configurationglpiauto'),
            'unclosed_quote'    => __('Un guillemet ouvert n\'est pas refermé : cette ligne et les suivantes sont lues comme une seule. Corrigez le fichier.', 'configurationglpiauto'),
            'duplicate_in_file' => sprintf(__('Doublon de la ligne %s du tableau.', 'configurationglpiauto'), $detail),
            'parent_unknown'    => sprintf(__('Parent « %s » introuvable : ajoutez-le dans le tableau ou créez-le d\'abord.', 'configurationglpiauto'), $detail),
            'parent_in_error'   => sprintf(__('Le parent dépend de la ligne %s, qui est en erreur.', 'configurationglpiauto'), $detail),
            default             => $code,
        };
    }

    private static function lineError(int $line, string $message): string
    {
        return sprintf(__('Ligne %1$d : %2$s', 'configurationglpiauto'), $line, $message);
    }
}
