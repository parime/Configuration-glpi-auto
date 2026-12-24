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

namespace GlpiPlugin\Configurationglpiauto\Audit;

/**
 * Issue #579 : traduction d'une chaîne lue directement dans un fichier .mo de GLPI, sans charger tout
 * le catalogue (une soixantaine de langues de plus d'un mégaoctet chacune). Le journal des
 * événements garde chaque message dans la langue du navigateur de la personne qui s'est connectée :
 * pour le relire, il faut la forme de ce message dans toutes les langues de GLPI.
 *
 * Recherche dichotomique dans la table des chaînes d'origine, triée par msgfmt ; un fichier illisible
 * ou mal formé donne simplement « pas de traduction ».
 */
final class MoLookup
{
    private const MAGIC_LE = 0x950412de;
    private const MAGIC_BE = 0xde120495;

    /**
     * @param list<string> $msgids
     * @return array<string, string> traduction de chaque chaîne trouvée (non vide)
     */
    public static function find(string $file, array $msgids): array
    {
        $handle = is_file($file) && is_readable($file) ? fopen($file, 'rb') : false;
        if ($handle === false) {
            return [];
        }

        try {
            return self::search($handle, $msgids);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource     $handle
     * @param list<string> $msgids
     * @return array<string, string>
     */
    private static function search($handle, array $msgids): array
    {
        $header = fread($handle, 20);
        if (!is_string($header) || strlen($header) < 20) {
            return [];
        }
        $magic = unpack('V', substr($header, 0, 4));
        $format = match (is_array($magic) ? $magic[1] : 0) {
            self::MAGIC_LE => 'V',
            self::MAGIC_BE => 'N',
            default        => null,
        };
        if ($format === null) {
            return [];
        }
        $values = unpack($format . '5', $header);
        if (!is_array($values)) {
            return [];
        }
        [, , $count, $originals, $translations] = array_values($values);

        $found = [];
        foreach ($msgids as $msgid) {
            $low = 0;
            $high = (int) $count - 1;
            while ($low <= $high) {
                $middle = intdiv($low + $high, 2);
                $original = self::stringAt($handle, $format, (int) $originals + $middle * 8);
                if ($original === null) {
                    break;
                }
                $comparison = strcmp($original, $msgid);
                if ($comparison === 0) {
                    $translation = self::stringAt($handle, $format, (int) $translations + $middle * 8);
                    if ($translation !== null && $translation !== '') {
                        $found[$msgid] = $translation;
                    }
                    break;
                }
                if ($comparison < 0) {
                    $low = $middle + 1;
                } else {
                    $high = $middle - 1;
                }
            }
        }

        return $found;
    }

    /**
     * @param resource $handle
     */
    private static function stringAt($handle, string $format, int $entry): ?string
    {
        if (fseek($handle, $entry) !== 0) {
            return null;
        }
        $raw = fread($handle, 8);
        if (!is_string($raw) || strlen($raw) < 8) {
            return null;
        }
        $pointer = unpack($format . '2', $raw);
        if (!is_array($pointer)) {
            return null;
        }
        [$length, $offset] = array_values($pointer);
        if ($length === 0) {
            return '';
        }
        if ($length > 65536 || fseek($handle, (int) $offset) !== 0) {
            return null;
        }
        $value = fread($handle, (int) $length);

        return is_string($value) && strlen($value) === $length ? $value : null;
    }
}
