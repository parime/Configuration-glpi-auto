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

use GlpiPlugin\Configurationglpiauto\Audit\Checks\EndOfLifeCheck;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\CycleMatcher;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeCache;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeClient;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Audit\ParkAudit;

/**
 * Issue #607 : version et support du serveur, migrations structurelles de GLPI en attente, clés
 * primaires et compteurs d'identifiants. Lecture seule : la commande à lancer est affichée, jamais
 * exécutée.
 *
 * @phpstan-import-type Row from HealthReport
 * @phpstan-import-type State from DatabaseReader
 */
final class DatabaseState
{
    public const DOC_URL = 'https://glpi-install.readthedocs.io/en/latest/command-line.html#migration-tools';

    /**
     * Une ligne par contrôle, dans l'ordre d'affichage.
     *
     * @return list<Row>
     */
    public static function rows(): array
    {
        $state = DatabaseReader::state();
        $rows = [self::versionRow($state), self::supportRow($state)];
        foreach (DatabaseRules::MIGRATIONS as $key => $command) {
            $rows[] = self::migrationRow($key, $command, $state['migrations'][$key] ?? null);
        }
        $rows[] = self::primaryKeyRow($state);
        $rows[] = self::autoIncrementRow($state);

        return $rows;
    }

    /**
     * Produit endoflife.date du serveur, à télécharger avec ceux du parc (#467).
     *
     * @return list<string>
     */
    public static function endOfLifeProducts(): array
    {
        $server = DatabaseReader::state()['server']['server'] ?? '';

        return isset(DatabaseRules::EOL_PRODUCTS[$server]) ? [DatabaseRules::EOL_PRODUCTS[$server]] : [];
    }

    /**
     * @param State $state
     * @return Row
     */
    private static function versionRow(array $state): array
    {
        $server = $state['server'];
        if ($server === null) {
            return DatabaseReport::unreadable('db_version');
        }
        $name = $server['server'] . ' ' . $server['version'];
        if ($server['supported']) {
            return DatabaseReport::row('db_version', ExposureRules::STATUS_OK, ['value' => $name]);
        }

        return DatabaseReport::row('db_version', ExposureRules::STATUS_CRITICAL, [
            'value'       => $name,
            'title'       => sprintf(__('%s est trop ancien pour cette version de GLPI', 'configurationglpiauto'), $name),
            'description' => __('GLPI contrôle la version du serveur de base de données avant une mise à jour et s\'arrête si elle est trop ancienne.', 'configurationglpiauto'),
            'advice'      => __('Sauvegardez la base, puis faites mettre à jour le serveur de base de données avant la prochaine mise à jour de GLPI.', 'configurationglpiauto'),
        ]);
    }

    /**
     * @param State $state
     * @return Row
     */
    private static function supportRow(array $state): array
    {
        $server = $state['server'];
        if ($server === null) {
            return DatabaseReport::unreadable('db_support');
        }
        $product = DatabaseRules::EOL_PRODUCTS[$server['server']] ?? '';
        $cycles = EndOfLifeCheck::enabled() ? (EndOfLifeCache::all()[$product]['cycles'] ?? []) : [];
        $support = DatabaseRules::support($server['server'], $server['version'], $cycles, date('Y-m-d'), EndOfLifeCheck::days());
        $name = $server['server'] . ' ' . $support['cycle'];
        $url = $support['official'] || $support['eol'] === ''
            ? DatabaseRules::SUPPORT_URLS[$server['server']] ?? ''
            : EndOfLifeClient::productPage($product);
        $links = $url === '' ? [] : [__('Dates de fin de support', 'configurationglpiauto') => $url];

        if ($support['status'] === CycleMatcher::STATUS_UNKNOWN) {
            return DatabaseReport::row('db_support', ExposureRules::STATUS_UNVERIFIABLE, [
                'description' => sprintf(__('Date de fin de support inconnue pour %s.', 'configurationglpiauto'), $name),
                'advice'      => __('Regardez la page officielle du serveur, ou activez le contrôle « Fin de support » du plugin puis téléchargez les dates. Une version à support long (LTS) convient mieux à GLPI.', 'configurationglpiauto'),
                'links'       => $links,
            ]);
        }

        $date = in_array($support['eol'], ['', EndOfLifeClient::EOL_WITHOUT_DATE], true) ? '' : ParkAudit::date($support['eol']);
        $value = $date === '' ? $name : sprintf(__('%1$s, maintenu jusqu\'au %2$s', 'configurationglpiauto'), $name, $date);
        if ($support['status'] === CycleMatcher::STATUS_SUPPORTED) {
            return DatabaseReport::row('db_support', ExposureRules::STATUS_OK, ['value' => $value, 'links' => $links]);
        }
        $ended = $support['status'] === CycleMatcher::STATUS_EOL;

        return DatabaseReport::row('db_support', $ended ? ExposureRules::STATUS_WARNING : ExposureRules::STATUS_INFO, [
            'value'       => $value,
            'title'       => $ended
                ? sprintf(__('%s n\'est plus maintenu par son éditeur', 'configurationglpiauto'), $name)
                : sprintf(__('%s ne sera bientôt plus maintenu par son éditeur', 'configurationglpiauto'), $name),
            'description' => trim(($date === '' ? '' : sprintf(__('Fin de support : %s.', 'configurationglpiauto'), $date) . ' ')
                . __('Après cette date, les failles de sécurité du serveur ne sont plus corrigées.', 'configurationglpiauto')),
            'advice'      => __('Prévoyez le passage à une version à support long (LTS) acceptée par GLPI, après une sauvegarde. Si le serveur vient de votre système Linux ou de votre hébergeur, demandez-lui jusqu\'à quand il le corrige : sa date peut être différente.', 'configurationglpiauto'),
            'links'       => $links,
        ]);
    }

