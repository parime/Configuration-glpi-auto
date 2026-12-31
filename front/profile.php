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
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\UsageTabs;

Session::checkRight(ConfigurationProfile::$rightname, READ);

Html::header(ConfigurationProfile::getTypeName(2), FrontUrl::get('profile.php'), 'config', ConfigurationProfile::class, 'profiles');
UsageTabs::display('profiles', 'profile.php');

// Search::show() alone generates no create link (same pitfall documented on remise-glpi). Chaque
// bouton n'apparaît qu'avec les droits que sa page exige. Issue #495 : les autres écrans sont des
// onglets (UsageTabs), et non plus des boutons de cette barre.
TemplateRenderer::getInstance()->display('@configurationglpiauto/profile_actions.html.twig', [
    // Issue #113 : import d'un Blueprint.
    'blueprint_url' => ConfigurationProfile::canCreate() ? FrontUrl::get('blueprint_import.php') : null,
    'add_url'       => ConfigurationProfile::canCreate() ? ConfigurationProfile::getFormURL() : null,
    'is_empty'      => countElementsInTable(ConfigurationProfile::getTable()) === 0,
    'wizard_url'    => UsageTabs::canOpen('wizard') ? FrontUrl::get('wizard.php') : null,
]);

Search::show(ConfigurationProfile::class);

Html::footer();
