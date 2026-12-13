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
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Demande liée
 * au tri ou au recyclage" (Services Généraux & Vie au Travail / RSE & Recyclage), replacing the
 * plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged
 * `'smart' => true` there and skipped by that builder's own loop).
 *
 * What kind of waste and where to collect it are both always relevant, no branch needed : the radio
 * routes facilities to the right handling process (paper vs. DEEE vs. furniture) while the
 * localisation field stays meaningful regardless of which is picked. Same "all fields answered every
 * time" shape as the pilot (`AbroadMissionFormBuilder`, issue #208), computed title built the same
 * way (`AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()`, never
 * hand-written `<span>` markup). Also adds the "Précisions complémentaires" free-text field every
 * class in this generalization wave adds, replacing the generic Description these smart forms no
 * longer have.
 */
class RecyclingRequestFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande liée au tri ou au recyclage';

    protected const BRANCH_KEY = 'services_generaux';

    protected const CATEGORY_PATH = ['RSE & Recyclage'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['services_generaux']` already gave
    // this branch's other forms.
    protected const ILLUSTRATION = 'inventory';

    private const TYPE_DECHET_OPTIONS = [
        '1' => 'Papier / carton',
        '2' => 'Déchets électroniques (DEEE)',
        '3' => 'Mobilier',
        '4' => 'Autre',
    ];

    /**
     * @return array{typeDechet: Question, localisation: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $typeDechet = self::addQuestion($sectionId, __('Type de déchet concerné', 'configurationglpiauto'), QuestionTypeRadio::class, true, 0, [
            'extra_data' => self::selectableExtraData(self::TYPE_DECHET_OPTIONS),
        ]);

        $localisation = self::addQuestion($sectionId, __('Localisation à collecter', 'configurationglpiauto'), QuestionTypeShortText::class, true, 1);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$typeDechet->getID() || !$localisation->getID() || !$precisions->getID()) {
            return null;
        }

        return ['typeDechet' => $typeDechet, 'localisation' => $localisation];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <typeDechet>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['typeDechet']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
