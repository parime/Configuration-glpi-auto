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

namespace GlpiPlugin\Configurationglpiauto\Audit;

/**
 * Issue #582 : calculs purs du contrôle « Versions de GLPI et des plugins » (sans base ni GLPI,
 * testés unitairement). Les données viennent toutes du cœur (voir `Checks\SoftwareVersionsCheck`) :
 * valeur `found_new_version` enregistrée par la tâche native `checkupdate`, journal de cette tâche,
 * colonne `highest_available_version` des plugins remplie par la place de marché native.
 */
final class SoftwareVersions
{
    /** Écart (en versions publiées) à partir duquel le retard devient critique ; 0 = contrôle désactivé. */
    public const DEFAULT_GAP = 3;

    public const MAX_GAP = 100;

    public const TASK_OK        = 'ok';
    public const TASK_MISSING   = 'missing';
    public const TASK_DISABLED  = 'disabled';
    public const TASK_NEVER_RUN = 'never_run';
    public const TASK_STALE     = 'stale';
    public const TASK_FAILED    = 'failed';

    /** États de `glpi_crontasks` et `glpi_crontasklogs` (CronTask::STATE_DISABLE, CronTaskLog::STATE_RUN / STATE_ERROR). */
    private const CRON_DISABLED = 0;
    private const LOG_RUN       = 1;
    private const LOG_ERROR     = 3;

    /**
     * Partie numérique d'une version (« 11.0.12-dev » donne « 11.0.12 »), comme le fait le cœur
     * avant de comparer (Toolbox::checkNewVersionAvailable()).
     */
    public static function normalize(string $version): string
    {
        return rtrim((string) preg_replace('/^((\d+\.?)+).*$/', '$1', trim($version)), '.');
    }

    /**
     * Vrai si une version plus récente est connue. Version connue vide ou illisible : faux, rien
     * n'est supposé.
     */
    public static function isOutdated(string $installed, string $known): bool
    {
        $known = self::normalize($known);
        if ($known === '' || !preg_match('/^\d/', $known)) {
            return false;
        }

        return version_compare(self::normalize($installed), $known, '<');
    }

    /**
     * Nombre MINIMAL de versions publiées entre les deux : seules deux versions sont connues
     * localement, les versions intermédiaires sont comptées au plus bas (11.0.12 vers 11.0.15 : 3 ;
     * 11.0.12 vers 11.1.2 : au moins 11.1.0, 11.1.1 et 11.1.2, soit 3 ; 10.0.18 vers 11.0.0 : 1).
     */
    public static function gap(string $installed, string $latest): int
    {
        if (!self::isOutdated($installed, $latest)) {
            return 0;
        }

        $from = self::parts($installed);
        $to   = self::parts($latest);
        foreach ([0, 1] as $level) {
            if ($to[$level] !== $from[$level]) {
                // Saut de niveau : chaque niveau supérieur franchi compte une version, puis les
                // versions du niveau inférieur de la cible (de .0 à la valeur cible).
                $gap = max(1, $to[$level] - $from[$level]);
                for ($lower = $level + 1; $lower < 3; $lower++) {
                    $gap += $to[$lower];
                }

                return $gap;
            }
        }

        return max(1, $to[2] - $from[2]);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function parts(string $version): array
    {
        $parts = array_map('intval', explode('.', self::normalize($version))) + [0, 0, 0];

        return [$parts[0], $parts[1], $parts[2]];
    }

    /**
     * État de la tâche native de vérification des mises à jour.
     *
     * @param array<string, mixed>|null $task      ligne de `glpi_crontasks`, null si absente
     * @param array<string, mixed>|null $lastLog   dernière ligne « exécution » ou « erreur » de son journal
     * @param list<string>              $okFormats messages de réussite du cœur (anglais et langue courante)
     * @param list<string>              $koFormats messages d'échec du cœur (anglais et langue courante)
     */
    public static function taskState(?array $task, ?array $lastLog, int $now, array $okFormats, array $koFormats): string
    {
        if ($task === null) {
            return self::TASK_MISSING;
        }
        if ((int) ($task['state'] ?? 0) === self::CRON_DISABLED) {
            return self::TASK_DISABLED;
        }
        $lastRun = strtotime((string) ($task['lastrun'] ?? ''));
        if ($lastRun === false || empty($task['lastrun'])) {
            return self::TASK_NEVER_RUN;
        }
        if ($lastLog !== null && self::lastRunFailed($lastLog, $okFormats, $koFormats)) {
            return self::TASK_FAILED;
        }
        // Deux périodes manquées (plus un jour de marge) : les actions automatiques ne tournent plus.
        $frequency = max(3600, (int) ($task['frequency'] ?? 0));
        if ($now - $lastRun > 2 * $frequency + 86400) {
            return self::TASK_STALE;
        }

        return self::TASK_OK;
    }

    /**
     * Le cœur écrit le résultat de la vérification dans le journal, dans la langue de la session
     * qui a lancé la tâche. Un message reconnu comme une erreur du cœur, ou une exécution en erreur,
     * vaut échec ; un message non reconnu (autre langue) n'est jamais compté comme un échec.
     *
     * @param array<string, mixed> $log
     * @param list<string>         $okFormats
     * @param list<string>         $koFormats
     */
    public static function lastRunFailed(array $log, array $okFormats, array $koFormats): bool
    {
        if ((int) ($log['state'] ?? 0) === self::LOG_ERROR) {
            return true;
        }
        if ((int) ($log['state'] ?? 0) !== self::LOG_RUN) {
            return false;
        }
        $content = trim((string) ($log['content'] ?? ''));
        if (self::matchesAny($content, $okFormats)) {
            return false;
        }

        return self::matchesAny($content, $koFormats);
    }

    /**
     * Un format sans partie variable doit être identique ; avec une partie variable (%s), seul le
     * texte qui la précède est comparé, car le journal du cœur tronque le message à 200 caractères.
     *
     * @param list<string> $formats formats sprintf du cœur
     */
    public static function matchesAny(string $content, array $formats): bool
    {
        foreach ($formats as $format) {
            $position = strpos($format, '%s');
            if ($position === false ? $content === $format : ($position > 0 && str_starts_with($content, substr($format, 0, $position)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compatibilité déclarée par le plugin (fichier setup.php : `requirements.glpi.min` inclus,
     * `max` exclu, comme Plugin::checkGlpiVersion()). Null si le plugin ne déclare rien.
     *
     * @param array<string, mixed> $requirements
     */
    public static function isCompatible(string $glpiVersion, array $requirements): ?bool
    {
        $glpi = $requirements['glpi'] ?? null;
        if (!is_array($glpi) || (!isset($glpi['min']) && !isset($glpi['max']))) {
            return null;
        }
        $version = self::normalize($glpiVersion);
        if (isset($glpi['min']) && version_compare($version, (string) $glpi['min'], '<')) {
            return false;
        }

        return !(isset($glpi['max']) && version_compare($version, (string) $glpi['max'], '>='));
    }

    /**
     * Seuil réglé, borné ; 0 désactive le contrôle.
     */
    public static function threshold(mixed $value): int
    {
        return max(0, min(self::MAX_GAP, (int) ($value ?? self::DEFAULT_GAP)));
    }
}
