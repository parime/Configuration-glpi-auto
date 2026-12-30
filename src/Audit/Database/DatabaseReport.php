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

namespace GlpiPlugin\Configurationglpiauto\Audit\Database;

use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;

/**
 * Issues #607 et #613 : section « Base de données » de la page d'audit, commune aux contrôles « État
 * de la base de données » (DatabaseState) et « Conservation des journaux et taille de la base »
 * (DatabaseRetention) : libellés, réglages et exceptions justifiées.
 *
 * @phpstan-import-type Row from HealthReport
 */
final class DatabaseReport
{
    /** Réglages numériques : colonne => [valeur par défaut, maximum]. 0 : contrôle désactivé. */
    public const SETTINGS = [
        'audit_db_autoincrement'    => [DatabaseRules::DEFAULT_AUTO_INCREMENT, DatabaseRules::MAX_AUTO_INCREMENT],
        'audit_db_big_table'        => [DatabaseRules::DEFAULT_BIG_TABLE, DatabaseRules::MAX_BIG_TABLE],
        'audit_retention_min'       => [DatabaseRules::DEFAULT_MIN, DatabaseRules::MAX_MONTHS],
        'audit_retention_min_other' => [DatabaseRules::DEFAULT_MIN_OTHER, DatabaseRules::MAX_MONTHS],
        'audit_retention_max'       => [DatabaseRules::DEFAULT_MAX, DatabaseRules::MAX_MONTHS],
    ];

    private const ICONS = [
        'db_version'         => 'ti-database',
        'db_support'         => 'ti-calendar-off',
        'db_innodb'          => 'ti-engine',
        'db_row_format'      => 'ti-layout-rows',
        'db_timestamps'      => 'ti-clock',
        'db_utf8mb4'         => 'ti-language',
        'db_unsigned'        => 'ti-key',
        'db_primary_key'     => 'ti-id',
        'db_auto_increment'  => 'ti-number',
        'db_retention_short' => 'ti-history-off',
        'db_retention_long'  => 'ti-history',
        'db_purge_tasks'     => 'ti-trash',
        'db_big_tables'      => 'ti-table',
        'db_size'            => 'ti-chart-line',
    ];

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'db_version'         => __('Version du serveur acceptée par GLPI', 'configurationglpiauto'),
            'db_support'         => __('Serveur de base de données encore maintenu', 'configurationglpiauto'),
            'db_innodb'          => __('Moteur de stockage InnoDB', 'configurationglpiauto'),
            'db_row_format'      => __('Format de ligne « Dynamic »', 'configurationglpiauto'),
            'db_timestamps'      => __('Dates au format « timestamp » (fuseaux horaires)', 'configurationglpiauto'),
            'db_utf8mb4'         => __('Jeu de caractères « utf8mb4 »', 'configurationglpiauto'),
            'db_unsigned'        => __('Clés en entiers non signés', 'configurationglpiauto'),
            'db_primary_key'     => __('Clé primaire sur chaque table', 'configurationglpiauto'),
            'db_auto_increment'  => __('Compteurs d\'identifiants loin de leur limite', 'configurationglpiauto'),
            'db_retention_short' => __('Traces conservées assez longtemps', 'configurationglpiauto'),
            'db_retention_long'  => __('Traces conservées moins que le maximum', 'configurationglpiauto'),
            'db_purge_tasks'     => __('Purges automatiques en marche', 'configurationglpiauto'),
            'db_big_tables'      => __('Tables de journaux maîtrisées', 'configurationglpiauto'),
            'db_size'            => __('Taille de la base', 'configurationglpiauto'),
        ];
    }

    /**
     * Contrôles qui acceptent une exception justifiée : tous ceux qui peuvent signaler un écart.
     *
     * @return list<string>
     */
    public static function exceptionKeys(): array
    {
        return array_values(array_diff(array_merge(DatabaseRules::STATE_KEYS, DatabaseRules::RETENTION_KEYS), ['db_size']));
    }

    /** @return array<string, string> */
    public static function exceptions(): array
    {
        return HealthRules::exceptions(Config::getConfig()->fields['audit_database_exceptions'] ?? '', self::exceptionKeys());
    }

    public static function setting(string $field): int
    {
        [$default, $max] = self::SETTINGS[$field];

        return HealthRules::bounded(Config::getConfig()->fields[$field] ?? null, $default, $max);
    }

    /**
     * @param array{value?: string, title?: string, description?: string, advice?: string, links?: array<string, string>} $texts
     * @return Row
     */
    public static function row(string $key, string $status, array $texts = []): array
    {
        return HealthReport::build($key, self::ICONS[$key], self::labels()[$key], self::exceptions()[$key] ?? '', $status, $texts);
    }

    /**
     * Ligne d'un contrôle que le serveur ou les droits du compte SQL n'ont pas permis de faire.
     *
     * @return Row
     */
    public static function unreadable(string $key): array
    {
        return self::row($key, ExposureRules::STATUS_UNVERIFIABLE, [
            'description' => __('Le serveur n\'a pas donné cette information à GLPI.', 'configurationglpiauto'),
            'advice'      => __('Demandez à la personne qui gère le serveur si le compte SQL de GLPI peut lire « information_schema » pour toutes les tables de sa base.', 'configurationglpiauto'),
        ]);
    }

    public static function settingsUrl(): string
    {
        return ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-database-settings';
    }

    /**
     * Données de la section « Base de données » de la page d'audit.
     *
     * @return array{rows: list<Row>, settings_url: string}
     */
    public static function view(): array
    {
        return [
            'rows'         => array_merge(DatabaseState::rows(), DatabaseRetention::rows()),
            'settings_url' => self::settingsUrl(),
        ];
    }

    /**
     * Données du bloc de réglages.
     *
     * @return array<string, mixed>
     */
    public static function settingsView(): array
    {
        $fields = [];
        foreach (self::SETTINGS as $field => [, $max]) {
            $fields[$field] = ['value' => self::setting($field), 'max' => $max];
        }

        return [
            'fields'     => $fields,
            'labels'     => array_intersect_key(self::labels(), array_flip(self::exceptionKeys())),
            'exceptions' => self::exceptions(),
            'reason_max' => HealthRules::REASON_MAX,
        ];
    }
}
