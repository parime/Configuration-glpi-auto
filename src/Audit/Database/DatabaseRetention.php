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

use CronTask;
use GlpiPlugin\Configurationglpiauto\Audit\AuditHistory;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\Health\CronHealth;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Audit\ParkAudit;
use Html;
use NotImportedEmail;
use RefusedEquipment;
use Toolbox;

/**
 * Issue #613 : durées de purge des journaux de GLPI, purges automatiques et taille de la base.
 * Lecture seule : aucune purge n'est lancée, aucun réglage n'est modifié.
 *
 * Références dans le cœur (GLPI 11 et 12) : PurgeLogs (durées « purge_* », en mois), CronTask::cronLogs()
 * (glpi_events, durée en jours dans le paramètre de l'action « logs »), QueuedNotification et
 * QueuedWebhook (paramètre des actions « …clean », en jours) et, sous GLPI 12,
 * DataAndPrivacyConfig::cronPurgeSessionHistory() (« login_history_retention_days »).
 *
 * @phpstan-import-type Row from HealthReport
 * @phpstan-import-type Task from HealthRules
 * @phpstan-import-type Retention from DatabaseRules
 * @phpstan-import-type State from DatabaseReader
 */
final class DatabaseRetention
{
    private const TASK_HISTORY       = 'PurgeLogs::PurgeLogs';
    private const TASK_EVENTS        = 'CronTask::logs';
    private const TASK_SESSIONS      = 'Glpi\\Config\\DataAndPrivacyConfig::purgesessionhistory';
    private const TASK_NOTIFICATIONS = 'QueuedNotification::queuednotificationclean';
    private const TASK_WEBHOOKS      = 'QueuedWebhook::queuedwebhookclean';

    /** Page « Données et confidentialité » de GLPI 12, qui remplace l'onglet de la configuration générale. */
    private const PRIVACY_CLASS = 'Glpi\\Config\\DataAndPrivacyConfig';

    /**
     * Purges automatiques de GLPI, par clé « type::nom ».
     *
     * @return array<string, Task>
     */
    private static function tasks(): array
    {
        $tasks = [];
        foreach (CronHealth::tasks() as $task) {
            $tasks[HealthRules::taskKey($task['itemtype'], $task['name'])] = $task;
        }

        return array_intersect_key($tasks, array_flip([
            self::TASK_HISTORY, self::TASK_EVENTS, self::TASK_SESSIONS, self::TASK_NOTIFICATIONS, self::TASK_WEBHOOKS,
        ]));
    }

    /** @param array<string, Task> $tasks */
    private static function isActive(array $tasks, string $key): bool
    {
        return isset($tasks[$key]) && $tasks[$key]['state'] !== HealthRules::STATE_DISABLED;
    }

    /**
     * Durées de conservation réglées dans GLPI. L'historique des connexions à 0 jour est déjà signalé
     * par le contrôle des sessions (#470).
     *
     * @param array<string, Task> $tasks
     * @return list<Retention>
     */
    private static function retentions(array $tasks): array
    {
        $values = \Config::getConfigurationValues('core', array_merge(array_keys(DatabaseRules::PURGE_SETTINGS), ['login_history_retention_days']));
        $retentions = [];
        foreach (DatabaseRules::PURGE_SETTINGS as $key => $security) {
            if (isset($values[$key])) {
                $retentions[] = [
                    'key' => $key, 'value' => (int) $values[$key], 'unit' => DatabaseRules::UNIT_MONTH,
                    'security' => $security, 'active' => self::isActive($tasks, self::TASK_HISTORY),
                ];
            }
        }
        if (isset($tasks[self::TASK_EVENTS])) {
            $retentions[] = [
                'key' => 'events', 'value' => max(0, $tasks[self::TASK_EVENTS]['param']), 'unit' => DatabaseRules::UNIT_DAY,
                'security' => true, 'active' => self::isActive($tasks, self::TASK_EVENTS),
            ];
        }
        if (isset($values['login_history_retention_days'])) {
            $retentions[] = [
                'key' => 'sessions', 'value' => (int) $values['login_history_retention_days'], 'unit' => DatabaseRules::UNIT_DAY,
                'security' => true, 'active' => self::isActive($tasks, self::TASK_SESSIONS),
            ];
        }

        return $retentions;
    }

