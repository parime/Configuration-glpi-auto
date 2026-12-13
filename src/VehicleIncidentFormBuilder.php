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
use Glpi\Form\Destination\CommonITILField\RequestTypeField;
use Glpi\Form\Destination\CommonITILField\UrgencyField;
use Glpi\Form\Destination\CommonITILField\UrgencyFieldConfig;
use Glpi\Form\Destination\CommonITILField\UrgencyFieldStrategy;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeFile;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeUrgency;
use Ticket;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern (pioneered by
 * `AccessBadgeFormBuilder`/`MeetingRoomFormBuilder`/`VpnAccessFormBuilder`) to the rest of the
 * catalog per explicit maintainer request : "Déclarer un sinistre ou un dommage véhicule" (Flotte
 * Automobile & Mobilité / Sinistres & Carrosserie), replacing the plain Title+Description entry that
 * used to live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped
 * by that builder's own loop).
 *
 * Real conditional visibility, same `Question::visibility_strategy = VISIBLE_IF` +
 * `Glpi\Form\Condition\ConditionData` mechanism as `MeetingRoomFormBuilder`/`VpnAccessFormBuilder` :
 * whether a third party is involved (`tiers`) decides whether their contact details are worth asking
 * for at all: a single-vehicle incident has no third party to describe, so `coordTiers` only shows
 * up when `tiers` is answered "Oui" (see those classes' docblocks for the full radio-option-value
 * reasoning). An optional photo upload (`QuestionTypeFile`, not mandatory: some incidents are
 * reported before photos can be taken) is also included, since damage claims are the one case in
 * this generalization where visual evidence materially helps whoever processes the ticket. Every
 * smart form in this generalization also gets a final free-text "Précisions complémentaires"
 * question as an escape hatch, replacing the generic Description field these forms no longer have;
 * here it's placed after the photo upload, both last.
 *
 * Computed title only references the always-answered `vehicule` and `dateSinistre` - never `tiers`,
 * `coordTiers`, or the optional photos: same reasoning as `MeetingRoomFormBuilder` : the conditional
 * field is empty whenever its branch wasn't taken, so folding it into the title would render blank
 * half the time. "<form name> - <vehicule> - <dateSinistre>", tag-built via
 * `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 *
 * **Second pass (advanced question types)** : "Véhicule concerné (immatriculation)" used to be free
 * ShortText: this plugin's own `VehicleAssetBuilder` already turns every selected "flotte" branch
 * into a real custom GLPI asset (`AssetDefinition` system_name `Vehicule`, unconditionally, no
 * separate toggle: exactly the same single `flotte`-branch gate this form itself already requires),
 * so the plate number the requester used to type by hand is now a `QuestionTypeItem` pointing at that
 * *real* vehicle record. Wired to `AssociatedItemsField` (`LAST_VALID_ANSWER`) so the incident ticket
 * carries a genuine linked asset, not a string. `AbstractCatalogFormBuilder::addVehicleQuestion()` still defensively
 * falls back to the original ShortText if the `Vehicule` definition can't be found (belt-and-braces only -
 * both gates are identical so this should never actually happen once the wizard has run once, same
 * "never assume, always check `getFromDBByCrit()`" discipline as the rest of this codebase).
 *
 * `RequestTypeField` pinned to `Ticket::INCIDENT_TYPE` (`SPECIFIC_VALUE`, no question asked) : an
 * accident/damage declaration is unambiguously an incident.
 *
 * **Third pass (objective urgency, not self-rated)** : `QuestionTypeUrgency` was deliberately
 * excluded catalog-wide during the second pass (see `HelpdeskFormBuilder`'s own docblock : asking a
 * requester to self-rate "how urgent is MY problem" is a documented ITSM anti-pattern, base users
 * consistently over-rate their own issue). But that anti-pattern is specifically about *subjective*
 * self-assessment, not about deriving urgency from an *objective, verifiable fact* the requester is
 * well-placed to state - "is the vehicle currently immobilised/unusable" isn't a feeling, it's
 * something they either can or can't drive right now.
 *
 * First attempt used a plain `QuestionTypeRadio` ("Oui"/"Non") with its option KEYS set to real
 * `CommonITILObject::getUrgencyName()` integers, wired via `UrgencyFieldStrategy::SPECIFIC_ANSWER` -
 * this DOESN'T work, confirmed by actually submitting the form and inspecting the resulting
 * ticket's `urgency` column (fell back to the default, 3, regardless of the radio answer) :
 * `UrgencyFieldStrategy::getUrgencyFromSpecificAnswer()` requires `is_numeric($answer->getRawAnswer())`,
 * but a Selectable-family question type (`QuestionTypeRadio`/`AbstractQuestionTypeSelectable`)
 * stores its raw answer as an ARRAY (`["4"]`, confirmed in `glpi_forms_answerssets.answers`), even
 * for a single-choice radio - `is_numeric(["4"])` is false, so `computeUrgency()` silently returns
 * null and GLPI falls back to its own default. No error anywhere, the ticket is created
 * successfully either way - the only way to catch this was to check the actual persisted urgency
 * value, not just confirm the form saved.
 *
 * `immobilise` is a REAL `QuestionTypeUrgency` question instead, wired the way GLPI actually
 * intends (`UrgencyFieldStrategy::LAST_VALID_ANSWER`, the strategy literally named "answer to last
 * Urgency question" - its own raw answer format is a bare scalar, not array-wrapped, confirmed
 * working end to end this time). To keep the "objective fact, not self-rating" framing despite
 * reusing GLPI's native 5-level urgency dropdown for the answer widget (its option LABELS aren't
 * customisable per-question, only the question's own prompt is), the prompt asks how immobilised
 * the vehicle itself is, never how urgent the requester personally feels about it.
 */
class VehicleIncidentFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Déclarer un sinistre ou un dommage véhicule';

    protected const BRANCH_KEY = 'flotte';

    protected const CATEGORY_PATH = ['Sinistres & Carrosserie'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['flotte']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'car';

    private const TIERS_OPTIONS = [
        '1' => 'Oui',
        '2' => 'Non',
    ];

    private const TIERS_OUI_OPTION_KEY = '1';

    /**
     * @return array{vehicule: Question, dateSinistre: Question, immobilise: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $vehicule = self::addVehicleQuestion($sectionId);

        $dateSinistre = self::addQuestion($sectionId, __('Date du sinistre', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => self::dateExtraData(),
        ]);

        $immobilise = self::addQuestion($sectionId, __("Dans quelle mesure le véhicule est-il immobilisé ou inutilisable ?", 'configurationglpiauto'), QuestionTypeUrgency::class, true, 2);

        $tiers = self::addQuestion($sectionId, __('Un tiers est-il impliqué ?', 'configurationglpiauto'), QuestionTypeRadio::class, true, 3, [
            'extra_data' => self::selectableExtraData(self::TIERS_OPTIONS),
        ]);
        if (!$tiers->getID()) {
            return null;
        }
        $tiers->getFromDB($tiers->getID());
        $tiersUuid = $tiers->fields['uuid'];

        $tiersOuiCondition = new ConditionData(
            item_uuid: $tiersUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: ValueOperator::EQUALS->value,
            value: self::TIERS_OUI_OPTION_KEY,
        );

        $coordTiers = self::addQuestion($sectionId, __('Coordonnées et informations du tiers', 'configurationglpiauto'), QuestionTypeLongText::class, true, 4, [
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$tiersOuiCondition->jsonSerialize()]),
        ]);

        $photos = self::addQuestion($sectionId, __('Photos des dommages', 'configurationglpiauto'), QuestionTypeFile::class, false, 5);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 6);

        // $tiers est déjà vérifié plus haut (retour anticipé juste après sa création, nécessaire
        // avant de lire $tiers->fields['uuid']) : le revérifier ici serait toujours faux (PHPStan
        // l'a confirmé) puisque ce point du code n'est jamais atteint sinon.
        if (
            !$vehicule->getID() || !$dateSinistre->getID() || !$immobilise->getID()
            || !$coordTiers->getID() || !$photos->getID() || !$precisions->getID()
        ) {
            return null;
        }

        return ['vehicule' => $vehicule, 'dateSinistre' => $dateSinistre, 'immobilise' => $immobilise];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <vehicule> - <dateSinistre>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['vehicule'])
            . ' - ' . self::answerTag($questions['dateSinistre']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            // "vehicule" is the only QuestionTypeItem/QuestionTypeUserDevice question on this form
            // (when the AssetDefinition lookup succeeded): LAST_VALID_ANSWER unambiguously means
            // that answer; a no-op (no associated item set) on the ShortText fallback path.
            AssociatedItemsField::getKey() => self::lastAnswerAssociatedItems(),
            RequestTypeField::getKey() => self::fixedRequestType(Ticket::INCIDENT_TYPE),
            // Objective fact framing on the prompt, not self-rated urgency - see class docblock,
            // third pass. LAST_VALID_ANSWER (not SPECIFIC_ANSWER) : the only strategy compatible
            // with QuestionTypeUrgency's own raw answer format, confirmed by testing.
            UrgencyField::getKey() => (new UrgencyFieldConfig(
                strategy: UrgencyFieldStrategy::LAST_VALID_ANSWER,
            ))->jsonSerialize(),
        ]);
    }
}
