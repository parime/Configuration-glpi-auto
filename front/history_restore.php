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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImportJournal;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\HiddenConfiguration;
use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Blueprint\FieldGroupLabel;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialBlueprint;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialSets;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImporter;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImportJournal;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImportLabels;

Session::checkRight(Config::$rightname, READ);

// Import/Export avancé (issue #117), volet "conflict resolution" : cet écran sert désormais aussi
// bien à restaurer une entrée d'historique (ConfigHistory, #114) qu'à appliquer un Blueprint
// (ConfigurationProfile, #113) : les deux sont structurellement le même Blueprint stocké dans une
// colonne `snapshot`, la même revue diff+sélective a donc du sens pour les deux plutôt que de
// garder un écrasement complet sans revue pour l'un des deux chemins. `ConfigHistory` par défaut :
// rétrocompatible avec les liens existants générés avant #117 (sans paramètre `itemtype`).
// Une branche explicite plutôt que `new $itemtype()` : seules deux classes sont jamais légitimes
// ici, autant l'exprimer directement plutôt que d'instancier une classe à partir d'une chaîne
// dérivée de la requête (Semgrep signale à raison ce motif comme une instanciation d'objet
// potentiellement contaminée, même quand : comme ici : une liste blanche stricte la précède déjà).
$requestedItemtype = $_GET['itemtype'] ?? $_POST['itemtype'] ?? ConfigHistory::class;
$itemtype = $requestedItemtype === ConfigurationProfile::class ? ConfigurationProfile::class : ConfigHistory::class;

$item = $itemtype === ConfigurationProfile::class ? new ConfigurationProfile() : new ConfigHistory();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
// Issue #495 : sans sauvegarde ni Blueprint choisi, retour à la liste correspondante (onglet
// Historique ou Profils et Blueprints), pas à l'accueil de GLPI par Html::back().
if ($id <= 0) {
    Html::redirect(\GlpiPlugin\Configurationglpiauto\FrontUrl::get($itemtype === ConfigurationProfile::class ? 'profile.php' : 'history.php'));
}
$item->check($id, READ);

$decoded = json_decode((string) $item->fields['snapshot'], true);
if (!is_array($decoded)) {
    Session::addMessageAfterRedirect(__('Ce Blueprint n\'est pas exploitable.', 'configurationglpiauto'), false, ERROR);
    Html::back();
}

// Issue #609 : entrée laissée par un import de règles. Rien à restaurer dans la configuration : la
// page montre les règles créées et permet d'annuler l'import.
$journal = $itemtype === ConfigHistory::class ? RuleImportJournal::decode($decoded) : null;
if ($journal !== null) {
    if (isset($_POST['undo_rule_import'])) {
        Session::checkRight(Config::$rightname, UPDATE);
        if (!RuleImporter::canImport($journal['type'])) {
            throw new AccessDeniedHttpException();
        }
        $undone = RuleImportJournal::undo($journal);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%1$d règle(s) supprimée(s), %2$d modifiée(s) depuis l\'import et gardée(s), %3$d déjà absente(s), %4$d refusée(s) par GLPI.', 'configurationglpiauto'),
            $undone['deleted'],
            $undone['modified'],
            $undone['gone'],
            $undone['denied']
        )), false, $undone['denied'] > 0 ? WARNING : INFO);
        Html::back();
    }

    Html::header(__('Import de règles', 'configurationglpiauto'), \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history_restore.php'), 'config', ConfigurationProfile::class, 'history');
    \GlpiPlugin\Configurationglpiauto\UsageTabs::display('history');
    \Glpi\Application\View\TemplateRenderer::getInstance()->display('@configurationglpiauto/rule_import_undo.html.twig', [
        'action'      => \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history_restore.php'),
        'history_url' => \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history.php'),
        'item_id'     => $id,
        'date'        => $item->fields['date_creation'],
        'type_label'  => RuleImportLabels::shortType($journal['type']),
        'rules'       => RuleImportJournal::status($journal),
        'can_undo'    => Session::haveRight(Config::$rightname, UPDATE) && RuleImporter::canImport($journal['type']),
    ]);
    Html::footer();

    return;
}

// Issue #608 : même principe pour un import de matériels. Le droit de supprimer est contrôlé sur chacun.
$assets = $itemtype === ConfigHistory::class ? AssetImportJournal::decode($decoded) : null;
if ($assets !== null) {
    $page = \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history_restore.php');
    if (isset($_POST['undo_asset_import'])) {
        Session::checkRight(Config::$rightname, UPDATE);
        $undone = AssetImportJournal::undo($assets);
        $message = __('%1$d matériel(s) supprimé(s), %2$d modifié(s) ou utilisé(s) depuis l\'import et gardé(s), %3$d déjà absent(s), %4$d refusé(s) par GLPI.', 'configurationglpiauto');
        Session::addMessageAfterRedirect(htmlescape(vsprintf($message, array_values($undone))), false, $undone['denied'] > 0 ? WARNING : INFO);
        Html::redirect($page . '?id=' . $id);
    }

    Html::header(__('Import de matériels', 'configurationglpiauto'), $page, 'config', ConfigurationProfile::class, 'history');
    \GlpiPlugin\Configurationglpiauto\UsageTabs::display('history');
    \Glpi\Application\View\TemplateRenderer::getInstance()->display('@configurationglpiauto/asset_import_undo.html.twig', [
        'action'      => $page,
        'history_url' => \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history.php'),
        'item_id'     => $id,
        'date'        => $item->fields['date_creation'],
        'assets'      => AssetImportJournal::status($assets),
        'can_undo'    => Session::haveRight(Config::$rightname, UPDATE),
    ]);
    Html::footer();

    return;
}

