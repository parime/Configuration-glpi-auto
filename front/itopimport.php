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
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;
use GlpiPlugin\Configurationglpiauto\Itop\ItopApiClient;
use GlpiPlugin\Configurationglpiauto\Itop\ItopAssets;
use GlpiPlugin\Configurationglpiauto\Itop\ItopConnection;
use GlpiPlugin\Configurationglpiauto\Itop\ItopImporter;
use GlpiPlugin\Configurationglpiauto\Itop\ItopQuery;
use GlpiPlugin\Configurationglpiauto\Jira\JiraApiMapper;

// Issue #617 : import de tickets lus dans iTop par son API REST/JSON. Mêmes droits que l'import Jira :
// modification de la configuration du plugin ET droit natif de créer des tickets.
Session::checkRight(Config::$rightname, UPDATE);
Session::checkRight(Ticket::$rightname, CREATE);

$url = FrontUrl::get('itopimport.php');
$page = new TicketImportPage($url, ItopImporter::class, 'itop-import-journal');
$page->handleCommonActions();

$apiErrors = [
    'api_unauthorized'     => __('iTop refuse l\'accès : vérifiez l\'identifiant et le mot de passe (ou le jeton), le profil « REST Services User » du compte et ses droits de lecture.', 'configurationglpiauto'),
    'api_version'          => __('Cette version d\'iTop ne propose pas la version 1.4 de l\'API : iTop 2.7 ou plus récent est nécessaire.', 'configurationglpiauto'),
    'api_refused'          => __('iTop refuse la lecture.', 'configurationglpiauto'),
    'api_unknown_class'    => __('Classe absente de cet iTop.', 'configurationglpiauto'),
    'api_unknown_field'    => __('Champ absent de cet iTop, ignoré.', 'configurationglpiauto'),
    'api_not_found'        => __('Adresse introuvable : indiquez l\'adresse de la page d\'accueil d\'iTop, sans redirection.', 'configurationglpiauto'),
    'api_unexpected'       => __('Réponse inattendue : ce n\'est pas l\'API d\'iTop.', 'configurationglpiauto'),
    'api_unreachable'      => __('iTop injoignable depuis le serveur GLPI (réseau, proxy ou certificat).', 'configurationglpiauto'),
    'api_not_allowed'      => __('Adresse refusée par les réglages de sécurité de GLPI.', 'configurationglpiauto'),
    'api_private_network'  => sprintf(
        __('GLPI refuse par défaut les appels vers un réseau privé. Pour un iTop interne, un administrateur ajoute %s à la constante GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS (fichier config/local_define.php).', 'configurationglpiauto'),
        ItopConnection::class
    ),
    'api_incomplete'       => __('Des éléments ont changé pendant la lecture : relancez l\'aperçu pour les reprendre tous.', 'configurationglpiauto'),
    'api_assets_truncated' => sprintf(__('Plus de %d éléments : seuls les premiers sont repris.', 'configurationglpiauto'), ItopApiClient::MAX_ASSETS),
    'contacts_unreadable'  => __('Contacts illisibles avec ce compte : les personnes sont reconnues par leur nom seulement.', 'configurationglpiauto'),
    'missing_key_or_summary' => __('Ticket sans référence ou sans titre : ignoré.', 'configurationglpiauto'),
];
$describe = static fn (array $error): string => ($apiErrors[$error['message']] ?? $error['message'])
    . (($error['detail'] ?? '') !== '' ? ' (' . $error['detail'] . ')' : '');