    /** @return array{0: string, 1: string} titre (avec %d) et conséquence */
    private static function migrationTexts(string $key, int $count): array
    {
        return match ($key) {
            'db_innodb' => [
                _n('%d table utilise encore l\'ancien moteur MyISAM', '%d tables utilisent encore l\'ancien moteur MyISAM', $count, 'configurationglpiauto'),
                __('Ce moteur supporte mal les coupures et bloque toute la table à chaque écriture. Les autres migrations l\'attendent.', 'configurationglpiauto'),
            ],
            'db_row_format' => [
                _n('%d table garde un ancien format de ligne', '%d tables gardent un ancien format de ligne', $count, 'configurationglpiauto'),
                __('Ce format empêche la migration vers « utf8mb4 ».', 'configurationglpiauto'),
            ],
            'db_timestamps' => [
                _n('%d table garde des dates sans fuseau horaire', '%d tables gardent des dates sans fuseau horaire', $count, 'configurationglpiauto'),
                __('Les fuseaux horaires ne peuvent pas être activés dans GLPI tant qu\'il en reste.', 'configurationglpiauto'),
            ],
            'db_utf8mb4' => [
                _n('%d table n\'est pas en « utf8mb4 »', '%d tables ne sont pas en « utf8mb4 »', $count, 'configurationglpiauto'),
                __('Certains caractères, comme les émojis des courriels, y sont perdus ou refusés.', 'configurationglpiauto'),
            ],
            default => [
                _n('%d table garde des clés en entiers signés', '%d tables gardent des clés en entiers signés', $count, 'configurationglpiauto'),
                __('GLPI attend des clés non signées : ces tables peuvent gêner une prochaine mise à jour.', 'configurationglpiauto'),
            ],
        };
    }

    /**
     * @param list<string>|null $tables
     * @return Row
     */
    private static function migrationRow(string $key, string $command, ?array $tables): array
    {
        if ($tables === null) {
            return DatabaseReport::unreadable($key);
        }
        if ($tables === []) {
            return DatabaseReport::row($key, ExposureRules::STATUS_OK);
        }
        [$title, $consequence] = self::migrationTexts($key, count($tables));

        return self::tablesRow(
            $key,
            $tables,
            sprintf($title, count($tables)),
            $consequence,
            sprintf(
                __('Sauvegardez la base, puis faites lancer sur le serveur, hors des heures de travail : « php bin/console %1$s ». La commande « php bin/console %2$s » fait toutes les migrations dans le bon ordre. Ce plugin n\'en lance aucune.', 'configurationglpiauto'),
                $command,
                'migration:migrate_all'
            ),
            [__('Documentation des migrations de GLPI', 'configurationglpiauto') => self::DOC_URL]
        );
    }

