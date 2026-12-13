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
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Suivi de réception ou de livraison" (Achats & Logistique / Réception, Livraison &
 * Expédition), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * A single structured field, no conditional branch : a reference number is genuinely the whole point
 * of this service (it's what the recipient looks up to answer the request), so one mandatory
 * ShortText plus the free-text escape hatch is enough: there's no natural second axis to branch on.
 * Also carries the "Précisions complémentaires" free-text field every class in this generalization
 * batch adds last, replacing the generic Description field these smart forms no longer have.
 */
class DeliveryTrackingFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Suivi de réception ou de livraison';

    protected const BRANCH_KEY = 'achats';

    protected const CATEGORY_PATH = ['Réception, Livraison & Expédition'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['achats']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'order-supplies';

    /**
     * @return array{reference: Question, precisions: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $reference = self::addQuestion($sectionId, __('Numéro de commande ou de bon de livraison', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 1);

        if (!$reference->getID() || !$precisions->getID()) {
            return null;
        }

        return ['reference' => $reference, 'precisions' => $precisions];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <référence>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['reference']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
