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
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\CsvCell;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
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

/** Envoie un CSV (séparateur « ; » et marque UTF-8 pour les tableurs), cellules neutralisées. */
$sendCsv = static function (string $filename, array $lines): never {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    if ($out !== false) {
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($out, CsvCell::neutralizeRow($line), ';', '"', '');
        }
        fclose($out);
    }
    exit;
};

// Modèle téléchargeable : titres reconnus et lignes d'exemple fictives.
if (isset($_GET['template'])) {
    $sendCsv('modele-' . $type . '.csv', ReferentialParser::template($type));
}

$entitiesId = (int) ($_POST['entities_id'] ?? Session::getActiveEntity());
$recursive = !isset($_POST['type']) || !empty($_POST['recursive']);
$content = (string) ($_POST['content'] ?? '');
$fileError = false;
$file = $_FILES['referential_file'] ?? null;
if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $ok = $file['error'] === UPLOAD_ERR_OK && is_uploaded_file((string) $file['tmp_name'])
        && (int) $file['size'] <= ReferentialParser::MAX_BYTES;
    $content = $ok ? (string) file_get_contents((string) $file['tmp_name']) : '';
    $fileError = !$ok;
}
if (strlen($content) > ReferentialParser::MAX_BYTES) {
    $content = '';
    $fileError = true;
}
// Fichier de tableur souvent en Windows-1252 : réaffiché et renvoyé en UTF-8.
$content = CsvReader::toUtf8($content);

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
            $sendCsv('erreurs-' . $type . '.csv', $lines);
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
\GlpiPlugin\Configurationglpiauto\UsageTabs::display('referentials');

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
