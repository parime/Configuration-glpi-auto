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
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * Part of the generalization of issue #207's smart-form pattern to the full catalog, per explicit
 * maintainer request : "Demande de maintenance préventive" (Maintenance Industrielle & Technique /
 * Maintenance Préventive & Contrôles), replacing the plain Title+Description entry that used to live
 * in `ServiceCatalogBuilder::SERVICES`.
 *
 * No conditional question : which equipment is concerned and when the intervention is wanted are
 * both always relevant together, same "all fields answered every time" shape as
 * `AccessBadgeFormBuilder`. A final free-text "Précisions complémentaires" field is added on every
 * class in this generalization pass, replacing the generic Description field these smart forms no
 * longer have.
 */
class PreventiveMaintenanceFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de maintenance préventive';

    protected const BRANCH_KEY = 'maintenance';

    protected const CATEGORY_PATH = ['Maintenance Préventive & Contrôles'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['maintenance']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'factory';

    /**
     * @return array{equipement: Question, periode: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $equipement = self::addQuestion($sectionId, __('Équipement ou installation concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $periode = self::addQuestion($sectionId, __('Période souhaitée', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => self::dateExtraData(),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$equipement->getID() || !$periode->getID() || !$precisions->getID()) {
            return null;
        }

        return ['equipement' => $equipement, 'periode' => $periode];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <équipement>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['equipement']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
