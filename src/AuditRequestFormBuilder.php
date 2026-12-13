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
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;

/**
 * Part of the generalization of issue #207's smart-form pattern to the full catalog, per explicit
 * maintainer request : "Demande liée à un audit ou un contrôle" (Qualité, QHSE & Conformité / Audits
 * & Contrôles), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES`.
 *
 * No conditional question : which kind of audit is expected and the period it's expected in are
 * both always relevant together, same "all fields answered every time" shape as
 * `AccessBadgeFormBuilder`. A final free-text "Précisions complémentaires" field is added on every
 * class in this generalization pass, replacing the generic Description field these smart forms no
 * longer have.
 */
class AuditRequestFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande liée à un audit ou un contrôle';

    protected const BRANCH_KEY = 'qualite';

    protected const CATEGORY_PATH = ['Audits & Contrôles'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['qualite']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'diagnostic';

    private const TYPE_OPTIONS = [
        '1' => 'Audit interne',
        '2' => 'Audit externe',
        '3' => 'Contrôle réglementaire',
        '4' => 'Autre',
    ];

    /**
     * @return array{type: Question, periode: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $type = self::addQuestion($sectionId, __("Type d'audit", 'configurationglpiauto'), QuestionTypeRadio::class, true, 0, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $periode = self::addQuestion($sectionId, __('Période souhaitée', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => self::dateExtraData(),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$type->getID() || !$periode->getID() || !$precisions->getID()) {
            return null;
        }

        return ['type' => $type, 'periode' => $periode];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <type>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['type']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
