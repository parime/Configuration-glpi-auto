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
use Glpi\Form\QuestionType\QuestionTypeCheckbox;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Demande de
 * support pour un événement" (Communication & Marketing / Événementiel & Affichage), replacing the
 * plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged
 * `'smart' => true` there and skipped by that builder's own loop).
 *
 * An event support request always needs a name, a date and the kind(s) of support requested: an
 * event can genuinely need several kinds of support at once (communication *and* logistics, say), so
 * "typeSupport" is a `QuestionTypeCheckbox` (same `QuestionTypeSelectableExtraDataConfig` shape as
 * `SocialMediaPostFormBuilder`'s réseaux field, multi-select). No branch needed, every field is
 * always relevant. Same "all fields answered every time" shape as the pilot
 * (`AbroadMissionFormBuilder`, issue #208), computed title built the same way
 * (`AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()`, never hand-written
 * `<span>` markup). Also adds the "Précisions complémentaires" free-text field every class in this
 * generalization wave adds, replacing the generic Description these smart forms no longer have.
 */
class EventSupportFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de support pour un événement';

    protected const BRANCH_KEY = 'communication';

    protected const CATEGORY_PATH = ['Événementiel & Affichage'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['communication']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'presentation';

    private const TYPE_SUPPORT_OPTIONS = [
        '1' => 'Communication (affiches, invitations)',
        '2' => 'Logistique',
        '3' => 'Support technique',
        '4' => 'Autre',
    ];

    /**
     * @return array{nomEvenement: Question, dateEvenement: Question, typeSupport: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $nomEvenement = self::addQuestion($sectionId, __("Nom de l'événement", 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $dateEvenement = self::addQuestion($sectionId, __("Date de l'événement", 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => self::dateExtraData(),
        ]);

        $typeSupport = self::addQuestion($sectionId, __('Type de support souhaité', 'configurationglpiauto'), QuestionTypeCheckbox::class, true, 2, [
            'extra_data' => self::selectableExtraData(self::TYPE_SUPPORT_OPTIONS),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$nomEvenement->getID() || !$dateEvenement->getID() || !$typeSupport->getID() || !$precisions->getID()) {
            return null;
        }

        return ['nomEvenement' => $nomEvenement, 'dateEvenement' => $dateEvenement, 'typeSupport' => $typeSupport];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <nomEvenement>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['nomEvenement']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
