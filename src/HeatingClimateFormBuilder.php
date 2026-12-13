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
 * catalog per explicit maintainer request : "Signaler un problème de chauffage ou climatisation"
 * (Bâtiment & Moyens Généraux / CVC), replacing the plain Title+Description entry that used to live
 * in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * Two questions cover what a facilities team actually needs to triage a CVC report : where (so
 * someone can be sent there) and what's wrong (temperature too high/low, total outage, or noise -
 * the four outcomes that actually change how urgent/what kind of intervention is needed). No
 * conditional branch : both are always relevant together, same "all fields answered every time"
 * shape as `AccessBadgeFormBuilder`. Every smart form in this generalization also gets a final
 * free-text "Précisions complémentaires" question as an escape hatch, replacing the generic
 * Description field these forms no longer have.
 *
 * Computed title only references the always-visible `localisation` answer (never `nature`, whose
 * label alone reads awkwardly mid-sentence) - "<form name> - <localisation>", tag-built via
 * `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 */
class HeatingClimateFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Signaler un problème de chauffage ou climatisation';

    protected const BRANCH_KEY = 'batiment';

    protected const CATEGORY_PATH = ['CVC'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['batiment']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'building';

    private const NATURE_OPTIONS = [
        '1' => 'Température trop élevée',
        '2' => 'Température trop basse',
        '3' => 'Panne totale',
        '4' => 'Bruit anormal',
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

        $localisation = self::addQuestion($sectionId, __('Localisation précise (bâtiment, étage, bureau ou salle)', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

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
