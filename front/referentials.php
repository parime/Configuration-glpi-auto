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
use GlpiPlugin\Configurationglpiauto\Compat\ReAuth;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\Import\CsvForm;
use GlpiPlugin\Configurationglpiauto\Referential\DataInjectionModels;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialBlueprint;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialImporter;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialMapping;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;

// Issue #583 : import des référentiels depuis un tableau CSV. Droit de modification de la
// configuration du plugin ET droit natif de créer au moins un des types proposés ; le droit de
// créer le type choisi est vérifié à chaque envoi, et celui de chaque objet à sa création.
Session::checkRight(Config::$rightname, UPDATE);
$types = ReferentialImporter::importableTypes();
if ($types === []) {
    throw new AccessDeniedHttpException();
}

$url = FrontUrl::get('referentials.php');
$type = (string) ($_POST['type'] ?? $_GET['template'] ?? array_key_first($types));
if (!isset($types[$type])) {
    throw new AccessDeniedHttpException();
}

// Modèle téléchargeable : titres reconnus et lignes d'exemple fictives.
if (isset($_GET['template'])) {
    CsvForm::send('modele-' . $type . '.csv', ReferentialParser::template($type));
    exit;
}

// Issue #595 : suppression d'une correspondance enregistrée, préparation d'un modèle Data Injection.
if (isset($_POST['delete_mapping'])) {
    ReferentialMapping::delete((int) $_POST['delete_mapping'], array_keys($types));
    Session::addMessageAfterRedirect(htmlescape(__('Correspondance supprimée.', 'configurationglpiauto')));
    Html::redirect($url);
}
if (isset($_POST['prepare_model'])) {
    // Type refusé par prepare() s'il n'est pas dans la liste fixe des modèles proposés.
    $prepared = DataInjectionModels::prepare((string) $_POST['prepare_model'], !empty($_POST['create_dropdowns'])); // nosemgrep: php.lang.security.injection.tainted-callable.tainted-callable
    Session::addMessageAfterRedirect(htmlescape(
        $prepared > 0
            ? __('Modèle Data Injection prêt. Téléchargez son fichier à remplir ci-dessous.', 'configurationglpiauto')
            : __('Data Injection a refusé ce modèle : vérifiez vos droits dans ce plugin.', 'configurationglpiauto')
    ), false, $prepared > 0 ? INFO : ERROR);
    Html::redirect($url . '#cga-datainjection');
}

// GLPI 12 demande de confirmer le mot de passe avant de créer un groupe : sans cela, chaque ligne
// serait refusée comme un droit manquant.
if ($type === 'group' && isset($_POST['import'])) {
    ReAuth::confirmFor(Group::class);
}

$entitiesId = (int) ($_POST['entities_id'] ?? Session::getActiveEntity());
$recursive = !isset($_POST['type']) || !empty($_POST['recursive']);
['content' => $content, 'error' => $fileError] = CsvForm::read($_FILES['referential_file'] ?? null, (string) ($_POST['content'] ?? ''), ReferentialParser::MAX_BYTES);

$mappings = ReferentialMapping::all(array_keys($types));
$mapping = array_column($mappings, null, 'id')[(int) ($_POST['mapping_id'] ?? 0)] ?? null;
$otherType = $mapping !== null && $mapping['type'] !== $type;
$chosen = isset($_POST['column']) ? (array) $_POST['column'] : null;

