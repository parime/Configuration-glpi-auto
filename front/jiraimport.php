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
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\Import\TicketImportPage;
use GlpiPlugin\Configurationglpiauto\Jira\JiraApiClient;
use GlpiPlugin\Configurationglpiauto\Jira\JiraApiMapper;
use GlpiPlugin\Configurationglpiauto\Jira\JiraConnection;
use GlpiPlugin\Configurationglpiauto\Jira\JiraImporter;
use GlpiPlugin\Configurationglpiauto\Jira\JiraMapping;
use GlpiPlugin\Configurationglpiauto\Jira\JiraQuery;

// Issue #345 : import de tickets Jira (export CSV). Droit de modification de la configuration du
// plugin ET droit natif de créer des tickets.
Session::checkRight(Config::$rightname, UPDATE);
Session::checkRight(Ticket::$rightname, CREATE);

$url = FrontUrl::get('jiraimport.php');

$page = new TicketImportPage($url, JiraImporter::class, 'jira-import-journal');
$page->handleCommonActions();

if (isset($_POST['upload'])) {
    $file = $_FILES['jira_csv'] ?? null;
    $entitiesId = (int) ($_POST['entities_id'] ?? 0);
    $ok = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
        && is_uploaded_file((string) $file['tmp_name']) && (int) $file['size'] <= 20 * 1024 * 1024;
    if (!$ok || !Session::haveAccessToEntity($entitiesId)) {
        Session::addMessageAfterRedirect(
            htmlescape(__('Choisissez un export CSV de Jira (20 Mo au plus) et une entité à laquelle vous avez accès.', 'configurationglpiauto')),
            false,
            ERROR
        );
        Html::redirect($url);
    }
    $content = (string) file_get_contents((string) $file['tmp_name']);
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    JiraImporter::storePending($content, $entitiesId);
    Html::redirect($url . '?step=preview');
}

// Issue #345, phase 2 : lecture par l'API REST de Jira. Le jeton sert à cette lecture puis est
// oublié (jamais enregistré) ; HTTPS exigé sauf case cochée explicitement.
if (isset($_POST['fetch_api'])) {
    $entitiesId = (int) ($_POST['entities_id'] ?? 0);
    $flavour = ($_POST['jira_flavour'] ?? '') === JiraApiMapper::FLAVOUR_CLOUD
        ? JiraApiMapper::FLAVOUR_CLOUD : JiraApiMapper::FLAVOUR_DATACENTER;
    $baseUrl = JiraApiMapper::normalizeBaseUrl((string) ($_POST['jira_url'] ?? ''), !empty($_POST['allow_http']));
    $user = trim((string) ($_POST['jira_user'] ?? ''));
    $token = (string) ($_POST['jira_token'] ?? '');
    $projects = trim((string) ($_POST['jira_projects'] ?? ''));
    $missing = $baseUrl === null || $token === '' || $projects === ''
        || ($flavour === JiraApiMapper::FLAVOUR_CLOUD && $user === '');
    if ($missing || !Session::haveAccessToEntity($entitiesId)) {
        Session::addMessageAfterRedirect(
            htmlescape(__('Renseignez l\'adresse de Jira (HTTPS), le jeton, la clé du projet (et l\'adresse e-mail pour Jira Cloud), et une entité à laquelle vous avez accès.', 'configurationglpiauto')),
            false,
            ERROR
        );
        Html::redirect($url);
    }
    // Issue #503 : requête toujours bornée (projet, date de mise à jour, tri), Jira Cloud refusant
    // une requête sans restriction.
    $jql = JiraQuery::build(
        $projects,
        (string) ($_POST['jira_updated_since'] ?? ''),
        (string) ($_POST['jira_filter'] ?? '')
    );
    if ($jql === null) {
        Session::addMessageAfterRedirect(
            htmlescape(__('Clé de projet, date ou filtre invalide : des clés comme SUP ou SUP, OPS (20 au plus), une date au format AAAA-MM-JJ, un filtre aux parenthèses équilibrées.', 'configurationglpiauto')),
            false,
            ERROR
        );
        Html::redirect($url);
    }
    $client = new JiraApiClient();
    $fetched = $client->fetch($baseUrl, $flavour, $user, $token, $jql);
    // Pièces jointes téléchargées maintenant : le jeton est oublié juste après.
    $attachmentsDir = '';
    if ($fetched['issues'] !== []) {
        $attachmentsDir = JiraImporter::newAttachmentsDir();
        $client->downloadAttachments($fetched['issues'], $baseUrl, $flavour, $user, $token, $attachmentsDir);
    }
    unset($token, $_POST['jira_token']);
    if ($fetched['issues'] === [] && $fetched['errors'] !== []) {
        $apiErrors = [
            'api_unauthorized' => __('Jira refuse l\'accès : vérifiez l\'adresse e-mail et le jeton, et les droits du compte sur le projet.', 'configurationglpiauto'),
            'api_not_found'    => __('Adresse introuvable : vérifiez l\'adresse de Jira et son type (Cloud ou Data Center).', 'configurationglpiauto'),
            'api_bad_query'    => __('Jira refuse la requête JQL : vérifiez-la dans Jira.', 'configurationglpiauto'),
            'api_unbounded_query' => __('Requête sans restriction : indiquez au moins une clé de projet.', 'configurationglpiauto'),
            'api_unexpected'   => __('Réponse inattendue : ce n\'est pas l\'API de Jira.', 'configurationglpiauto'),
            'api_unreachable'  => __('Jira injoignable depuis le serveur GLPI (réseau, proxy ou certificat).', 'configurationglpiauto'),
            'api_private_network' => sprintf(
                __('GLPI refuse par défaut les appels vers un réseau privé. Pour un Jira interne, un administrateur ajoute %s à la constante GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS (fichier config/local_define.php).', 'configurationglpiauto'),
                JiraConnection::class
            ),
        ];
        $code = (string) $fetched['errors'][0]['message'];
        Session::addMessageAfterRedirect(htmlescape($apiErrors[$code] ?? $code), false, ERROR);
        Html::redirect($url);
    }
    if ($fetched['truncated']) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Plus de %d tickets : seuls les premiers sont importés, affinez le projet, la date ou le filtre pour le reste.', 'configurationglpiauto'),
            JiraApiClient::MAX_ISSUES
        )), false, WARNING);
    }
    JiraImporter::storePendingIssues($fetched['issues'], $fetched['errors'], $entitiesId, $attachmentsDir);
    Html::redirect($url . '?step=preview');
}

