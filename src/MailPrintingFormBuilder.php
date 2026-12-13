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
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Envoi de
 * courrier ou demande de reprographie" (Administratif, Juridique & Finance / Courrier &
 * Reprographie), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * This service bundles two genuinely different needs under one name, same trigger
 * `MeetingRoomFormBuilder` and `VpnAccessFormBuilder` already used for their own conditional branch :
 * a recipient and mailing address only make sense for the "envoi de courrier" branch, reprographie
 * requests need no such field. One `Question::visibility_strategy = VISIBLE_IF` branch, same
 * `Glpi\Form\Condition\ConditionData` mechanism as `VpnAccessFormBuilder` (see that class's docblock
 * for the full radio-option-value reasoning).
 *
 * Computed title deliberately only references the always-visible "type" answer, not the conditional
 * "destinataire" field : a reprographie request never answers it, so folding it into the title would
 * render an empty tag half the time. Built the same way as the pilot
 * (`AbroadMissionFormBuilder`, issue #208) : `AnswerTagProvider::getTagForQuestion()` /
 * `FormTagProvider::getTagForForm()`, never hand-written `<span>` markup. Also adds the "Précisions
 * complémentaires" free-text field every class in this generalization wave adds, replacing the
 * generic Description these smart forms no longer have.
 */
class MailPrintingFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Envoi de courrier ou demande de reprographie';

    protected const BRANCH_KEY = 'administratif';

    protected const CATEGORY_PATH = ['Courrier & Reprographie'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['administratif']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'legal';

    private const TYPE_OPTIONS = [
        '1' => 'Envoi de courrier',
        '2' => 'Reprographie (impressions, photocopies)',
    ];

    private const MAIL_OPTION_KEY = '1';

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

        $mailCondition = new ConditionData(
            item_uuid: $typeUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: ValueOperator::EQUALS->value,
            value: self::MAIL_OPTION_KEY,
        );

        $destinataire = self::addQuestion($sectionId, __('Destinataire et adresse', 'configurationglpiauto'), QuestionTypeShortText::class, true, 1, [
            'visibility_strategy' => VisibilityStrategy::VISIBLE_IF->value,
            'conditions' => json_encode([$mailCondition->jsonSerialize()]),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$destinataire->getID() || !$precisions->getID()) {
            return null;
        }

        return ['type' => $type];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <type>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['type']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
