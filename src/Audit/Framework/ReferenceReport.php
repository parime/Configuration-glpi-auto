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

namespace GlpiPlugin\Configurationglpiauto\Audit\Framework;

use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomCheckRules;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomChecks;
use GlpiPlugin\Configurationglpiauto\Audit\HardeningScore;
use GlpiPlugin\Configurationglpiauto\CsvCell;

/**
 * Issue #615 : résultat de l'audit vu par mesure d'un référentiel (page d'audit, fichiers CSV et
 * JSON). Indicatif : un contrôle sans constat ne prouve pas la conformité à une mesure.
 *
 * @phpstan-import-type References from AuditReferences
 * @phpstan-type Measure array{framework: string, number: string, short: string, label: string, status: string, open: int, checks: list<array{key: string, label: string, status: string, open: int}>}
 */
final class ReferenceReport
{
    /** Contrôle réussi dans la note, mais qui signale quand même un constat d'information. */
    public const STATUS_INFO = 'info';

    /** Du plus grave au moins grave : la mesure prend l'état de son contrôle le plus grave. */
    private const ORDER = [
        HardeningScore::STATUS_CRITICAL, HardeningScore::STATUS_WARNING, HardeningScore::STATUS_UNVERIFIABLE,
        self::STATUS_INFO, HardeningScore::STATUS_OK, HardeningScore::STATUS_NOT_APPLICABLE,
    ];

    /** @return References références d'un contrôle livré ou personnalisé */
    public static function references(string $checkKey): array
    {
        return CustomCheckRules::isKey($checkKey)
            ? CustomChecks::references($checkKey)
            : AuditReferences::for($checkKey);
    }

    /** Référentiel demandé dans l'adresse, ou vide (tous). */
    public static function framework(mixed $value): string
    {
        return is_string($value) && isset(AuditReferences::NONE[$value]) ? $value : '';
    }

    /**
     * Constats rattachés au référentiel demandé (tous les constats sans filtre).
     *
     * @param list<AuditFinding> $findings
     * @return list<AuditFinding>
     */
    public static function filter(array $findings, string $framework): array
    {
        return $framework === '' ? $findings : array_values(array_filter(
            $findings,
            static fn (AuditFinding $finding): bool => self::references($finding->checkKey)[$framework] !== []
        ));
    }

    /**
     * Mesures couvertes par au moins un contrôle, avec leur état et leurs constats ouverts.
     *
     * @param array<string, string> $statuses état de chaque contrôle
     * @param list<AuditFinding>    $findings
     * @return list<Measure>
     */
    public static function measures(array $statuses, array $findings, string $framework = ''): array
    {
        $open = array_count_values(array_map(static fn (AuditFinding $finding): string => $finding->checkKey, $findings));
        $measures = [];
        foreach ($statuses as $key => $status) {
            $key = (string) $key;
            foreach (self::references($key) as $source => $numbers) {
                foreach ($framework === '' || $framework === $source ? $numbers : [] as $number) {
                    $measures[$source][$number][] = [
                        'key'    => $key,
                        'label'  => AuditControlCatalog::label($key),
                        'status' => self::status($status, $open[$key] ?? 0),
                        'open'   => $open[$key] ?? 0,
                    ];
                }
            }
        }

        $rows = [];
        foreach (array_keys(AuditReferences::NONE) as $source) {
            $numbers = $measures[$source] ?? [];
            uksort($numbers, static fn (int|string $a, int|string $b): int => strnatcmp((string) $a, (string) $b));
            foreach ($numbers as $number => $checks) {
                $present = array_column($checks, 'status');
                $rows[] = [
                    'framework' => $source,
                    'number'    => (string) $number,
                    'short'     => AuditReferences::short($source, (string) $number),
                    'label'     => FrameworkLabels::measure($source, (string) $number),
                    'status'    => array_values(array_intersect(self::ORDER, $present))[0] ?? HardeningScore::STATUS_UNVERIFIABLE,
                    'open'      => array_sum(array_column($checks, 'open')),
                    'checks'    => $checks,
                ];
            }
        }

        return $rows;
    }

    /**
     * Données de la section « Correspondance avec les référentiels » de la page d'audit.
     *
     * @param array<string, string> $statuses
     * @param list<AuditFinding>    $findings
     * @return array<string, mixed>
     */
    public static function view(array $statuses, array $findings, string $framework, string $url): array
    {
        $badges = [];
        foreach (array_keys($statuses) as $key) {
            $badges[$key] = AuditReferences::shorts(self::references((string) $key));
        }

        return [
            'framework'  => $framework,
            'frameworks' => FrameworkLabels::frameworks(),
            'sources'    => AuditReferences::SOURCES,
            'measures'   => self::measures($statuses, $findings, $framework),
            'badges'     => $badges,
            'url'        => $url,
            'export_url' => $url . '?' . ($framework === '' ? '' : 'framework=' . $framework . '&') . 'export=',
        ];
    }

