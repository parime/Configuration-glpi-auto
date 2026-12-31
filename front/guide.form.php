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
use GlpiPlugin\Configurationglpiauto\Knowledge\Guide;
use GlpiPlugin\Configurationglpiauto\Knowledge\GuideEditor;
use GlpiPlugin\Configurationglpiauto\Knowledge\GuideView;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgePage;

// Issue #349 : préparer un parcours guidé. Droit natif « administrer la base de connaissances », dans
// l'entité du parcours (Guide::canUpdate(), can()).
Session::checkLoginUser();
if (!Guide::canUpdate()) {
    throw new AccessDeniedHttpException();
}
$guide = new Guide();
$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
if ($id > 0) {
    $guide->check($id, UPDATE);
}

if (isset($_POST['create'])) {
    Html::redirect(GuideEditor::create($_POST));
}
if ($id > 0 && $_POST !== []) {
    Html::redirect(GuideEditor::handle($guide, $_POST));
}

KnowledgePage::header($id > 0 ? (string) $guide->fields['name'] : __('Nouveau parcours guidé', 'configurationglpiauto'));
if ($id > 0) {
    TemplateRenderer::getInstance()->display(
        '@configurationglpiauto/knowledge/editor.html.twig',
        GuideView::editor($guide, (int) ($_GET['step'] ?? 0), (int) ($_GET['parent'] ?? 0))
    );
} else {
    TemplateRenderer::getInstance()->display('@configurationglpiauto/knowledge/create.html.twig', GuideView::creation());
}
KnowledgePage::footer();
