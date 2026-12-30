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
use GlpiPlugin\Configurationglpiauto\Compat\GlpiVersion;
use GlpiPlugin\Configurationglpiauto\Import\ImportTransaction;
use Plugin;
use RuntimeException;
use Session;

/**
 * Issue #595 : prépare, dans le plugin Data Injection, les modèles d'import que l'import des
 * référentiels ne couvre pas (fournisseurs, contacts, matériel).
 *
 * Bâti sur le code public du plugin (https://github.com/pluginsGLPI/datainjection, versions 2.15.13
 * pour GLPI 11 et 2.17.0 pour GLPI 12) : tables de hook.php, étapes de inc/model.class.php, valeurs
 * attendues par inc/mapping.class.php (« linkfield » des options de recherche). Aucun champ n'est
 * supposé : chaque colonne n'est retenue que si la version installée la déclare importable
 * (getOptions() de la classe d'injection du type).
 *
 * Le modèle est privé, n'autorise que la création (rien d'existant n'est modifié) et reste réglable
 * dans Data Injection.
 */
final class DataInjectionModels
{
    public const MISSING = 'missing';

    public const INACTIVE = 'inactive';

    public const UNSUPPORTED = 'unsupported';

    public const DENIED = 'denied';

    public const READY = 'ready';

    private const MODEL = 'PluginDatainjectionModel';

    private const MAPPING = 'PluginDatainjectionMapping';

    private const LIBRARY = 'PluginDatainjectionCommonInjectionLib';

    /** Début du nom des modèles préparés : retrouvés ainsi, dans toutes les langues. */
    private const NAME_PREFIX = 'Configuration GLPI Auto : ';

    /** Colonnes de liaison : elles disent si la ligne existe déjà dans GLPI. */
    private const LINKS = [
        'Supplier' => ['name'],
        'Contact'  => ['name', 'firstname'],
    ];

    private const ASSETS = ['Computer', 'Monitor', 'NetworkEquipment', 'Printer', 'Phone', 'Peripheral'];

    /** Première version compatible (datainjection.xml du plugin). */
    public static function minimalVersion(): string
    {
        return GlpiVersion::isAtLeast12() ? '2.16.0' : '2.15.0';
    }

    /**
     * @return array{state: string, version: string}
     */
    public static function status(): array
    {
        $plugin = new Plugin();
        $version = $plugin->getFromDBbyDir('datainjection') ? (string) $plugin->fields['version'] : '';
        $state = match (true) {
            Plugin::isPluginActive('datainjection') => self::activeState(),
            $version !== ''                         => self::INACTIVE,
            default                                 => self::MISSING,
        };

        return ['state' => $state, 'version' => $version];
    }

    /**
     * Modèles que la personne peut préparer, avec leurs colonnes et le modèle déjà prêt s'il existe.
     *
     * @return array<string, array{label: string, columns: list<string>, links: list<string>, url: string, sample_url: string}>
     */
    public static function all(): array
    {
        $models = [];
        foreach (self::status()['state'] === self::READY ? ['Supplier', 'Contact', ...self::ASSETS] : [] as $itemtype) {
            $columns = $itemtype::canCreate() ? self::columns($itemtype) : [];
            if ($columns === []) {
                continue;
            }
            $id = self::existing($itemtype);
            $links = array_filter($columns, static fn (array $column): bool => $column['link']);
            $models[$itemtype] = [
                'label'      => (string) $itemtype::getTypeName(Session::getPluralNumber()),
                'columns'    => array_column($columns, 'label'),
                'links'      => array_column($links, 'label'),
                'url'        => $id > 0 ? (string) self::model()::getFormURLWithID($id) : '',
                'sample_url' => $id > 0 ? self::model()::getFormURL() . '?sample=' . $id : '',
            ];
        }

        return $models;
    }

