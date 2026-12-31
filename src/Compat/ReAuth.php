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

use CommonDBTM;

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

    /**
     * Droit de lire un objet cité sans rien changer à cet objet ni donner de droit (groupe d'un
     * matériel importé) : seul le mot de passe non confirmé est toléré, comme dans les listes des
     * fiches de GLPI. GLPI 12 signale ce cas par le quatrième argument de can(), absent de GLPI 11.
     */
    public static function canRead(CommonDBTM $item, int $id): bool
    {
        $input = null;

        return self::allows($item, $id, READ, $input);
    }

    /**
     * Droit de créer un objet, pour un aperçu : comme canRead(), le mot de passe à confirmer n'est
     * pas annoncé comme un droit manquant. La création elle-même passe par confirmFor() puis can().
     *
     * @param array<string, mixed> $input
     */
    public static function canCreate(CommonDBTM $item, array $input): bool
    {
        return self::allows($item, -1, CREATE, $input);
    }

    /** @param array<string, mixed>|null $input */
    private static function allows(CommonDBTM $item, int $id, int $right, ?array $input): bool
    {
        // GLPI 12 n'accepte que null à l'appel, puis y écrit un booléen.
        $confirmationNeeded = null;
        $arguments = [$id, $right, &$input, &$confirmationNeeded];

        return (bool) call_user_func_array([$item, 'can'], $arguments) || self::isTrue($confirmationNeeded);
    }

    private static function isTrue(?bool $value): bool
    {
        return $value === true;
    }
}
