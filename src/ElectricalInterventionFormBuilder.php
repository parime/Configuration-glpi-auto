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
 * One of the service-catalog upgrades generalizing issue #207's pattern (pioneered by
 * `AccessBadgeFormBuilder`/`MeetingRoomFormBuilder`/`VpnAccessFormBuilder`) to the rest of the
 * catalog per explicit maintainer request : "Demande d'intervention électricité" (Bâtiment & Moyens
 * Généraux / Électricité & Éclairage), replacing the plain Title+Description entry that used to
 * live in `ServiceCatalogBuilder::SERVICES` (now flagged `'smart' => true` there and skipped by
 * that builder's own loop).
 *
 * Same shape as `HeatingClimateFormBuilder` : where and what, no conditional branch since the four
 * electrical outcomes (power cut, faulty outlet/switch, faulty lighting, other) don't need
 * different follow-up questions from each other. Every smart form in this generalization also gets
 * a final free-text "Précisions complémentaires" question as an escape hatch, replacing the generic
 * Description field these forms no longer have.
 *
 * Computed title only references the always-visible `localisation` answer - "<form name> -
 * <localisation>", tag-built via `AnswerTagProvider`/`FormTagProvider`, never hand-written markup.
 */
class ElectricalInterventionFormBuilder extends AbstractLocationNatureFormBuilder
{
    protected const FORM_NAME = "Demande d'intervention électricité";

    protected const BRANCH_KEY = 'batiment';

    protected const CATEGORY_PATH = ['Électricité & Éclairage'];

    // Same icon `ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS['batiment']` already gave this
    // branch's other forms.
    protected const ILLUSTRATION = 'building';

    protected const NATURE_OPTIONS = [
        '1' => 'Coupure de courant',
        '2' => 'Prise ou interrupteur défectueux',
        '3' => 'Éclairage défectueux',
        '4' => 'Autre',
    ];

    protected function locationLabel(): string
    {
        return __('Localisation précise', 'configurationglpiauto');
    }
}
