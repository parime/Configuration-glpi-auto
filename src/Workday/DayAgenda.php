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

use DateInterval;
use DateTime;
use DateTimeZone;
use Planning;
use Session;

/**
 * Issue #348 : agenda du jour de la personne connectée, lu par les classes du planning de GLPI
 * ($CFG_GLPI['planning_types'] et leur populatePlanning(), comme Planning::constructEventsArray()). Elles
 * contrôlent elles-mêmes le droit de lire chaque élément. Les calendriers externes (iCal) ne sont pas
 * repris : les lire demanderait un appel réseau à chaque ouverture de l'accueil.
 */
final class DayAgenda
{
    /** Éléments affichés au plus ; le reste est annoncé, avec le lien vers le planning. */
    public const LIMIT = 15;

    public const PAST = 'past';
    public const CURRENT = 'current';
    public const NEXT = 'next';

    public static function canView(): bool
    {
        return (bool) Session::haveRight(Planning::$rightname, Planning::READMY);
    }

    /**
     * @return array{items: list<array<string, mixed>>, more: int, url: string}
     */
    public static function today(int $now): array
    {
        global $CFG_GLPI;

        $begin = date('Y-m-d 00:00:00', $now);
        $end = date('Y-m-d 00:00:00', (int) strtotime('+1 day', (int) strtotime($begin)));
        $events = [];
        foreach ($CFG_GLPI['planning_types'] as $type) {
            $populate = [$type, 'populatePlanning'];
            if (!is_a($type, \CommonDBTM::class, true) || !is_callable($populate) || !$type::canView()) {
                continue;
            }
            $found = $populate([
                'who'              => (int) Session::getLoginUserID(),
                'whogroup'         => 0,
                'begin'            => $begin,
                'end'              => $end,
                'color'            => '',
                'event_type_color' => '',
                'state_done'       => true,
            ]);
            foreach (is_array($found) ? $found : [] as $event) {
                foreach (self::occurrences($event, $type, $begin, $end) as [$from, $to]) {
                    $events[] = self::item($event, $type, max($from, $begin), min($to, $end), $begin, $end, $now);
                }
            }
        }
        usort($events, static fn (array $a, array $b): int => [$a['begin'], $a['end'], $a['name']] <=> [$b['begin'], $b['end'], $b['name']]);

        return [
            'items' => array_slice($events, 0, self::LIMIT),
            'more'  => max(0, count($events) - self::LIMIT),
            'url'   => Planning::getSearchURL(),
        ];
    }

    /**
     * Débuts et fins qui touchent la journée. Un événement répété est développé par la méthode du planning
     * de GLPI, qui écrit les heures locales comme si elles étaient en temps universel.
     *
     * @param array<string, mixed> $event
     * @param class-string $type
     * @return list<array{0: string, 1: string}>
     */
    private static function occurrences(array $event, string $type, string $begin, string $end): array
    {
        $from = (string) ($event['begin'] ?? '');
        $to = (string) ($event['end'] ?? '');
        if ($from === '' || $to === '') {
            return [];
        }
        $rule = $event['rrule'] ?? [];
        $expand = [$type, 'getRsetFromRRuleField'];
        if (!is_array($rule) || $rule === [] || !is_callable($expand)) {
            return self::touches($from, $to, $begin, $end) ? [[$from, $to]] : [];
        }

        $utc = new DateTimeZone('UTC');
        $duration = max(0, (int) strtotime($to) - (int) strtotime($from));
        $interval = new DateInterval('PT' . $duration . 'S');
        $occurrences = [];
        $dates = $expand($rule, $from)->getOccurrencesBetween((new DateTime($begin, $utc))->sub($interval), new DateTime($end, $utc));
        foreach ($dates as $date) {
            $start = $date->format('Y-m-d H:i:s');
            $stop = (clone $date)->add($interval)->format('Y-m-d H:i:s');
            if (self::touches($start, $stop, $begin, $end)) {
                $occurrences[] = [$start, $stop];
            }
        }

        return $occurrences;
    }

    /** Vrai si [$from, $to[ a une partie dans la journée ; un élément sans durée compte à son heure. */
    public static function touches(string $from, string $to, string $begin, string $end): bool
    {
        return $from < $end && ($to > $begin || ($from === $to && $from === $begin));
    }

    /**
     * @param array<string, mixed> $event
     * @param class-string<\CommonDBTM> $type
     * @return array<string, mixed>
     */
    private static function item(array $event, string $type, string $from, string $to, string $begin, string $end, int $now): array
    {
        $at = date('Y-m-d H:i:s', $now);
        $icon = (string) $type::getIcon();
        $name = trim((string) ($event['name'] ?? ''));

        return [
            'begin'   => $from,
            'end'     => $to,
            'all_day' => $from === $begin && $to === $end,
            'from'    => substr($from, 11, 5),
            // Un élément qui continue demain finit « à minuit » pour cette journée.
            'to'      => $to === $end ? '24:00' : substr($to, 11, 5),
            'name'    => $name !== '' ? $name : __('Sans titre', 'configurationglpiauto'),
            'type'    => (string) $type::getTypeName(1),
            // Un événement du planning n'a pas d'icône propre : GLPI renvoie alors une icône invisible.
            'icon'    => $icon === '' || str_contains($icon, 'invisible') ? 'ti ti-calendar-event' : $icon,
            'url'     => (string) ($event['url'] ?? ''),
            'done'    => (int) ($event['state'] ?? Planning::INFO) === Planning::DONE,
            'moment'  => match (true) {
                $to <= $at && $from !== $to => self::PAST,
                $from <= $at                => $from === $to ? self::PAST : self::CURRENT,
                default                     => self::NEXT,
            },
        ];
    }
}
