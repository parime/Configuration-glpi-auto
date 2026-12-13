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

use Glpi\Form\Destination\CommonITILField\ObserverField;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Demande de formation" (RH / Formation & Montée en compétences), replacing the plain
 * Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged
 * `'smart' => true` there and skipped by that builder's own loop).
 *
 * No conditional branch : whatever the training, the requester always needs to say what it is and
 * when they'd like it, same "all fields answered every time" shape as `AccessBadgeFormBuilder`. Also
 * carries the "Précisions complémentaires" free-text field every class in this generalization batch
 * adds last, replacing the generic Description field these smart forms no longer have.
 *
 * **Second pass (advanced question types)** : same `ObserverField`(`FORM_FILLER_SUPERVISOR`) wiring
 * as `AbroadMissionFormBuilder`/`RemoteWorkFormBuilder`/`LeaveRequestFormBuilder` - see the first's
 * docblock for the full reasoning. A training request is a budget/planning decision managers
 * routinely need visibility into, without this plugin having to ask who that manager is.
 */
class TrainingRequestFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de formation';

    protected const BRANCH_KEY = 'rh';

    protected const CATEGORY_PATH = ['Formation & Montée en compétences'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['rh']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'group';

    /**
     * @return array{intitule: Question, periode: Question, precisions: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $intitule = self::addQuestion($sectionId, __('Intitulé de la formation souhaitée', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $periode = self::addQuestion($sectionId, __('Période souhaitée', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => self::dateExtraData(),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$intitule->getID() || !$periode->getID() || !$precisions->getID()) {
            return null;
        }

        return ['intitule' => $intitule, 'periode' => $periode, 'precisions' => $precisions];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <intitulé>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['intitule']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            ObserverField::getKey() => self::supervisorAsObserver(),
        ]);
    }
}
