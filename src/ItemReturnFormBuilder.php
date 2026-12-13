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
 * Part of generalizing issue #207's smart-form pattern to the full catalog (explicit maintainer
 * request) : "Retour ou SAV d'un article" (Achats & Logistique / Retours, SAV & Garanties), replacing
 * the plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES` (now
 * flagged `'smart' => true` there and skipped by that builder's own loop).
 *
 * No conditional branch : the return/SAV distinction is captured as a plain radio answer, not a
 * gate, because both cases route to the same team and need the same "which article" information -
 * there's no follow-up field that only makes sense for one of the two. Also carries the "Précisions
 * complémentaires" free-text field every class in this generalization batch adds last, replacing the
 * generic Description field these smart forms no longer have.
 *
 * **Second pass (advanced question types)** : "Article concerné" stays free ShortText : purchased
 * goods in this branch (achats/logistique, not IT) aren't backed by any GLPI itemtype this plugin
 * creates, so there's nothing real for a `QuestionTypeItem` to point at without guessing. What *is*
 * a clean, verified fit : `QuestionTypeFile` ("Photo du défaut ou preuve d'achat", optional) : a
 * return/SAV claim is exactly the "facture, bon de commande, photo du dommage" case this plugin's own
 * mandate calls out, and GLPI attaches any answered file straight to the ticket automatically
 * (`AbstractCommonITILFormDestination::setFilesInput()`, no extra destination config needed).
 * `RequestTypeField` pinned to `Ticket::DEMAND_TYPE` (`SPECIFIC_VALUE`, no question asked) : a
 * return/SAV process is a request to the supplier/vendor management team, not an incident.
 */
class ItemReturnFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = "Retour ou SAV d'un article";

    protected const BRANCH_KEY = 'achats';

    protected const CATEGORY_PATH = ['Retours, SAV & Garanties'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['achats']` already gave this branch's
    // other forms.
    protected const ILLUSTRATION = 'order-supplies';

    private const TYPE_OPTIONS = [
        '1' => 'Retour (non conforme ou erreur de commande)',
        '2' => 'SAV (panne sous garantie)',
    ];

    /**
     * @return array{article: Question, type: Question, precisions: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $article = self::addQuestion($sectionId, __('Article concerné', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);

        $type = self::addQuestion($sectionId, __('Type de demande', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(self::TYPE_OPTIONS),
        ]);

        $preuve = self::addQuestion($sectionId, __("Photo du défaut ou preuve d'achat", 'configurationglpiauto'), QuestionTypeFile::class, false, 2);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 3);

        if (!$article->getID() || !$type->getID() || !$preuve->getID() || !$precisions->getID()) {
            return null;
        }

        return ['article' => $article, 'type' => $type, 'precisions' => $precisions];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <article>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['article']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue, [
            RequestTypeField::getKey() => self::fixedRequestType(Ticket::DEMAND_TYPE),
        ]);
    }
}
