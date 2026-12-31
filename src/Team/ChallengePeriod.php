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

namespace GlpiPlugin\Configurationglpiauto\Team;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Issue #337 : période d'un défi, du premier jour à 0 h au dernier jour à minuit, dans le fuseau du
 * serveur. Une personne qui a choisi un autre fuseau dans GLPI voit donc les mêmes chiffres que ses
 * collègues.
 */
final class ChallengePeriod
{
    public const UPCOMING = 'upcoming';
    public const RUNNING = 'running';

    /** Terminé, chiffres encore provisoires. */
    public const PROVISIONAL = 'provisional';

    /** Délai avant d'enregistrer le résultat : un ticket résolu le dernier jour peut encore être rouvert. */
    public const GRACE_DAYS = 3;
    public const MAX_DAYS = 366;

    public readonly int $from;

    /** Premier instant après la période. */
    public readonly int $to;

    public function __construct(string $begin, string $end, public readonly DateTimeZone $zone)
    {
        $this->from = (new DateTimeImmutable($begin . ' 00:00:00', $zone))->getTimestamp();
        $this->to = (new DateTimeImmutable($end . ' 00:00:00', $zone))->modify('+1 day')->getTimestamp();
    }

    /** Vrai pour une date AAAA-MM-JJ qui existe. */
    public static function isDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /** Nombre de jours, premier et dernier compris ; négatif ou nul si les dates sont inversées. */
    public static function days(string $begin, string $end): int
    {
        $utc = new DateTimeZone('UTC');

        return (int) (new DateTimeImmutable($begin, $utc))->diff(new DateTimeImmutable($end, $utc))->format('%r%a') + 1;
    }

    /** Fuseau du serveur : celui de la configuration de GLPI, sinon celui de PHP. */
    public static function serverZone(): DateTimeZone
    {
        global $CFG_GLPI, $DB;

        if (empty($DB->use_timezones)) {
            return new DateTimeZone(date_default_timezone_get());
        }
        foreach ([$CFG_GLPI['timezone'] ?? '', ini_get('date.timezone')] as $name) {
            if (in_array($name, DateTimeZone::listIdentifiers(), true)) {
                return new DateTimeZone((string) $name);
            }
        }

        return new DateTimeZone('UTC');
    }

    /** Instant écrit comme la base le lit : dans le fuseau de la connexion en cours. */
    public static function sql(int $timestamp): string
    {
        return date('Y-m-d H:i:s', $timestamp);
    }

    public function state(int $now): string
    {
        if ($now < $this->from) {
            return self::UPCOMING;
        }

        return $now < $this->to ? self::RUNNING : self::PROVISIONAL;
    }

    /** Moment à partir duquel le résultat est enregistré. */
    public function finalAt(): int
    {
        return (new DateTimeImmutable('@' . $this->to))->setTimezone($this->zone)->modify('+' . self::GRACE_DAYS . ' days')->getTimestamp();
    }
}
