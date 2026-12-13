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
use Glpi\Form\QuestionType\QuestionTypeNumber;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Demande de
 * fournitures de bureau" (Services Généraux & Vie au Travail / Consommables & Fournitures),
 * replacing the plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES`
 * (now flagged `'smart' => true` there and skipped by that builder's own loop).
 *
 * A supply request is really just "which article, how many" : two always-relevant fields, no
 * branching needed. Same "all fields answered every time" shape as the pilot
 * (`AbroadMissionFormBuilder`, issue #208), computed title built the same way
 * (`AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()`, never hand-written
 * `<span>` markup). Also adds the "Précisions complémentaires" free-text field every class in this
 * generalization wave adds, replacing the generic Description these smart forms no longer have.
 */
class OfficeSuppliesFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de fournitures de bureau';

    protected const BRANCH_KEY = 'services_generaux';

    protected const CATEGORY_PATH = ['Consommables & Fournitures'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['services_generaux']` already gave
    // this branch's other forms.
    protected const ILLUSTRATION = 'inventory';

    /**
     * @return array{article: Question, quantite: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $article = self::addQuestion($sectionId, __('Article souhaité', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $quantite = self::addQuestion($sectionId, __('Quantité', 'configurationglpiauto'), QuestionTypeNumber::class, true, 1);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$article->getID() || !$quantite->getID() || !$precisions->getID()) {
            return null;
        }

        return ['article' => $article, 'quantite' => $quantite];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <article>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['article']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
