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

use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;

/**
 * Issue #605 : règles des contrôles « Actions automatiques » et « File des notifications ». Calcul
 * pur, sans GLPI ni base de données, testable seul : CronHealth et QueueHealth lisent l'état réel.
 *
 * Les règles de lancement sont celles de CronTask::getNeedToRun() (GLPI 11 et 12) : une action ne
 * part que si elle est « Planifiée », dans sa plage horaire et une fois sa fréquence écoulée.
 *
 * @phpstan-type Task array{id: int, itemtype: string, name: string, frequency: int, state: int, mode: int, allowmode: int, hourmin: int, hourmax: int, lastrun: ?int, next_run: ?int, created: ?int, failures: int, param: int}
 */
final class HealthRules
{
    /** Contrôle sans objet : seuil réglé à 0, ou notifications par e-mail désactivées. */
    public const STATUS_NOT_APPLICABLE = 'na';

    /** États de CronTask ; 3 (arrêtée après des erreurs) et 4 (interrompue) n'existent que sous GLPI 12. */
    public const STATE_DISABLED = 0;
    public const STATE_WAITING  = 1;
    public const STATE_RUNNING  = 2;
    public const STATE_ERROR    = 3;
    public const STATE_ABORTED  = 4;

    /** Modes de CronTask. */
    public const MODE_GLPI = 1;
    public const MODE_CLI  = 2;

    public const DEFAULT_LATE_FACTOR = 3;
    public const MAX_LATE_FACTOR     = 1000;
    public const DEFAULT_STUCK_HOURS = 2;
    public const DEFAULT_MAX_PENDING = 100;
    public const DEFAULT_MAX_AGE     = 2;
    public const MAX_HOURS           = 8760;
    public const MAX_PENDING         = 1000000;

    /** Fenêtre des échecs (journaux des actions) et des envois abandonnés, en jours. */
    public const RECENT_DAYS = 7;

    public const REASON_MAX = 200;

    /**
     * Marge minimale avant de dire une action en retard. En mode GLPI, elle n'est lancée que lorsque
     * quelqu'un navigue dans GLPI : une nuit sans visite n'est pas un défaut.
     */
    public const GRACE_GLPI = 86400;
    public const GRACE_CLI  = 3600;

    /**
     * Actions jugées indispensables tant que l'administrateur n'a pas choisi les siennes. Toutes sont
     * activées dans une installation neuve de GLPI (install/empty_data.php).
     */
    public const DEFAULT_ESSENTIAL = [
        'QueuedNotification::queuednotification',
        'MailCollector::mailgate',
        'SlaLevel_Ticket::slaticket',
        'OlaLevel_Ticket::olaticket',
        'PendingReasonCron::pendingreason_autobump_autosolve',
        'Ticket::closeticket',
        'PurgeLogs::PurgeLogs',
        'CronTask::session',
        'CronTask::watcher',
    ];

    /** Contrôles, dans l'ordre d'affichage ; chacun accepte une exception justifiée. */
    public const CRON_KEYS  = ['cron_disabled', 'cron_never_run', 'cron_late', 'cron_stuck', 'cron_failures', 'cron_mode'];
    public const QUEUE_KEYS = ['queue_pending', 'queue_oldest', 'queue_abandoned'];

    public static function bounded(mixed $value, int $default, int $max): int
    {
        return is_numeric($value) ? max(0, min($max, (int) $value)) : $default;
    }

    /**
     * Clé d'une action. L'action des OLA a changé de classe dans GLPI 12 (Item_Ola) : elle garde la clé
     * de GLPI 11, pour que la liste choisie reste valable après une mise à jour de GLPI.
     */
    public static function taskKey(string $itemtype, string $name): string
    {
        $key = $itemtype . '::' . $name;

        return $key === 'Item_Ola::olaticket' ? 'OlaLevel_Ticket::olaticket' : $key;
    }

    /**
     * Liste enregistrée (JSON ou formulaire). Rien d'enregistré : la liste par défaut ; une liste
     * vide est un choix.
     *
     * @return list<string>
     */
    public static function essential(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_array($value)) {
            return self::DEFAULT_ESSENTIAL;
        }

