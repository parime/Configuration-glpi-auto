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
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\Space\ServiceSpace;
use GlpiPlugin\Configurationglpiauto\Space\SpaceCatalog;
use GlpiPlugin\Configurationglpiauto\Space\SpaceContent;
use GlpiPlugin\Configurationglpiauto\Space\SpacePublisher;
use GlpiPlugin\Configurationglpiauto\Space\SpaceView;
use GlpiPlugin\Configurationglpiauto\UsageTabs;

// Issue #473 : brouillon d'un espace de service, puis confirmation et publication. Droit des
// profils et Blueprints dans l'entité de l'espace ; le droit natif de chaque objet est contrôlé à
// sa création (SpacePublisher).
Session::checkRight(ServiceSpace::$rightname, READ);

$url = FrontUrl::get('space.form.php');
$item = new ServiceSpace();
$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
if ($id > 0) {
    $item->check($id, READ);
}
$service = (string) ($id > 0 ? $item->fields['service'] : $_POST['service'] ?? $_GET['service'] ?? '');
$language = (string) ($id > 0 ? $item->fields['language'] : $_POST['language'] ?? $_GET['language'] ?? '');
if (!SpaceCatalog::exists($service, $language)) {
    Html::redirect(FrontUrl::get('space.php'));
}

if (isset($_POST['purge'])) {
    $item->check($id, PURGE);
    $item->delete(['id' => $id], true);
    Session::addMessageAfterRedirect(htmlescape(__('Brouillon supprimé. Les objets déjà créés dans GLPI sont conservés.', 'configurationglpiauto')));
    Html::redirect(FrontUrl::get('space.php'));
}

if (isset($_POST['save']) || isset($_POST['review'])) {
    $content = (array) ($_POST['content'] ?? []);
    if ($id > 0) {
        $item->check($id, UPDATE);
        $previous = SpaceContent::decode($service, $language, (string) $item->fields['content']);
        $item->update(['id' => $id, 'content' => ServiceSpace::encode(
            SpaceContent::fromInput($service, $language, $content, $previous, $item->getLockedKeys())
        )] + ($item->getCreated() === [] ? ['is_recursive' => empty($_POST['is_recursive']) ? 0 : 1] : []));
    } else {
        $entitiesId = (int) ($_POST['entities_id'] ?? 0);
        if (!Session::haveAccessToEntity($entitiesId)) {
            throw new AccessDeniedHttpException();
        }
        $input = ServiceSpace::draftInput(
            $service,
            $language,
            $entitiesId,
            !empty($_POST['is_recursive']),
            SpaceContent::fromInput($service, $language, $content)
        );
        $item->check(-1, CREATE, $input);
        $id = (int) $item->add($input);
    }
    if (isset($_POST['save'])) {
        Session::addMessageAfterRedirect(htmlescape(__('Brouillon enregistré. Rien n\'a été créé dans GLPI.', 'configurationglpiauto')));
    }
    Html::redirect($url . '?id=' . $id . (isset($_POST['review']) ? '&review=1' : ''));
}

$outdated = false;
if (isset($_POST['publish'])) {
    $item->check($id, UPDATE);
    $publisher = new SpacePublisher($item->fields);
    SpacePublisher::confirmIdentity($publisher->preview());
    $steps = $publisher->publish((string) ($_POST['fingerprint'] ?? ''));
    if ($steps !== null) {
        $_SESSION['glpi_plugin_configurationglpiauto_space_result'] = ['id' => $id, 'steps' => $steps];
        Html::redirect($url . '?id=' . $id);
    }
    $outdated = true;
}

$result = null;
if (($_SESSION['glpi_plugin_configurationglpiauto_space_result']['id'] ?? 0) === $id && $id > 0) {
    $result = $_SESSION['glpi_plugin_configurationglpiauto_space_result']['steps'];
    unset($_SESSION['glpi_plugin_configurationglpiauto_space_result']);
}

if ($id > 0) {
    $space = $item->fields;
    $canEdit = $item->can($id, UPDATE);
} else {
    $entitiesId = (int) ($_GET['entities_id'] ?? $_SESSION['glpiactive_entity']);
    if (!Session::haveAccessToEntity($entitiesId)) {
        throw new AccessDeniedHttpException();
    }
    $space = ServiceSpace::draftInput($service, $language, $entitiesId, true, SpaceContent::defaults($service, $language));
    $item->check(-1, CREATE, $space);
    $canEdit = true;
}
$review = $canEdit && $id > 0 && ($outdated || isset($_GET['review']));

Html::header(ServiceSpace::getTypeName(1), $url, 'config', ConfigurationProfile::class, 'spaces');
UsageTabs::display('profiles', 'space.php');
if ($review) {
    TemplateRenderer::getInstance()->display('@configurationglpiauto/spaces/confirm.html.twig', SpaceView::confirmation($space, $outdated));
} else {
    TemplateRenderer::getInstance()->display('@configurationglpiauto/spaces/form.html.twig', SpaceView::form($space, $canEdit, $id > 0 && $item->can($id, PURGE)) + [
        'result'        => $result === null ? null : SpaceView::labelledAll($result),
        'result_counts' => SpaceView::counts($result ?? []),
    ]);
}
Html::footer();
