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

/**
 * One of the service-catalog upgrades generalizing issue #207's pattern to the full catalog (per
 * the plugin owner's explicit request to extend the six-service pilot everywhere) : "Signaler un
 * problème lié à la pause ou à la restauration" (Services Généraux & Vie au Travail / Pause &
 * Restauration), replacing the plain Title+Description entry that used to live in
 * `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by that
 * builder's own loop).
 *
 * Where and what's wrong are both always relevant, no branch needed : the radio narrows the report
 * to a known bucket (machine down / cleanliness / other) while staying just as informative whichever
 * option is picked, so no field needs hiding. Same "all fields answered every time" shape as the
 * pilot (`AbroadMissionFormBuilder`, issue #208), computed title built the same way
 * (`AnswerTagProvider::getTagForQuestion()` / `FormTagProvider::getTagForForm()`, never hand-written
 * `<span>` markup). Also adds the "Précisions complémentaires" free-text field every class in this
 * generalization wave adds, replacing the generic Description these smart forms no longer have.
 */
class BreakRoomFormBuilder extends AbstractLocationNatureFormBuilder
{
    protected const FORM_NAME = 'Signaler un problème lié à la pause ou à la restauration';

    protected const BRANCH_KEY = 'services_generaux';

    protected const CATEGORY_PATH = ['Pause & Restauration'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['services_generaux']` already gave
    // this branch's other forms.
    protected const ILLUSTRATION = 'inventory';

    protected const NATURE_OPTIONS = [
        '1' => 'Distributeur ou machine en panne',
        '2' => "Propreté de l'espace",
        '3' => 'Autre',
    ];

    protected function locationLabel(): string
    {
        return __('Espace concerné', 'configurationglpiauto');
    }
}