// Issue #616 : éléments masqués depuis l'audit. Le droit de modifier est contrôlé sur chacun.
$hidden = $itemtype === ConfigHistory::class ? HiddenConfiguration::decode($decoded) : null;
if ($hidden !== null) {
    $page = \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history_restore.php');
    if (isset($_POST['restore_hidden'])) {
        Session::checkRight(Config::$rightname, UPDATE);
        $restored = HiddenConfiguration::restore($hidden);
        $message = __('%1$d élément(s) rétabli(s), %2$d déjà proposé(s) de nouveau, %3$d supprimé(s) depuis, %4$d refusé(s) par GLPI.', 'configurationglpiauto');
        Session::addMessageAfterRedirect(htmlescape(vsprintf($message, array_values($restored))), false, $restored['denied'] > 0 ? WARNING : INFO);
        Html::redirect($page . '?id=' . $id);
    }

    Html::header(__('Éléments masqués', 'configurationglpiauto'), $page, 'config', ConfigurationProfile::class, 'history');
    \GlpiPlugin\Configurationglpiauto\UsageTabs::display('history');
    \Glpi\Application\View\TemplateRenderer::getInstance()->display('@configurationglpiauto/hidden_items.html.twig', [
        'action'      => $page,
        'history_url' => \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history.php'),
        'item_id'     => $id,
        'date'        => $item->fields['date_creation'],
        'items'       => HiddenConfiguration::status($hidden),
        'can_restore' => Session::haveRight(Config::$rightname, UPDATE),
    ]);
    Html::footer();

    return;
}

if (isset($_POST['restore_all']) || isset($_POST['restore_selected']) || isset($_POST['restore_and_deploy'])) {
    Session::checkRight(Config::$rightname, UPDATE);

    $onlyFields = isset($_POST['restore_selected']) || isset($_POST['restore_and_deploy'])
        ? array_map('strval', (array) ($_POST['fields'] ?? []))
        : null;

    // La restauration est elle-même un changement réel de Config : elle laisse donc elle aussi une
    // trace automatique, permettant d'annuler la restauration comme n'importe quel autre changement.
    // Issue #558 : « Restaurer la sélection » n'écrit que les champs cochés, les autres gardent leur
    // valeur actuelle.
    if (ConfigHistory::restoreBlueprint($decoded, $onlyFields) === 0) {
        Session::addMessageAfterRedirect(__('Aucun champ sélectionné : rien n\'a été restauré.', 'configurationglpiauto'), false, WARNING);
        Html::back();
    }

    // Issue #338 : enchaîne directement sur le récapitulatif du déploiement.
    if (isset($_POST['restore_and_deploy'])) {
        Html::redirect(\GlpiPlugin\Configurationglpiauto\FrontUrl::get('deploy.php'));
    }
    Session::addMessageAfterRedirect(__('Restauration appliquée. Vérifiez chaque étape avant de valider.', 'configurationglpiauto'));
    Html::redirect(ConfigurationProfile::getSearchURL());
}

Html::header(__('Restaurer une configuration', 'configurationglpiauto'), \GlpiPlugin\Configurationglpiauto\FrontUrl::get('history_restore.php'), 'config', \GlpiPlugin\Configurationglpiauto\ConfigurationProfile::class, 'history');
\GlpiPlugin\Configurationglpiauto\UsageTabs::display('history');

$fullyDefaulted = BlueprintSerializer::import($decoded, Config::getDefaults());
$diff = BlueprintSerializer::diff(Config::getConfig()->fields, $fullyDefaulted);

$groups = [];
foreach ($diff as $field => $values) {
    // Issue #595 : des centaines de lignes de référentiels se résument par type.
    $groups[FieldGroupLabel::for($field)][$field] = $field === ReferentialSets::FIELD ? array_map(ReferentialBlueprint::describe(...), $values) : $values;
}
ksort($groups);

// Import/Export avancé (issue #117), volet "validation automatique" : Config::prepareInputForAdd()
// (pur, sans effet de bord : voir ConfigTest) corrige déjà silencieusement les valeurs devenues
// invalides (branche de catégorie disparue, statut hors liste blanche, profil LDAP non détenu par
// l'utilisateur qui importe...) sans jamais le dire. Réutilise diff() tel quel plutôt que d'écrire
// une nouvelle logique de comparaison : $fullyDefaulted est déjà "ce qui serait appliqué",
// $sanitized "ce qui serait réellement écrit une fois passé par le même sanitizeur que Config::
// update() applique de toute façon" - jamais bloquant, purement informatif.
$sanitized = (new Config())->prepareInputForAdd($fullyDefaulted);
$autoCorrections = BlueprintSerializer::diff($fullyDefaulted, $sanitized);
if (isset($autoCorrections[ReferentialSets::FIELD])) {
    $autoCorrections[ReferentialSets::FIELD] = array_map(ReferentialBlueprint::describe(...), $autoCorrections[ReferentialSets::FIELD]);
}

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@configurationglpiauto/history_restore.html.twig', [
    'item'             => $item,
    'itemtype'         => $itemtype,
    'groups'           => $groups,
    'auto_corrections' => $autoCorrections,
    'csrf_token'       => Session::getNewCSRFToken(),
    'deploy_url'       => \GlpiPlugin\Configurationglpiauto\FrontUrl::get('deploy.php'),
    'can_deploy'       => Session::haveRight(Config::$rightname, UPDATE),
]);

Html::footer();