    /** Nom d'une durée, tel que GLPI l'affiche dans ses réglages (traductions du cœur). */
    private static function label(string $key): string
    {
        return match ($key) {
            'purge_addrelation'              => __('Add/update relation between items'),
            'purge_deleterelation'           => __('Delete relation between items'),
            'purge_createitem'               => __('Add the item'),
            'purge_deleteitem'               => __('Delete the item'),
            'purge_restoreitem'              => __('Restore the item'),
            'purge_updateitem'               => __('Update the item'),
            'purge_comments'                 => __('Comments'),
            'purge_datemod'                  => __('Last update'),
            'purge_plugins'                  => __('Plugins'),
            'purge_refusedequipment'         => RefusedEquipment::getTypeName(2),
            'purge_item_software_install'    => __('Installation/uninstallation of software on items'),
            'purge_software_version_install' => __('Installation/uninstallation versions on software'),
            'purge_software_item_install'    => __('Add/Remove items from software versions'),
            'purge_infocom_creation'         => __('Add financial information to an item'),
            'purge_profile_user'             => __('Add/remove profiles to users'),
            'purge_group_user'               => __('Add/remove groups to users'),
            'purge_user_auth_changes'        => __('User authentication method changes'),
            'purge_userdeletedfromldap'      => __('Deleted user in LDAP directory'),
            'purge_adddevice'                => __('Add component'),
            'purge_updatedevice'             => __('Update component'),
            'purge_disconnectdevice'         => __('Disconnect a component'),
            'purge_connectdevice'            => __('Connect a component'),
            'purge_deletedevice'             => __('Delete component'),
            'purge_all'                      => __('Purge all log entries'),
            'events'                         => __('Journal des événements', 'configurationglpiauto'),
            default                          => __('Historique des connexions', 'configurationglpiauto'),
        };
    }

    /** @param Retention $retention */
    private static function describe(array $retention): string
    {
        $value = $retention['value'];
        $duration = match (true) {
            $value === DatabaseRules::DELETE_ALL            => __('tout est effacé', 'configurationglpiauto'),
            $retention['unit'] === DatabaseRules::UNIT_MONTH => sprintf(_n('%d mois', '%d mois', $value, 'configurationglpiauto'), $value),
            default                                          => sprintf(_n('%d jour', '%d jours', $value, 'configurationglpiauto'), $value),
        };

        return sprintf(__('%1$s (%2$s)', 'configurationglpiauto'), self::label($retention['key']), $duration);
    }

    /** @return array{url: string, tab: string} réglages de l'historique, selon la version de GLPI */
    private static function settingsPage(): array
    {
        return class_exists(self::PRIVACY_CLASS)
            ? ['url' => Toolbox::getItemTypeFormURL(self::PRIVACY_CLASS), 'tab' => self::PRIVACY_CLASS]
            : ['url' => \Config::getFormURL(), 'tab' => ''];
    }

    /**
     * Écrans de GLPI où se règlent ces durées.
     *
     * @param list<Retention>     $retentions
     * @param array<string, Task> $tasks
     * @return array<string, string>
     */
    private static function links(array $retentions, array $tasks): array
    {
        $page = self::settingsPage();
        $links = [];
        foreach (array_column($retentions, 'key') as $key) {
            if ($key === 'events') {
                $links += self::taskLink($tasks[self::TASK_EVENTS]);
            } elseif ($key === 'sessions') {
                $links[__('Durée de l\'historique des connexions', 'configurationglpiauto')] = $page['url'] . '?forcetab=' . rawurlencode($page['tab'] . '$1');
            } else {
                // GLPI 12 : premier onglet de « Données et confidentialité » ; GLPI 11 : onglet « Purge
                // de l'historique » (9) de la configuration générale.
                $links[__('Durées de l\'historique', 'configurationglpiauto')] = $page['url'] . '?forcetab=' . rawurlencode($page['tab'] === '' ? 'Config$9' : $page['tab'] . '$0');
            }
        }

        return $links;
    }

    /**
     * @param Task $task
     * @return array<string, string>
     */
    private static function taskLink(array $task): array
    {
        return [CronHealth::taskLabel($task['id'], $task['name']) => CronTask::getFormURLWithID($task['id'])];
    }

    /**
     * Une ligne par contrôle, dans l'ordre d'affichage.
     *
     * @return list<Row>
     */
    public static function rows(): array
    {
        $tasks = self::tasks();
        $retentions = self::retentions($tasks);
        $state = DatabaseReader::state();

        return [
            self::shortRow($retentions, $tasks),
            self::longRow($retentions, $tasks),
            self::tasksRow($retentions, $tasks),
            self::bigTablesRow($state, $retentions, $tasks),
            self::sizeRow($state),
        ];
    }

