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
use Glpi\Form\Destination\CommonITILField\AssociatedItemsField;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeItem;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the ~6 service-catalog upgrades for issue #207 : "Réservation ou problème d'équipement de
 * salle de réunion" (Bâtiment & Moyens Généraux / Salles de réunion & Équipements), replacing the
 * plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged
 * `'smart' => true` there and skipped by that builder's own loop).
 *
 * The clearest conditional-question candidate of the six, and the closest match to the issue's own
 * example ("type de demande -> champs spécifiques") : this service's name already admits it covers
 * two unrelated needs (booking a room ahead of time vs. reporting broken equipment right now), each
 * needing completely different follow-up fields (room + date/time vs. equipment + problem
 * description). One `Question::visibility_strategy = VISIBLE_IF` branch per choice, same
 * `Glpi\Form\Condition\ConditionData` mechanism as `LeaveRequestFormBuilder`/`VpnAccessFormBuilder`
 * (see the former's docblock for the full radio-option-value reasoning).
 *
 * Computed title deliberately only references the always-visible "type" answer, not the
 * conditional room/equipment fields : whichever branch wasn't chosen leaves its own fields
 * unanswered, so folding either into the title would render an empty tag half the time. "<form
 * name> - <type>" is still strictly more informative than the plain form name repeated on every
 * ticket, without that risk.
 *
 * **Second pass (advanced question types)** : "Salle souhaitée" used to be free ShortText : this
 * plugin's own `BuildingAssetBuilder` already turns every selected "batiment" branch into a real
 * custom GLPI asset (`AssetDefinition` system_name `Local`, unconditionally, same single gate this
 * form itself requires) that's explicitly `IsReservableCapacity`-enabled and whose native type
 * dropdown includes "Salle de réunion" - exactly the reservable-resource concept this branch of the
 * question is about. Replaced with `QuestionTypeItem` pointing at that asset class (kept under the
 * exact same "Réservation de salle" `VISIBLE_IF` condition as the ShortText it replaces). It isn't
 * filtered down to only the "Salle de réunion" sub-type - `QuestionTypeItem`'s own tree/root
 * restriction only applies to `CommonTreeDropdown` itemtypes, and "Local" is a flat custom asset list
 * - so the picker shows every "Local" (bureaux, entrepôts... included), a real trade-off worth being
 * explicit about, but still a genuine linked GLPI record instead of an unstructured room name.
 * Wired to `AssociatedItemsField` (`LAST_VALID_ANSWER`) : a no-op on the "Problème d'équipement"
 * branch (question never answered), a real linked room asset on the "Réservation" branch. No
 * `RequestTypeField` change : this form's own nature is genuinely mixed (booking ahead vs. reporting
 * a fault right now), so pinning one fixed type would misclassify whichever branch wasn't taken -
 * same reasoning the class docblock above already gives for keeping the title untouched by either
 * conditional branch.
 */
class MeetingRoomFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Réservation ou problème d'équipement de salle de réunion";

    protected const BRANCH_KEY = 'batiment';

    protected const CATEGORY_PATH = ['Salles de réunion & Équipements'];

    // Matches `BuildingAssetBuilder::SYSTEM_NAME` - resolved by name rather than shared code, same
    // convention as `VehicleIncidentFormBuilder`'s identical-shaped constant for `Vehicule`.
    private const ROOM_ASSET_SYSTEM_NAME = 'Local';

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['batiment']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'building';

    private const TYPE_OPTIONS = [
        '1' => 'Réservation de salle',
        '2' => "Problème d'équipement",
    ];

    private const RESERVATION_OPTION_KEY = '1';

    private const PROBLEM_OPTION_KEY = '2';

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

        $reservationCondition = new ConditionData(
            item_uuid: $typeUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: ValueOperator::EQUALS->value,
            value: self::RESERVATION_OPTION_KEY,
        );
        $problemCondition = new ConditionData(
            item_uuid: $typeUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: ValueOperator::EQUALS->value,
            value: self::PROBLEM_OPTION_KEY,
        );

        $roomItemtype = self::resolveAssetItemtype(self::ROOM_ASSET_SYSTEM_NAME);

        // Was a free-text ShortText: replaced with QuestionTypeItem(Local), see class docblock.
        $salle = new Question();
        $salle->add($roomItemtype !== null ? [
            'forms_sections_id' => $sectionId,
            'name' => __('Salle souhaitée', 'configurationglpiauto'),
            'type' => QuestionTypeItem::class,
            'is_mandatory' => 1,
            'vertical_rank' => 1,
            'extra_data' => self::itemExtraData($roomItemtype),
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$reservationCondition->jsonSerialize()]),
        ] : [
            // Fallback if BuildingAssetBuilder's definition can't be found: see class docblock.
            'forms_sections_id' => $sectionId,
            'name' => __('Salle souhaitée', 'configurationglpiauto'),
            'type' => QuestionTypeShortText::class,
            'is_mandatory' => 1,
            'vertical_rank' => 1,
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$reservationCondition->jsonSerialize()]),
        ]);

        $dateSouhaitee = self::addQuestion($sectionId, __('Date souhaitée', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 2, [
            'extra_data' => self::dateExtraData(),
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$reservationCondition->jsonSerialize()]),
        ]);

        $equipement = self::addQuestion($sectionId, __('Équipement concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 3, [
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$problemCondition->jsonSerialize()]),
        ]);

        $descriptionProbleme = self::addQuestion($sectionId, __('Description du problème', 'configurationglpiauto'), QuestionTypeLongText::class, true, 4, [
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$problemCondition->jsonSerialize()]),
        ]);

        if (
            !$salle->getID() || !$dateSouhaitee->getID()
            || !$equipement->getID() || !$descriptionProbleme->getID()
        ) {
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
            // "salle" is the only QuestionTypeItem/QuestionTypeUserDevice question on this form -
            // a no-op on the "Problème d'équipement" branch (never answered), a real linked room
            // asset on the "Réservation" branch.
            AssociatedItemsField::getKey() => self::lastAnswerAssociatedItems(),
        ]);
    }
}
