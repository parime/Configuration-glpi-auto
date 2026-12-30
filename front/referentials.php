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
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialImporter;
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

// GLPI 12 demande de confirmer le mot de passe avant de créer un groupe : sans cela, chaque ligne
// serait refusée comme un droit manquant.
if ($type === 'group' && isset($_POST['import'])) {
    ReAuth::confirmFor(Group::class);
}

$entitiesId = (int) ($_POST['entities_id'] ?? Session::getActiveEntity());
$recursive = !isset($_POST['type']) || !empty($_POST['recursive']);
['content' => $content, 'error' => $fileError] = CsvForm::read($_FILES['referential_file'] ?? null, (string) ($_POST['content'] ?? ''), ReferentialParser::MAX_BYTES);

$parsed = null;
$rows = null;
$result = null;
$entityError = false;
if ((isset($_POST['preview']) || isset($_POST['import']) || isset($_POST['export_errors'])) && trim($content) !== '') {
    if (!Session::haveAccessToEntity($entitiesId)) {
        $entityError = true;
    } else {
        $parsed = ReferentialParser::parse($content, $type);
        $rows = ReferentialImporter::preview($type, $parsed['rows'], $entitiesId);
        if (isset($_POST['export_errors'])) {
            // Lignes en erreur, à corriger dans le tableur puis à réimporter (colonne « erreur » en plus).
            $lines = [array_merge($parsed['header'], [__('Erreur', 'configurationglpiauto')])];
            foreach (ReferentialImporter::withMessages($rows) as $row) {
                if ($row['errors'] !== []) {
                    $lines[] = array_merge($row['values'], [implode(' ', $row['messages'])]);
                }
            }
            CsvForm::send('erreurs-' . $type . '.csv', $lines);
            exit;
        }
        if (isset($_POST['import'])) {
            $result = ReferentialImporter::import($type, $rows, $entitiesId, $recursive);
            $rows = ReferentialImporter::preview($type, $parsed['rows'], $entitiesId);
        }
    }
}

$counts = ['create' => 0, 'update' => 0, 'same' => 0, 'locked' => 0, 'error' => 0];
foreach ($rows ?? [] as $row) {
    $counts[$row['errors'] !== [] ? 'error' : $row['action']]++;
}
$fields = ReferentialParser::fields($type);

Html::header(__('Importer des référentiels', 'configurationglpiauto'), $url, 'config', ConfigurationProfile::class, 'referentials');
\GlpiPlugin\Configurationglpiauto\UsageTabs::display('referentials', 'referentials.php');

TemplateRenderer::getInstance()->display('@configurationglpiauto/referentials.html.twig', [
    'action'          => $url,
    'types'           => $types,
    'type'            => $type,
    'template_urls'   => array_combine(array_keys($types), array_map(static fn (string $key): string => $url . '?template=' . $key, array_keys($types))),
    'has_entity'      => ReferentialParser::hasEntity($type),
    'is_tree'         => ReferentialParser::isTree($type),
    'field_labels'    => array_map([ReferentialImporter::class, 'fieldLabel'], array_combine($fields, $fields)),
    'entity_dropdown' => Entity::dropdown([
        'name'    => 'entities_id',
        'value'   => $entitiesId,
        'entity'  => $_SESSION['glpiactiveentities'],
        'display' => false,
    ]),
    'entity_id'       => $entitiesId,
    'recursive'       => $recursive,
    'content'         => $content,
    'file_error'      => $fileError,
    'entity_error'    => $entityError,
    'parsed'          => $parsed,
    'rows'            => $rows === null ? null : ReferentialImporter::withMessages($rows),
    'counts'          => $counts,
    'result'          => $result,
    'max_rows'        => ReferentialParser::MAX_ROWS,
    'datainjection'   => Plugin::isPluginActive('datainjection'),
]);

Html::footer();