    /**
     * @param list<Retention>     $retentions
     * @param array<string, Task> $tasks
     * @return Row
     */
    private static function shortRow(array $retentions, array $tasks): array
    {
        $min = DatabaseReport::setting('audit_retention_min');
        $minOther = DatabaseReport::setting('audit_retention_min_other');
        if ($min === 0 && $minOther === 0) {
            return DatabaseReport::row('db_retention_short', HealthRules::STATUS_NOT_APPLICABLE);
        }
        $short = DatabaseRules::tooShort($retentions, $min, $minOther);
        if ($short === []) {
            return DatabaseReport::row('db_retention_short', ExposureRules::STATUS_OK);
        }
        $text = implode(', ', array_map(self::describe(...), $short));

        return DatabaseReport::row('db_retention_short', ExposureRules::STATUS_WARNING, [
            'value'       => $text,
            'title'       => sprintf(_n('%d durée de conservation est trop courte', '%d durées de conservation sont trop courtes', count($short), 'configurationglpiauto'), count($short)),
            'description' => sprintf(__('Trop court : %s.', 'configurationglpiauto'), $text) . ' '
                . sprintf(__('Minimum conseillé : %1$d mois pour les traces de sécurité, %2$d mois pour les autres. Une trace effacée manque le jour d\'une enquête ou d\'un contrôle (ISO 27001 A.8.15, NIS2).', 'configurationglpiauto'), $min, $minOther),
            'advice'      => __('Allongez ces durées dans GLPI, ou changez le minimum dans les réglages du plugin si vos règles internes demandent moins.', 'configurationglpiauto'),
            'links'       => self::links($short, $tasks),
        ]);
    }

    /**
     * @param list<Retention>     $retentions
     * @param array<string, Task> $tasks
     * @return Row
     */
    private static function longRow(array $retentions, array $tasks): array
    {
        $max = DatabaseReport::setting('audit_retention_max');
        if ($max === 0) {
            return DatabaseReport::row('db_retention_long', HealthRules::STATUS_NOT_APPLICABLE);
        }
        $long = DatabaseRules::tooLong($retentions, $max);
        if ($long === []) {
            return DatabaseReport::row('db_retention_long', ExposureRules::STATUS_OK);
        }
        $text = implode(', ', array_map(self::describe(...), $long));

        return DatabaseReport::row('db_retention_long', ExposureRules::STATUS_WARNING, [
            'value'       => $text,
            'title'       => sprintf(_n('%1$d durée de conservation dépasse %2$d mois', '%1$d durées de conservation dépassent %2$d mois', count($long), 'configurationglpiauto'), count($long), $max),
            'description' => sprintf(__('Trop long : %s.', 'configurationglpiauto'), $text) . ' '
                . __('Des traces gardées sans besoin font grossir la base et concernent des personnes.', 'configurationglpiauto'),
            'advice'      => __('Réduisez ces durées dans GLPI, ou changez le maximum dans les réglages du plugin si une obligation vous demande de les garder.', 'configurationglpiauto'),
            'links'       => self::links($long, $tasks),
        ]);
    }

    /**
     * Purges arrêtées, jamais lancées, en retard ou bloquées : mêmes règles que le contrôle « Actions
     * automatiques » (#605). L'action « logs », désactivée dans un GLPI neuf, n'est pas un défaut en
     * soi : c'est la taille des tables qui compte alors (bigTablesRow()).
     *
     * @param list<Retention>     $retentions
     * @param array<string, Task> $tasks
     * @return Row
     */
    private static function tasksRow(array $retentions, array $tasks): array
    {
        $now = time();
        $factor = CronHealth::lateFactor();
        $hours = CronHealth::stuckHours();
        $needed = $tasks;
        unset($needed[self::TASK_EVENTS]);
        $purges = array_filter($retentions, static fn (array $r): bool => str_starts_with($r['key'], 'purge_') && $r['value'] !== DatabaseRules::KEEP_ALL);
        if ($purges === []) {
            unset($needed[self::TASK_HISTORY]);
        }
        $stopped = array_filter($needed, static fn (array $t): bool => $t['state'] === HealthRules::STATE_DISABLED);
        $late = array_filter($tasks, static fn (array $t): bool => HealthRules::isLate($t, $factor, $now)
            || HealthRules::isNeverRun($t, $factor, $now) || HealthRules::isStuck($t, $hours, $now));
        $wrong = array_values($stopped + $late);
        if ($wrong === []) {
            return DatabaseReport::row('db_purge_tasks', ExposureRules::STATUS_OK);
        }
        $named = CronHealth::named($wrong, true);

        return DatabaseReport::row('db_purge_tasks', ExposureRules::STATUS_WARNING, [
            'value'       => $named['text'],
            'title'       => sprintf(_n('%d purge automatique ne tourne pas', '%d purges automatiques ne tournent pas', count($wrong), 'configurationglpiauto'), count($wrong)),
            'description' => sprintf(__('Actions : %s.', 'configurationglpiauto'), $named['text']) . ' '
                . __('Arrêtées, jamais lancées ou en retard : les durées réglées dans GLPI ne sont pas appliquées et les tables grossissent.', 'configurationglpiauto'),
            'advice'      => __('Ouvrez la fiche de l\'action : vérifiez qu\'elle est « Planifiée » et que le cron du serveur tourne. Le contrôle « Actions automatiques » donne la cause.', 'configurationglpiauto'),
            'links'       => $named['links'],
        ]);
    }

