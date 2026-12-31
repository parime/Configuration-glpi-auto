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

use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use Html;

/**
 * Issue #337 : bloc « Défis d'équipe » de l'onglet « Ma journée » : défis en cours ou à venir des groupes
 * de la personne, puis résultats enregistrés. Aucun nom de personne, aucun classement.
 */
final class ChallengeBoard
{
    /** Défis mesurés à chaque affichage, et résultats cités. */
    public const SHOWN = 6;
    public const HISTORY = 12;

    /**
     * @return array{current: list<array<string, mixed>>, history: list<array<string, mixed>>, zone: string, new_url: string|null}
     */
    public static function view(int $now): array
    {
        $descriptions = Indicator::descriptions();
        $current = [];
        foreach (self::visible(['date_result' => null], ['end_date ASC', 'id ASC'], self::SHOWN) as $challenge) {
            $current[] = self::progress($challenge, $descriptions, $now);
        }
        $history = [];
        foreach (self::visible(['NOT' => ['date_result' => null]], ['end_date DESC', 'id DESC'], self::HISTORY) as $challenge) {
            $history[] = self::summary($challenge, $descriptions) + self::figures($challenge, [
                'total' => (int) $challenge->fields['result_total'],
                'good'  => (int) $challenge->fields['result_good'],
                'value' => $challenge->fields['result_value'] === null ? null : (float) $challenge->fields['result_value'],
            ]);
        }

        return [
            'current' => $current,
            'history' => $history,
            'zone'    => ChallengePeriod::serverZone()->getName(),
            // Liste vide : le bouton pour préparer un défi, à qui peut régler le plugin.
            'new_url' => ConfigSettings::canEdit()
                ? ConfigSettings::url(ConfigSettings::TAB_TEAM) . '#cga-challenge-form'
                : null,
        ];
    }

    /**
     * Défis que la personne peut lire, ceux de ses groupes seulement si elle ne règle pas le plugin.
     *
     * @param array<string, mixed> $where
     * @param list<string> $order
     * @return list<Challenge>
     */
    private static function visible(array $where, array $order, int $limit): array
    {
        $groups = Challenge::sessionGroups();
        if (!Challenge::canCreate()) {
            if ($groups === []) {
                return [];
            }
            $where['groups_id'] = $groups;
        }
        $where['entities_id'] = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? [])) ?: [-1];
        $visible = [];
        foreach ((new Challenge())->find($where, $order, 200) as $row) {
            $challenge = new Challenge();
            if ($challenge->can((int) $row['id'], READ)) {
                $visible[] = $challenge;
            }
            if (count($visible) === $limit) {
                break;
            }
        }

        return $visible;
    }

    /**
     * @param array<string, array<string, string>> $descriptions
     * @return array<string, mixed>
     */
    public static function summary(Challenge $challenge, array $descriptions): array
    {
        $fields = $challenge->fields;
        $indicator = (string) $fields['indicator'];
        $description = $descriptions[$indicator] ?? $descriptions[Indicator::LASTING];

        return [
            'id'          => $challenge->getID(),
            'name'        => (string) $fields['name'] !== '' ? (string) $fields['name'] : $description['label'],
            'group'       => (string) \Dropdown::getDropdownName('glpi_groups', (int) $fields['groups_id']),
            'entity'      => (string) \Dropdown::getDropdownName('glpi_entities', (int) $fields['entities_id']),
            'recursive'   => !empty($fields['is_recursive']),
            'indicator'   => $indicator,
            'old_days'    => (int) $fields['old_days'],
            'min_tickets' => (int) $fields['min_tickets'],
            'begin'       => (string) Html::convDate($fields['begin_date']),
            'end'         => (string) Html::convDate($fields['end_date']),
            'target'      => self::label($indicator, (float) $fields['target']),
            'final'       => $challenge->isFinal(),
        ] + $description;
    }

    /**
     * @param array<string, array<string, string>> $descriptions
     * @return array<string, mixed>
     */
    private static function progress(Challenge $challenge, array $descriptions, int $now): array
    {
        $period = $challenge->period();
        $state = $period->state($now);
        $view = self::summary($challenge, $descriptions) + [
            'state'    => $state,
            'final_on' => (string) Html::convDate(date('Y-m-d', $period->finalAt())),
        ];
        if ($state === ChallengePeriod::UPCOMING) {
            return $view;
        }

        return $view + self::figures($challenge, $challenge->measure());
    }

    /**
     * @param array{total: int, good: int, value: float|null} $result
     * @return array<string, mixed>
     */
    private static function figures(Challenge $challenge, array $result): array
    {
        $indicator = (string) $challenge->fields['indicator'];
        $max = Indicator::max($indicator);
        $value = $result['value'];

        return [
            'total'       => $result['total'],
            'good'        => $indicator === Indicator::SATISFACTION ? null : $result['good'],
            'enough'      => $result['total'] >= (int) $challenge->fields['min_tickets'],
            'value'       => $value === null ? null : self::label($indicator, $value),
            'bar'         => $value === null ? 0 : (int) round($value * 100 / $max),
            'target_bar'  => (int) round((float) $challenge->fields['target'] * 100 / $max),
            'reached'     => $value !== null && self::reached($value, (float) $challenge->fields['target']),
        ];
    }

    /** Comparaison au dixième, sans l'imprécision des nombres décimaux. */
    public static function reached(float $value, float $target): bool
    {
        return (int) round($value * 10) >= (int) round($target * 10);
    }

    private static function label(string $indicator, float $value): string
    {
        $number = Html::formatNumber($value, false, 1);

        return $indicator === Indicator::SATISFACTION ? $number . ' / 5' : $number . ' %';
    }
}
