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
 * Part of the generalization of issue #207's smart-form pattern to the full catalog, per explicit
 * maintainer request : "Demande d'étalonnage d'un instrument" (Maintenance Industrielle & Technique /
 * Étalonnage & Métrologie), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES`.
 *
 * No conditional question : the instrument concerned is always the core of the request, and its
 * reference or serial number is a simple optional detail that helps identify it, not a branch that
 * changes what else is asked, same "all fields answered every time" shape as
 * `AccessBadgeFormBuilder`. A final free-text "Précisions complémentaires" field is added on every
 * class in this generalization pass, replacing the generic Description field these smart forms no
 * longer have.
 */
class InstrumentCalibrationFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Demande d'étalonnage d'un instrument";

    protected const BRANCH_KEY = 'maintenance';

    protected const CATEGORY_PATH = ['Étalonnage & Métrologie'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['maintenance']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'factory';

    /**
     * @return array{instrument: Question, reference: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $instrument = self::addQuestion($sectionId, __('Instrument concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $reference = self::addQuestion($sectionId, __('Référence ou numéro de série', 'configurationglpiauto'), QuestionTypeShortText::class, false, 1);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$instrument->getID() || !$reference->getID() || !$precisions->getID()) {
            return null;
        }

        return ['instrument' => $instrument, 'reference' => $reference];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <instrument>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['instrument']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
