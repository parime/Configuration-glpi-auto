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
use Glpi\Form\QuestionType\QuestionTypeFile;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Demande de
 * relecture ou signature de contrat" (Administratif, Juridique & Finance / Juridique & Contrats),
 * replacing the plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES`
 * (now flagged `'smart' => true` there and skipped by that builder's own loop).
 *
 * The contract type is always relevant, no branch needed. The document itself stays an optional
 * `QuestionTypeFile` rather than mandatory : requesters sometimes open the ticket to *ask* for a
 * contract to be drafted or need a physical copy routed separately, same "attach if you have it"
 * reasoning as `InvoicePaymentFormBuilder`'s justificatif field. Computed title built the same way as
 * the pilot (`AbroadMissionFormBuilder`, issue #208) : `AnswerTagProvider::getTagForQuestion()` /
 * `FormTagProvider::getTagForForm()`, never hand-written `<span>` markup. Also adds the "Précisions
 * complémentaires" free-text field every class in this generalization wave adds, replacing the
 * generic Description these smart forms no longer have.
 */
class ContractReviewFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de relecture ou signature de contrat';

    protected const BRANCH_KEY = 'administratif';

    protected const CATEGORY_PATH = ['Juridique & Contrats'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['administratif']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'legal';

    /**
     * @return array{typeContrat: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $typeContrat = self::addQuestion($sectionId, __('Type de contrat concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $document = self::addQuestion($sectionId, __('Document à faire relire ou signer', 'configurationglpiauto'), QuestionTypeFile::class, false, 1);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$typeContrat->getID() || !$document->getID() || !$precisions->getID()) {
            return null;
        }

        return ['typeContrat' => $typeContrat];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <typeContrat>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['typeContrat']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