$actions = array_intersect_key($_POST, array_flip(['preview', 'import', 'export_errors', 'save_mapping', 'to_blueprint']));
$parsed = null;
$rows = null;
$result = null;
$outdated = false;
$fingerprint = '';
$notices = [];
$entityError = $actions !== [] && !Session::haveAccessToEntity($entitiesId);
if ($actions !== [] && !$entityError && trim($content) !== '') {
    $parsed = ReferentialParser::parse($content, $type, $chosen, $mapping === null || $otherType ? [] : $mapping['columns']);
    $rows = ReferentialImporter::preview($type, $parsed['rows'], $entitiesId);
    $fingerprint = ReferentialImporter::fingerprint($type, $rows, $entitiesId, $recursive);
    if (isset($actions['export_errors'])) {
        // Lignes en erreur, à corriger dans le tableur puis à réimporter (colonne « erreur » en plus).
        CsvForm::send('erreurs-' . $type . '.csv', CsvForm::refusedRows($parsed['header'], ReferentialImporter::withMessages($rows)));
        exit;
    }
    if (isset($actions['save_mapping'])) {
        $name = trim((string) ($_POST['mapping_name'] ?? ''));
        $unsavable = ReferentialParser::unsavable($parsed['header'], $parsed['columns']);
        if ($unsavable !== []) {
            $notices[] = ['danger', sprintf(
                __('Correspondance non enregistrée : la colonne %s a un titre vide ou en double. Donnez-lui un titre unique dans le fichier.', 'configurationglpiauto'),
                implode(', ', array_map(static fn (int $position): string => (string) ($position + 1), $unsavable))
            )];
        } elseif ($name === '' || $parsed['columns'] === []) {
            $notices[] = ['danger', __('Correspondance non enregistrée : donnez-lui un nom et choisissez au moins une colonne.', 'configurationglpiauto')];
        } else {
            ReferentialMapping::save($type, $name, $parsed['header'], $parsed['columns']);
            $mappings = ReferentialMapping::all(array_keys($types));
            $notices[] = ['success', sprintf(__('Correspondance « %s » enregistrée : choisissez-la au prochain import.', 'configurationglpiauto'), $name)];
        }
    }
    if (isset($actions['to_blueprint'])) {
        $set = ReferentialBlueprint::carry($type, $rows, $entitiesId, $recursive);
        $stored = $set === null
            ? ['id' => 0, 'error' => 'empty']
            : ReferentialBlueprint::store(
                $set,
                (int) ($_POST['blueprint_id'] ?? 0),
                trim((string) ($_POST['blueprint_name'] ?? '')) ?: __('Référentiels importés', 'configurationglpiauto')
            );
        if ($set !== null && $stored['id'] > 0) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(__('%d ligne(s) gardée(s) dans ce Blueprint.', 'configurationglpiauto'), count($set['rows']))));
            Html::redirect(ConfigurationProfile::getFormURL() . '?id=' . $stored['id']);
        }
        $notices[] = ['danger', match ($stored['error']) {
            'empty'    => __('Rien à garder : importez d\'abord les lignes dans GLPI.', 'configurationglpiauto'),
            'unusable' => __('Ce Blueprint n\'est pas exploitable.', 'configurationglpiauto'),
            'full'     => sprintf(__('Trop de lignes : un Blueprint en garde %d au plus par type et par entité.', 'configurationglpiauto'), ReferentialParser::MAX_ROWS),
            default    => __('Vous n\'avez pas le droit de créer ou de modifier ce Blueprint.', 'configurationglpiauto'),
        }];
    }
    if (isset($actions['import'])) {
        // Aperçu obligatoire : rien n'est créé si le résultat n'est plus celui qui a été montré.
        $outdated = !hash_equals($fingerprint, (string) ($_POST['fingerprint'] ?? ''));
        if (!$outdated) {
            $result = ReferentialImporter::import($type, $rows, $entitiesId, $recursive);
            $rows = ReferentialImporter::preview($type, $parsed['rows'], $entitiesId);
            $fingerprint = ReferentialImporter::fingerprint($type, $rows, $entitiesId, $recursive);
        }
    }
}

$counts = ['create' => 0, 'update' => 0, 'same' => 0, 'locked' => 0, 'error' => 0];
foreach ($rows ?? [] as $row) {
    $counts[$row['errors'] !== [] ? 'error' : $row['action']]++;
}
$mappable = array_keys(ReferentialParser::mappable($type));
$labels = array_map([ReferentialImporter::class, 'fieldLabel'], array_combine($mappable, $mappable));

Html::header(__('Importer des référentiels', 'configurationglpiauto'), $url, 'config', ConfigurationProfile::class, 'referentials');
\GlpiPlugin\Configurationglpiauto\UsageTabs::display('referentials', 'referentials.php');

TemplateRenderer::getInstance()->display('@configurationglpiauto/referentials.html.twig', [
    'action'          => $url,
    'types'           => $types,
    'type'            => $type,
    'template_urls'   => array_combine(array_keys($types), array_map(static fn (string $key): string => $url . '?template=' . $key, array_keys($types))),
    'has_entity'      => ReferentialParser::hasEntity($type),
    'is_tree'         => ReferentialParser::isTree($type),
    'field_labels'    => $labels,
    'entity_dropdown_safe_html' => Entity::dropdown([
        'name'    => 'entities_id',
        'value'   => $entitiesId,
        'entity'  => $_SESSION['glpiactiveentities'],
        'display' => false,
        'comments' => false,
    ]),
    'entity_id'       => $entitiesId,
    'recursive'       => $recursive,
    'content'         => $content,
    'file_error'      => $fileError,
    'empty_table'     => $actions !== [] && !$fileError && trim($content) === '',
    'entity_error'    => $entityError,
    'parsed'          => $parsed,
    'rows'            => $rows === null ? null : ReferentialImporter::withMessages($rows),
    'counts'          => $counts,
    'result'          => $result,
    'max_rows'        => ReferentialParser::MAX_ROWS,
    'notices'         => $notices,
    'outdated'        => $outdated,
    'fingerprint'     => $fingerprint,
    'mappings'        => $mappings,
    'mapping'         => $mapping,
    'other_type'      => $otherType,
    'absent_columns'  => array_map(ReferentialImporter::fieldLabel(...), array_keys(array_diff_key($mapping === null || $otherType || $chosen !== null ? [] : $mapping['columns'], $parsed['columns'] ?? []))),
    'blueprints'      => ReferentialBlueprint::choices(),
    'can_create_blueprint' => ReferentialBlueprint::canCreate(),
    'datainjection'   => DataInjectionModels::status() + [
        'minimal' => DataInjectionModels::minimalVersion(),
        'models'  => DataInjectionModels::all(),
    ],
]);

Html::footer();