    /**
     * Tables qui grossissent vite => vrai si quelque chose les limite.
     *
     * @param list<Retention>     $retentions
     * @param array<string, Task> $tasks
     * @return array<string, bool>
     */
    private static function growing(array $retentions, array $tasks): array
    {
        $values = array_column($retentions, 'value', 'key');
        $history = self::isActive($tasks, self::TASK_HISTORY);
        $all = ($values['purge_all'] ?? DatabaseRules::KEEP_ALL) !== DatabaseRules::KEEP_ALL;
        $kept = array_filter(
            array_diff_key(array_intersect_key($values, DatabaseRules::PURGE_SETTINGS), ['purge_all' => 0, 'purge_refusedequipment' => 0]),
            static fn (int $value): bool => $value === DatabaseRules::KEEP_ALL
        );
        $limited = static fn (string $key): bool => self::isActive($tasks, $key) && $tasks[$key]['param'] > 0;

        return [
            'glpi_logs'                 => $history && ($all || $kept === []),
            'glpi_refusedequipments'    => $history && ($values['purge_refusedequipment'] ?? DatabaseRules::KEEP_ALL) !== DatabaseRules::KEEP_ALL,
            'glpi_events'               => $limited(self::TASK_EVENTS),
            // Purgés par la même action, selon la durée réglée sur la fiche de chaque action.
            'glpi_crontasklogs'         => self::isActive($tasks, self::TASK_EVENTS),
            'glpi_queuednotifications'  => $limited(self::TASK_NOTIFICATIONS),
            'glpi_queuedwebhooks'       => $limited(self::TASK_WEBHOOKS),
            'glpi_users_sessionhistories' => self::isActive($tasks, self::TASK_SESSIONS),
            // Aucune purge automatique dans GLPI : à vider à la main.
            'glpi_notimportedemails'    => false,
        ];
    }

    /** @param array{name: string, rows: ?int, size: ?int, next: ?int} $table */
    private static function tableText(array $table): string
    {
        $size = Toolbox::getSize((int) $table['size']);

        return $table['rows'] === null
            ? sprintf(__('%1$s (%2$s)', 'configurationglpiauto'), $table['name'], $size)
            : sprintf(__('%1$s (%2$s, environ %3$s lignes)', 'configurationglpiauto'), $table['name'], $size, Html::formatNumber($table['rows'], false, 0));
    }

