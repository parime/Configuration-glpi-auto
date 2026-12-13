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
use Glpi\Form\QuestionType\QuestionTypeItem;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;
use Ticket;

/**
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Signaler un dysfonctionnement vidéosurveillance ou alarme" (Sécurité & Protection des
 * Personnes / Vidéosurveillance & Alarmes), replacing the plain Title+Description entry that used to
 * live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * No conditional branch : whatever the fault (camera down, false alarm, other), the security team
 * always needs to know where the equipment is and what's wrong with it, so both fields stay relevant
 * regardless of which type is picked. Also carries the "Précisions complémentaires" free-text field
 * every class in this generalization batch adds last, replacing the generic Description field these
 * smart forms no longer have.
 *
 * **Second pass (advanced question types)** : "Localisation de l'équipement concerné" is kept exactly
 * as is (mandatory ShortText): unlike the vehicle/room custom assets elsewhere in this pass, this
 * plugin's `PhysicalSecurityAssetBuilder` (custom asset `SecuritePhysique`, types include "Caméra de
 * vidéosurveillance"/"Centrale d'alarme intrusion") is gated behind its *own* opt-in toggle
 * (`physical_security_assets_enabled`) in addition to the "securite" branch this form itself already
 * requires: the two aren't the same single gate the vehicle/room conversions rely on, so the asset
 * catalog genuinely may not exist even when this form does. Adds an **optional** `QuestionTypeItem`
 * ("Équipement concerné (si déjà référencé)") pointing at that asset class when the definition is
 * found, so a reporter who knows the exact camera/alarm can link it for real without forcing everyone
 * through a picker that might be empty. Wired to `AssociatedItemsField` (`LAST_VALID_ANSWER`): a
 * no-op when the optional question wasn't added or wasn't answered. `RequestTypeField` pinned to
 * `Ticket::INCIDENT_TYPE` (`SPECIFIC_VALUE`, no question asked) : reporting a malfunction is
 * unambiguously an incident.
 */
class VideoSurveillanceFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Signaler un dysfonctionnement vidéosurveillance ou alarme';

    protected const BRANCH_KEY = 'securite';

    protected const CATEGORY_PATH = ['Vidéosurveillance & Alarmes'];

    // Matches `PhysicalSecurityAssetBuilder::SYSTEM_NAME` - resolved by name, same convention as
    // `VehicleIncidentFormBuilder`'s equivalent constant for `Vehicule`.
    private const SECURITY_ASSET_SYSTEM_NAME = 'SecuritePhysique';

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['securite']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'security';

    private const TYPE_OPTIONS = [
        '1' => 'Caméra hors service',
        '2' => 'Alarme qui se déclenche à tort',
        '3' => 'Autre dysfonctionnement',
    ];

    /**
     * Same lookup pattern as `AbstractCatalogFormBuilder::resolveAssetItemtype()`. Returns null both when the definition doesn't exist and when the dedicated
     * toggle is off, since either way there's nothing real for the question to point at.
     */
    private function resolveSecurityAssetItemtype(Config $config): ?string
    {
        if (empty($config->fields['physical_security_assets_enabled'])) {
            return null;
        }

        return self::resolveAssetItemtype(self::SECURITY_ASSET_SYSTEM_NAME);
    }

    /**
     * @return array{localisation: Question, type: Question, precisions: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $localisation = self::addQuestion($sectionId, __("Localisation de l'équipement concerné", 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $type = self::addQuestion($sectionId, __('Type de dysfonctionnement', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        // Optional: only added when this plugin's own physical-security asset catalog actually
        // exists: see class docblock.
        $securityAssetItemtype = $this->resolveSecurityAssetItemtype($config);
        $equipement = null;
        if ($securityAssetItemtype !== null) {
            $equipement = self::addQuestion($sectionId, __('Équipement concerné (si déjà référencé)', 'configurationglpiauto'), QuestionTypeItem::class, false, 2, [
                'extra_data' => self::itemExtraData($securityAssetItemtype),
            ]);
            if (!$equipement->getID()) {
                return null;
            }
        }

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$localisation->getID() || !$type->getID() || !$precisions->getID()) {
            return null;
        }

        return ['localisation' => $localisation, 'type' => $type, 'precisions' => $precisions];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <localisation>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['localisation']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            AssociatedItemsField::getKey() => self::lastAnswerAssociatedItems(),
            RequestTypeField::getKey() => self::fixedRequestType(Ticket::INCIDENT_TYPE),
        ]);
    }
}
