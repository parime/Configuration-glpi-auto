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

namespace GlpiPlugin\Configurationglpiauto;

/**
 * Cellules des fichiers CSV produits par le plugin : point de passage unique, appliqué à toutes
 * les cellules de chaque ligne écrite (en-têtes compris).
 *
 * Un tableur exécute comme une formule une cellule qui commence par = + - @, une tabulation ou un
 * retour chariot (recommandation OWASP « CSV Injection ») : une telle valeur est préfixée d'une
 * apostrophe et s'affiche alors comme du texte. Les nombres (entiers, décimaux, signés) restent
 * tels quels. GLPI 11 n'offre pas d'équivalent pour fputcsv() (son SpreadsheetValueBinder ne
 * concerne que PhpSpreadsheet).
 *
 * Convention commune (règle Semgrep de parime/glpi-plugin-security) : chaque fputcsv() reçoit
 * directement `CsvCell::neutralizeRow(...)`.
 */
final class CsvCell
{
    /** Premiers caractères qu'un tableur interprète comme le début d'une formule. */
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    public static function neutralizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        $text = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
        if ($text === '' || preg_match('/^[+-]?\d+(?:[.,]\d+)?$/', $text) === 1) {
            return $text;
        }

        return in_array($text[0], self::FORMULA_PREFIXES, true) ? "'" . $text : $text;
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array<array-key, string>
     */
    public static function neutralizeRow(array $row): array
    {
        return array_map(self::neutralizeCell(...), $row);
    }
}
