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

declare(strict_types=1);

namespace GlpiPlugin\Configurationglpiauto\Install;

use ProfileRight;

/**
 * Plugin rights when they are created (issue #563, rule of glpi-plugin-template): granted to the
 * profile with id 4 (the Super-Admin shipped with GLPI, even renamed) and to the installer's
 * active profile, session included so the menu shows without logging in again. Other profiles stay
 * at 0. A right that already exists is never rewritten: an update keeps the settings made in
 * Administration > Profiles, including a deliberately restricted Super-Admin.
 */
final class InitialRights
{
    /** Super-Admin profile shipped with GLPI. */
    public const SUPER_ADMIN_PROFILE = 4;

    /**
     * Profiles that receive a right when it is created: Super-Admin and the active profile, if they exist.
     *
     * @return list<int>
     */
    public static function profiles(): array
    {
        $candidates = [self::SUPER_ADMIN_PROFILE, (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)];
        $profiles = [];
        foreach (array_unique($candidates) as $id) {
            if ($id > 0 && countElementsInTable('glpi_profiles', ['id' => $id]) > 0) {
                $profiles[] = $id;
            }
        }

        return $profiles;
    }

    /** Grants $value for $right to the profiles of profiles(), session included. */
    public static function grant(string $right, int $value): void
    {
        $activeProfile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        foreach (self::profiles() as $id) {
            ProfileRight::updateProfileRights($id, [$right => $value]);
            if ($id === $activeProfile) {
                $_SESSION['glpiactiveprofile'][$right] = $value;
            }
        }
    }
}