// Issue #345 : import par lots avec reprise. Les correspondances choisies sont gardées en session,
// chaque requête traite un lot puis la page suivante enchaîne (ou l'utilisateur reprend plus tard).
if (isset($_POST['import'])) {
    $parsed = $page->requirePending();
    $entitiesId = JiraImporter::pendingEntity();
    JiraImporter::startJob([
        'status_map'       => (array) ($_POST['status_map'] ?? []),
        'type_map'         => (array) ($_POST['type_map'] ?? []),
        'import_labels'    => !empty($_POST['import_labels']),
        'project_map'      => JiraImporter::projectMap(
            $parsed['issues'],
            (array) ($_POST['project_entity'] ?? []),
            (array) ($_POST['project_category'] ?? []),
            $entitiesId
        ),
        'qualify_security' => !empty($_POST['qualify_security']),
    ], count($parsed['issues']));
    Html::redirect($url . '?step=run');
}

$page->handleContinue();

Html::header(__('Importer depuis Jira', 'configurationglpiauto'), $url, 'config', ConfigurationProfile::class, 'jiraimport');
\GlpiPlugin\Configurationglpiauto\UsageTabs::display('import', 'jiraimport.php');

$errorLabels = [
    'missing_columns'        => __('En-tête sans colonnes « Clé » et « Résumé » : ce n\'est pas un export Jira.', 'configurationglpiauto'),
    'empty'                  => __('Fichier vide.', 'configurationglpiauto'),
    'missing_key_or_summary' => __('Ligne sans clé ou sans résumé : ignorée.', 'configurationglpiauto'),
];
$data = ['url' => $url] + TicketImportPage::labels();
$progress = $page->progress((string) ($_GET['step'] ?? ''));
if ($progress !== null) {
    $data += $progress;
} else {
    $parsed = ($_GET['step'] ?? '') === 'preview' ? JiraImporter::loadPending() : null;
    if ($parsed === null) {
        // Étape 1 : fichier et entité.
        $data += ['step' => 'upload', 'entity_dropdown' => Entity::dropdown([
            'name'    => 'entities_id',
            'value'   => Session::getActiveEntity(),
            'entity'  => $_SESSION['glpiactiveentities'],
            'display' => false,
            'comments' => false,
        ]), 'api_entity_dropdown' => Entity::dropdown([
            'name'    => 'entities_id',
            'value'   => Session::getActiveEntity(),
            'entity'  => $_SESSION['glpiactiveentities'],
            'display' => false,
            'comments' => false,
            'rand'    => random_int(1, 999_999_999),
        ]), 'csv_url' => FrontUrl::get('csvimport.php')];
    } else {
        // Étape 2 : aperçu à blanc et correspondances.
        $preview = (new JiraImporter())->preview($parsed['issues']);
        // Issue #345 : entité et catégorie par projet Jira (par défaut : entité de l'import).
        $projects = [];
        foreach ($preview['summary']['projects'] ?? [] as $project => $count) {
            $key = JiraMapping::projectKey((string) $project);
            $projects[] = [
                'name'     => (string) $project,
                'count'    => (int) $count,
                'entity'   => Entity::dropdown([
                    'name'    => 'project_entity[' . $key . ']',
                    'value'   => JiraImporter::pendingEntity(),
                    'entity'  => $_SESSION['glpiactiveentities'],
                    'display' => false,
                    'comments' => false,
                    'rand'    => random_int(1, 999_999_999),
                ]),
                'category' => ITILCategory::dropdown([
                    'name'    => 'project_category[' . $key . ']',
                    'value'   => 0,
                    'entity'  => JiraImporter::pendingEntity(),
                    'display' => false,
                    'comments' => false,
                    'rand'    => random_int(1, 999_999_999),
                ]),
            ];
        }
        $data += [
            'step'         => 'preview',
            'preview'      => $preview,
            'projects'     => $projects,
            'entity_name'  => Dropdown::getDropdownName('glpi_entities', JiraImporter::pendingEntity()),
            'parse_errors' => array_map(
                static fn (array $error): array => $error + ['label' => $errorLabels[$error['message']] ?? $error['message']],
                $parsed['errors']
            ),
        ];
    }
}
TemplateRenderer::getInstance()->display('@configurationglpiauto/jira_import.html.twig', $data);

Html::footer();
