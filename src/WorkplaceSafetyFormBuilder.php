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

use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;

/**
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Demande liée à la santé et sécurité au travail" (Sécurité & Protection des Personnes /
 * Santé & Sécurité au Travail), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * No conditional branch : the four request types here (risk report, accident declaration, PPE
 * request, other) are handled by the same HSE team through the same intake process, and each is
 * already self-explanatory from its label: the details that would otherwise justify a follow-up
 * field belong in the free-text "Précisions complémentaires" field every class in this generalization
 * batch adds last, replacing the generic Description field these smart forms no longer have.
 */
class WorkplaceSafetyFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande liée à la santé et sécurité au travail';

    protected const BRANCH_KEY = 'securite';

    protected const CATEGORY_PATH = ['Santé & Sécurité au Travail'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['securite']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'security';

    private const TYPE_OPTIONS = [
        '1' => "Signalement d'un risque ou danger",
        '2' => "Déclaration d'un accident du travail",
        '3' => 'Demande liée aux équipements de protection (EPI)',
        '4' => 'Autre',
    ];

    /**
     * @return array{type: Question, precisions: Question}|null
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

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 1);

        if (!$type->getID() || !$precisions->getID()) {
            return null;
        }

        return ['type' => $type, 'precisions' => $precisions];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <type>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['type']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