// Étape 1 : lecture par l'API. Le mot de passe ou le jeton sert à cette lecture puis est oublié
// (jamais enregistré) ; HTTPS exigé sauf case cochée explicitement.
if (isset($_POST['fetch_api'])) {
    $entitiesId = (int) ($_POST['entities_id'] ?? 0);
    // Adresse copiée depuis une page d'iTop (« .../pages/UI.php ») : ramenée à celle d'iTop.
    $address = (string) preg_replace('#/(pages|webservices)(/.*)?$#', '', trim((string) ($_POST['itop_url'] ?? '')));
    $baseUrl = JiraApiMapper::normalizeBaseUrl($address, !empty($_POST['allow_http']));
    $credentials = ItopApiClient::credentials(
        trim((string) ($_POST['itop_user'] ?? '')),
        (string) ($_POST['itop_password'] ?? ''),
        trim((string) ($_POST['itop_token'] ?? ''))
    );
    unset($_POST['itop_password'], $_POST['itop_token']);
    if ($baseUrl === null || $credentials === null || !Session::haveAccessToEntity($entitiesId)) {
        $page->fail(__('Renseignez l\'adresse d\'iTop (HTTPS), un identifiant et son mot de passe ou un jeton, et une entité à laquelle vous avez accès.', 'configurationglpiauto'));
    }
    $dates = ItopQuery::dates($_POST);
    if ($dates === null) {
        $page->fail(__('Date invalide : utilisez le format AAAA-MM-JJ.', 'configurationglpiauto'));
    }
    $fetched = (new ItopApiClient($baseUrl, $credentials))->fetch($dates, !empty($_POST['with_assets']));
    unset($credentials);
    $empty = $fetched['issues'] === [] && $fetched['assets'] === [] && $fetched['software'] === [];
    if ($empty) {
        $page->fail($fetched['errors'] !== []
            ? $describe($fetched['errors'][0])
            : __('Aucun ticket trouvé dans iTop pour ces dates, avec les droits de ce compte.', 'configurationglpiauto'));
    }
    if ($fetched['truncated']) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Plus de %d tickets : seuls les premiers sont importés, choisissez des dates plus proches pour le reste.', 'configurationglpiauto'),
            ItopApiClient::MAX_TICKETS
        )), false, WARNING);
    }
    ItopImporter::storePendingIssues($fetched['issues'], $fetched['errors'], $entitiesId, '', [
        'assets'   => $fetched['assets'],
        'software' => $fetched['software'],
    ]);
    ItopImporter::updatePending(['base_url' => $baseUrl]);
    Html::redirect($url . '?step=preview');
}

// Étape 2 : entités et matériel d'abord, puis les tickets par lots avec reprise.
if (isset($_POST['import'])) {
    $parsed = $page->requirePending();
    $entitiesId = ItopImporter::pendingEntity();
    $pendingAssets = ItopImporter::pendingAssets();
    $entities = ItopImporter::entityMap(
        ItopImporter::organizations($parsed['issues'], $pendingAssets['assets'], $entitiesId),
        (array) ($_POST['project_entity'] ?? []),
        (array) ($_POST['project_create'] ?? []),
        $entitiesId
    );
    $notes = [];
    $errors = [];
    if ($entities['created'] !== []) {
        $notes[] = sprintf(__('Entités créées : %s', 'configurationglpiauto'), implode(', ', $entities['created']));
    }
    if ($entities['refused'] !== []) {
        $errors[] = sprintf(__('Entités refusées par GLPI : %s', 'configurationglpiauto'), implode(', ', $entities['refused']));
    }
    if (!empty($_POST['import_assets']) && $pendingAssets['assets'] !== [] && ItopAssets::canImportComputers()) {
        $assets = ItopAssets::import($pendingAssets['assets'], $entities['map'], $entitiesId);
        $notes[] = sprintf(__('Ordinateurs : %1$d créé(s), %2$d déjà présent(s).', 'configurationglpiauto'), $assets['created'], $assets['unchanged']);
        $errors = array_merge($errors, $assets['errors']);
    }
    if (!empty($_POST['import_software']) && $pendingAssets['software'] !== [] && ItopAssets::canImportSoftware()) {
        $software = ItopAssets::importSoftware($pendingAssets['software'], $entitiesId);
        $notes[] = sprintf(__('Logiciels : %1$d créé(s), %2$d déjà présent(s).', 'configurationglpiauto'), $software['created'], $software['unchanged']);
        if ($software['refused'] !== []) {
            $errors[] = sprintf(__('Logiciels refusés par GLPI : %s', 'configurationglpiauto'), implode(', ', $software['refused']));
        }
    }
    $values = static fn (string $field): array => TicketImportPage::values($parsed['issues'], $field);
    ItopImporter::startJob([
        'status_map'       => ItopImporter::statusMap($values('status'), (array) ($_POST['status_map'] ?? [])),
        'type_map'         => ItopImporter::valueMap($values('type'), (array) ($_POST['type_map'] ?? [])),
        'import_labels'    => false,
        'project_map'      => $entities['map'],
        'qualify_security' => false,
        'value_maps'       => [
            'priority' => array_map('intval', ItopImporter::valueMap($values('priority'), (array) ($_POST['priority_map'] ?? []))),
            'category' => ItopImporter::categoryMap($values('category'), (array) ($_POST['category_map'] ?? []), $entitiesId),
        ],
    ], count($parsed['issues']));
    ItopImporter::addJobNotes($notes, $errors);
    Html::redirect($url . '?step=run');
}

