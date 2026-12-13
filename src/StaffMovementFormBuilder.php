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
use Glpi\Form\Condition\LogicOperator;
use Glpi\Form\Condition\Type as ConditionType;
use Glpi\Form\Condition\ValueOperator;
use Glpi\Form\Condition\VisibilityStrategy;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the ~6 service-catalog upgrades for issue #207 : "Déclarer une arrivée, un départ ou une
 * mutation" (Ressources Humaines / Mouvements de personnel), replacing the plain Title+Description
 * entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there
 * and skipped by that builder's own loop).
 *
 * Both mechanisms, and the only one of the six that needs `LogicOperator::OR` : "Poste concerné" is
 * only relevant for an arrival (their new role) or a transfer (their new role), never for a
 * departure, so it's shown when the type answer is *either* value rather than just one. Confirmed
 * in `Glpi\Form\Condition\Engine::computeConditions()` (read directly, not guessed) : each
 * condition's own `logic_operator` connects it to the *previous* condition in the array (the first
 * condition's operator is always ignored), so two `Glpi\Form\Condition\ConditionData` rows on the
 * same target question with `LogicOperator::OR` between them is the correct way to express "value A
 * or value B" (there's no dedicated "IN" operator). See `LeaveRequestFormBuilder`'s docblock for the
 * full reasoning behind using `QuestionTypeRadio` option keys (not labels) as condition values.
 *
 * "Date d'effet" and "Nom du salarié concerné" are deliberately *not* conditional : every one of the
 * three movement types has an effective date and concerns a named employee, so asking them
 * unconditionally (rather than three near-duplicate "date d'arrivée"/"date de départ"/"date de
 * mutation" questions, one per branch) keeps the form's conditional logic focused on the one field
 * that actually differs by type. Computed title built the same tag-provider way as the pilot
 * (`AbroadMissionFormBuilder`).
 */
class StaffMovementFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Déclarer une arrivée, un départ ou une mutation';

    protected const BRANCH_KEY = 'rh';

    protected const CATEGORY_PATH = ['Mouvements de personnel'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['rh']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'group';

    private const TYPE_OPTIONS = [
        '1' => 'Arrivée',
        '2' => 'Départ',
        '3' => 'Mutation',
    ];

    private const ARRIVAL_OPTION_KEY = '1';

    private const TRANSFER_OPTION_KEY = '3';

    /**
     * @return array{nom: Question, type: Question, effet: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $nom = self::addQuestion($sectionId, __('Nom du salarié concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $type = self::addQuestion($sectionId, __('Type de mouvement', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);
        if (!$type->getID()) {
            return null;
        }
        $type->getFromDB($type->getID());
        $typeUuid = $type->fields['uuid'];

        // "Arrivée" OR "Mutation" : operators[0] is always ignored by the engine, operators[1]
        // ('or') is what connects the two rows together, see class docblock.
        $arrivalOrTransfer = [
            (new ConditionData(
                item_uuid: $typeUuid,
                item_type: ConditionType::QUESTION->value,
                value_operator: ValueOperator::EQUALS->value,
                value: self::ARRIVAL_OPTION_KEY,
                logic_operator: LogicOperator::AND->value,
            ))->jsonSerialize(),
            (new ConditionData(
                item_uuid: $typeUuid,
                item_type: ConditionType::QUESTION->value,
                value_operator: ValueOperator::EQUALS->value,
                value: self::TRANSFER_OPTION_KEY,
                logic_operator: LogicOperator::OR->value,
            ))->jsonSerialize(),
        ];

        $poste = self::addQuestion($sectionId, __('Poste concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 2, [
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode($arrivalOrTransfer),
        ]);

        $effet = self::addQuestion($sectionId, __("Date d'effet", 'configurationglpiauto'), QuestionTypeDateTime::class, true, 3, [
            'extra_data' => self::dateExtraData(),
        ]);

        if (!$nom->getID() || !$poste->getID() || !$effet->getID()) {
            return null;
        }

        return ['nom' => $nom, 'type' => $type, 'effet' => $effet];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> : <type> - <nom> - <date d'effet>"
        $titleValue = self::formTag($form)
            . ' : ' . self::answerTag($questions['type'])
            . ' - ' . self::answerTag($questions['nom'])
            . ' - ' . __('le', 'configurationglpiauto') . ' ' . self::answerTag($questions['effet']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
