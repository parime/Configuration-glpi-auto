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
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskImporter;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskMessages;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskReader;
use GlpiPlugin\Configurationglpiauto\HelpDesk\ZnunyReader;
use GlpiPlugin\Configurationglpiauto\Import\TicketImportPage;
use GlpiPlugin\Configurationglpiauto\UsageTabs;

// Issue #575 : import de tickets lus dans Zendesk, Freshdesk ou Znuny par leur API. Mêmes droits que
// l'import Jira : modification de la configuration du plugin ET droit natif de créer des tickets.
Session::checkRight(Config::$rightname, UPDATE);
Session::checkRight(Ticket::$rightname, CREATE);

// Service web en lecture seule à importer dans Znuny.
if (isset($_GET['webservice'])) {
    header('Content-Type: application/yaml; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . ZnunyReader::WEB_SERVICE . '.yml"');
    readfile(dirname(__DIR__) . '/data/znuny/' . ZnunyReader::WEB_SERVICE . '.yml');
    exit;
}

$asked = is_string($_GET['source'] ?? null) ? $_GET['source'] : '';
$tool = isset(HelpDeskImporter::TOOLS[$asked]) ? $asked : 'zendesk';
$importerClass = HelpDeskImporter::TOOLS[$tool];
$toolName = $importerClass::reader()->name();
$url = FrontUrl::get('helpdeskimport.php') . '?source=' . $tool;
$page = new TicketImportPage($url, $importerClass, $tool . '-import-journal');
$page->handleCommonActions();

$describe = static fn (array $error): string => HelpDeskMessages::describe($toolName, (string) $error['message'], (string) ($error['detail'] ?? ''));

// Étape 2 : entités d'abord, puis les tickets par lots avec reprise.
if (isset($_POST['import'])) {
    $parsed = $page->requirePending();
    $page->startWithOrganizations($parsed, $importerClass::organizations($parsed['issues'], [], $importerClass::pendingEntity()), $_POST);
}
$page->handleContinue();

$step = (string) ($_GET['step'] ?? '');
$progress = $page->progress($step);
$parsed = $progress === null && $step === 'preview' ? $importerClass::loadPending() : null;
if ($parsed !== null && $parsed['issues'] === []) {
    $importerClass::forgetPending();
    $page->fail($parsed['errors'] !== []
        ? $describe($parsed['errors'][0])
        : sprintf(__('Aucun ticket trouvé dans %s pour ces dates, avec les droits de ce compte.', 'configurationglpiauto'), $toolName));
}

$title = __('Importer depuis Zendesk, Freshdesk ou Znuny', 'configurationglpiauto');
Html::header($title, $url, 'config', ConfigurationProfile::class, 'helpdeskimport');
UsageTabs::display('import', 'helpdeskimport.php');

$data = ['url' => $url, 'tool' => $tool, 'tool_name' => $toolName] + TicketImportPage::labels();
if ($progress !== null) {
    $data += $progress;
} elseif ($parsed !== null) {
    // Étape 2 : aperçu à blanc et correspondances.
    $entitiesId = $importerClass::pendingEntity();
    // Classe prise dans la liste fixe HelpDeskImporter::TOOLS, jamais dans l'adresse.
    $importer = new $importerClass(); // nosemgrep: php.lang.security.injection.tainted-object-instantiation.tainted-object-instantiation
    $preview = $importer->preview($parsed['issues']);
    $organizations = $importerClass::organizations($parsed['issues'], [], $entitiesId);
    $data += [
        'step'          => 'preview',
        'preview'       => $preview,
        'comments'      => $importerClass::countComments($parsed['issues']),
        'organizations' => TicketImportPage::organizationRows($organizations, $importerClass::canCreateEntity($entitiesId)),
        'entity_name'   => Dropdown::getDropdownName('glpi_entities', $entitiesId),
        'parse_errors'  => array_map($describe, $parsed['errors']),
    ] + TicketImportPage::valueMaps($preview, $importer->previewValues($parsed['issues'], $entitiesId), $entitiesId);
} else {
    // Étape 1 : outil, adresse, identifiants, dates et entité ; ou reprise d'une lecture interrompue.
    $reading = $importerClass::reading();
    $tools = [];
    foreach (HelpDeskImporter::TOOLS as $key => $class) {
        $tools[] = ['name' => $class::reader()->name(), 'url' => FrontUrl::get('helpdeskimport.php') . '?source=' . $key, 'active' => $key === $tool];
    }
    $data += [
        'step'            => 'connect',
        'tools'           => $tools,
        'reading'         => $reading === null ? null : HelpDeskMessages::progress($reading) + ['address' => (string) $importerClass::pending()['base_url']],
        'read_url'        => dirname(FrontUrl::get('')) . '/ajax/helpdesk_read.php',
        'preview_url'     => $page->link('step=preview'),
        'webservice_url'  => FrontUrl::get('helpdeskimport.php') . '?webservice=1',
        'csv_url'         => FrontUrl::get('csvimport.php'),
        'max_tickets'     => HelpDeskReader::MAX_TICKETS,
        'entity_dropdown' => Entity::dropdown([
            'name'    => 'entities_id',
            'value'   => Session::getActiveEntity(),
            'entity'  => $_SESSION['glpiactiveentities'],
            'display' => false,
            'comments' => false,
        ]),
    ];
}
TemplateRenderer::getInstance()->display('@configurationglpiauto/helpdesk_import.html.twig', $data);

Html::footer();
