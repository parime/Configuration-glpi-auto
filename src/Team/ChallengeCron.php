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

use CronTask;

/**
 * Issue #337 : enregistre chaque jour le résultat des défis terminés. Sans défi, ne fait rien.
 */
final class ChallengeCron
{
    public const TASK_NAME = 'teamchallenges';

    /**
     * @param string $name nom de la tâche, imposé par le contrat CronTask::cronInfo()
     * @return array{description: string}
     */
    public static function cronInfo($name): array
    {
        return ['description' => __('Enregistre le résultat des défis d\'équipe terminés', 'configurationglpiauto')];
    }

    /** Nom imposé par CronTask::launch() : `cron{$name}`. */
    public static function cronTeamchallenges(CronTask $task): int
    {
        $count = TeamSettings::get()['challenges'] ? Challenge::closeFinished(time()) : 0;
        $task->addVolume($count);

        return $count > 0 ? 1 : 0;
    }
}
