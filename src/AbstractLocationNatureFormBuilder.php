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
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeShortText;

/**
 * Formulaire « où et quoi » du catalogue (#529) : lieu en texte libre, nature du problème à choix
 * unique (`NATURE_OPTIONS`), précisions facultatives, et titre de ticket « <nom du formulaire> -
 * <lieu> ». Mêmes questions, mêmes rangs et même destination que les quatre builders qui les
 * recopiaient (électricité, chauffage et climatisation, pause et restauration, fuite d'eau) : chacun
 * ne garde que son nom, sa catégorie, ses options et le libellé de sa question de lieu.
 */
abstract class AbstractLocationNatureFormBuilder extends AbstractCatalogFormBuilder
{
    /** @var array<int|string, string> options de la question « Nature du problème », par valeur */
    protected const NATURE_OPTIONS = [];

    /** Libellé traduit de la question de lieu. */
    abstract protected function locationLabel(): string;

    /**
     * @return array{localisation: Question, nature: Question}|null
     */
    protected function addQuestions(Form $form, Config $config): ?array
    {
        $sectionId = self::renameRequestSection($form);
        if ($sectionId === null) {
            return null;
        }

        $localisation = self::addQuestion($sectionId, $this->locationLabel(), QuestionTypeShortText::class, true, 0);

        $nature = self::addQuestion($sectionId, __('Nature du problème', 'configurationglpiauto'), QuestionTypeRadio::class, true, 1, [
            'extra_data' => self::selectableExtraData(static::NATURE_OPTIONS),
        ]);

        $precisions = self::addPrecisionsQuestion($sectionId, 2);

        if (!self::allCreated($localisation, $nature, $precisions)) {
            return null;
        }

        return ['localisation' => $localisation, 'nature' => $nature];
    }

    protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void
    {
        self::saveDestinationTitledBy($form, $itilCategoryId, $questions['localisation']);
    }
}
