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
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Demande liée à
 * une facture ou un paiement" (Administratif, Juridique & Finance / Finance & Comptabilité),
 * replacing the plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES`
 * (now flagged `'smart' => true` there and skipped by that builder's own loop).
 *
 * A finance request always names a reference and a request type, no branch needed there, but the
 * supporting document (the invoice or purchase order itself) genuinely isn't always at hand when the
 * ticket is opened, so it stays an optional `QuestionTypeFile` rather than a mandatory one: same
 * "attach if you have it" reasoning as any other optional upload in this catalog. Computed title
 * built the same way as the pilot (`AbroadMissionFormBuilder`, issue #208) :
 * `AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()`, never hand-written
 * `<span>` markup. Also adds the "Précisions complémentaires" free-text field every class in this
 * generalization wave adds, replacing the generic Description these smart forms no longer have.
 */
class InvoicePaymentFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande liée à une facture ou un paiement';

    protected const BRANCH_KEY = 'administratif';

    protected const CATEGORY_PATH = ['Finance & Comptabilité'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['administratif']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'legal';

    private const TYPE_OPTIONS = [
        '1' => 'Question sur une facture reçue',
        '2' => 'Demande de paiement fournisseur',
        '3' => 'Autre',
    ];

    /**
     * @return array{reference: Question, type: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $reference = self::addQuestion($sectionId, __('Numéro de facture ou référence', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $type = self::addQuestion($sectionId, __('Type de demande', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $justificatif = self::addQuestion($sectionId, __('Justificatif (facture, bon de commande...)', 'configurationglpiauto'), QuestionTypeFile::class, false, 2);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$reference->getID() || !$type->getID() || !$justificatif->getID() || !$precisions->getID()) {
            return null;
        }

        return ['reference' => $reference, 'type' => $type];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <référence>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['reference']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
