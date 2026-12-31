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
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgeMap;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgePage;

// Issue #349 : carte de la base de connaissances et parcours guidés, en lecture seule. Chaque vue contrôle
// ses droits (KnowledgePage::views()) ; les articles sont ceux que GLPI montre à la personne.
Session::checkLoginUser();
$views = KnowledgePage::views();
if (!KnowledgeMap::canRead() || $views === []) {
    throw new AccessDeniedHttpException();
}
$view = is_string($_GET['view'] ?? null) ? $_GET['view'] : '';
if (!isset($views[$view])) {
    $view = (string) array_key_first($views);
}

KnowledgePage::header(__('Trouver une solution', 'configurationglpiauto'));
TemplateRenderer::getInstance()->display('@configurationglpiauto/knowledge/_navigation.html.twig', [
    'navigation' => KnowledgePage::navigation($view),
]);
[$template, $data] = KnowledgePage::content($view);
TemplateRenderer::getInstance()->display($template, $data);
KnowledgePage::footer();
