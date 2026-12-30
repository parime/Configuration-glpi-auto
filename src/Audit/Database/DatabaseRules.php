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

use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\CycleMatcher;

/**
 * Issues #607 et #613 : règles des contrôles « État de la base de données » et « Conservation des
 * journaux et taille de la base ». Calcul pur, sans GLPI ni base de données, testable seul :
 * DatabaseReader lit l'état réel, DatabaseState et DatabaseRetention en font des lignes d'audit.
 *
 * @phpstan-import-type Cycle from CycleMatcher
 * @phpstan-type Support array{status: string, cycle: string, eol: string, official: bool}
 * @phpstan-type Table array{name: string, rows: ?int, size: ?int, next: ?int}
 * @phpstan-type Retention array{key: string, value: int, unit: string, security: bool, active: bool}
 */
final class DatabaseRules
{
    /**
     * Fin de support de chaque série maintenue, relevée le 2026-12-30 dans les documents officiels :
     * - MariaDB : politique de maintenance de la MariaDB Foundation, colonne « Community EOL » des
     *   versions à support long (https://mariadb.org/about/#maintenance-policy) ;
     * - MySQL : « Oracle Lifetime Support Policy, Technology Products » du 4 décembre 2026, table
     *   « Oracle MySQL Releases », colonne « Extended Support Ends ». Oracle ne donne que le mois :
     *   la date est son dernier jour
     *   (https://www.oracle.com/us/assets/lifetime-support-technology-069183.pdf).
     *
     * Les séries antérieures ne sont acceptées ni par GLPI 11 ni par GLPI 12 (DbEngine). Les séries
     * courtes (MariaDB 11.0, MySQL 9.1...) n'ont pas de date ferme dans ces documents : elles viennent
     * du cache endoflife.date (#467) s'il est activé, sinon le contrôle est « non vérifiable ».
     */
    public const SUPPORT = [
        'MariaDB' => [
            '10.6'  => '2026-07-06',
            '10.11' => '2028-02-16',
            '11.4'  => '2029-05-29',
            '11.8'  => '2028-06-04',
            '12.3'  => '2029-06-12',
        ],
        'MySQL' => [
            '8.0' => '2026-04-30',
            '8.4' => '2032-04-30',
            '9.7' => '2034-04-30',
        ],
    ];

    /** Page officielle à consulter pour chaque serveur. */
    public const SUPPORT_URLS = [
        'MariaDB' => 'https://mariadb.org/about/#maintenance-policy',
        'MySQL'   => 'https://www.oracle.com/us/assets/lifetime-support-technology-069183.pdf',
    ];

    /** Nom du produit sur endoflife.date (#467). */
    public const EOL_PRODUCTS = ['MariaDB' => 'mariadb', 'MySQL' => 'mysql'];

    public const DEFAULT_AUTO_INCREMENT = 80;
    public const MAX_AUTO_INCREMENT     = 100;

    /** Conservation, en mois : minimum des traces de sécurité, minimum des autres, maximum. */
    public const DEFAULT_MIN       = 12;
    public const DEFAULT_MIN_OTHER = 1;
    public const DEFAULT_MAX       = 60;
    public const MAX_MONTHS        = 120;

    /** Taille, en Mio, à partir de laquelle une table de journaux sans purge est signalée. */
    public const DEFAULT_BIG_TABLE = 1024;
    public const MAX_BIG_TABLE     = 1048576;

    /** Tables citées dans « Plus grosses tables ». */
    public const LISTED_TABLES = 5;

    public const UNIT_MONTH = 'month';
    public const UNIT_DAY   = 'day';

    /** Valeurs particulières des durées de purge de GLPI (Config::DELETE_ALL et Config::KEEP_ALL). */
    public const DELETE_ALL = -1;
    public const KEEP_ALL   = 0;

    /** Contrôles, dans l'ordre d'affichage. */
    public const STATE_KEYS = [
        'db_version', 'db_support', 'db_innodb', 'db_row_format', 'db_timestamps', 'db_utf8mb4', 'db_unsigned',
        'db_primary_key', 'db_auto_increment',
    ];
    public const RETENTION_KEYS = ['db_retention_short', 'db_retention_long', 'db_purge_tasks', 'db_big_tables', 'db_size'];

    /**
     * Migrations facultatives de GLPI : contrôle => commande de la console, dans l'ordre de la
     * commande « migration:migrate_all » (Glpi\Console\Migration\MigrateAllCommand).
     */
    public const MIGRATIONS = [
        'db_innodb'     => 'migration:myisam_to_innodb',
        'db_row_format' => 'migration:dynamic_row_format',
        'db_timestamps' => 'migration:timestamps',
        'db_utf8mb4'    => 'migration:utf8mb4',
        'db_unsigned'   => 'migration:unsigned_keys',
    ];

    /**
     * Durées de purge de l'historique (Configuration de GLPI, lues par PurgeLogs) => trace de
     * sécurité : qui a créé, modifié, supprimé, et qui a reçu quels droits.
     */
    public const PURGE_SETTINGS = [
        'purge_addrelation'              => true,
        'purge_deleterelation'           => true,
        'purge_createitem'               => true,
        'purge_deleteitem'               => true,
        'purge_restoreitem'              => true,
        'purge_updateitem'               => true,
        'purge_comments'                 => false,
        'purge_datemod'                  => false,
        'purge_plugins'                  => true,
        'purge_refusedequipment'         => false,
        'purge_item_software_install'    => false,
        'purge_software_version_install' => false,
        'purge_software_item_install'    => false,
        'purge_infocom_creation'         => false,
        'purge_profile_user'             => true,
        'purge_group_user'               => true,
        'purge_user_auth_changes'        => true,
        'purge_userdeletedfromldap'      => true,
        'purge_adddevice'                => false,
        'purge_updatedevice'             => false,
        'purge_disconnectdevice'         => false,
        'purge_connectdevice'            => false,
        'purge_deletedevice'             => false,
        'purge_all'                      => true,
    ];

