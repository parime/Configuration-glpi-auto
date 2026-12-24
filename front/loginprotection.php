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
use GlpiPlugin\Configurationglpiauto\LoginProtection\LoginProtection;

// Issue #579 : déblocage manuel d'un identifiant, depuis l'onglet « Connexions » de la page de
// configuration ou l'onglet « Essais de connexion » de la fiche de l'utilisateur. Réservé au
// droit natif de modifier la configuration et au droit de modification du plugin (vérifiés aussi par
// handleUnblock) ; jeton CSRF vérifié par
// GLPI (csrf_compliant). Rien d'autre n'est accepté qu'un POST.
Session::checkRight(Config::$rightname, UPDATE);
Session::checkRight('config', UPDATE);

if (!isset($_POST['unblock_login'])) {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

LoginProtection::handleUnblock($_POST);

Html::back();
