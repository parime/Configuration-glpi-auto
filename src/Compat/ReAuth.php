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

namespace GlpiPlugin\Configurationglpiauto\Compat;

/**
 * Issue #609 : confirmation du mot de passe avant une action sensible, propre à GLPI 12.
 *
 * GLPI 12 la demande pour les groupes, profils et utilisateurs (toutes les 15 minutes au plus) : sans
 * elle, `can()` répond non, même avec tous les droits, et l'écran annoncerait à tort un droit manquant
 * ou un groupe introuvable. GLPI 11 n'a pas ce mécanisme : rien n'est demandé.
 */
final class ReAuth
{
    private const METHOD = 'checkReAuthenticationOrRedirect';

    /**
     * Renvoie vers la confirmation du mot de passe si GLPI l'exige pour ce type d'objet, puis GLPI
     * reprend la demande en cours ; ne fait rien si elle a déjà eu lieu.
     *
     * @param class-string $itemtype
     */
    public static function confirmFor(string $itemtype): bool
    {
        $check = [$itemtype, self::METHOD];
        if (!is_callable($check)) {
            return false;
        }
        $check();

        return true;
    }
}
