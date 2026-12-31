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

use Config as CoreConfig;
use GlpiPlugin\Configurationglpiauto\Team\TeamSettings;
use Profile as CoreProfile;
use Session;

/**
 * Issue #348 : réglages de l'onglet « Ma journée » de l'accueil. Rangés, comme ceux de l'antivirus, dans
 * la configuration de GLPI (contexte « plugin:configurationglpiauto ») : les profils retenus sont ceux de
 * ce serveur, un Blueprint n'a pas à les transporter. Ce contexte est déjà couvert par la sauvegarde.
 *
 * Désactivé par défaut.
 */
final class WorkdaySettings
{
    public const CONTEXT = 'plugin:configurationglpiauto';

    public const BLOCK_PRIORITIES = 'priorities';
    public const BLOCK_DEADLINES = 'deadlines';
    public const BLOCK_AGENDA = 'agenda';

    /** Blocs connus, dans leur ordre d'affichage. */
    public const BLOCKS = [self::BLOCK_PRIORITIES, self::BLOCK_DEADLINES, self::BLOCK_AGENDA];

    public const DEFAULT_ALERT_HOURS = 4;
    public const MAX_ALERT_HOURS = 168;

    /** Clés enregistrées dans glpi_configs (contexte CONTEXT). */
    public const KEYS = ['workday_enabled', 'workday_blocks', 'workday_alert_hours', 'workday_profiles'];

    /**
     * Valeurs enregistrées ou postées rendues sûres : blocs connus seulement, seuil borné, identifiants
     * de profils positifs. Sans réglage de blocs, tous sont affichés.
     *
     * @param array<string, mixed> $raw
     * @return array{enabled: bool, blocks: list<string>, alert_hours: int, profiles: list<int>}
     */
    public static function normalize(array $raw): array
    {
        $blocks = self::values($raw['workday_blocks'] ?? null);
        $hours = filter_var($raw['workday_alert_hours'] ?? null, FILTER_VALIDATE_INT);
        $profiles = array_map('intval', array_filter(self::values($raw['workday_profiles'] ?? null) ?? [], 'is_numeric'));

        return [
            'enabled'     => !empty($raw['workday_enabled']),
            'blocks'      => $blocks === null
                ? self::BLOCKS
                : array_values(array_filter(self::BLOCKS, static fn (string $block): bool => in_array($block, $blocks, true))),
            'alert_hours' => $hours === false ? self::DEFAULT_ALERT_HOURS : max(1, min(self::MAX_ALERT_HOURS, $hours)),
            'profiles'    => array_values(array_unique(array_filter($profiles, static fn (int $id): bool => $id > 0))),
        ];
    }

    /**
     * Liste enregistrée (JSON) ou postée (tableau) ; null si elle n'a jamais été réglée.
     *
     * @return array<mixed>|null
     */
    private static function values(mixed $value): ?array
    {
        $value = is_string($value) ? json_decode($value, true) : $value;

        return is_array($value) ? $value : null;
    }

    /**
     * @return array{enabled: bool, blocks: list<string>, alert_hours: int, profiles: list<int>}
     */
    public static function get(): array
    {
        return self::normalize(CoreConfig::getConfigurationValues(self::CONTEXT, self::KEYS));
    }

    /**
     * L'onglet est-il proposé à ce profil ? Aucun profil choisi : tous ceux de l'interface standard.
     *
     * @param array{enabled: bool, blocks: list<string>, alert_hours: int, profiles: list<int>} $settings
     */
    public static function isOffered(array $settings, int $profileId): bool
    {
        return $settings['enabled']
            && $settings['blocks'] !== []
            && ($settings['profiles'] === [] || in_array($profileId, $settings['profiles'], true));
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function isPost(array $post): bool
    {
        return isset($post['save_workday']);
    }

    /**
     * Enregistre le formulaire de l'onglet ; droits déjà vérifiés par ConfigSettings::handle().
     *
     * @param array<string, mixed> $post
     */
    public static function save(array $post): void
    {
        $settings = self::normalize([
            'workday_enabled'     => $post['workday_enabled'] ?? 0,
            // Aucune case cochée : aucun bloc (et non le réglage par défaut).
            'workday_blocks'      => is_array($post['workday_blocks'] ?? null) ? $post['workday_blocks'] : [],
            'workday_alert_hours' => $post['workday_alert_hours'] ?? null,
            'workday_profiles'    => is_array($post['workday_profiles'] ?? null) ? $post['workday_profiles'] : [],
        ]);
        CoreConfig::setConfigurationValues(self::CONTEXT, [
            'workday_enabled'     => $settings['enabled'] ? 1 : 0,
            'workday_blocks'      => json_encode($settings['blocks']),
            'workday_alert_hours' => $settings['alert_hours'],
            'workday_profiles'    => json_encode($settings['profiles']),
        ]);
        if ($settings['enabled'] && $settings['blocks'] === [] && TeamSettings::blocks() === []) {
            Session::addMessageAfterRedirect(
                __('Réglages enregistrés, mais aucun bloc n\'est coché : l\'onglet « Ma journée » n\'est pas affiché.', 'configurationglpiauto'),
                false,
                WARNING
            );

            return;
        }
        Session::addMessageAfterRedirect($settings['enabled']
            ? __('Onglet « Ma journée » activé sur l\'accueil de GLPI.', 'configurationglpiauto')
            : __('Réglages enregistrés : l\'onglet « Ma journée » n\'est pas affiché.', 'configurationglpiauto'));
    }

    /**
     * Données de l'onglet de réglages (templates/workday/_settings.html.twig).
     *
     * @return array<string, mixed>
     */
    public static function view(): array
    {
        $profiles = [];
        foreach ((new CoreProfile())->find(['interface' => 'central'], ['name']) as $row) {
            $profiles[(int) $row['id']] = (string) $row['name'];
        }

        return [
            'settings' => self::get(),
            'shown'    => self::get()['enabled'] && (self::get()['blocks'] !== [] || TeamSettings::blocks() !== []),
            'profiles' => $profiles,
            'max'      => self::MAX_ALERT_HOURS,
            'blocks'   => [
                self::BLOCK_PRIORITIES => [
                    'icon'  => 'ti ti-layout-grid',
                    'label' => __('Mes priorités', 'configurationglpiauto'),
                    'help'  => __('Tickets non résolus attribués à la personne ou à ses groupes, rangés en quatre cases selon l\'urgence et l\'impact.', 'configurationglpiauto'),
                ],
                self::BLOCK_DEADLINES => [
                    'icon'  => 'ti ti-hourglass-high',
                    'label' => __('Échéances proches', 'configurationglpiauto'),
                    'help'  => __('Temps restant avant l\'échéance de résolution calculée par GLPI ; les tickets en attente sont comptés à part.', 'configurationglpiauto'),
                ],
                self::BLOCK_AGENDA => [
                    'icon'  => 'ti ti-calendar-event',
                    'label' => __('Mon agenda du jour', 'configurationglpiauto'),
                    'help'  => __('Tâches planifiées des tickets, changements, problèmes et projets, rappels et événements du planning de GLPI.', 'configurationglpiauto'),
                ],
            ],
        ];
    }

    public static function uninstall(): void
    {
        CoreConfig::deleteConfigurationValues(self::CONTEXT, self::KEYS);
    }
}