    /**
     * @param State               $state
     * @param list<Retention>     $retentions
     * @param array<string, Task> $tasks
     * @return Row
     */
    private static function bigTablesRow(array $state, array $retentions, array $tasks): array
    {
        if ($state['tables'] === null || DatabaseRules::totalSize($state['tables']) === null) {
            return DatabaseReport::unreadable('db_big_tables');
        }
        $value = sprintf(
            __('Plus grosses tables : %s', 'configurationglpiauto'),
            implode(', ', array_map(self::tableText(...), DatabaseRules::largest($state['tables'])))
        );
        $limit = DatabaseReport::setting('audit_db_big_table');
        if ($limit === 0) {
            return DatabaseReport::row('db_big_tables', HealthRules::STATUS_NOT_APPLICABLE, ['value' => $value]);
        }
        $growing = self::growing($retentions, $tasks);
        $unlimited = array_values(array_filter(
            $state['tables'],
            static fn (array $t): bool => isset($growing[$t['name']]) && DatabaseRules::needsPurge($t['size'], $growing[$t['name']], $limit)
        ));
        if ($unlimited === []) {
            return DatabaseReport::row('db_big_tables', ExposureRules::STATUS_OK, ['value' => $value]);
        }
        $names = array_column($unlimited, 'name');

        return DatabaseReport::row('db_big_tables', ExposureRules::STATUS_WARNING, [
            'value'       => $value,
            'title'       => sprintf(_n('%1$d table de journaux dépasse %2$s sans purge complète', '%1$d tables de journaux dépassent %2$s sans purge complète', count($unlimited), 'configurationglpiauto'), count($unlimited), Toolbox::getSize($limit * 1048576)),
            'description' => sprintf(__('Tables : %s.', 'configurationglpiauto'), implode(', ', array_map(self::tableText(...), $unlimited))) . ' '
                . __('GLPI garde tout ou partie de leur contenu sans limite de durée : les sauvegardes s\'allongent et GLPI ralentit.', 'configurationglpiauto'),
            'advice'      => __('Choisissez une durée de conservation dans GLPI et vérifiez que la purge automatique est activée. La première purge peut être longue : sauvegardez la base et prévoyez-la hors des heures de travail.', 'configurationglpiauto'),
            'links'       => self::tableLinks($names, $retentions, $tasks),
        ]);
    }

    /**
     * Écran où limiter chacune de ces tables.
     *
     * @param list<string>        $tables
     * @param list<Retention>     $retentions
     * @param array<string, Task> $tasks
     * @return array<string, string>
     */
    private static function tableLinks(array $tables, array $retentions, array $tasks): array
    {
        $byTask = [
            'glpi_events'                 => self::TASK_EVENTS,
            'glpi_crontasklogs'           => self::TASK_EVENTS,
            'glpi_queuednotifications'    => self::TASK_NOTIFICATIONS,
            'glpi_queuedwebhooks'         => self::TASK_WEBHOOKS,
            'glpi_users_sessionhistories' => self::TASK_SESSIONS,
        ];
        $links = [];
        foreach ($tables as $table) {
            if ($table === 'glpi_notimportedemails') {
                $links[NotImportedEmail::getTypeName(2)] = NotImportedEmail::getSearchURL();
            } elseif (isset($byTask[$table])) {
                $links += isset($tasks[$byTask[$table]]) ? self::taskLink($tasks[$byTask[$table]]) : [];
            } else {
                $history = array_values(array_filter($retentions, static fn (array $r): bool => $r['key'] === 'purge_all'));
                $links += self::links($history, $tasks);
            }
        }

        return $links;
    }

    /**
     * Taille totale et évolution depuis l'audit précédent : une information, jamais un défaut.
     *
     * @param State $state
     * @return Row
     */
    private static function sizeRow(array $state): array
    {
        $size = $state['tables'] === null ? null : DatabaseRules::totalSize($state['tables']);
        if ($size === null) {
            return DatabaseReport::unreadable('db_size');
        }
        $value = sprintf(__('%1$s, %2$d tables', 'configurationglpiauto'), Toolbox::getSize($size), count((array) $state['tables']));
        $previous = AuditHistory::previousSize();
        $trend = self::trendText($previous['size'] ?? null, $size);
        $value .= '. ' . ($previous === null || $trend === null
            ? __('L\'évolution sera affichée à partir du prochain audit, un autre jour.', 'configurationglpiauto')
            : sprintf(__('%1$s depuis l\'audit du %2$s.', 'configurationglpiauto'), $trend, ParkAudit::date($previous['date'])));

        return DatabaseReport::row('db_size', ExposureRules::STATUS_OK, ['value' => $value]);
    }

    /** Évolution en clair (« +12 Mio, +3,5 % ») ; null si l'une des tailles manque. */
    public static function trendText(?int $before, ?int $after): ?string
    {
        $trend = DatabaseRules::trend($before, $after);
        if ($trend === null) {
            return null;
        }
        $sign = $trend['bytes'] < 0 ? '-' : '+';
        $size = $sign . Toolbox::getSize(abs($trend['bytes']));

        return $trend['percent'] === null
            ? $size
            : sprintf(__('%1$s, %2$s %%', 'configurationglpiauto'), $size, $sign . Html::formatNumber(abs($trend['percent']), false, 1));
    }

    /** Taille de la base pour l'historique des audits ; null si elle n'est pas lisible. */
    public static function currentSize(): ?int
    {
        $tables = DatabaseReader::state()['tables'];

        return $tables === null ? null : DatabaseRules::totalSize($tables);
    }
}
