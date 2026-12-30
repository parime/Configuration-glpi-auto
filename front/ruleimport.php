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
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImporter;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImportLabels;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleTableParser;
use GlpiPlugin\Configurationglpiauto\UsageTabs;

// Issue #609 : import de règles depuis un tableau CSV. Droit de modification de la configuration du
// plugin ET droit natif de créer le type de règle choisi ; les profils, entités et groupes attribués
// sont limités à ceux que la personne pourrait attribuer dans GLPI (RuleImporter).
Session::checkRight(Config::$rightname, UPDATE);
$types = RuleImporter::importableTypes();
$type = (string) ($_POST['type'] ?? $_GET['template'] ?? $_GET['type'] ?? array_key_first($types));
if (!isset($types[$type])) {
    throw new AccessDeniedHttpException();
}

// Modèle téléchargeable : titres reconnus et lignes d'exemple fictives.
if (isset($_GET['template'])) {
    CsvForm::send('modele-regles-' . $type . '.csv', RuleTableParser::template($type));
    exit;
}

// GLPI 12 demande de confirmer le mot de passe avant de toucher aux groupes et aux droits : fait dès
// l'ouverture, sinon les groupes du tableau seraient annoncés introuvables.
ReAuth::confirmFor(Group::class);

['content' => $content, 'error' => $fileError] = CsvForm::read($_FILES['rules_file'] ?? null, (string) ($_POST['content'] ?? ''), RuleTableParser::MAX_BYTES);
$submitted = isset($_POST['type']);
$options = RuleImporter::options(
    (int) ($_POST['entities_id'] ?? Session::getActiveEntity()),
    !empty($_POST['recursive']),
    (string) ($_POST['prefix'] ?? __('Import :', 'configurationglpiauto') . ' '),
    !empty($_POST['create_groups'])
);
$scopeError = $submitted && !RuleImporter::isScopeAllowed($type, $options);

$parsed = null;
$rows = null;
$result = null;
$fingerprint = '';
$outdated = false;
$wanted = isset($_POST['preview']) || isset($_POST['import']) || isset($_POST['export_errors']);
if ($wanted && !$scopeError && trim($content) !== '') {
    $parsed = RuleTableParser::parse($content, $type, RuleImportLabels::criteria($type));
    $rows = RuleImporter::preview($type, $parsed['rows'], $options);
    $fingerprint = RuleImporter::fingerprint($type, $rows, $options);
    if (isset($_POST['export_errors'])) {
        // Lignes refusées, à corriger dans le tableur puis à réimporter (colonne « erreur » en plus).
        $lines = [array_merge($parsed['header'], [__('Erreur', 'configurationglpiauto')])];
        foreach (RuleImportLabels::withMessages($rows) as $row) {
            if ($row['errors'] !== []) {
                $lines[] = array_merge($row['values'], [implode(' ', $row['messages'])]);
            }
        }
        CsvForm::send('regles-refusees-' . $type . '.csv', $lines);
        exit;
    }
    if (isset($_POST['import'])) {
        // Aperçu obligatoire : rien n'est créé si le résultat n'est plus celui qui a été montré.
        $outdated = !hash_equals($fingerprint, (string) ($_POST['fingerprint'] ?? ''));
        if (!$outdated) {
            $result = RuleImporter::import($type, $parsed['rows'], $options, !empty($_POST['activate']));
            $rows = RuleImporter::preview($type, $parsed['rows'], $options);
            $fingerprint = RuleImporter::fingerprint($type, $rows, $options);
        }
    }
}

$counts = ['create' => 0, 'same' => 0, 'error' => 0];
foreach ($rows ?? [] as $row) {
    $counts[$row['errors'] !== [] ? 'error' : $row['action']]++;
}
$operators = array_keys(RuleTableParser::OPERATORS);

Html::header(__('Importer des règles', 'configurationglpiauto'), FrontUrl::get('ruleimport.php'), 'config', ConfigurationProfile::class, 'ruleimport');
UsageTabs::display('referentials', 'ruleimport.php');

TemplateRenderer::getInstance()->display('@configurationglpiauto/rule_import.html.twig', [
    'action'                    => FrontUrl::get('ruleimport.php'),
    'types'                     => $types,
    'type'                      => $type,
    'criteria'                  => array_map([RuleImportLabels::class, 'criteria'], array_combine(array_keys($types), array_keys($types))),
    'operator_labels'           => array_map([RuleImportLabels::class, 'operator'], array_combine($operators, $operators)),
    'entity_dropdown_safe_html' => Entity::dropdown([
        'name'    => 'entities_id',
        'value'   => $options['entities_id'],
        'entity'  => $_SESSION['glpiactiveentities'],
        'display' => false,
    ]),
    'options'                   => $options,
    'can_create_groups'         => RuleImporter::canCreateGroups(),
    'content'                   => $content,
    'file_error'                => $fileError,
    'scope_error'               => $scopeError,
    'outdated'                  => $outdated,
    'parsed'                    => $parsed,
    'missing'                   => array_map([RuleTableParser::class, 'headerLabel'], $parsed['missing'] ?? []),
    'rows'                      => $rows === null ? null : RuleImportLabels::withMessages($rows),
    'counts'                    => $counts,
    'profiles'                  => RuleImporter::grantedProfiles($rows ?? []),
    'new_groups'                => RuleImporter::newGroups($rows ?? []),
    'fingerprint'               => $fingerprint,
    'result'                    => $result,
    'rules_url'                 => RuleImporter::rulesUrl($type),
    'history_url'               => FrontUrl::get('history_restore.php') . '?id=' . (int) ($result['journal'] ?? 0),
    'ldap_criteria_url'         => RuleRightParameter::getSearchURL(),
    'max_rows'                  => RuleTableParser::MAX_ROWS,
]);

Html::footer();
