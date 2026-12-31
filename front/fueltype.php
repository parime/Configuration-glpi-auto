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
use GlpiPlugin\Configurationglpiauto\FuelType;

Session::checkRight(FuelType::$rightname, READ);

// Issue #495 : intitulé déclaré par plugin_configurationglpiauto_getDropdown(), fil d'Ariane
// Configuration > Intitulés > Types de carburant.
Html::header(FuelType::getTypeName(2), \GlpiPlugin\Configurationglpiauto\FrontUrl::get('fueltype.php'), 'config', CommonDropdown::class, FuelType::class);

TemplateRenderer::getInstance()->display('@configurationglpiauto/fuel_type_help.html.twig', [
    'can_create' => FuelType::canCreate(),
]);

Search::show(FuelType::class);

Html::footer();
