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

namespace GlpiPlugin\Configurationglpiauto\Import;

use GlpiPlugin\Configurationglpiauto\CsvCell;

/**
 * Issues #583 et #609 : ce que partagent les pages d'import d'un tableau : lecture du fichier envoyé
 * ou du texte collé (taille bornée, UTF-8) et envoi d'un fichier CSV neutralisé.
 */
final class CsvForm
{
    /**
     * Contenu du tableau : le fichier envoyé l'emporte sur le texte collé.
     *
     * @param mixed $file Entrée de $_FILES, ou null.
     * @return array{content: string, error: bool} `error` : fichier refusé ou contenu trop gros.
     */
    public static function read(mixed $file, string $pasted, int $maxBytes): array
    {
        $content = $pasted;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $path = (string) ($file['tmp_name'] ?? '');
            if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($path) || (int) filesize($path) > $maxBytes) {
                return ['content' => '', 'error' => true];
            }
            $content = (string) file_get_contents($path);
        }
        if (strlen($content) > $maxBytes || self::isNotText($content)) {
            return ['content' => '', 'error' => true];
        }

        // Fichier de tableur souvent en Windows-1252 : réaffiché et renvoyé en UTF-8. Fins de ligne
        // unifiées : le navigateur les réécrit, et l'aperçu ne correspondrait plus à l'import.
        return ['content' => str_replace(["\r\n", "\r"], "\n", CsvReader::toUtf8($content)), 'error' => false];
    }

    /**
     * Classeur (Excel, LibreOffice), image ou PDF envoyé à la place d'un CSV : lu comme du texte, il
     * donnerait des centaines de lignes illisibles.
     */
    private static function isNotText(string $content): bool
    {
        return preg_match('/^(PK\x03\x04|\xD0\xCF\x11\xE0|%PDF)/', $content) === 1 || str_contains(CsvReader::toUtf8($content), "\0");
    }

    /**
     * Lignes refusées d'un aperçu, avec une colonne « erreur » en plus, à corriger puis à réimporter.
     *
     * @param list<string> $header
     * @param list<array<string, mixed>> $rows lignes avec leurs `values`, `errors` et `messages`
     * @return list<list<string>>
     */
    public static function refusedRows(array $header, array $rows): array
    {
        $lines = [array_merge($header, [__('Erreur', 'configurationglpiauto')])];
        foreach ($rows as $row) {
            if ($row['errors'] !== []) {
                $lines[] = array_merge($row['values'], [implode(' ', $row['messages'])]);
            }
        }

        return $lines;
    }

    /**
     * Lignes au format CSV des tableurs français : séparateur « ; », marque UTF-8, cellules neutralisées.
     *
     * @param list<array<array-key, mixed>> $lines
     */
    public static function toCsv(array $lines): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($out, CsvCell::neutralizeRow($line), ';', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * Envoie le fichier CSV au navigateur ; la page s'arrête ensuite d'elle-même (exit).
     *
     * @param list<array<array-key, mixed>> $lines
     */
    public static function send(string $filename, array $lines): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        file_put_contents('php://output', self::toCsv($lines));
    }
}
