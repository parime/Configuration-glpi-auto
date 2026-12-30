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

/**
 * Issue #608 : préréglage de l'export de Snipe-IT.
 *
 * Le manuel de Snipe-IT ne liste pas les colonnes de ses exports ; elles sont définies par son code,
 * lu en version 8.8.7 (seuls les titres de colonnes et les formats sont repris, aucun code) :
 * - rapport « Custom Asset Report » (Reports > Custom Asset Report), en-têtes et valeurs :
 *   https://github.com/grokability/snipe-it/blob/master/app/Http/Controllers/ReportsController.php
 * - export de la liste des actifs, titres des colonnes :
 *   https://github.com/grokability/snipe-it/blob/master/app/Presenters/AssetPresenter.php
 * - libellés anglais et français : resources/lang/en-US et resources/lang/fr-FR du même dépôt
 * - fichier d'exemple officiel : https://github.com/grokability/snipe-it/blob/master/sample_csvs/assets-sample.csv
 * - colonnes de l'import : https://snipe-it.readme.io/docs/importing-assets
 *
 * Formats du rapport : dates en AAAA-MM-JJ, prix à deux décimales avec séparateur de milliers
 * (« 1,234.56 » ou « 1.234,56 » selon le réglage), garantie en mois, statut suivi de son état entre
 * parenthèses, cellules commençant par un signe de formule précédées d'un accent grave.
 */
final class SnipeItPreset
{
    /**
     * Titres reconnus, sous leur forme comparable (CsvReader::slug()).
     *
     * « ategorie » : dans la traduction française de Snipe-IT, le « C » de « Catégorie » est une
     * lettre cyrillique.
     */
    public const COLUMNS = [
        'name'             => ['asset name', 'nom de l actif', 'nom actif', 'item name', 'name'],
        'serial'           => ['serial', 'serial number', 'numero de serie', 'serie'],
        'asset_tag'        => ['asset tag', 'etiquette de l actif', 'numero d inventaire'],
        'category'         => ['category', 'categorie', 'ategorie'],
        'manufacturer'     => ['manufacturer', 'fabricant'],
        'model'            => ['model', 'modele', 'model name'],
        'model_number'     => ['model no', 'model n', 'modele n', 'model number'],
        'state'            => ['status', 'statut'],
        'location'         => ['location', 'lieu'],
        'default_location' => ['default location', 'emplacement par defaut'],
        'user'             => ['username', 'checked out to username', 'nom d utilisateur'],
        'user_email'       => ['email', 'checked out to email'],
        'contact'          => ['checked out to', 'checked out', 'extrait vers'],
        'checkout_type'    => ['type', 'checkout type'],
        'supplier'         => ['supplier', 'fournisseur'],
        'order_number'     => ['order number', 'numero de commande'],
        'purchase_date'    => ['purchased', 'purchase date', 'achete', 'date d achat'],
        'purchase_cost'    => ['cost', 'purchase cost', 'cout', 'prix d achat'],
        'warranty'         => ['warranty', 'garantie', 'warranty months'],
        'comment'          => ['notes', 'remarques', 'asset notes'],
    ];

    /** États ajoutés par Snipe-IT après le nom du statut : « Ready to Deploy (deployable) ». */
    private const STATUS_META = '/\s*\((?:deployed|deployable|pending|archived|undeployable)\)$/';

    /** Cellule débarrassée de l'accent grave que Snipe-IT place devant un signe de formule. */
    public static function cell(string $value): string
    {
        return preg_match('/^`[=+\-@]/', $value) === 1 ? substr($value, 1) : $value;
    }

    public static function status(string $value): string
    {
        return (string) preg_replace(self::STATUS_META, '', $value);
    }
}
