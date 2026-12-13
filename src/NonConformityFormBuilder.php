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

use Glpi\Form\Destination\CommonITILField\RequestTypeField;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeFile;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;
use Ticket;

/**
 * Part of the generalization of issue #207's smart-form pattern to the full catalog, per explicit
 * maintainer request : "Déclarer une non-conformité" (Qualité, QHSE & Conformité / Non-conformités &
 * Actions), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES`.
 *
 * No conditional question : knowing which kind of non-conformity is being raised and which domain
 * or service it concerns are both always relevant together, same "all fields answered every time"
 * shape as `AccessBadgeFormBuilder`. A final free-text "Précisions complémentaires" field is added
 * on every class in this generalization pass, replacing the generic Description field these smart
 * forms no longer have.
 *
 * **Second pass (advanced question types)** : adds an optional `QuestionTypeFile` ("Photo ou preuve
 * documentaire"): a non-conformity report (defective product, process deviation...) is exactly the
 * kind of claim visual/documentary evidence makes far more actionable for whoever investigates it,
 * and GLPI attaches any answered file straight to the ticket automatically
 * (`AbstractCommonITILFormDestination::setFilesInput()`, no extra destination config needed).
 * `RequestTypeField` pinned to `Ticket::INCIDENT_TYPE` (`SPECIFIC_VALUE`, no question asked) :
 * declaring a non-conformity is reporting something that went wrong, not a scheduling request.
 */
class NonConformityFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Déclarer une non-conformité';

    protected const BRANCH_KEY = 'qualite';

    protected const CATEGORY_PATH = ['Non-conformités & Actions'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['qualite']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'diagnostic';

    private const TYPE_OPTIONS = [
        '1' => 'Non-conformité produit',
        '2' => 'Non-conformité process',
        '3' => 'Non-conformité fournisseur',
        '4' => 'Autre',
    ];

    /**
     * @return array{type: Question, domaine: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $type = self::addQuestion($sectionId, __('Type de non-conformité', 'configurationglpiauto'), QuestionTypeRadio::class, true, 0, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $domaine = self::addQuestion($sectionId, __('Domaine ou service concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 1);

        $preuve = self::addQuestion($sectionId, __('Photo ou preuve documentaire', 'configurationglpiauto'), QuestionTypeFile::class, false, 2);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$type->getID() || !$domaine->getID() || !$preuve->getID() || !$precisions->getID()) {
            return null;
        }

        return ['type' => $type, 'domaine' => $domaine];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <type>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['type']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            RequestTypeField::getKey() => self::fixedRequestType(Ticket::INCIDENT_TYPE),
        ]);
    }
}
