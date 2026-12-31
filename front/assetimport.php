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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImporter;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImportLabels;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImportModel;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetTableParser;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetTypes;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\Import\CsvColumns;
use GlpiPlugin\Configurationglpiauto\Import\CsvForm;
use GlpiPlugin\Configurationglpiauto\UsageTabs;

// Issue #608 : import du parc depuis un tableau CSV (export de Snipe-IT ou autre tableau). Droit de
// modification de la configuration du plugin ET droit natif de créer au moins un type de matériel.
Session::checkRight(Config::$rightname, UPDATE);
if (!AssetImporter::canImport()) {
    throw new AccessDeniedHttpException();
}
$url = FrontUrl::get('assetimport.php');

if (isset($_GET['template'])) {
    CsvForm::send('modele-parc.csv', AssetTableParser::template());
    exit;
}

['content' => $content, 'error' => $fileError] = CsvForm::read($_FILES['assets_file'] ?? null, (string) ($_POST['content'] ?? ''), AssetTableParser::MAX_BYTES);
$modelFile = CsvForm::read($_FILES['model_file'] ?? null, '', AssetImportModel::MAX_BYTES);
$model = $modelFile['content'] === '' ? null : AssetImportModel::parse($modelFile['content']);
$modelError = $modelFile['error'] || ($modelFile['content'] !== '' && $model === null);

$preset = $model['preset'] ?? AssetImportModel::preset($_POST['preset'] ?? null);
$dateOrder = $model['date_order'] ?? AssetImportModel::dateOrder($_POST['date_order'] ?? null);
$defaultType = $model['default_type'] ?? (string) ($_POST['default_type'] ?? '');
$entitiesId = (int) ($_POST['entities_id'] ?? Session::getActiveEntity());
$createMissing = !empty($_POST['create_missing']);
$options = AssetImporter::options($entitiesId, $createMissing, $defaultType, $model['types'] ?? []);

$actions = array_intersect_key($_POST, array_flip(['preview', 'import', 'export_errors', 'export_model']));
$scopeError = $actions !== [] && !AssetImporter::isScopeAllowed($entitiesId);
$parsed = null;
$rows = null;
$result = null;
$outdated = false;
$fingerprint = '';
$categories = [];
if ($actions !== [] && !$scopeError && !$modelError && trim($content) !== '') {
    $parsed = AssetTableParser::parse(
        $content,
        $preset,
        $dateOrder,
        $model === null && isset($_POST['column']) ? (array) $_POST['column'] : null,
        $model['columns'] ?? []
    );
    if (isset($_POST['types'])) {
        $categories = AssetImporter::categories($parsed['rows'], $options);
        $options = AssetImporter::options($entitiesId, $createMissing, $defaultType, AssetImporter::typesFromForm($categories, (array) $_POST['types']));
    }
    $categories = AssetImporter::categories($parsed['rows'], $options);
    if (isset($actions['export_model'])) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="modele-import-parc.json"');
        echo AssetImportModel::export(
            $preset,
            $dateOrder,
            CsvColumns::toLabels($parsed['columns'], $parsed['header']),
            array_column($categories, 'type', 'name'),
            $options['default_type']
        );
        exit;
    }
    $rows = AssetImporter::preview($parsed['rows'], $options);
    $fingerprint = AssetImporter::fingerprint($rows, $options);
    if (isset($actions['export_errors'])) {
        // Lignes refusées, à corriger dans le tableur puis à réimporter (colonne « erreur » en plus).
        CsvForm::send('parc-lignes-refusees.csv', CsvForm::refusedRows($parsed['header'], AssetImportLabels::withMessages($rows)));
        exit;
    }
    if (isset($actions['import'])) {
        // Aperçu obligatoire : rien n'est créé si le résultat n'est plus celui qui a été montré.
        $outdated = !hash_equals($fingerprint, (string) ($_POST['fingerprint'] ?? ''));
        if (!$outdated) {
            $result = AssetImporter::import($parsed['rows'], $options);
            $rows = AssetImporter::preview($parsed['rows'], $options);
            $fingerprint = AssetImporter::fingerprint($rows, $options);
        }
    }
}

$counts = ['create' => 0, 'same' => 0, 'skip' => 0, 'error' => 0];
foreach ($rows ?? [] as $row) {
    $counts[$row['errors'] !== [] ? 'error' : $row['action']]++;
}
$missing = [];
foreach (AssetImporter::missingItems($rows ?? []) as $class => $entries) {
    $missing[$class::getTypeName(2)] = array_column($entries, 'name');
}

Html::header(__('Importer un parc', 'configurationglpiauto'), $url, 'config', ConfigurationProfile::class, 'assetimport');
UsageTabs::display('referentials', 'assetimport.php');

TemplateRenderer::getInstance()->display('@configurationglpiauto/asset_import.html.twig', [
    'action'                    => $url,
    'types'                     => AssetTypes::importable(),
    'skip_value'                => AssetTypes::NONE,
    'fields'                    => AssetImportLabels::fields(),
    'labels'                    => array_map(AssetImportLabels::field(...), array_combine(array_keys(AssetTableParser::COLUMNS), array_keys(AssetTableParser::COLUMNS))),
    'preset'                    => $preset,
    'date_order'                => $dateOrder,
    'entity_dropdown_safe_html' => Entity::dropdown([
        'name'    => 'entities_id',
        'value'   => $entitiesId,
        'entity'  => $_SESSION['glpiactiveentities'],
        'display' => false,
        'comments' => false,
    ]),
    'options'                   => $options,
    'content'                   => $content,
    'file_error'                => $fileError,
    'empty_table'               => $actions !== [] && !$fileError && trim($content) === '',
    'model_error'               => $modelError,
    'scope_error'               => $scopeError,
    'outdated'                  => $outdated,
    'parsed'                    => $parsed,
    'categories'                => $categories,
    'rows'                      => $rows === null ? null : AssetImportLabels::withMessages($rows),
    'counts'                    => $counts,
    'missing'                   => $missing,
    'fingerprint'               => $fingerprint,
    'result'                    => $result,
    'history_url'               => FrontUrl::get('history_restore.php') . '?id=' . (int) ($result['journal'] ?? 0),
    'max_rows'                  => AssetTableParser::MAX_ROWS,
]);

Html::footer();
