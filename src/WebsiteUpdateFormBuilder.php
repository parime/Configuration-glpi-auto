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
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Demande de
 * modification sur le site web ou intranet" (Communication & Marketing / Site Web & Intranet),
 * replacing the plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES`
 * (now flagged `'smart' => true` there and skipped by that builder's own loop).
 *
 * Which page and what kind of change are both always relevant, no branch needed : the radio narrows
 * the request to a known bucket (bug fix vs. content update) while the page field stays meaningful
 * regardless of which is picked. Same "all fields answered every time" shape as the pilot
 * (`AbroadMissionFormBuilder`, issue #208), computed title built the same way
 * (`AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()`, never hand-written
 * `<span>` markup). Also adds the "Précisions complémentaires" free-text field every class in this
 * generalization wave adds, replacing the generic Description these smart forms no longer have.
 */
class WebsiteUpdateFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de modification sur le site web ou intranet';

    protected const BRANCH_KEY = 'communication';

    protected const CATEGORY_PATH = ['Site Web & Intranet'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['communication']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'presentation';

    private const TYPE_OPTIONS = [
        '1' => "Correction d'une erreur",
        '2' => 'Ajout ou mise à jour de contenu',
        '3' => 'Autre',
    ];

    /**
     * @return array{page: Question, type: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $page = self::addQuestion($sectionId, __('Page ou section concernée', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $type = self::addQuestion($sectionId, __('Type de modification', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$page->getID() || !$type->getID() || !$precisions->getID()) {
            return null;
        }

        return ['page' => $page, 'type' => $type];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <page>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['page']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
