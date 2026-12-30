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
use DropdownVisibility;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use GlpiPlugin\Configurationglpiauto\Import\ImportTransaction;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use GlpiPlugin\Configurationglpiauto\RuleImport\TargetResolver;
use Infocom;
use Location;
use Manufacturer;
use Session;
use State;
use Supplier;

/**
 * Issue #608 : simulation puis création de matériels à partir des lignes lues par AssetTableParser.
 *
 * - Un matériel déjà présent (même numéro de série ou d'inventaire, à défaut même nom) est ignoré,
 *   jamais modifié ni supprimé : relancer l'import ne crée pas de doublon.
 * - Il faut le droit natif de créer chaque type, contrôlé aussi sur chaque matériel. Utilisateurs,
 *   groupes et fournisseurs cités doivent être consultables par la personne.
 * - L'import est enregistré en entier ou pas du tout, et noté dans l'historique du plugin
 *   (AssetImportJournal), d'où il peut être annulé.
 */
final class AssetImporter
{
    public const ACTION_CREATE = 'create';

    public const ACTION_SAME = 'same';

    public const ACTION_SKIP = 'skip';

    /** Champs enregistrés dans les données financières et administratives de GLPI. */
    private const PURCHASE = ['supplier', 'order_number', 'purchase_date', 'purchase_cost', 'warranty'];

    public static function canImport(): bool
    {
        return AssetTypes::importable() !== [];
    }

    /** Vrai si la personne a accès à l'entité où seront créés les matériels. */
    public static function isScopeAllowed(int $entitiesId): bool
    {
        return (bool) Session::haveAccessToEntity($entitiesId);
    }

    /**
     * Options d'un import, réduites aux types que la personne peut créer.
     *
     * @param array<array-key, mixed> $types catégorie d'origine => classe GLPI, AssetTypes::NONE, ou ''
     *        pour le type par défaut
     * @return array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>}
     */
    public static function options(int $entitiesId, bool $createMissing, string $defaultType, array $types): array
    {
        $allowed = AssetTypes::importable();
        $map = [];
        foreach ($types as $category => $itemtype) {
            if (is_string($itemtype) && ($itemtype === '' || $itemtype === AssetTypes::NONE || isset($allowed[$itemtype]))) {
                $map[mb_strtolower((string) $category)] = $itemtype;
            }
        }

        return [
            'entities_id'    => $entitiesId,
            'create_missing' => $createMissing,
            'default_type'   => isset($allowed[$defaultType]) ? $defaultType : '',
            'types'          => $map,
        ];
    }

    /**
     * Catégories du fichier avec le type retenu et le nombre de lignes, pour le choix à l'écran.
     *
     * @param list<array<string, mixed>> $rows Lignes de AssetTableParser::parse().
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     * @return array<string, array{name: string, count: int, type: string}>
     */
    public static function categories(array $rows, array $options): array
    {
        $allowed = AssetTypes::importable();
        $categories = [];
        foreach ($rows as $row) {
            $name = (string) $row['cells']['category'];
            if ($name === '') {
                continue;
            }
            $lower = mb_strtolower($name);
            $key = self::categoryKey($name);
            $categories[$key] ??= [
                'name'  => $name,
                'count' => 0,
                'type'  => $options['types'][$lower] ?? AssetTypes::suggest($name, $allowed),
            ];
            $categories[$key]['count']++;
        }

        return $categories;
    }

    /**
     * Types choisis à l'écran, par nom de catégorie (voir options()).
     *
     * @param array<string, array{name: string, count: int, type: string}> $categories
     * @param array<array-key, mixed> $posted clé de categories() => type
     * @return array<string, mixed>
     */
    public static function typesFromForm(array $categories, array $posted): array
    {
        $types = [];
        foreach (array_intersect_key($categories, $posted) as $key => $category) {
            $types[$category['name']] = $posted[$key];
        }

        return $types;
    }

