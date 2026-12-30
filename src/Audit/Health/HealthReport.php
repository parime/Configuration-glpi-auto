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

namespace GlpiPlugin\Configurationglpiauto\Audit\Health;

use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;

/**
 * Issue #605 : ce qui est commun aux deux contrôles « Actions automatiques » (CronHealth) et « File
 * des notifications » (QueueHealth) : lignes de la section, exceptions justifiées et constats.
 *
 * @phpstan-type Row array{key: string, icon: string, label: string, status: string, value: string, title: string, description: string, advice: string, links: array<string, string>, exception: string}
 */
final class HealthReport
{
    private const ICONS = [
        'cron_disabled'   => 'ti-player-pause',
        'cron_never_run'  => 'ti-player-play',
        'cron_late'       => 'ti-clock-exclamation',
        'cron_stuck'      => 'ti-hourglass-high',
        'cron_failures'   => 'ti-alert-triangle',
        'cron_mode'       => 'ti-terminal-2',
        'queue_pending'   => 'ti-mail-forward',
        'queue_oldest'    => 'ti-mail-pause',
        'queue_abandoned' => 'ti-mail-off',
    ];

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'cron_disabled'   => __('Actions indispensables activées', 'configurationglpiauto'),
            'cron_never_run'  => __('Actions indispensables déjà lancées', 'configurationglpiauto'),
            'cron_late'       => __('Actions indispensables à l\'heure', 'configurationglpiauto'),
            'cron_stuck'      => __('Aucune action bloquée en cours', 'configurationglpiauto'),
            'cron_failures'   => __('Aucune action en échec', 'configurationglpiauto'),
            'cron_mode'       => __('Actions indispensables lancées par le serveur (mode CLI)', 'configurationglpiauto'),
            'queue_pending'   => __('Volume des notifications en attente', 'configurationglpiauto'),
            'queue_oldest'    => __('Ancienneté des notifications en attente', 'configurationglpiauto'),
            'queue_abandoned' => __('Envois abandonnés', 'configurationglpiauto'),
        ];
    }

    /** @return array<string, string> */
    public static function exceptions(): array
    {
        return HealthRules::exceptions(Config::getConfig()->fields['audit_health_exceptions'] ?? '');
    }

    /**
     * Ligne d'un contrôle. Une exception justifiée ramène un écart à une simple information.
     *
     * @param array{value?: string, title?: string, description?: string, advice?: string, links?: array<string, string>} $texts
     * @return Row
     */
    public static function row(string $key, string $status, array $texts = []): array
    {
        return self::build($key, self::ICONS[$key], self::labels()[$key], self::exceptions()[$key] ?? '', $status, $texts);
    }

    /**
     * Ligne d'une section d'audit, commune à la santé de GLPI et à la base de données (#607, #613).
     *
     * @param array{value?: string, title?: string, description?: string, advice?: string, links?: array<string, string>} $texts
     * @return Row
     */
    public static function build(string $key, string $icon, string $label, string $exception, string $status, array $texts): array
    {
        if (!in_array($status, [ExposureRules::STATUS_WARNING, ExposureRules::STATUS_CRITICAL], true)) {
            $exception = '';
        } elseif ($exception !== '') {
            $status = ExposureRules::STATUS_INFO;
        }

        return [
            'key'         => $key,
            'icon'        => $icon,
            'label'       => $label,
            'status'      => $status,
            'value'       => $texts['value'] ?? '',
            'title'       => $texts['title'] ?? '',
            'description' => $texts['description'] ?? '',
            'advice'      => $texts['advice'] ?? '',
            'links'       => $texts['links'] ?? [],
            'exception'   => $exception,
        ];
    }

    /**
     * Un constat par écart, et un seul pour tout ce qui n'a pas pu être vérifié.
     *
     * @param list<Row> $rows
     * @return list<AuditFinding>
     */
    public static function findings(array $rows, string $checkKey, string $domain, ?string $settingsUrl = null): array
    {
        $findings = [];
        $unverifiable = [];
        foreach ($rows as $row) {
            if (in_array($row['status'], [ExposureRules::STATUS_OK, HealthRules::STATUS_NOT_APPLICABLE], true)) {
                continue;
            }
            if ($row['status'] === ExposureRules::STATUS_UNVERIFIABLE) {
                $unverifiable[] = $row;
                continue;
            }
            $findings[] = new AuditFinding(
                checkKey: $checkKey,
                domain: $domain,
                severity: $row['status'],
                title: $row['title'],
                description: trim($row['description'] . ($row['exception'] === '' ? '' : ' ' . sprintf(__('Exception acceptée : %s', 'configurationglpiauto'), $row['exception']))),
                recommendation: $row['advice'],
                links: $row['links']
            );
        }
        if ($unverifiable !== []) {
            $findings[] = new AuditFinding(
                checkKey: $checkKey,
                domain: $domain,
                severity: AuditFinding::SEVERITY_INFO,
                title: sprintf(__('Non vérifiable : %s', 'configurationglpiauto'), implode(', ', array_column($unverifiable, 'label'))),
                description: implode(' ', array_unique(array_column($unverifiable, 'description'))),
                recommendation: implode(' ', array_unique(array_column($unverifiable, 'advice'))),
                links: array_merge([__('Réglages de ce contrôle', 'configurationglpiauto') => $settingsUrl ?? self::settingsUrl()], ...array_column($unverifiable, 'links')),
                unverifiable: true
            );
        }

        return $findings;
    }

    public static function settingsUrl(): string
    {
        return ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-health-settings';
    }

    /**
     * Données de la section « Actions automatiques et notifications » de la page d'audit.
     *
     * @return array{rows: list<Row>, disabled: array<int, string>, settings_url: string}
     */
    public static function view(): array
    {
        return [
            'rows'         => array_merge(CronHealth::rows(), QueueHealth::rows()),
            'disabled'     => CronHealth::reenableable(),
            'settings_url' => self::settingsUrl(),
        ];
    }
}