    /**
     * Fichier JSON : note, contrôles avec leurs références, mesures. Les constats y sont résumés par
     * leur titre, comme dans le rapport par e-mail.
     *
     * @param array{score: ?int, statuses: array<string, string>, findings: list<AuditFinding>} $evaluation
     */
    public static function json(array $evaluation, string $framework = ''): string
    {
        $titles = self::titles($evaluation['findings']);
        $checks = [];
        foreach ($evaluation['statuses'] as $key => $status) {
            $references = self::references((string) $key);
            if ($framework !== '' && $references[$framework] === []) {
                continue;
            }
            $checks[] = [
                'check'      => (string) $key,
                'label'      => AuditControlCatalog::label((string) $key),
                'status'     => self::status($status, count($titles[$key] ?? [])),
                'findings'   => $titles[$key] ?? [],
                'references' => $references,
            ];
        }

        return json_encode([
            'date'     => date('Y-m-d H:i:s'),
            'score'    => $evaluation['score'],
            'notice'   => self::notice(),
            'sources'  => AuditReferences::SOURCES,
            'checks'   => $checks,
            'measures' => array_map(
                static fn (array $measure): array => ['checks' => array_column($measure['checks'], 'key')] + $measure,
                self::measures($evaluation['statuses'], $evaluation['findings'], $framework)
            ),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * Fichier CSV : une ligne par mesure et par contrôle, puis (sans filtre) les contrôles sans
     * correspondance. Cellules neutralisées contre les formules (CsvCell).
     *
     * @param array{score: ?int, statuses: array<string, string>, findings: list<AuditFinding>} $evaluation
     */
    public static function csv(array $evaluation, string $framework = ''): string
    {
        $titles = self::titles($evaluation['findings']);
        $names  = FrameworkLabels::frameworks();
        $states = self::statusLabels();
        $rows   = [[
            __('Référentiel', 'configurationglpiauto'),
            __('Mesure', 'configurationglpiauto'),
            __('Intitulé rédigé par le projet', 'configurationglpiauto'),
            __('Contrôle', 'configurationglpiauto'),
            __('État', 'configurationglpiauto'),
            __('Constat', 'configurationglpiauto'),
        ]];
        foreach (self::measures($evaluation['statuses'], $evaluation['findings'], $framework) as $measure) {
            foreach ($measure['checks'] as $check) {
                $rows[] = [
                    $names[$measure['framework']], $measure['short'], $measure['label'], $check['label'],
                    $states[$check['status']] ?? $check['status'], implode(' | ', $titles[$check['key']] ?? []),
                ];
            }
        }
        foreach ($framework === '' ? $evaluation['statuses'] : [] as $key => $status) {
            if (self::references((string) $key) === AuditReferences::NONE) {
                $status = self::status($status, count($titles[$key] ?? []));
                $rows[] = [
                    '', '', '', AuditControlCatalog::label((string) $key),
                    $states[$status] ?? $status, implode(' | ', $titles[$key] ?? []),
                ];
            }
        }

        $handle = fopen('php://temp', 'w+');
        if ($handle === false) {
            return '';
        }
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($handle, CsvCell::neutralizeRow($row), ';', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** « Aucun constat » ne se dit que d'un contrôle qui n'a rien signalé, même pour information. */
    private static function status(string $status, int $open): string
    {
        return $status === HardeningScore::STATUS_OK && $open > 0 ? self::STATUS_INFO : $status;
    }

    public static function notice(): string
    {
        return __('Correspondances indicatives, établies par le projet : elles aident à préparer une revue et ne prouvent pas une conformité.', 'configurationglpiauto');
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            HardeningScore::STATUS_OK             => __('Aucun constat', 'configurationglpiauto'),
            self::STATUS_INFO                     => __('Information', 'configurationglpiauto'),
            HardeningScore::STATUS_WARNING        => __('À surveiller', 'configurationglpiauto'),
            HardeningScore::STATUS_CRITICAL       => __('Critique', 'configurationglpiauto'),
            HardeningScore::STATUS_UNVERIFIABLE   => __('Non vérifiable', 'configurationglpiauto'),
            HardeningScore::STATUS_NOT_APPLICABLE => __('Sans objet', 'configurationglpiauto'),
        ];
    }

    /**
     * @param list<AuditFinding> $findings
     * @return array<string, list<string>>
     */
    private static function titles(array $findings): array
    {
        $titles = [];
        foreach ($findings as $finding) {
            $titles[$finding->checkKey][] = $finding->title;
        }

        return $titles;
    }
}
