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

use Config as CoreConfig;
use Session;

/**
 * Issue #337 : réglages des défis d'équipe et des badges personnels. Rangés, comme ceux de « Ma journée »
 * où ils s'affichent, dans la configuration de GLPI (contexte du plugin, déjà couvert par la sauvegarde).
 *
 * Les deux fonctions sont désactivées par défaut et se règlent séparément.
 */
final class TeamSettings
{
    public const CONTEXT = 'plugin:configurationglpiauto';

    public const BLOCK_CHALLENGES = 'challenges';
    public const BLOCK_BADGES = 'badges';

    /** Seuil proposé pour chaque badge ; 0 le désactive. */
    public const DEFAULT_THRESHOLDS = [
        Badges::LASTING   => 10,
        Badges::ON_TIME   => 10,
        Badges::KNOWLEDGE => 1,
    ];
    public const MAX_THRESHOLD = 1000;

    /** Clés enregistrées dans glpi_configs (contexte CONTEXT). */
    public const KEYS = ['team_challenges_enabled', 'team_badges_enabled', 'team_badge_thresholds', 'team_badge_groups'];

    /**
     * Valeurs enregistrées ou postées rendues sûres.
     *
     * @param array<string, mixed> $raw
     * @return array{challenges: bool, badges: bool, thresholds: array<string, int>, groups: list<int>}
     */
    public static function normalize(array $raw): array
    {
        $posted = self::values($raw['team_badge_thresholds'] ?? null);
        $thresholds = [];
        foreach (self::DEFAULT_THRESHOLDS as $badge => $default) {
            $value = filter_var($posted[$badge] ?? null, FILTER_VALIDATE_INT);
            $thresholds[$badge] = $value === false ? $default : max(0, min(self::MAX_THRESHOLD, $value));
        }
        $groups = array_map('intval', array_filter(self::values($raw['team_badge_groups'] ?? null), 'is_numeric'));

        return [
            'challenges' => !empty($raw['team_challenges_enabled']),
            'badges'     => !empty($raw['team_badges_enabled']),
            'thresholds' => $thresholds,
            'groups'     => array_values(array_unique(array_filter($groups, static fn (int $id): bool => $id > 0))),
        ];
    }

    /**
     * Liste enregistrée (JSON) ou postée (tableau).
     *
     * @return array<mixed>
     */
    private static function values(mixed $value): array
    {
        $value = is_string($value) ? json_decode($value, true) : $value;

        return is_array($value) ? $value : [];
    }

    /** @return array{challenges: bool, badges: bool, thresholds: array<string, int>, groups: list<int>} */
    public static function get(): array
    {
        return self::normalize(CoreConfig::getConfigurationValues(self::CONTEXT, self::KEYS));
    }

    /**
     * Blocs que ces réglages ajoutent à l'onglet « Ma journée ».
     *
     * @return list<string>
     */
    public static function blocks(): array
    {
        $settings = self::get();

        return array_keys(array_filter([
            self::BLOCK_CHALLENGES => $settings['challenges'],
            self::BLOCK_BADGES     => $settings['badges'] && array_filter($settings['thresholds']) !== [],
        ]));
    }

    /**
     * Enregistre le formulaire ; droits déjà vérifiés par ConfigSettings::handle().
     *
     * @param array<string, mixed> $post
     */
    public static function save(array $post): void
    {
        $settings = self::normalize($post);
        CoreConfig::setConfigurationValues(self::CONTEXT, [
            'team_challenges_enabled' => $settings['challenges'] ? 1 : 0,
            'team_badges_enabled'     => $settings['badges'] ? 1 : 0,
            'team_badge_thresholds'   => json_encode($settings['thresholds']),
            'team_badge_groups'       => json_encode($settings['groups']),
        ]);
        Session::addMessageAfterRedirect(__('Réglages des défis et des badges enregistrés.', 'configurationglpiauto'));
    }

    public static function uninstall(): void
    {
        CoreConfig::deleteConfigurationValues(self::CONTEXT, self::KEYS);
    }
}
