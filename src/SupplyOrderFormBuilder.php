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
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Demande d'achat ou commande de fournitures" (Achats & Logistique / Sourcing &
 * Commande), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * No conditional branch : an order is always "what" and "how many", so both fields are always
 * relevant, same "all fields answered every time" shape as `AccessBadgeFormBuilder`. Also carries the
 * "Précisions complémentaires" free-text field every class in this generalization batch adds last,
 * replacing the generic Description field these smart forms no longer have.
 */
class SupplyOrderFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Demande d'achat ou commande de fournitures";

    protected const BRANCH_KEY = 'achats';

    protected const CATEGORY_PATH = ['Sourcing & Commande'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['achats']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'order-supplies';

    /**
     * @return array{article: Question, quantite: Question, precisions: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $article = self::addQuestion($sectionId, __('Article ou référence souhaité', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $quantite = self::addQuestion($sectionId, __('Quantité', 'configurationglpiauto'), QuestionTypeNumber::class, true, 1);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$article->getID() || !$quantite->getID() || !$precisions->getID()) {
            return null;
        }

        return ['article' => $article, 'quantite' => $quantite, 'precisions' => $precisions];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <article> (x<quantité>)"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['article'])
            . ' (x' . self::answerTag($questions['quantite']) . ')';

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
