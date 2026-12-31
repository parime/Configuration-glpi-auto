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

namespace GlpiPlugin\Configurationglpiauto\Workday;

/**
 * Issue #348 : temps restant avant une échéance, en clair. Le même calcul est refait dans le navigateur
 * (public/js/workday.js) avec les libellés de labels(), pour que l'affichage avance sans rien recharger.
 * Temps réel (nuits et week-ends compris) : l'échéance de GLPI tient déjà compte du calendrier du SLA.
 */
final class RemainingTime
{
    public const OVERDUE = 'overdue';
    public const NEAR = 'near';
    public const LATER = 'later';

    public static function state(int $seconds, int $alertHours): string
    {
        return match (true) {
            $seconds < 0                       => self::OVERDUE,
            $seconds <= $alertHours * 3600     => self::NEAR,
            default                            => self::LATER,
        };
    }

    /**
     * Formats traduits : %1$d et %2$d sont des nombres, %s une durée.
     *
     * @return array{left: string, late: string, minutes: string, hours: string, days: string, underminute: string}
     */
    public static function labels(): array
    {
        return [
            'left'        => __('Reste %s', 'configurationglpiauto'),
            'late'        => __('Dépassée de %s', 'configurationglpiauto'),
            'underminute' => __('moins d\'une minute', 'configurationglpiauto'),
            'minutes'     => __('%1$d min', 'configurationglpiauto'),
            'hours'       => __('%1$d h %2$d min', 'configurationglpiauto'),
            'days'        => __('%1$d j %2$d h', 'configurationglpiauto'),
        ];
    }

    /**
     * @param array{left: string, late: string, minutes: string, hours: string, days: string, underminute: string} $labels
     */
    public static function describe(int $seconds, array $labels): string
    {
        $minutes = intdiv(abs($seconds), 60);
        $duration = match (true) {
            $minutes < 1    => $labels['underminute'],
            $minutes < 60   => sprintf($labels['minutes'], $minutes),
            $minutes < 1440 => sprintf($labels['hours'], intdiv($minutes, 60), $minutes % 60),
            default         => sprintf($labels['days'], intdiv($minutes, 1440), intdiv($minutes % 1440, 60)),
        };

        return sprintf($seconds < 0 ? $labels['late'] : $labels['left'], $duration);
    }
}