    /** Plus grande valeur de chaque type entier, non signé. */
    private const INTEGER_MAX = [
        'tinyint'   => 255,
        'smallint'  => 65535,
        'mediumint' => 16777215,
        'int'       => 4294967295,
        'bigint'    => 18446744073709551615.0,
    ];

    /** Série d'une version : « 10.11.6 » donne « 10.11 ». */
    public static function series(string $version): string
    {
        return preg_match('/^(\d+\.\d+)/', $version, $m) === 1 ? $m[1] : '';
    }

    /**
     * Support du serveur : date officielle, sinon cycle du cache endoflife.date, sinon inconnu.
     *
     * @param list<Cycle> $cycles cache endoflife.date de ce serveur (vide : désactivé ou jamais téléchargé)
     * @return Support
     */
    public static function support(string $server, string $version, array $cycles, string $today, int $warningDays): array
    {
        $series = self::series($version);
        $date = self::SUPPORT[$server][$series] ?? null;
        $cycle = $date === null
            ? CycleMatcher::match('', $series, $cycles)
            : ['cycle' => $series, 'codename' => '', 'eol' => $date, 'latest' => ''];
        // Le cycle doit être celui de la série : « 11.9 » n'a pas les dates de « 11 ».
        if ($cycle !== null && $cycle['cycle'] !== $series) {
            $cycle = null;
        }

        return [
            'status'   => CycleMatcher::status($cycle, $today, $warningDays)['status'],
            'cycle'    => $series,
            'eol'      => $cycle['eol'] ?? '',
            'official' => $date !== null,
        ];
    }

    /** Part utilisée d'un compteur AUTO_INCREMENT, en pourcentage ; null si le type est inconnu. */
    public static function autoIncrementUsage(int|float $next, string $type, bool $unsigned): ?float
    {
        $max = self::INTEGER_MAX[strtolower($type)] ?? null;
        if ($max === null) {
            return null;
        }

        return $next * 100 / ($unsigned ? $max : floor($max / 2));
    }

    /** Durée en jours : un mois compte pour un douzième d'année. */
    public static function days(int $value, string $unit): int
    {
        return $unit === self::UNIT_MONTH ? intdiv($value * 365, 12) : $value;
    }

    /**
     * Durées qui effacent trop tôt : sous le minimum des traces de sécurité ou sous celui des autres.
     * Une purge arrêtée n'efface rien : elle n'est pas comptée ici.
     *
     * @param list<Retention> $retentions
     * @return list<Retention>
     */
    public static function tooShort(array $retentions, int $min, int $minOther): array
    {
        return array_values(array_filter($retentions, static function (array $r) use ($min, $minOther): bool {
            $limit = $r['security'] ? $min : $minOther;
            if (!$r['active'] || $limit === 0 || $r['value'] === self::KEEP_ALL) {
                return false;
            }

            return $r['value'] < 0 || self::days($r['value'], $r['unit']) < self::days($limit, self::UNIT_MONTH);
        }));
    }

    /**
     * Durées limitées, mais au-delà du maximum. Une conservation illimitée se juge à la taille de la
     * table (needsPurge()).
     *
     * @param list<Retention> $retentions
     * @return list<Retention>
     */
    public static function tooLong(array $retentions, int $max): array
    {
        return array_values(array_filter(
            $retentions,
            static fn (array $r): bool => $r['active'] && $max > 0 && $r['value'] > 0
                && self::days($r['value'], $r['unit']) > self::days($max, self::UNIT_MONTH)
        ));
    }

    /** Table de journaux qui a dépassé la taille réglée sans que rien ne la limite. */
    public static function needsPurge(?int $size, bool $limited, int $limitMiB): bool
    {
        return $limitMiB > 0 && !$limited && $size !== null && $size >= $limitMiB * 1048576;
    }

    /**
     * Les plus grosses tables d'abord ; celles dont la taille est inconnue sont écartées.
     *
     * @param list<Table> $tables
     * @return list<Table>
     */
    public static function largest(array $tables, int $count = self::LISTED_TABLES): array
    {
        $known = array_filter($tables, static fn (array $t): bool => $t['size'] !== null);
        usort($known, static fn (array $a, array $b): int => [$b['size'], $a['name']] <=> [$a['size'], $b['name']]);

        return array_slice($known, 0, $count);
    }

    /**
     * Taille totale, en octets ; null si aucune taille n'est lisible.
     *
     * @param list<Table> $tables
     */
    public static function totalSize(array $tables): ?int
    {
        $sizes = array_filter(array_column($tables, 'size'), static fn (?int $size): bool => $size !== null);

        return $sizes === [] ? null : (int) array_sum($sizes);
    }

    /**
     * Évolution entre deux tailles.
     *
     * @return array{bytes: int, percent: ?float}|null
     */
    public static function trend(?int $before, ?int $after): ?array
    {
        if ($before === null || $after === null) {
            return null;
        }

        return [
            'bytes'   => $after - $before,
            'percent' => $before > 0 ? round(($after - $before) * 100 / $before, 1) : null,
        ];
    }
}
