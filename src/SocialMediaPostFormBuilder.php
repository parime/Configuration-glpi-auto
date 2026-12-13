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
use Glpi\Form\QuestionType\QuestionTypeCheckbox;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeLongText;

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Demande de
 * publication sur les réseaux sociaux" (Communication & Marketing / Réseaux Sociaux & Marketing),
 * replacing the plain Title+Description entry that used to live in `ServiceCatalogBuilder::SERVICES`
 * (now flagged `'smart' => true` there and skipped by that builder's own loop).
 *
 * A post can genuinely target several networks at once, so "réseaux" is a `QuestionTypeCheckbox`
 * (same `QuestionTypeSelectableExtraDataConfig` shape as any radio in this catalog, just multi-select)
 * rather than a radio: and the desired publication date is always relevant, no branch needed. Same
 * "all fields answered every time" shape as the pilot (`AbroadMissionFormBuilder`, issue #208),
 * computed title built the same way (`AnswerTagProvider::getTagForQuestion()` /
 * `FormTagProvider::getTagForForm()`, never hand-written `<span>` markup). Also adds the "Précisions
 * complémentaires" free-text field every class in this generalization wave adds, replacing the
 * generic Description these smart forms no longer have.
 */
class SocialMediaPostFormBuilder extends AbstractCatalogFormBuilder
{
    protected const FORM_NAME = 'Demande de publication sur les réseaux sociaux';

    protected const BRANCH_KEY = 'communication';

    protected const CATEGORY_PATH = ['Réseaux Sociaux & Marketing'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['communication']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'presentation';

    private const RESEAUX_OPTIONS = [
        '1' => 'LinkedIn',
        '2' => 'Facebook',
        '3' => 'Instagram',
        '4' => 'Autre',
    ];

    /**
     * @return array{reseaux: Question, datePublication: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $reseaux = self::addQuestion($sectionId, __('Réseau(x) concerné(s)', 'configurationglpiauto'), QuestionTypeCheckbox::class, true, 0, [
            'extra_data' => self::selectableExtraData(self::RESEAUX_OPTIONS),
        ]);

        $datePublication = self::addQuestion($sectionId, __('Date de publication souhaitée', 'configurationglpiauto'), QuestionTypeDateTime::class, true, 1, [
            'extra_data' => self::dateExtraData(),
        ]);

        $precisions = self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, 2);

        if (!$reseaux->getID() || !$datePublication->getID() || !$precisions->getID()) {
            return null;
        }

        return ['reseaux' => $reseaux, 'datePublication' => $datePublication];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        // "<Nom du formulaire> - <réseaux>"
        $titleValue = self::formTag($form)
            . ' - ' . self::answerTag($questions['reseaux']);

        self::saveTicketDestination($form, $itilCategoryId, $titleValue);
    }
}