    /**
     * Crée le modèle d'un type, prêt à l'emploi. Un modèle déjà préparé par la même personne est rendu
     * tel quel : ses réglages ne sont jamais écrasés.
     *
     * @return int identifiant du modèle, 0 si Data Injection ou GLPI le refuse
     */
    public static function prepare(string $itemtype, bool $createDropdowns): int
    {
        if (!isset(self::all()[$itemtype])) {
            return 0;
        }
        $existing = self::existing($itemtype);
        if ($existing > 0) {
            return $existing;
        }
        $input = [
            'name'             => self::NAME_PREFIX . $itemtype::getTypeName(Session::getPluralNumber()),
            'comment'          => __('Préparé par Configuration GLPI Auto. Téléchargez le fichier d\'exemple du modèle, remplissez-le, puis lancez l\'import dans Outils > Data Injection.', 'configurationglpiauto'),
            'filetype'         => 'csv',
            'itemtype'         => $itemtype,
            'entities_id'      => (int) Session::getActiveEntity(),
            'is_recursive'     => 0,
            'is_private'       => 1,
            'users_id'         => (int) Session::getLoginUserID(),
            'behavior_add'     => 1,
            'behavior_update'  => 0,
            'can_add_dropdown' => $createDropdowns ? 1 : 0,
        ];
        if (!self::model()->can(-1, CREATE, $input)) {
            return 0;
        }

        try {
            return ImportTransaction::run(static fn (): int => self::create($input, self::columns($itemtype)));
        } catch (RuntimeException) {
            return 0;
        }
    }

    private static function activeState(): string
    {
        $model = getItemForItemtype(self::MODEL);

        return match (true) {
            !$model instanceof CommonDBTM || !getItemForItemtype(self::MAPPING) instanceof CommonDBTM => self::UNSUPPORTED,
            !is_callable([self::LIBRARY, 'getInjectionClassInstance'])                                => self::UNSUPPORTED,
            !defined(self::MODEL . '::READY_TO_USE_STEP')                                             => self::UNSUPPORTED,
            !$model::canCreate()                                                                      => self::DENIED,
            default                                                                                   => self::READY,
        };
    }

    private static function model(): CommonDBTM
    {
        return self::item(self::MODEL);
    }

    private static function item(string $class): CommonDBTM
    {
        $item = getItemForItemtype($class);
        if (!$item instanceof CommonDBTM) {
            throw new RuntimeException($class . ' not found');
        }

        return $item;
    }

    /**
     * @param array<string, int|string> $input
     * @param list<array{itemtype: string, field: string, label: string, link: bool}> $columns
     */
    private static function create(array $input, array $columns): int
    {
        $model = self::model();
        $id = (int) $model->add($input);
        if ($id <= 0) {
            throw new RuntimeException('Data Injection model refused');
        }
        foreach ($columns as $rank => $column) {
            $added = self::item(self::MAPPING)->add([
                'models_id'    => $id,
                'rank'         => $rank,
                'name'         => $column['label'],
                'itemtype'     => $column['itemtype'],
                'value'        => $column['field'],
                'is_mandatory' => $column['link'] ? 1 : 0,
            ]);
            if ((int) $added <= 0) {
                throw new RuntimeException('Data Injection mapping refused');
            }
        }
        // Data Injection crée lui-même les réglages CSV du modèle (« ; », ligne de titres) à la première
        // lecture. L'étape est toujours remise à 2 par add() : le modèle est complet, il est validé ici.
        if (!$model->update(['id' => $id, 'step' => constant(self::MODEL . '::READY_TO_USE_STEP')])) {
            throw new RuntimeException('Data Injection model not validated');
        }

        return $id;
    }

