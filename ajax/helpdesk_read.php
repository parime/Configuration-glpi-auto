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

use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskImporter;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskMessages;

/**
 * Issue #575 : une tranche de la lecture de Zendesk, Freshdesk ou Znuny (quelques secondes), appelée en
 * boucle par la page front/helpdeskimport.php. Les identifiants arrivent à chaque appel depuis le
 * formulaire resté ouvert, servent à cette tranche et sont oubliés : jamais en session, dans un fichier
 * ni dans un journal. Mêmes droits que la page.
 */

Session::checkRight(Config::$rightname, UPDATE);
Session::checkRight(Ticket::$rightname, CREATE);

header('Content-Type: application/json; charset=UTF-8');
Html::header_nocache();

$tool = is_string($_POST['source'] ?? null) ? $_POST['source'] : '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset(HelpDeskImporter::TOOLS[$tool])) {
    http_response_code(400);
    echo json_encode(['error' => 'POST only, known source']);
    return;
}

$importer = HelpDeskImporter::TOOLS[$tool];
$name = $importer::reader()->name();
if (!empty($_POST['start'])) {
    $refusal = $importer::beginReading($_POST);
    if ($refusal !== null) {
        echo json_encode(['done' => false, 'wait' => 0, 'error' => HelpDeskMessages::describe($name, $refusal), 'refused' => true]);
        return;
    }
}
if (!Session::haveAccessToEntity($importer::pendingEntity())) {
    echo json_encode(['done' => false, 'wait' => 0, 'error' => HelpDeskMessages::describe($name, 'reading_lost')]);
    return;
}
// La session est rendue avant la lecture : les autres pages de la personne ne l'attendent pas.
session_write_close();
echo json_encode(HelpDeskMessages::answer($name, $importer::continueReading($_POST)));
