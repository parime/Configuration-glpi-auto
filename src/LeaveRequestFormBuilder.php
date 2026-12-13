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

use Glpi\Form\Condition\ConditionData;
use Glpi\Form\Condition\Type as ConditionType;
use Glpi\Form\Condition\ValueOperator;
use Glpi\Form\Condition\VisibilityStrategy;
use Glpi\Form\Destination\CommonITILField\ObserverField;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeRadio;

/**
 * One of the ~6 service-catalog upgrades for issue #207 : "Demande de congé ou absence" (RH /
 * Absences & Congés), replacing the plain Title+Description entry `ServiceCatalogBuilder::SERVICES`
 * used to seed for it (that entry is now flagged `'smart' => true` there and skipped by its own
 * build loop so this class is the sole owner of the form).
 *
 * Picked for both mechanisms the issue asks about, not one in isolation:
 * - **Computed title**: a leave request's dates are exactly the "at a glance in a ticket list" value
 *   the issue describes, same reasoning as the already-merged pilot (`AbroadMissionFormBuilder`,
 *   issue #208) which this class copies the tag-provider approach from verbatim
 *   (`AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()`, never hand-written
 *   `<span>` markup).
 * - **Conditional question**: "Absence maladie" is the one leave type HR actually needs an extra
 *   proof-of-illness date for, the other three (Congés payés / RTT / Sans solde) don't. A real
 *   `Question::visibility_strategy = VISIBLE_IF` + `conditions` targeting the type question's
 *   answer, same mechanism `HelpdeskFormBuilder` already uses in this plugin for the opposite
 *   (permanently-hidden) case, `Glpi\Form\Condition\ConditionData` used to build the JSON rather
 *   than hand-writing it, for the exact same "never drift from core's own shape" reason the pilot
 *   gives for tags.
 *
 * **Radio option values, confirmed by reading GLPI 11 core directly**: `QuestionTypeRadio` stores
 * its choices as a `QuestionTypeSelectableExtraDataConfig` (`{"options": {"<key>": "<label>", ...}}`)
 * and a submitted answer is the *option key*, not its label
 * (`AbstractQuestionTypeSelectable::renderEndUserTemplate()` posts `value.uuid`) : integer-like
 * string keys ("1", "2"...) are exactly what core's own `convertExtraData()` produces when it
 * migrates legacy Formcreator questions, so that's what's used here too rather than inventing real
 * UUIDs. `SingleChoiceFromValuesConditionHandler::applyValueOperator()` (the handler
 * `QuestionTypeRadio::getConditionHandlers()` registers) compares the raw submitted key against the
 * condition's stored `value` as plain strings, so the condition's `value` must be that same key, not
 * the label, confirmed in `Glpi\Form\Condition\Engine::computeCondition()` which passes
 * `$condition->getValue()` straight through for the `equals` operator without any label lookup.
 * `AnswerTagProvider`'s tag still resolves to the human label in the final title, since
 * `Answer::getFormattedAnswer()` runs through `AbstractQuestionTypeSelectable::formatRawAnswer()`
 * first (replaces the key by its option label before it ever reaches the tag system).
 *
 * **Second pass (advanced question types)** : same `ObserverField`(`FORM_FILLER_SUPERVISOR`) wiring
 * as `AbroadMissionFormBuilder`/`RemoteWorkFormBuilder` - see the former's docblock for the full
 * reasoning. A leave request is the single most standard case for automatic manager visibility in
 * any HR system, across all four leave types this form covers.
 */
class LeaveRequestFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de congé ou absence';

    protected const BRANCH_KEY = 'rh';

    protected const CATEGORY_PATH = ['Absences & Congés'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['rh']` already gave this branch's
    // other forms, so this upgraded form keeps the exact tile look it already had.
    protected const ILLUSTRATION = 'group';

    private const TYPE_OPTIONS = [
        '1' => 'Congés payés',
        '2' => 'RTT',
        '3' => 'Absence maladie',
        '4' => 'Sans solde',
    ];

    private const SICK_LEAVE_OPTION_KEY = '3';

    /**
     * @return array{type: Question, debut: Question, fin: Question, justificatif: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $dateExtraData = self::dateExtraData();

        $type = self::addQuestion($sectionId, __('Type de congé', 'configurationglpiauto'), QuestionTypeRadio::class, true, 0, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);
        if (!$type->getID()) {
            return null;
        }
        $type->getFromDB($type->getID());
        $typeUuid = $type->fields['uuid'];

        $debut = self::addQuestion($sectionId, __('Date de début', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => $dateExtraData,
        ]);

        $fin = self::addQuestion($sectionId, __('Date de fin', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 2, [
            'extra_data' => $dateExtraData,
        ]);

        // Visible only when "Absence maladie" is selected : empty `conditions` + VISIBLE_IF would be
        // permanently hidden (see `HelpdeskFormBuilder`'s docblock), a real condition targeting the
        // type question's own uuid is what makes it actually conditional instead.
        $sickLeaveCondition = new ConditionData(
            item_uuid: $typeUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: ValueOperator::EQUALS->value,
            value: self::SICK_LEAVE_OPTION_KEY,
        );

        $justificatif = self::addQuestion($sectionId, __('Date de réception du justificatif médical', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 3, [
            'extra_data' => $dateExtraData,
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$sickLeaveCondition->jsonSerialize()]),
        ]);

        if (!$debut->getID() || !$fin->getID() || !$justificatif->getID()) {
            return null;
        }

        return ['type' => $type, 'debut' => $debut, 'fin' => $fin, 'justificatif' => $justificatif];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> (<type>) du <début> au <fin>" : the justificatif date is
        // deliberately left out of the title, it's only ever answered on one of the four leave
        // types so it would render as an empty tag most of the time.
        $titleValue = self::formTag($form)
            . ' (' . self::answerTag($questions['type']) . ')'
            . ' ' . __('du', 'configurationglpiauto') . ' ' . self::answerTag($questions['debut'])
            . ' ' . __('au', 'configurationglpiauto') . ' ' . self::answerTag($questions['fin']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            ObserverField::getKey() => self::supervisorAsObserver(),
        ]);
    }
}
