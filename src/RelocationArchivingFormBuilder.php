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
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Demande de déménagement ou d'archivage" (Achats & Logistique / Déménagement &
 * Archivage), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * No conditional branch : both a move and an archiving request need a location (departure/arrival
 * for a move, storage location for archiving), so the location field stays relevant regardless of
 * which type is picked: there's no follow-up field that only makes sense for one branch. Also
 * carries the "Précisions complémentaires" free-text field every class in this generalization batch
 * adds last, replacing the generic Description field these smart forms no longer have.
 */
class RelocationArchivingFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Demande de déménagement ou d'archivage";

    protected const BRANCH_KEY = 'achats';

    protected const CATEGORY_PATH = ['Déménagement & Archivage'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['achats']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'order-supplies';

    private const TYPE_OPTIONS = [
        '1' => 'Déménagement de poste ou de bureau',
        '2' => 'Archivage de documents',
    ];

    /**
     * @return array{type: Question, localisation: Question, precisions: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $type = self::addQuestion($sectionId, __('Type de demande', 'configurationglpiauto'), QuestionTypeRadio::class, true, 0, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $localisation = self::addQuestion($sectionId, __("Localisation concernée (départ et/ou arrivée)", 'configurationglpiauto'), QuestionTypeShortText::class, true, 1);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$type->getID() || !$localisation->getID() || !$precisions->getID()) {
            return null;
        }

        return ['type' => $type, 'localisation' => $localisation, 'precisions' => $precisions];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <type>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['type']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