    /**
     * Écart qui touche des tables. S'il ne concerne que des tables de plugins, simple information :
     * c'est à leur éditeur de les faire évoluer.
     *
     * @param non-empty-list<string> $tables
     * @param array<string, string>  $links
     * @return Row
     */
    private static function tablesRow(string $key, array $tables, string $title, string $consequence, string $advice, array $links = []): array
    {
        $plugins = array_filter($tables, static fn (string $table): bool => str_starts_with($table, 'glpi_plugin_'));
        // Tables de GLPI d'abord : ce sont elles qui comptent pour une mise à jour.
        $ordered = array_merge(array_values(array_diff($tables, $plugins)), array_values($plugins));
        $listed = sprintf(__('Tables : %s.', 'configurationglpiauto'), ParkAudit::summarize($ordered));
        if ($plugins !== []) {
            $advice = sprintf(__('%d table(s) viennent de plugins : demandez d\'abord à leur éditeur si elles acceptent ce changement.', 'configurationglpiauto'), count($plugins)) . ' ' . $advice;
        }

        return DatabaseReport::row($key, count($plugins) === count($tables) ? ExposureRules::STATUS_INFO : ExposureRules::STATUS_WARNING, [
            'value'       => ParkAudit::summarize($ordered),
            'title'       => $title,
            'description' => $consequence . ' ' . $listed,
            'advice'      => $advice,
            'links'       => $links,
        ]);
    }

    /**
     * @param State $state
     * @return Row
     */
    private static function primaryKeyRow(array $state): array
    {
        if ($state['tables'] === null || $state['primary'] === null) {
            return DatabaseReport::unreadable('db_primary_key');
        }
        $missing = array_values(array_diff(array_column($state['tables'], 'name'), $state['primary']));
        if ($missing === []) {
            return DatabaseReport::row('db_primary_key', ExposureRules::STATUS_OK);
        }

        return self::tablesRow(
            'db_primary_key',
            $missing,
            sprintf(_n('%d table n\'a pas de clé primaire', '%d tables n\'ont pas de clé primaire', count($missing), 'configurationglpiauto'), count($missing)),
            __('Sans elle, la copie de la base vers un second serveur est lente ou refusée.', 'configurationglpiauto'),
            __('Une table de GLPI sans clé primaire vient souvent d\'une restauration incomplète : lancez « php bin/console database:check_schema_integrity » sur le serveur pour voir les différences.', 'configurationglpiauto')
        );
    }

    /**
     * @param State $state
     * @return Row
     */
    private static function autoIncrementRow(array $state): array
    {
        $limit = DatabaseReport::setting('audit_db_autoincrement');
        if ($limit === 0) {
            return DatabaseReport::row('db_auto_increment', HealthRules::STATUS_NOT_APPLICABLE);
        }
        if ($state['tables'] === null || $state['counters'] === null) {
            return DatabaseReport::unreadable('db_auto_increment');
        }
        $next = array_column($state['tables'], 'next', 'name');
        $usages = [];
        foreach ($state['counters'] as $counter) {
            $usage = DatabaseRules::autoIncrementUsage($next[$counter['table']] ?? 0, $counter['type'], $counter['unsigned']);
            if ($usage !== null && $usage >= $limit) {
                $usages[$counter['table']] = $usage;
            }
        }
        if ($usages === []) {
            return DatabaseReport::row('db_auto_increment', ExposureRules::STATUS_OK);
        }
        arsort($usages);
        $labels = [];
        foreach ($usages as $table => $usage) {
            $labels[] = sprintf(__('%1$s (%2$d %%)', 'configurationglpiauto'), $table, (int) floor($usage));
        }

        return DatabaseReport::row('db_auto_increment', ExposureRules::STATUS_WARNING, [
            'value'       => ParkAudit::summarize($labels),
            'title'       => sprintf(_n('%1$d table a utilisé plus de %2$d %% de ses identifiants', '%1$d tables ont utilisé plus de %2$d %% de leurs identifiants', count($usages), 'configurationglpiauto'), count($usages), $limit),
            'description' => sprintf(__('Tables : %s.', 'configurationglpiauto'), ParkAudit::summarize($labels)) . ' '
                . __('À 100 %, GLPI ne pourra plus rien y ajouter.', 'configurationglpiauto'),
            'advice'      => __('Si la migration des clés en entiers non signés est en attente, faites-la d\'abord : elle double la limite. Sinon, demandez conseil à la personne qui gère la base avant d\'atteindre la limite.', 'configurationglpiauto'),
        ]);
    }
}
