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

namespace GlpiPlugin\Configurationglpiauto\Knowledge;

use Glpi\Form\AccessControl\FormAccessControlManager;
use Glpi\Form\AccessControl\FormAccessParameters;
use Glpi\Form\Form;
use KnowbaseItem;
use KnowbaseItemTranslation;
use Session;

/**
 * Issue #349 : article ou formulaire proposé à la fin d'un parcours. Son nom et son adresse ne sont donnés
 * que si la personne peut l'ouvrir, selon les règles de GLPI ; sinon elle apprend seulement que la fin du
 * parcours ne lui est pas ouverte.
 */
final class GuideTarget
{
    /**
     * @return array{name: string, url: string}|null null : absent, ou non accessible à cette personne
     */
    public static function resolve(string $kind, int $id): ?array
    {
        return match ($kind) {
            GuideTree::ARTICLE => self::article($id),
            GuideTree::FORM    => self::form($id),
            default            => null,
        };
    }

    /** @return array{name: string, url: string}|null */
    private static function article(int $id): ?array
    {
        $article = new KnowbaseItem();
        if ($id <= 0 || !$article->can($id, READ)) {
            return null;
        }

        return [
            'name' => self::name((string) KnowbaseItemTranslation::getTranslatedValue($article, 'name')),
            'url'  => KnowbaseItem::getFormURLWithID($id),
        ];
    }

    /** @return array{name: string, url: string}|null */
    private static function form(int $id): ?array
    {
        $form = new Form();
        if ($id <= 0 || !$form->getFromDB($id)) {
            return null;
        }
        // Mêmes contrôles que le catalogue de services : formulaire actif, entité, public du formulaire.
        $allowed = Session::haveAccessToEntity((int) $form->fields['entities_id'], (bool) $form->fields['is_recursive'])
            && FormAccessControlManager::getInstance()->canAnswerForm(
                $form,
                new FormAccessParameters(session_info: Session::getCurrentSessionInfo())
            );

        return $allowed
            ? ['name' => self::name($form->getServiceCatalogItemTitle()), 'url' => $form->getServiceCatalogLink()]
            : null;
    }

    private static function name(string $name): string
    {
        return trim($name) !== '' ? $name : __('Sans titre', 'configurationglpiauto');
    }
}
