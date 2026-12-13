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
 * catalog per explicit maintainer request : "Signaler une fuite d'eau ou un problème sanitaire"
 * (Bâtiment & Moyens Généraux / Plomberie & Sanitaires), replacing the plain Title+Description
 * entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there
 * and skipped by that builder's own loop).
 *
 * Same "where + what" shape as `HeatingClimateFormBuilder`, no conditional branch. Deliberately no
 * separate "urgency" question here either : `HelpdeskFormBuilder`'s own docblock documents that
 * asking requesters to self-rate urgency is a well-known ITSM anti-pattern (they lack visibility
 * into real business impact and consistently over-rate). "Fuite d'eau active" as one of the `nature`
 * options already conveys urgency objectively: an active leak vs. an out-of-service fixture vs.
 * something else: without asking the requester to make that judgment call themselves. Every smart
 * form in this generalization also gets a final free-text "Précisions complémentaires" question as
 * an escape hatch, replacing the generic Description field these forms no longer have.
 *
 * Computed title only references the always-visible `localisation` answer - "<form name> -
 * <localisation>", tag-built via `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 */
class WaterLeakFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Signaler une fuite d'eau ou un problème sanitaire";

    protected const BRANCH_KEY = 'batiment';

    protected const CATEGORY_PATH = ['Plomberie & Sanitaires'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['batiment']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'building';

    private const NATURE_OPTIONS = [
        '1' => "Fuite d'eau active",
        '2' => 'Sanitaire hors service',
        '3' => 'Autre problème',
    ];

    /**
     * @return array{localisation: Question, nature: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $localisation = self::addQuestion($sectionId, __('Localisation précise', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $nature = self::addQuestion($sectionId, __('Nature du problème', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::NATURE_OPTIONS),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$localisation->getID() || !$nature->getID() || !$precisions->getID()) {
            return null;
        }

        return ['localisation' => $localisation, 'nature' => $nature];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <localisation>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['localisation']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