    private static function categoryKey(string $name): string
    {
        return hash('sha256', mb_strtolower($name));
    }

    /**
     * Ajoute à chaque ligne le type, les valeurs GLPI, l'action prévue, les remarques et les raisons
     * de refus. N'écrit rien.
     *
     * @param list<array<string, mixed>> $rows Lignes de AssetTableParser::parse().
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     * @return list<array<string, mixed>>
     */
    public static function preview(array $rows, array $options): array
    {
        $rows = self::chooseTypes($rows, $options);
        $resolver = new TargetResolver(self::wantedNames($rows), $options['entities_id']);
        foreach ($rows as $index => $row) {
            if ($row['itemtype'] !== '' && $row['action'] !== self::ACTION_SKIP) {
                $rows[$index] = self::resolveRow($row, $resolver, $options);
            }
        }

        return self::markExisting(self::refuseHiddenStates($rows));
    }

    /**
     * Empreinte d'un aperçu : l'import n'est accepté que si le résultat est encore celui qui a été
     * montré. Les choix de types y sont par leur effet sur chaque ligne : un type proposé puis confirmé
     * tel quel ne change rien.
     *
     * @param list<array<string, mixed>> $rows
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     */
    public static function fingerprint(array $rows, array $options): string
    {
        $seen = array_map(static fn (array $row): array => [
            $row['line'], $row['action'], $row['itemtype'], $row['input'], $row['infocom'], $row['missing'], $row['errors'], $row['notes'],
        ], $rows);

        return hash('sha256', (string) json_encode([$options['entities_id'], $options['create_missing'], $seen], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Intitulés à créer avec les matériels : classe => nom en minuscules => détail.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<class-string<CommonDBTM>, array<string, array{name: string, itemtypes: list<string>, product_number: string}>>
     */
    public static function missingItems(array $rows): array
    {
        $missing = [];
        foreach ($rows as $row) {
            if ($row['action'] !== self::ACTION_CREATE) {
                continue;
            }
            foreach ($row['missing'] as $field => [$class, $name]) {
                $key = mb_strtolower($name);
                $missing[$class][$key] ??= ['name' => $name, 'itemtypes' => [], 'product_number' => ''];
                if (!in_array($row['itemtype'], $missing[$class][$key]['itemtypes'], true)) {
                    $missing[$class][$key]['itemtypes'][] = $row['itemtype'];
                }
                if ($field === 'model' && $missing[$class][$key]['product_number'] === '') {
                    $missing[$class][$key]['product_number'] = (string) $row['cells']['model_number'];
                }
            }
        }

        return $missing;
    }

    /**
     * Crée les matériels des lignes valides (et les intitulés manquants si l'option est cochée).
     *
     * @param list<array<string, mixed>> $rows Lignes de AssetTableParser::parse().
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     * @return array{created: int, unchanged: int, dropdowns: int, errors: list<string>, journal: int}
     */
    public static function import(array $rows, array $options): array
    {
        if (!self::isScopeAllowed($options['entities_id'])) {
            return ['created' => 0, 'unchanged' => 0, 'dropdowns' => 0, 'errors' => [], 'journal' => 0];
        }

        return ImportTransaction::run(static fn (): array => self::createAll($rows, $options));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     * @return array{created: int, unchanged: int, dropdowns: int, errors: list<string>, journal: int}
     */
    private static function createAll(array $rows, array $options): array
    {
        $previewed = self::preview($rows, $options);
        $dropdowns = self::createMissing(self::missingItems($previewed), $options['entities_id']);
        $errors = [];
        if ($dropdowns > 0) {
            // Les intitulés existent : les lignes sont résolues de nouveau, sans création. Une ligne
            // dont l'intitulé a été refusé par GLPI le dit.
            $before = $previewed;
            $previewed = self::preview($rows, ['create_missing' => false] + $options);
            foreach ($previewed as $index => $row) {
                if ($row['errors'] !== [] && $before[$index]['errors'] === []) {
                    $errors[] = AssetImportLabels::line((int) $row['line'], implode(' ', array_map(AssetImportLabels::message(...), $row['errors'])));
                }
            }
        }
        $done = [];
        $unchanged = 0;
        foreach ($previewed as $row) {
            if ($row['action'] === self::ACTION_SAME) {
                $unchanged++;
            } elseif ($row['action'] === self::ACTION_CREATE) {
                $id = self::createAsset($row);
                if ($id === 0) {
                    $errors[] = AssetImportLabels::line((int) $row['line'], __('création refusée par GLPI.', 'configurationglpiauto'));
                    continue;
                }
                $done[$row['itemtype']][] = $id;
                if (!self::addPurchase($row, $id)) {
                    $errors[] = AssetImportLabels::line((int) $row['line'], __('matériel créé, mais données d\'achat refusées par GLPI.', 'configurationglpiauto'));
                }
            }
        }

        return [
            'created'   => array_sum(array_map(count(...), $done)),
            'unchanged' => $unchanged,
            'dropdowns' => $dropdowns,
            'errors'    => $errors,
            'journal'   => $done === [] ? 0 : AssetImportJournal::record($done),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     * @return list<array<string, mixed>>
     */
    private static function chooseTypes(array $rows, array $options): array
    {
        $allowed = AssetTypes::importable();
        $categories = self::categories($rows, $options);
        foreach ($rows as $index => $row) {
            $category = (string) $row['cells']['category'];
            $type = ($categories[self::categoryKey($category)]['type'] ?? '') ?: $options['default_type'];
            $row += ['action' => null, 'itemtype' => '', 'type_label' => '', 'input' => [], 'infocom' => [], 'missing' => [], 'effects' => [],
                'notes' => [], 'existing' => null];
            if ($type === AssetTypes::NONE) {
                $row['action'] = self::ACTION_SKIP;
                $row['errors'] = [];
            } elseif ($type === '') {
                $row['errors'][] = $category === '' ? 'type_missing' : 'type_unknown:' . $category;
            } else {
                $row['itemtype'] = $type;
                $row['type_label'] = $allowed[$type];
            }
            $rows[$index] = $row;
        }

        return $rows;
    }

    /**
     * Intitulés d'une ligne : champ du tableau => [classe GLPI, champ de la fiche].
     *
     * @return array<string, array{0: class-string<CommonDBTM>, 1: string}>
     */
    private static function dropdowns(string $itemtype): array
    {
        $item = getItemForItemtype($itemtype);
        $fields = [
            'category'     => [$item ? $item->getTypeClass() : null, $item ? $item->getTypeForeignKeyField() : null],
            'manufacturer' => [Manufacturer::class, 'manufacturers_id'],
            'model'        => [$item ? $item->getModelClass() : null, $item ? $item->getModelForeignKeyField() : null],
            'state'        => [State::class, 'states_id'],
            'location'     => [Location::class, 'locations_id'],
        ];
        if (self::canPurchase($itemtype)) {
            $fields['supplier'] = [Supplier::class, 'suppliers_id'];
        }

        return array_filter($fields, static fn (array $field): bool => $field[0] !== null);
    }

    /** Données d'achat acceptées par ce type (réglage d'un actif personnalisé) et par les droits. */
    private static function canPurchase(string $itemtype): bool
    {
        return Infocom::canApplyOn($itemtype) && (bool) Infocom::canCreate();
    }

    /**
     * Noms à chercher dans GLPI, par nature d'objet.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, list<string>>
     */
    private static function wantedNames(array $rows): array
    {
        $wanted = [];
        foreach ($rows as $row) {
            if ($row['itemtype'] === '') {
                continue;
            }
            foreach (['user', 'user_email', 'group'] as $kind) {
                $wanted[$kind][] = (string) $row['cells'][$kind];
            }
            foreach (self::dropdowns($row['itemtype']) as $field => [$class, ]) {
                $wanted[$class][] = self::cell($row, $field);
            }
        }

        return $wanted;
    }

    /**
     * Valeur d'un champ ; le lieu actuel l'emporte sur le lieu par défaut.
     *
     * @param array<string, mixed> $row
     */
    private static function cell(array $row, string $field): string
    {
        $value = (string) $row['cells'][$field];

        return $field === 'location' && $value === '' ? (string) $row['cells']['default_location'] : $value;
    }

    /**
     * @param array<string, mixed> $row
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     * @return array<string, mixed>
     */
    private static function resolveRow(array $row, TargetResolver $resolver, array $options): array
    {
        $cells = $row['cells'];
        $row['input'] = array_filter([
            'name'        => $cells['name'] ?: ($cells['asset_tag'] ?: $cells['serial']),
            'serial'      => $cells['serial'],
            'otherserial' => $cells['asset_tag'],
            'comment'     => $cells['comment'],
        ], static fn (string $value): bool => $value !== '') + ['entities_id' => $options['entities_id']];
        foreach (self::dropdowns($row['itemtype']) as $field => $target) {
            $row = self::resolveDropdown($row, $field, $target, $resolver, $options);
        }
        $row = self::resolvePurchase(self::resolveGroup(self::resolveUser($row, $resolver), $resolver));

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @param array{0: class-string<CommonDBTM>, 1: string} $target
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>} $options
     * @return array<string, mixed>
     */
    private static function resolveDropdown(array $row, string $field, array $target, TargetResolver $resolver, array $options): array
    {
        [$class, $column] = $target;
        $name = self::cell($row, $field);
        if ($name === '') {
            return $row;
        }
        $id = $resolver->resolve($class, $name);
        $new = false;
        if (is_int($id)) {
            $row[$field === 'supplier' ? 'infocom' : 'input'][$column] = $id;
        } elseif (str_contains($id, '_ambiguous:')) {
            $row['errors'][] = 'ambiguous:' . $field . ':' . $name;
        } elseif ($options['create_missing'] && $class::canCreate() && !str_contains($name, ReferentialParser::SEPARATOR)) {
            $new = true;
            $row['missing'][$field] = [$class, $name];
        } elseif ($field === 'category') {
            // La catégorie a déjà donné le type de matériel : son absence des listes n'empêche rien.
            $row['notes'][] = 'category_empty:' . $name;

            return $row;
        } else {
            $row['errors'][] = 'unknown:' . $field . ':' . $name;
        }
        $row['effects'][$field] = ['value' => $name, 'new' => $new];

        return $row;
    }

    /**
     * Utilisateur retrouvé par son identifiant, sinon par son courriel. Introuvable, il est gardé en
     * texte dans le champ « Usager » de GLPI : un parc migré cite souvent des personnes parties.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function resolveUser(array $row, TargetResolver $resolver): array
    {
        $cells = $row['cells'];
        $kind = CsvReader::slug($cells['checkout_type']);
        // Matériel confié à un lieu ou à un autre matériel : ce n'est pas le nom d'une personne.
        $contact = $kind === '' || str_contains($kind, 'user') || str_contains($kind, 'utilisateur') ? $cells['contact'] : '';
        $wanted = $cells['user'] ?: $cells['user_email'];
        foreach (['user', 'user_email'] as $field) {
            $id = $cells[$field] === '' ? '' : $resolver->resolve($field, $cells[$field]);
            if (is_int($id)) {
                $row['input']['users_id'] = $id;
                $row['effects']['user'] = ['value' => $resolver->field($field, $id, 'name'), 'new' => false];

                return $row;
            }
        }
        if ($wanted !== '') {
            $row['notes'][] = 'user_unknown:' . $wanted;
        }
        if (($contact ?: $wanted) !== '') {
            $row['input']['contact'] = $contact ?: $wanted;
            $row['effects']['contact'] = ['value' => $row['input']['contact'], 'new' => false];
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function resolveGroup(array $row, TargetResolver $resolver): array
    {
        $name = (string) $row['cells']['group'];
        if ($name === '') {
            return $row;
        }
        $row['effects']['group'] = ['value' => $name, 'new' => false];
        $id = $resolver->resolve('group', $name);
        if (is_string($id)) {
            $row['errors'][] = (str_contains($id, '_ambiguous:') ? 'ambiguous' : 'unknown') . ':group:' . $name;
        } elseif ($resolver->field('group', $id, 'is_itemgroup') !== '1') {
            $row['errors'][] = 'group_no_item:' . $name;
        } else {
            $row['input']['groups_id'] = $id;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function resolvePurchase(array $row): array
    {
        $values = array_filter(
            array_intersect_key($row['cells'], array_flip(self::PURCHASE)),
            static fn (string $value): bool => $value !== ''
        );
        if ($values === []) {
            return $row;
        }
        if (!self::canPurchase($row['itemtype'])) {
            $row['notes'][] = 'purchase_ignored';

            return $row;
        }
        foreach (array_diff_key($values, ['supplier' => true]) as $field => $value) {
            $row['effects'][$field] = ['value' => $value, 'new' => false];
        }
        $row['infocom'] += array_filter([
            'order_number'      => $values['order_number'] ?? '',
            'buy_date'          => $values['purchase_date'] ?? '',
            'value'             => $values['purchase_cost'] ?? '',
            'warranty_duration' => $values['warranty'] ?? '',
            // Snipe-IT compte la garantie à partir de la date d'achat.
            'warranty_date'     => isset($values['warranty']) ? ($values['purchase_date'] ?? '') : '',
        ], static fn (string $value): bool => $value !== '');

        return $row;
    }

    /**
     * GLPI réserve chaque statut à certains types de matériel (réglage de sa fiche) : un statut non
     * proposé pour le type refuse la ligne.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function refuseHiddenStates(array $rows): array
    {
        global $DB;

        $ids = [];
        foreach ($rows as $row) {
            if (isset($row['input']['states_id'])) {
                $ids[(int) $row['input']['states_id']] = true;
            }
        }
        if ($ids === []) {
            return $rows;
        }
        $visible = [];
        foreach ($DB->request([
            'FROM'  => DropdownVisibility::getTable(),
            'WHERE' => ['itemtype' => State::class, 'items_id' => array_keys($ids), 'is_visible' => 1],
        ]) as $line) {
            $visible[(int) $line['items_id']][(string) $line['visible_itemtype']] = true;
        }
        foreach ($rows as $index => $row) {
            if (isset($row['input']['states_id']) && !isset($visible[(int) $row['input']['states_id']][$row['itemtype']])) {
                $rows[$index]['errors'][] = 'state_hidden:' . $row['cells']['state'];
            }
        }

        return $rows;
    }

    /**
     * Compare les lignes aux matériels existants, puis les lignes valides entre elles.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function markExisting(array $rows): array
    {
        $serials = [];
        $tags = [];
        $names = [];
        $keys = [];
        foreach ($rows as $index => $row) {
            $cells = $row['cells'];
            if ($row['itemtype'] === '' || $cells['serial'] . $cells['asset_tag'] . $cells['name'] === '') {
                continue;
            }
            if ($cells['serial'] !== '') {
                $serials[] = $cells['serial'];
                $keys[$index][] = AssetStore::key('serial', $cells['serial']);
            }
            if ($cells['asset_tag'] !== '') {
                $tags[] = $cells['asset_tag'];
                $keys[$index][] = AssetStore::key('asset_tag', $cells['asset_tag']);
            }
            if (!isset($keys[$index])) {
                $names[$row['itemtype']][] = $cells['name'];
                $keys[$index][] = AssetStore::key('name', $cells['name'], $row['itemtype']);
            }
        }
        $found = AssetStore::findExisting($serials, $tags, $names);
        $seen = [];
        foreach ($keys as $index => $rowKeys) {
            $existing = array_values(array_intersect_key($found, array_flip($rowKeys)));
            $twins = array_values(array_intersect_key($seen, array_flip($rowKeys)));
            if ($existing !== []) {
                $rows[$index]['action'] = self::ACTION_SAME;
                $rows[$index]['existing'] = $existing[0];
                // Rien ne sera écrit : les remarques sur les autres colonnes sont sans objet.
                $rows[$index]['errors'] = [];
                $rows[$index]['notes'] = [];
            } elseif ($rows[$index]['errors'] !== []) {
                continue;
            } elseif ($twins !== []) {
                $rows[$index]['errors'][] = 'duplicate_in_file:' . $twins[0];
            } else {
                $rows[$index]['action'] = self::ACTION_CREATE;
                $seen += array_fill_keys($rowKeys, $rows[$index]['line']);
            }
        }

        return $rows;
    }

    /**
     * Crée les intitulés manquants dans l'entité choisie, visibles aussi dans ses sous-entités si la
     * personne y a accès.
     *
     * @param array<class-string<CommonDBTM>, array<string, array{name: string, itemtypes: list<string>, product_number: string}>> $missing
     */
    private static function createMissing(array $missing, int $entitiesId): int
    {
        $created = 0;
        $recursive = Session::haveRecursiveAccessToEntity($entitiesId) ? 1 : 0;
        foreach ($missing as $class => $entries) {
            foreach ($entries as $entry) {
                $item = getItemForItemtype($class);
                if (!$item instanceof CommonDBTM) {
                    continue;
                }
                $input = ['name' => $entry['name']];
                if ($item->isEntityAssign()) {
                    $input += ['entities_id' => $entitiesId, 'is_recursive' => $recursive];
                }
                if ($entry['product_number'] !== '') {
                    $input['product_number'] = $entry['product_number'];
                }
                $id = $item->can(-1, CREATE, $input) ? (int) $item->add($input) : 0;
                if ($id > 0) {
                    $created++;
                    self::showState($item, $id, $entry['itemtypes']);
                }
            }
        }

        return $created;
    }

    /**
     * Un statut créé est proposé pour les types de matériel qui l'utilisent dans le tableau.
     *
     * @param list<string> $itemtypes
     */
    private static function showState(CommonDBTM $item, int $id, array $itemtypes): void
    {
        if (!$item instanceof State) {
            return;
        }
        foreach ($itemtypes as $itemtype) {
            (new DropdownVisibility())->add([
                'itemtype'         => State::class,
                'items_id'         => $id,
                'visible_itemtype' => $itemtype,
                'is_visible'       => 1,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return int identifiant du matériel, 0 si GLPI le refuse
     */
    private static function createAsset(array $row): int
    {
        $item = getItemForItemtype($row['itemtype']);
        $input = $row['input'];
        if (!$item instanceof CommonDBTM || !$item->can(-1, CREATE, $input)) {
            return 0;
        }

        return (int) $item->add($input);
    }

    /**
     * Données d'achat ; GLPI a pu créer la fiche vide avec le matériel (réglage général).
     *
     * @param array<string, mixed> $row
     */
    private static function addPurchase(array $row, int $id): bool
    {
        if ($row['infocom'] === []) {
            return true;
        }
        $infocom = new Infocom();
        if ($infocom->getFromDBforDevice($row['itemtype'], $id)) {
            return (bool) $infocom->update(['id' => $infocom->getID()] + $row['infocom']);
        }
        $input = ['itemtype' => $row['itemtype'], 'items_id' => $id] + $row['infocom'];

        return (bool) $infocom->can(-1, CREATE, $input) && (int) $infocom->add($input) > 0;
    }
}