    private static function existing(string $itemtype): int
    {
        global $DB;

        $model = self::model();
        $rows = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => $model::getTable(),
            'WHERE'  => ['itemtype' => $itemtype, 'users_id' => (int) Session::getLoginUserID(), 'name' => ['LIKE', self::NAME_PREFIX . '%']],
            'ORDER'  => 'id',
        ]);
        foreach ($rows as $row) {
            if ($model->can((int) $row['id'], READ)) {
                return (int) $row['id'];
            }
        }

        return 0;
    }

    /**
     * Colonnes du modèle que la version installée de Data Injection sait importer ; aucune si une
     * colonne de liaison manque.
     *
     * @return list<array{itemtype: string, field: string, label: string, link: bool}>
     */
    private static function columns(string $itemtype): array
    {
        $links = self::LINKS[$itemtype] ?? ['serial'];
        $columns = [];
        foreach (self::wanted($itemtype) as $class => $fields) {
            $known = $class::canCreate() ? self::injectable($class, $itemtype) : [];
            foreach (array_intersect_key($fields, array_flip($known)) as $field => $label) {
                $columns[] = ['itemtype' => $class, 'field' => $field, 'label' => $label, 'link' => $class === $itemtype && in_array($field, $links, true)];
            }
        }

        return count(array_filter(array_column($columns, 'link'))) === count($links) ? $columns : [];
    }

    /**
     * Colonnes souhaitées : classe => champ de Data Injection => titre dans le fichier.
     *
     * @return array<class-string<CommonDBTM>, array<string, string>>
     */
    private static function wanted(string $itemtype): array
    {
        $phone = __('Téléphone', 'configurationglpiauto');
        $email = __('Courriel', 'configurationglpiauto');
        $comment = ['comment' => __('Commentaire', 'configurationglpiauto')];
        if ($itemtype === 'Contact') {
            return [
                'Contact'          => [
                    'name'      => __('Nom', 'configurationglpiauto'),
                    'firstname' => __('Prénom', 'configurationglpiauto'),
                    'phone'     => $phone,
                    'mobile'    => __('Téléphone mobile', 'configurationglpiauto'),
                    'email'     => $email,
                ] + $comment,
                'Contact_Supplier' => ['suppliers_id' => __('Fournisseur', 'configurationglpiauto')],
            ];
        }
        if ($itemtype === 'Supplier') {
            return ['Supplier' => [
                'name'                => __('Nom', 'configurationglpiauto'),
                'suppliertypes_id'    => __('Type de fournisseur', 'configurationglpiauto'),
                'address'             => __('Adresse', 'configurationglpiauto'),
                'postcode'            => __('Code postal', 'configurationglpiauto'),
                'town'                => __('Ville', 'configurationglpiauto'),
                'country'             => __('Pays', 'configurationglpiauto'),
                'phonenumber'         => $phone,
                'email'               => $email,
                'website'             => __('Site web', 'configurationglpiauto'),
                'registration_number' => __('Numéro d\'enregistrement (SIRET)', 'configurationglpiauto'),
            ] + $comment];
        }
        $key = strtolower($itemtype);

        return [$itemtype => [
            'name'             => __('Nom', 'configurationglpiauto'),
            'serial'           => __('Numéro de série', 'configurationglpiauto'),
            'otherserial'      => __('Numéro d\'inventaire', 'configurationglpiauto'),
            $key . 'types_id'  => __('Type', 'configurationglpiauto'),
            'manufacturers_id' => __('Fabricant', 'configurationglpiauto'),
            $key . 'models_id' => __('Modèle', 'configurationglpiauto'),
            'states_id'        => __('Statut', 'configurationglpiauto'),
            'locations_id'     => __('Lieu', 'configurationglpiauto'),
            'users_id'         => __('Utilisateur', 'configurationglpiauto'),
        ] + $comment];
    }

    /**
     * Champs importables d'une classe selon la version installée de Data Injection.
     *
     * @return list<string>
     */
    private static function injectable(string $class, string $primaryType): array
    {
        $injection = call_user_func([self::LIBRARY, 'getInjectionClassInstance'], $class);
        $options = is_object($injection) && method_exists($injection, 'getOptions') ? $injection->getOptions($primaryType) : [];
        $fields = [];
        foreach (is_array($options) ? $options : [] as $option) {
            if (is_array($option) && (int) ($option['injectable'] ?? 0) === 1 && is_string($option['linkfield'] ?? null)) {
                $fields[] = $option['linkfield'];
            }
        }

        return $fields;
    }
}
