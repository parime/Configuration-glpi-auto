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
 * One of the service-catalog upgrades generalizing issue #207's pattern (pioneered by
 * `AccessBadgeFormBuilder`/`MeetingRoomFormBuilder`/`VpnAccessFormBuilder`) to the rest of the
 * catalog per explicit maintainer request : "Demande de mobilier ou d'aménagement de poste"
 * (Bâtiment & Moyens Généraux / Mobilier & Aménagement), replacing the plain Title+Description
 * entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there
 * and skipped by that builder's own loop).
 *
 * Three questions, all always relevant together, no conditional branch : what furniture, where, and
 * why (first equipment vs. replacing something broken vs. ergonomic fit-out: three outcomes that
 * mean very different things for whoever processes the request, but none of them changes what else
 * needs asking). Every smart form in this generalization also gets a final free-text "Précisions
 * complémentaires" question as an escape hatch, replacing the generic Description field these forms
 * no longer have.
 *
 * Computed title references `typeMobilier` rather than `localisation` on purpose : unlike a facility
 * fault report, what's requested (desk, chair, storage...) is the more useful thing to see at a
 * glance across a list of furniture tickets - "<form name> - <typeMobilier>", tag-built via
 * `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 */
class FurnitureRequestFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Demande de mobilier ou d'aménagement de poste";

    protected const BRANCH_KEY = 'batiment';

    protected const CATEGORY_PATH = ['Mobilier & Aménagement'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['batiment']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'building';

    private const TYPE_MOBILIER_OPTIONS = [
        '1' => 'Bureau',
        '2' => 'Siège',
        '3' => 'Rangement (armoire, caisson)',
        '4' => 'Autre',
    ];

    private const MOTIF_OPTIONS = [
        '1' => 'Premier équipement',
        '2' => 'Remplacement (mobilier défectueux)',
        '3' => 'Aménagement ergonomique',
    ];

    /**
     * @return array{typeMobilier: Question, localisation: Question, motif: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $typeMobilier = self::addQuestion($sectionId, __('Type de mobilier concerné', 'configurationglpiauto'), QuestionTypeRadio::class, true, 0, [
            'extra_data' => self::selectableExtraData(self::TYPE_MOBILIER_OPTIONS),
        ]);

        $localisation = self::addQuestion($sectionId, __('Localisation du poste', 'configurationglpiauto'), QuestionTypeShortText::class, true, 1);

        $motif = self::addQuestion($sectionId, __('Motif', 'configurationglpiauto'), QuestionTypeRadio::class, true, 2, [
            'extra_data' => self::selectableExtraData(self::MOTIF_OPTIONS),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$typeMobilier->getID() || !$localisation->getID() || !$motif->getID() || !$precisions->getID()) {
            return null;
        }

        return ['typeMobilier' => $typeMobilier, 'localisation' => $localisation, 'motif' => $motif];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <typeMobilier>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['typeMobilier']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
