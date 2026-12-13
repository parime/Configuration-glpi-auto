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
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Demande de télétravail ou d'aménagement du temps de travail" (RH / Organisation du
 * travail), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * The service's own name lists three genuinely different requests, each needing a different
 * follow-up : a one-off remote day needs a single date, a standing remote-work pattern needs a
 * recurring day of the week, and a schedule adjustment needs neither of those (it's handled through
 * the free-text "Précisions complémentaires" field instead, since a start-time change doesn't fit a
 * single structured field any better than free text would). Same `Question::visibility_strategy =
 * VISIBLE_IF` + `Glpi\Form\Condition\ConditionData` mechanism as `MeetingRoomFormBuilder` /
 * `VpnAccessFormBuilder`, one branch per option that needs its own field.
 *
 * Computed title deliberately only references the always-visible "type" answer, not the conditional
 * date/day fields : whichever branch wasn't chosen (including the "aménagement" branch, which has no
 * conditional field at all) leaves the others unanswered, so folding either into the title would
 * render an empty tag most of the time. Also carries the "Précisions complémentaires" free-text field
 * every class in this generalization batch adds last.
 *
 * **Second pass (advanced question types)** : same `ObserverField`(`FORM_FILLER_SUPERVISOR`) wiring
 * as `AbroadMissionFormBuilder` - see that class's docblock for the full reasoning. A remote-work or
 * schedule-adjustment request is arguably the single clearest case in this whole catalog for
 * automatic manager visibility, across all three of this form's motifs.
 */
class RemoteWorkFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Demande de télétravail ou d'aménagement du temps de travail";

    protected const BRANCH_KEY = 'rh';

    protected const CATEGORY_PATH = ['Organisation du travail'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['rh']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'group';

    private const TYPE_OPTIONS = [
        '1' => 'Télétravail ponctuel',
        '2' => 'Télétravail régulier',
        '3' => 'Aménagement des horaires',
    ];

    private const PONCTUEL_OPTION_KEY = '1';

    private const REGULIER_OPTION_KEY = '2';

    /**
     * @return array{type: Question}|null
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
        if (!$type->getID()) {
            return null;
        }
        $type->getFromDB($type->getID());
        $typeUuid = $type->fields['uuid'];

        $ponctuelCondition = new ConditionData(
            item_uuid: $typeUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: ValueOperator::EQUALS->value,
            value: self::PONCTUEL_OPTION_KEY,
        );
        $regulierCondition = new ConditionData(
            item_uuid: $typeUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: ValueOperator::EQUALS->value,
            value: self::REGULIER_OPTION_KEY,
        );

        $datePonctuel = self::addQuestion($sectionId, __('Date concernée', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => self::dateExtraData(),
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$ponctuelCondition->jsonSerialize()]),
        ]);

        $joursReguliers = self::addQuestion($sectionId, __('Jour(s) souhaité(s)', 'configurationglpiauto'), QuestionTypeShortText::class, true, 2, [
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$regulierCondition->jsonSerialize()]),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$datePonctuel->getID() || !$joursReguliers->getID() || !$precisions->getID()) {
            return null;
        }

        return ['type' => $type];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <type>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['type']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            ObserverField::getKey() => self::supervisorAsObserver(),
        ]);
    }
}
