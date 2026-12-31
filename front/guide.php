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
use GlpiPlugin\Configurationglpiauto\Knowledge\Guide;
use GlpiPlugin\Configurationglpiauto\Knowledge\GuideView;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgePage;

// Issue #349 : suivre un parcours guidé, une question par page (le bouton « Précédent » du navigateur
// fonctionne). Lecture seule : aucune réponse n'est enregistrée.
Session::checkLoginUser();
$guide = new Guide();
$guide->check((int) ($_GET['id'] ?? 0), READ);

KnowledgePage::header((string) $guide->fields['name']);
TemplateRenderer::getInstance()->display(
    '@configurationglpiauto/knowledge/guide.html.twig',
    GuideView::follow($guide, (int) ($_GET['step'] ?? 0))
);
KnowledgePage::footer();
