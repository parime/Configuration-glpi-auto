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
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusPage;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\UsageTabs;

// Issue #580 : journal de l'analyse antivirus des documents (refus et analyses impossibles), écran
// d'usage rattaché à l'onglet « Audit de configuration ». Mêmes droits que l'audit : il montre des
// fichiers déposés par tous les comptes de l'instance. Les réglages sont dans la page du plugin.
Session::checkRight(Config::$rightname, READ);
Session::checkRight('config', READ);

Html::header(__('Journal antivirus', 'configurationglpiauto'), FrontUrl::get('antivirus.php'), 'config', ConfigurationProfile::class, 'audit');
UsageTabs::display('audit');

TemplateRenderer::getInstance()->display('@configurationglpiauto/antivirus_log.html.twig', ['log' => AntivirusPage::logView()]);

Html::footer();
