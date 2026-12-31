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
 * Bilan du dernier « Terminer » de l'assistant, gardé dans la session le temps d'être affiché une fois
 * sur la page de retour (front/wizard.php).
 */
final class WizardResult
{
    private const SESSION_KEY = 'plugin_configurationglpiauto_wizard_result';

    /**
     * Garde le bilan. Les « Élément modifié » que GLPI a empilés pendant l'application, un par objet
     * touché, sont retirés : ils couvraient la page. Ses avertissements et ses erreurs restent.
     *
     * @param list<string> $lines
     */
    public static function store(array $lines): void
    {
        unset($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO]);
        $_SESSION[self::SESSION_KEY] = $lines;
    }

    /**
     * Lignes du bilan, retirées de la session : elles ne s'affichent qu'une fois.
     *
     * @return list<string>
     */
    public static function take(): array
    {
        $lines = $_SESSION[self::SESSION_KEY] ?? [];
        unset($_SESSION[self::SESSION_KEY]);

        return is_array($lines) ? array_values(array_filter($lines, 'is_string')) : [];
    }
}
