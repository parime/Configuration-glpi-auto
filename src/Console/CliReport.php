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

namespace GlpiPlugin\Configurationglpiauto\Console;

use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Framework\ReferenceReport;
use InvalidArgumentException;

/**
 * Commandes console (issue #469) : logique pure, sans GLPI ni Symfony Console, partagée par les
 * commandes de `src/Console/` et testée dans `tests/Unit/`. Le nom de ce fichier ne finit pas par
 * « Command » : le chargeur de commandes de GLPI inclut chaque fichier `*Command.php` du plugin.
 */
final class CliReport
{
    public const FORMAT_TEXT = 'text';

    public const FORMAT_JSON = 'json';

    public const FAIL_ON_NONE = 'none';

    /** Rang de gravité : plus il est élevé, plus le constat est grave. */
    private const SEVERITY_RANK = [
        AuditFinding::SEVERITY_INFO     => 1,
        AuditFinding::SEVERITY_WARNING  => 2,
        AuditFinding::SEVERITY_CRITICAL => 3,
    ];

    /**
     * @throws InvalidArgumentException format inconnu : jamais un format deviné.
     */
    public static function format(?string $format): string
    {
        $format = strtolower(trim((string) $format));
        if ($format === '') {
            return self::FORMAT_TEXT;
        }
        if (!in_array($format, [self::FORMAT_TEXT, self::FORMAT_JSON], true)) {
            throw new InvalidArgumentException(sprintf('Format inconnu « %s » (attendu : text, json).', $format));
        }

        return $format;
    }

    /**
     * Liste de champs donnée en option (`--fields=a,b`) : `null` sans option (tous les champs).
     *
     * @param array<string, mixed> $knownFields champs connus (`Config::getDefaults()`)
     * @return ?list<string>
     * @throws InvalidArgumentException champ inconnu : il serait sinon ignoré sans le dire.
     */
    public static function fields(?string $option, array $knownFields): ?array
    {
        if ($option === null || trim($option) === '') {
            return null;
        }
        $fields = array_values(array_unique(array_filter(array_map('trim', explode(',', $option)), static fn (string $field): bool => $field !== '')));
        $unknown = array_diff($fields, array_keys($knownFields));
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Champ(s) inconnu(s) : %s.', implode(', ', $unknown)));
        }

        return $fields;
    }

    /**
     * Écarts de `BlueprintSerializer::diff()` en lignes affichables, triées par champ.
     *
     * @param array<string, array{current: mixed, snapshot: mixed}> $diff
     * @return list<array{field: string, current: string, blueprint: string}>
     */
    public static function diffRows(array $diff): array
    {
        ksort($diff);
        $rows = [];
        foreach ($diff as $field => $values) {
            $rows[] = [
                'field'     => (string) $field,
                'current'   => self::scalar($values['current']),
                'blueprint' => self::scalar($values['snapshot']),
            ];
        }

        return $rows;
    }

    /**
     * @param list<AuditFinding> $findings
     * @return list<array{check: string, domain: string, severity: string, title: string, description: string, recommendation: string, fixable: bool, unverifiable: bool, references: array{iso: list<string>, cis: list<string>, anssi: list<string>}}>
     */
    public static function findings(array $findings): array
    {
        $rows = [];
        foreach ($findings as $finding) {
            $rows[] = [
                'check'          => $finding->checkKey,
                'domain'         => $finding->domain,
                'severity'       => $finding->severity,
                'title'          => $finding->title,
                'description'    => $finding->description,
                'recommendation' => $finding->recommendation,
                'fixable'        => $finding->fixable,
                'unverifiable'   => $finding->unverifiable,
                // Issue #615 : numéros des mesures concernées dans chaque référentiel.
                'references'     => ReferenceReport::references($finding->checkKey),
            ];
        }

        return $rows;
    }

    /**
     * Nombre de constats par gravité (toutes les gravités présentes, même à zéro).
     *
     * @param list<AuditFinding> $findings
     * @return array<string, int>
     */
    public static function countBySeverity(array $findings): array
    {
        $counts = array_fill_keys(array_keys(self::SEVERITY_RANK), 0);
        foreach ($findings as $finding) {
            $counts[$finding->severity] = ($counts[$finding->severity] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Code de sortie de l'audit pour une chaîne d'intégration continue : 1 dès qu'un constat atteint
     * la gravité `$failOn`, 0 sinon ; `none` (défaut) rend toujours 0.
     *
     * @param list<AuditFinding> $findings
     * @throws InvalidArgumentException gravité inconnue.
     */
    public static function auditExitCode(array $findings, string $failOn): int
    {
        $failOn = strtolower(trim($failOn));
        if ($failOn === self::FAIL_ON_NONE || $failOn === '') {
            return 0;
        }
        if (!isset(self::SEVERITY_RANK[$failOn])) {
            throw new InvalidArgumentException(sprintf('Gravité inconnue « %s » (attendu : none, info, warning, critical).', $failOn));
        }
        foreach ($findings as $finding) {
            if ((self::SEVERITY_RANK[$finding->severity] ?? 0) >= self::SEVERITY_RANK[$failOn]) {
                return 1;
            }
        }

        return 0;
    }

    private static function scalar(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
