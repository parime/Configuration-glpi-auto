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

namespace GlpiPlugin\Configurationglpiauto\LoginGuard;

use CronTask;

/**
 * Issue #579 : purge quotidienne des essais de connexion notés par la protection et des blocages
 * terminés depuis plus de LoginGuard::PURGE_DAYS jours. Ne touche qu'aux tables du plugin (le
 * journal des événements de GLPI garde sa propre durée de conservation).
 */
final class LoginGuardCron
{
    public const TASK_NAME = 'loginguardpurge';

    /**
     * @param string $name nom de la tâche, imposé par le contrat CronTask::cronInfo()
     * @return array{description: string}
     */
    public static function cronInfo($name): array
    {
        return [
            'description' => __('Purge les anciens essais de connexion notés par la protection des connexions', 'configurationglpiauto'),
        ];
    }

    /**
     * Nom imposé par CronTask::launch() : `cron{$name}`.
     */
    public static function cronLoginguardpurge(CronTask $task): int
    {
        if (!LoginGuard::isInstalled()) {
            return 0;
        }
        $task->addVolume(LoginGuard::purge(LoginGuard::PURGE_DAYS, time()));

        return 1;
    }
}
