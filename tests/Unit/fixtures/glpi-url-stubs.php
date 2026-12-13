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
// Toolbox::isUrlSafe() avec une liste par défaut fictive qui, comme celle de GLPI 11, refuse
// un port explicite, et __() qui renvoie le texte source. Jamais chargées si GLPI est présent.
// Exclues de PHPStan (le vrai cœur GLPI sert à l'analyse).

if (!class_exists('Toolbox', false)) {
    final class Toolbox
    {
        /** @param list<string> $allowlist */
        public static function isUrlSafe(
            string $url,
            array $allowlist = ['~^(http|https|feed)://[a-z0-9.\-]+(/[^\s]*)?(\?[^\s]*)?$~i']
        ): bool {
            foreach ($allowlist as $regex) {
                if (preg_match($regex, $url) === 1) {
                    return true;
                }
            }

            return false;
        }
    }
}

if (!function_exists('__')) {
    function __(string $text, string $domain = 'glpi'): string
    {
        return $text;
    }
}