        return array_values(array_unique(array_filter(
            $value,
            static fn (mixed $key): bool => is_string($key) && preg_match('/^[A-Za-z0-9_\\\\]+::[A-Za-z0-9_]+$/', $key) === 1
        )));
    }

    /**
     * Exceptions justifiées : contrôles connus seulement, texte sur une ligne sans balise.
     *
     * @param list<string>|null $keys contrôles admis (par défaut ceux de la santé de GLPI)
     * @return array<string, string>
     */
    public static function exceptions(mixed $value, ?array $keys = null): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        $exceptions = [];
        foreach ($keys ?? array_merge(self::CRON_KEYS, self::QUEUE_KEYS) as $key) {
            $reason = is_array($value) && is_string($value[$key] ?? null) ? $value[$key] : '';
            $reason = trim((string) preg_replace('/\s+/u', ' ', strip_tags($reason)));
            if ($reason !== '') {
                $exceptions[$key] = mb_substr($reason, 0, self::REASON_MAX);
            }
        }

        return $exceptions;
    }

    public static function inWindow(int $hour, int $hourmin, int $hourmax): bool
    {
        if ($hourmin < $hourmax) {
            return $hour >= $hourmin && $hour < $hourmax;
        }

        // Plage à cheval sur minuit ; deux heures égales n'autorisent aucune heure.
        return $hourmin > $hourmax && ($hour >= $hourmin || $hour < $hourmax);
    }

    /** Premier moment à partir de $due où la plage horaire autorise le lancement ; null : jamais. */
    public static function firstOpportunity(int $due, int $hourmin, int $hourmax): ?int
    {
        if ($hourmin === $hourmax) {
            return null;
        }
        if (self::inWindow((int) date('G', $due), $hourmin, $hourmax)) {
            return $due;
        }
        $start = (new \DateTimeImmutable('@' . $due))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->setTime($hourmin, 0);
        if ($start->getTimestamp() <= $due) {
            $start = $start->modify('+1 day');
        }

        return $start->getTimestamp();
    }

    /** @param Task $task */
    private static function grace(array $task, int $factor): int
    {
        return max(($factor - 1) * $task['frequency'], $task['mode'] === self::MODE_CLI ? self::GRACE_CLI : self::GRACE_GLPI);
    }

    /**
     * Action planifiée, déjà lancée, qui aurait dû repartir depuis plus de N fois sa fréquence, plage
     * horaire et mode de lancement compris.
     *
     * @param Task $task
     */
    public static function isLate(array $task, int $factor, int $now): bool
    {
        if ($factor === 0 || $task['state'] !== self::STATE_WAITING || $task['lastrun'] === null) {
            return false;
        }
        $first = self::firstOpportunity($task['next_run'] ?? $task['lastrun'] + $task['frequency'], $task['hourmin'], $task['hourmax']);

        return $first === null
            ? $now - $task['lastrun'] > self::grace($task, $factor)
            : $now - $first > self::grace($task, $factor);
    }

    /**
     * Action planifiée jamais lancée. Une action enregistrée depuis peu a le même délai qu'une autre.
     *
     * @param Task $task
     */
    public static function isNeverRun(array $task, int $factor, int $now): bool
    {
        return $task['state'] === self::STATE_WAITING
            && $task['lastrun'] === null
            && ($task['created'] === null || $now - $task['created'] > self::grace($task, max(1, $factor)));
    }

    /** @param Task $task */
    public static function isStuck(array $task, int $hours, int $now): bool
    {
        return $hours > 0
            && $task['state'] === self::STATE_RUNNING
            && ($task['lastrun'] === null || $now - $task['lastrun'] > $hours * 3600);
    }

    /**
     * Échec dans les journaux récents, ou action que GLPI 12 ne relancera plus. Une action désactivée
     * ne compte pas.
     *
     * @param Task $task
     */
    public static function isFailing(array $task): bool
    {
        return $task['state'] !== self::STATE_DISABLED
            && ($task['failures'] > 0 || in_array($task['state'], [self::STATE_ERROR, self::STATE_ABORTED], true));
    }

    /**
     * Action activée, lancée par les visiteurs de GLPI alors que le cron du système est possible.
     *
     * @param Task $task
     */
    public static function isWebMode(array $task): bool
    {
        return $task['state'] !== self::STATE_DISABLED
            && $task['mode'] === self::MODE_GLPI
            && ($task['allowmode'] & self::MODE_CLI) !== 0;
    }

    /** Envois abandonnés : GLPI purge la file, un « zéro » ne prouve rien s'il garde moins de 7 jours. */
    public static function abandonedStatus(int $abandoned, ?int $retentionDays): string
    {
        if ($abandoned > 0) {
            return ExposureRules::STATUS_WARNING;
        }

        return $retentionDays !== null && $retentionDays > 0 && $retentionDays < self::RECENT_DAYS
            ? ExposureRules::STATUS_UNVERIFIABLE
            : ExposureRules::STATUS_OK;
    }
}
