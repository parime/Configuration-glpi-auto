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

// Doublures minimales du cœur GLPI 11 pour les tests unitaires de Compat\Http (sans GLPI) :
// Toolbox::isUrlSafe() avec une liste fictive qui refuse un port explicite, comme la liste par
// défaut de GLPI 11, et __() qui renvoie le texte source. Jamais chargées si GLPI est présent.
// Exclues de PHPStan (le vrai cœur GLPI sert à l'analyse).

if (!class_exists('Toolbox', false)) {
    final class Toolbox
    {
        public static function isUrlSafe(string $url): bool
        {
            return preg_match('~^https?://[a-z0-9.\-]+(/[^\s]*)?(\?[^\s]*)?$~i', $url) === 1;
        }
    }
}

if (!function_exists('__')) {
    function __(string $text, string $domain = 'glpi'): string
    {
        return $text;
    }
}
