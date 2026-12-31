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

namespace GlpiPlugin\Configurationglpiauto\Team;

use CommonDBTM;

/**
 * Issue #337 : choix d'une personne de montrer ses badges à son équipe. Sans ligne, rien n'est montré ;
 * retirer son accord supprime la ligne. C'est la seule donnée personnelle enregistrée par les badges.
 */
final class BadgeShare
{
    public const TABLE = 'glpi_plugin_configurationglpiauto_badgeshares';

    public static function isShared(int $userId): bool
    {
        return $userId > 0 && countElementsInTable(self::TABLE, ['users_id' => $userId]) > 0;
    }

    public static function set(int $userId, bool $shared): void
    {
        global $DB;

        if ($userId <= 0) {
            return;
        }
        if ($shared) {
            $DB->updateOrInsert(self::TABLE, ['date_creation' => date('Y-m-d H:i:s')], ['users_id' => $userId]);
        } else {
            $DB->delete(self::TABLE, ['users_id' => $userId]);
        }
    }

    public static function userPurged(CommonDBTM $item): void
    {
        self::set((int) $item->getID(), false);
    }
}
