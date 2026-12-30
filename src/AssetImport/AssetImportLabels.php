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

use Group;
use Location;
use Manufacturer;
use Supplier;
use User;

/**
 * Issue #608 : libellés de l'import de matériels, dans la langue de la personne connectée ; ceux de
 * GLPI sont repris quand ils existent.
 */
final class AssetImportLabels
{
    /**
     * Champs proposés dans la correspondance des colonnes.
     *
     * @return array<string, string>
     */
    public static function fields(): array
    {
        return [
            'name'             => __('Nom', 'configurationglpiauto'),
            'serial'           => __('Serial number'),
            'asset_tag'        => __('Inventory number'),
            'category'         => __('Catégorie d\'origine (type)', 'configurationglpiauto'),
            'manufacturer'     => Manufacturer::getTypeName(1),
            'model'            => _n('Model', 'Models', 1),
            'model_number'     => __('Référence du modèle', 'configurationglpiauto'),
            'state'            => __('Status'),
            'location'         => Location::getTypeName(1),
            'default_location' => __('Lieu par défaut (si le lieu est vide)', 'configurationglpiauto'),
            'user'             => __('Utilisateur (identifiant)', 'configurationglpiauto'),
            'user_email'       => __('Courriel de l\'utilisateur', 'configurationglpiauto'),
            'contact'          => __('Alternate username'),
            'checkout_type'    => __('Confié à : personne, lieu ou matériel', 'configurationglpiauto'),
            'group'            => Group::getTypeName(1),
            'supplier'         => Supplier::getTypeName(1),
            'order_number'     => __('Order number'),
            'purchase_date'    => __('Date of purchase'),
            'purchase_cost'    => __('Prix d\'achat', 'configurationglpiauto'),
            'warranty'         => __('Garantie (mois)', 'configurationglpiauto'),
            'comment'          => __('Commentaire', 'configurationglpiauto'),
        ];
    }

    /** Libellé court d'une valeur dans l'aperçu. */
    public static function field(string $field): string
    {
        return match ($field) {
            'category' => _n('Type', 'Types', 1),
            'user'     => User::getTypeName(1),
            default    => self::fields()[$field] ?? $field,
        };
    }

    /**
     * Ajoute à chaque ligne ses raisons de refus et ses remarques en clair.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function withMessages(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index]['messages'] = array_map(self::message(...), $row['errors']);
            $rows[$index]['remarks'] = array_map(self::message(...), $row['notes']);
        }

        return $rows;
    }

    public static function line(int $line, string $message): string
    {
        return sprintf(__('Ligne %1$d : %2$s', 'configurationglpiauto'), $line, $message);
    }

    public static function message(string $code): string
    {
        [$key, $detail] = array_pad(explode(':', $code, 2), 2, '');

        return self::lookupMessage($key, $detail) ?? self::cellMessage($key, $detail) ?? $code;
    }

    /** Objets cités et types. */
    private static function lookupMessage(string $key, string $detail): ?string
    {
        [$field, $name] = array_pad(explode(':', $detail, 2), 2, '');

        return match ($key) {
            'type_missing'     => __('Type de matériel inconnu : choisissez un type par défaut.', 'configurationglpiauto'),
            'type_unknown'     => sprintf(__('Choisissez le type GLPI de la catégorie « %s ».', 'configurationglpiauto'), $detail),
            'unknown'          => self::unknown($field, $name),
            'ambiguous'        => sprintf(__('%1$s « %2$s » : plusieurs portent ce nom, écrivez le nom complet (par exemple Support > Niveau 1).', 'configurationglpiauto'), self::field($field), $name),
            'group_no_item'    => sprintf(__('Le groupe « %s » ne peut pas contenir de matériel (réglage de sa fiche).', 'configurationglpiauto'), $detail),
            'state_hidden'     => sprintf(__('Le statut « %s » n\'est pas proposé pour ce type de matériel (réglage de sa fiche dans GLPI).', 'configurationglpiauto'), $detail),
            'category_empty'   => sprintf(__('« %s » n\'est pas dans la liste des types de GLPI : ce champ restera vide.', 'configurationglpiauto'), $detail),
            'user_unknown'     => sprintf(__('Utilisateur « %s » introuvable parmi ceux que vous pouvez consulter : le nom sera gardé en texte.', 'configurationglpiauto'), $detail),
            'purchase_ignored' => __('Données d\'achat non reprises : ce type ne les accepte pas, ou vous n\'avez pas le droit de les créer.', 'configurationglpiauto'),
            default            => null,
        };
    }

    private static function unknown(string $field, string $name): string
    {
        // Un groupe donne des accès : il n'est jamais créé par cet import.
        return $field === 'group'
            ? sprintf(__('%1$s « %2$s » introuvable parmi ceux que vous pouvez consulter.', 'configurationglpiauto'), self::field($field), $name)
            : sprintf(__('%1$s « %2$s » introuvable : cochez la création des intitulés manquants, ou créez-le d\'abord (import des référentiels pour une arborescence).', 'configurationglpiauto'), self::field($field), $name);
    }

    /** Contenu des cellules et doublons. */
    private static function cellMessage(string $key, string $detail): ?string
    {
        return match ($key) {
            'identity_missing'      => __('Ni nom, ni numéro de série, ni numéro d\'inventaire.', 'configurationglpiauto'),
            'too_long'              => sprintf(__('Valeur trop longue (255 caractères au plus) : %s.', 'configurationglpiauto'), self::field($detail)),
            'purchase_date_invalid' => sprintf(__('Date « %s » illisible : écrivez-la sous la forme 2025-09-01, ou changez le format des dates.', 'configurationglpiauto'), $detail),
            'purchase_cost_invalid' => sprintf(__('Prix « %s » illisible ou ambigu : écrivez-le sous la forme 1234.50.', 'configurationglpiauto'), $detail),
            'warranty_invalid'      => sprintf(__('Garantie « %s » illisible : nombre de mois attendu, 600 au plus.', 'configurationglpiauto'), $detail),
            'duplicate_in_file'     => sprintf(__('Doublon de la ligne %s du tableau.', 'configurationglpiauto'), $detail),
            default                 => null,
        };
    }
}
