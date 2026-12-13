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

namespace GlpiPlugin\Configurationglpiauto;

use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the ~6 service-catalog upgrades for issue #207 : "Demande de badge d'accès" (Sécurité &
 * Protection des Personnes / Contrôle d'Accès & Badges), replacing the plain Title+Description
 * entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there
 * and skipped by that builder's own loop).
 *
 * Computed title only, no conditional question : a badge request's zone and validity window are
 * always relevant together, same "all fields answered every time" shape as the pilot
 * (`AbroadMissionFormBuilder`, issue #208) which this class copies verbatim (both dates mandatory,
 * `AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()` used to build the
 * title, never hand-written `<span>` markup). Deliberately doesn't try to shoehorn a "temporary vs
 * permanent" branch like `VpnAccessFormBuilder` does : a badge is a physical object with a real
 * expiry printed/encoded on it, security teams manage that as a defined end date either way (even a
 * long one), unlike a VPN grant where "permanent" genuinely has no end date to ask for.
 */
class AccessBadgeFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Demande de badge d'accès";

    protected const BRANCH_KEY = 'securite';

    protected const CATEGORY_PATH = ["Contrôle d'Accès & Badges"];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['securite']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'security';

    /**
     * @return array{zone: Question, debut: Question, fin: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $dateExtraData = self::dateExtraData();

        $zone = self::addQuestion($sectionId, __('Zone ou local concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $debut = self::addQuestion($sectionId, __("Date de début d'accès", 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => $dateExtraData,
        ]);

        $fin = self::addQuestion($sectionId, __("Date de fin d'accès", 'configurationglpiauto'), QuestionTypeDateTime::class, true, 2, [
            'extra_data' => $dateExtraData,
        ]);

        if (!$zone->getID() || !$debut->getID() || !$fin->getID()) {
            return null;
        }

        return ['zone' => $zone, 'debut' => $debut, 'fin' => $fin];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <zone> du <début> au <fin>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['zone'])
            . ' ' . __('du', 'configurationglpiauto') . ' ' . self::answerTag($questions['debut'])
            . ' ' . __('au', 'configurationglpiauto') . ' ' . self::answerTag($questions['fin']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
