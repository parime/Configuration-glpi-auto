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
 * One of the service-catalog upgrades generalizing issue #207's pattern (pioneered by
 * `AccessBadgeFormBuilder`/`MeetingRoomFormBuilder`/`VpnAccessFormBuilder`) to the rest of the
 * catalog per explicit maintainer request : "Problème de porte, serrure ou badge de local" (Bâtiment
 * & Moyens Généraux / Serrurerie, Portes & Fenêtres), replacing the plain Title+Description entry
 * that used to live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and
 * skipped by that builder's own loop).
 *
 * Same "where + what" shape as `HeatingClimateFormBuilder`, no conditional branch : the four
 * outcomes (stuck/broken lock, misaligned door, unrecognized badge, other) don't change what else
 * needs asking. Every smart form in this generalization also gets a final free-text "Précisions
 * complémentaires" question as an escape hatch, replacing the generic Description field these forms
 * no longer have.
 *
 * Computed title only references the always-visible `localisation` answer - "<form name> -
 * <localisation>", tag-built via `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 *
 * **Second pass (advanced question types)** : same optional `QuestionTypeItem`(`SecuritePhysique`)
 * addition as `VideoSurveillanceFormBuilder` - "Serrure électronique" and "Contrôle d'accès (lecteur
 * de badge)" are two of that asset's own native types, a direct match for this service. Unlike the
 * vehicle/room conversions elsewhere in this pass, this form's own branch (`batiment`) is *not* the
 * same gate `PhysicalSecurityAssetBuilder` requires (`securite` branch + its own opt-in toggle), so
 * the check here verifies both independently rather than assuming: a customer can easily pick
 * "batiment" without "securite". "Localisation précise" is kept exactly as is (not every door/lock
 * problem is on a referenced electronic asset: most physical/mechanical locks never will be), the
 * new question is purely additive and optional. Wired to `AssociatedItemsField`
 * (`LAST_VALID_ANSWER`). `RequestTypeField` pinned to `Ticket::INCIDENT_TYPE` (`SPECIFIC_VALUE`, no
 * question asked) : a lock/door/badge malfunction is unambiguously an incident.
 */
class DoorLockBadgeFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Problème de porte, serrure ou badge de local';

    protected const BRANCH_KEY = 'batiment';

    protected const CATEGORY_PATH = ['Serrurerie, Portes & Fenêtres'];

    // Matches `PhysicalSecurityAssetBuilder::SYSTEM_NAME` - see `VideoSurveillanceFormBuilder`'s
    // identical constant.
    private const SECURITY_ASSET_SYSTEM_NAME = 'SecuritePhysique';

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['batiment']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'building';

    private const NATURE_OPTIONS = [
        '1' => 'Serrure bloquée ou cassée',
        '2' => 'Porte qui ferme mal',
        '3' => 'Badge non reconnu',
        '4' => 'Autre',
    ];

    /**
     * Same lookup pattern as `VideoSurveillanceFormBuilder::resolveSecurityAssetItemtype()` - see
     * that class's docblock. Also checks the `securite` branch explicitly (unlike
     * `VideoSurveillanceFormBuilder`, this form's own `batiment` gate doesn't imply it).
     */
    private function resolveSecurityAssetItemtype(Config $config): ?string
    {
        if (
            !in_array('securite', $config->getCategoryBranches(), true)
            || empty($config->fields['physical_security_assets_enabled'])
        ) {
            return null;
        }

        return self::resolveAssetItemtype(self::SECURITY_ASSET_SYSTEM_NAME);
    }

    /**
     * @return array{localisation: Question, nature: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $localisation = self::addQuestion($sectionId, __('Localisation précise', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $nature = self::addQuestion($sectionId, __('Nature du problème', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::NATURE_OPTIONS),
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

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            AssociatedItemsField::getKey() => self::lastAnswerAssociatedItems(),
            RequestTypeField::getKey() => self::fixedRequestType(Ticket::INCIDENT_TYPE),
        ]);
    }
}
