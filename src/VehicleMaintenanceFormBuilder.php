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

use Glpi\Form\Destination\CommonITILField\AssociatedItemsField;
use Glpi\Form\Destination\CommonITILField\RequestTypeField;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Ticket;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern (pioneered by
 * `AccessBadgeFormBuilder`/`MeetingRoomFormBuilder`/`VpnAccessFormBuilder`) to the rest of the
 * catalog per explicit maintainer request : "Demande d'entretien véhicule" (Flotte Automobile &
 * Mobilité / Entretien & Réparation), replacing the plain Title+Description entry that used to live
 * in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * Two questions, no conditional branch : which vehicle, and what kind of maintenance (scheduled
 * routine upkeep, a mandatory technical inspection, or a mechanical problem noticed by the driver -
 * three outcomes that change urgency and routing but not what else needs asking). Every smart form
 * in this generalization also gets a final free-text "Précisions complémentaires" question as an
 * escape hatch, replacing the generic Description field these forms no longer have.
 *
 * Computed title only references the always-visible `vehicule` answer - "<form name> - <vehicule>",
 * tag-built via `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 *
 * **Second pass (advanced question types)** : same `QuestionTypeItem`(`Vehicule`) swap as
 * `VehicleIncidentFormBuilder` - see that class's docblock for the full reasoning (this plugin's own
 * `VehicleAssetBuilder` already turns the "flotte" branch into a real custom asset, unconditionally,
 * same single gate this form itself requires). Wired to `AssociatedItemsField` (`LAST_VALID_ANSWER`).
 * `RequestTypeField` pinned to `Ticket::DEMAND_TYPE` (`SPECIFIC_VALUE`, no question asked) : even the
 * "problème mécanique constaté" motif here is a maintenance request to the fleet team, not an open
 * incident the driver is blocked by right now (unlike `VehicleIncidentFormBuilder`'s accident
 * declarations).
 */
class VehicleMaintenanceFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Demande d'entretien véhicule";

    protected const BRANCH_KEY = 'flotte';

    protected const CATEGORY_PATH = ['Entretien & Réparation'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['flotte']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'car';

    private const TYPE_OPTIONS = [
        '1' => 'Entretien courant programmé',
        '2' => 'Contrôle technique',
        '3' => 'Problème mécanique constaté',
    ];

    /**
     * @return array{vehicule: Question, type: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $vehicule = self::addVehicleQuestion($sectionId);

        $type = self::addQuestion($sectionId, __("Type d'entretien", 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$vehicule->getID() || !$type->getID() || !$precisions->getID()) {
            return null;
        }

        return ['vehicule' => $vehicule, 'type' => $type];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <vehicule>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['vehicule']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            AssociatedItemsField::getKey() => self::lastAnswerAssociatedItems(),
            RequestTypeField::getKey() => self::fixedRequestType(Ticket::DEMAND_TYPE),
        ]);
    }
}
