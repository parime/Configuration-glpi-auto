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
use GlpiPlugin\Configurationglpiauto\Space\ServiceSpace;
use GlpiPlugin\Configurationglpiauto\Space\SpaceView;
use GlpiPlugin\Configurationglpiauto\UsageTabs;

// Issue #473 : espaces de service en brouillon, sous l'onglet « Profils et Blueprints ».
Session::checkRight(ServiceSpace::$rightname, READ);

Html::header(ServiceSpace::getTypeName(2), FrontUrl::get('space.php'), 'config', ConfigurationProfile::class, 'spaces');
UsageTabs::display('profiles', 'space.php');

TemplateRenderer::getInstance()->display(
    '@configurationglpiauto/spaces/index.html.twig',
    SpaceView::index((bool) ServiceSpace::canCreate(), (string) $_SESSION['glpilanguage'])
);

Html::footer();