$page->handleContinue();

Html::header(__('Importer depuis iTop', 'configurationglpiauto'), $url, 'config', ConfigurationProfile::class, 'itopimport');
\GlpiPlugin\Configurationglpiauto\UsageTabs::display('import', 'itopimport.php');

$data = ['url' => $url] + TicketImportPage::labels();
$step = (string) ($_GET['step'] ?? '');
$progress = $page->progress($step);
$parsed = $step === 'preview' ? ItopImporter::loadPending() : null;
if ($progress !== null) {
    $data += $progress;
} elseif ($parsed !== null) {
    // Étape 2 : aperçu à blanc et correspondances.
    $entitiesId = ItopImporter::pendingEntity();
    $pendingAssets = ItopImporter::pendingAssets();
    $importer = new ItopImporter();
    $preview = $importer->preview($parsed['issues']);
    $organizations = ItopImporter::organizations($parsed['issues'], $pendingAssets['assets'], $entitiesId);
    $canCreateEntity = ItopImporter::canCreateEntity($entitiesId);
    $rows = [];
    foreach ($organizations as $name => $organization) {
        $key = TicketMapping::projectKey((string) $name);
        $rows[] = [
            'name'       => (string) $name,
            'key'        => $key,
            'tickets'    => $organization['tickets'],
            'assets'     => $organization['assets'],
            'found'      => $organization['found'],
            'can_create' => $canCreateEntity && !$organization['found'],
            'dropdown'   => Entity::dropdown([
                'name'    => 'project_entity[' . $key . ']',
                'width'   => '100%',
                'value'   => $organization['entity'],
                'entity'  => $_SESSION['glpiactiveentities'],
                'display' => false,
                'rand'    => random_int(1, 999_999_999),
            ]),
        ];
    }
    $defaultMap = ItopImporter::entityMap($organizations, [], [], $entitiesId)['map'];
    $data += [
        'step'                 => 'preview',
        'preview'              => $preview,
        'comments'             => ItopImporter::countComments($parsed['issues']),
        'organizations'        => $rows,
        'entity_name'          => Dropdown::getDropdownName('glpi_entities', $entitiesId),
        'assets_count'         => count($pendingAssets['assets']),
        'assets'               => ItopAssets::canImportComputers()
            ? ItopAssets::preview($pendingAssets['assets'], $defaultMap, $entitiesId) : null,
        'software_count'       => count($pendingAssets['software']),
        'can_import_software'  => ItopAssets::canImportSoftware(),
        'parse_errors'         => array_map($describe, $parsed['errors']),
    ] + TicketImportPage::valueMaps($preview, $importer->previewValues($parsed['issues'], $entitiesId), $entitiesId);
} else {
    // Étape 1 : adresse, compte, dates et entité.
    $data += [
        'step'            => 'connect',
        'entity_dropdown' => Entity::dropdown([
            'name'    => 'entities_id',
            'value'   => Session::getActiveEntity(),
            'entity'  => $_SESSION['glpiactiveentities'],
            'display' => false,
        ]),
        'csv_url'         => FrontUrl::get('csvimport.php'),
        'max_tickets'     => ItopApiClient::MAX_TICKETS,
    ];
}
TemplateRenderer::getInstance()->display('@configurationglpiauto/itop_import.html.twig', $data);

Html::footer();
