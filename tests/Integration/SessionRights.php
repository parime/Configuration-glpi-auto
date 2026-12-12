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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

/**
 * Issue #531 : relit depuis la base les droits du profil actif de la session de test.
 *
 * Les types d'objets personnalisés (Véhicule, Local, Sécurité physique...) créés par un test
 * accordent leurs droits aux profils en base, mais la session ouverte au début de la suite garde
 * les droits lus à la connexion : comme un utilisateur réel, elle ne les voit qu'après s'être
 * reconnectée. Depuis glpi-project/glpi#26639 (GLPI 11.0.x), une réponse à une question « Objet
 * GLPI » n'est acceptée que si l'objet figure dans la liste que l'utilisateur peut voir : sans ce
 * rechargement, la soumission est refusée (« Item not found »).
 */
final class SessionRights
{
    public static function reload(): void
    {
        \Session::changeProfile((int) $_SESSION['glpiactiveprofile']['id']);
    }

    /**
     * Issue #531 : donne à un utilisateur de test le profil actif de la session (Super-Admin) sur
     * l'entité racine, récursivement. Depuis glpi-project/glpi#26375 (GLPI 11.0.x), un technicien
     * n'est attribué à un ticket que s'il a le droit de s'en voir attribuer dans son entité, comme
     * dans la liste des techniciens du formulaire : sinon GLPI l'écarte sans erreur.
     */
    public static function grantActiveProfile(int $usersId): void
    {
        (new \Profile_User())->add([
            'users_id'     => $usersId,
            'profiles_id'  => (int) $_SESSION['glpiactiveprofile']['id'],
            'entities_id'  => 0,
            'is_recursive' => 1,
        ]);
    }
}
