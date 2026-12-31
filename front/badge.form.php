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
use GlpiPlugin\Configurationglpiauto\Team\Badges;
use GlpiPlugin\Configurationglpiauto\Team\BadgeShare;
use GlpiPlugin\Configurationglpiauto\Team\TeamSettings;

// Issue #337 : montrer ou cacher ses propres badges à son équipe, depuis « Ma journée ». Chacun ne décide
// que pour soi : aucun identifiant de personne n'est lu dans la requête.
Session::checkCentralAccess();
if (!Badges::isOffered(TeamSettings::get())) {
    throw new AccessDeniedHttpException();
}

if (isset($_POST['share_badges'])) {
    $shared = $_POST['share_badges'] === '1';
    BadgeShare::set((int) Session::getLoginUserID(), $shared);
    Session::addMessageAfterRedirect(
        $shared
            ? __('Vos badges sont visibles des membres de vos groupes.', 'configurationglpiauto')
            : __('Vos badges ne sont plus visibles que de vous.', 'configurationglpiauto')
    );
}

global $CFG_GLPI;
Html::redirect($CFG_GLPI['root_doc'] . '/front/central.php');
