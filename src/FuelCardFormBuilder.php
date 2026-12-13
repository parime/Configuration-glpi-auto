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
 * catalog per explicit maintainer request : "Demande de carte carburant ou badge de recharge"
 * (Flotte Automobile & Mobilité / Carburant & Recharge), replacing the plain Title+Description entry
 * that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and
 * skipped by that builder's own loop).
 *
 * Three questions, no conditional branch : which vehicle, which of the two card/badge types is
 * wanted, and why (first issue vs. replacing a lost/stolen one vs. a routine renewal: all relevant
 * to fleet administration, none of them changing what else needs asking). Every smart form in this
 * generalization also gets a final free-text "Précisions complémentaires" question as an escape
 * hatch, replacing the generic Description field these forms no longer have.
 *
 * Computed title references `type` before `vehicule` on purpose : across a list of fleet tickets,
 * which kind of card/badge is requested is the more useful thing to see first, with the vehicle
 * still included for identification - "<form name> - <type> - <vehicule>", tag-built via
 * `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 *
 * **Second pass (advanced question types)** : same `QuestionTypeItem`(`Vehicule`) swap as
 * `VehicleIncidentFormBuilder`/`VehicleMaintenanceFormBuilder` - see the former's docblock for the
 * full reasoning. Wired to `AssociatedItemsField` (`LAST_VALID_ANSWER`). `RequestTypeField` pinned to
 * `Ticket::DEMAND_TYPE` (`SPECIFIC_VALUE`, no question asked) : a card/badge request, even to replace
 * a lost one, is administrative, not an open incident blocking the vehicle's use.
 */
class FuelCardFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de carte carburant ou badge de recharge';

    protected const BRANCH_KEY = 'flotte';

    protected const CATEGORY_PATH = ['Carburant & Recharge'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['flotte']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'car';

    private const TYPE_OPTIONS = [
        '1' => 'Carte carburant',
        '2' => 'Badge de recharge électrique',
    ];

    private const MOTIF_OPTIONS = [
        '1' => 'Premier équipement',
        '2' => 'Remplacement (perte ou vol)',
        '3' => 'Renouvellement',
    ];

    /**
     * @return array{vehicule: Question, type: Question, motif: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $vehicule = self::addVehicleQuestion($sectionId);

        $type = self::addQuestion($sectionId, __('Type demandé', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $motif = self::addQuestion($sectionId, __('Motif', 'configurationglpiauto'), QuestionTypeRadio::class, true, 2, [
            'extra_data' => self::selectableExtraData(self::MOTIF_OPTIONS),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$vehicule->getID() || !$type->getID() || !$motif->getID() || !$precisions->getID()) {
            return null;
        }

        return ['vehicule' => $vehicule, 'type' => $type, 'motif' => $motif];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <type> - <vehicule>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['type'])
            . ' - ' . self::answerTag($questions['vehicule']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            AssociatedItemsField::getKey() => self::lastAnswerAssociatedItems(),
            RequestTypeField::getKey() => self::fixedRequestType(Ticket::DEMAND_TYPE),
        ]);
    }
}
