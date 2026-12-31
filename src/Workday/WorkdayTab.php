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

use Central;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\Team\Badges;
use GlpiPlugin\Configurationglpiauto\Team\Challenge;
use GlpiPlugin\Configurationglpiauto\Team\ChallengeBoard;
use GlpiPlugin\Configurationglpiauto\Team\TeamSettings;
use Session;

/**
 * Issue #348 : onglet « Ma journée » de l'accueil de GLPI (interface standard). Aucune entrée de menu ;
 * désactivé par défaut, réglé dans la page du plugin (WorkdaySettings). Lecture seule.
 *
 * Il complète la vue personnelle et le tableau de bord de GLPI, qui affichent déjà les listes de tickets
 * par statut et le planning en liste : ici, les tickets sont rangés par priorité de traitement, le temps
 * restant avance seul et la journée tient sur un écran.
 */
class WorkdayTab extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Ma journée', 'configurationglpiauto');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return $item instanceof Central && self::visibleBlocks(WorkdaySettings::get()) !== []
            ? self::createTabEntry(self::getTypeName(), 0, null, 'ti ti-sun-high')
            : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans appeler getTabNameForItem().
        $settings = WorkdaySettings::get();
        $blocks = self::visibleBlocks($settings);
        if (!$item instanceof Central || $blocks === []) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@configurationglpiauto/workday/tab.html.twig',
            self::view($settings, $blocks, (int) strtotime((string) ($_SESSION['glpi_currenttime'] ?? 'now')))
        );

        return true;
    }

    /**
     * Blocs activés que la personne connectée a le droit de lire ; aucun si l'onglet n'est pas proposé à
     * son profil.
     *
     * @param array{enabled: bool, blocks: list<string>, alert_hours: int, profiles: list<int>} $settings
     * @return list<string>
     */
    public static function visibleBlocks(array $settings): array
    {
        // Issue #337 : défis et badges, réglés à part, s'ajoutent aux blocs de l'onglet.
        if ($settings['enabled']) {
            $settings['blocks'] = array_merge($settings['blocks'], TeamSettings::blocks());
        }
        if (
            Session::getCurrentInterface() !== 'central'
            || !WorkdaySettings::isOffered($settings, (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0))
        ) {
            return [];
        }

        return array_values(array_filter(
            $settings['blocks'],
            static fn (string $block): bool => match ($block) {
                WorkdaySettings::BLOCK_AGENDA  => DayAgenda::canView(),
                TeamSettings::BLOCK_CHALLENGES => Challenge::canView(),
                TeamSettings::BLOCK_BADGES     => Badges::isOffered(TeamSettings::get()),
                default                        => AssignedTickets::canView(),
            }
        ));
    }

    /**
     * @param array{enabled: bool, blocks: list<string>, alert_hours: int, profiles: list<int>} $settings
     * @param list<string> $blocks
     * @return array<string, mixed>
     */
    public static function view(array $settings, array $blocks, int $now): array
    {
        $shown = static fn (string $block): bool => in_array($block, $blocks, true);
        $hours = $settings['alert_hours'];

        return [
            'now'          => $now,
            'alert_hours'  => $hours,
            'time_labels'  => RemainingTime::labels(),
            'settings_url' => ConfigSettings::canView() ? ConfigSettings::url(ConfigSettings::TAB_WORKDAY) : null,
            'levels'       => [
                'urgency'     => \Ticket::getUrgencyName(AssignedTickets::HIGH),
                'urgency_top' => \Ticket::getUrgencyName(AssignedTickets::HIGH + 1),
                'impact'      => \Ticket::getImpactName(AssignedTickets::HIGH),
                'impact_top'  => \Ticket::getImpactName(AssignedTickets::HIGH + 1),
            ],
            'priorities'   => $shown(WorkdaySettings::BLOCK_PRIORITIES) ? AssignedTickets::priorities() : null,
            'deadlines'    => $shown(WorkdaySettings::BLOCK_DEADLINES) ? [
                'items'       => AssignedTickets::deadlines($now, $hours),
                'url'         => AssignedTickets::deadlinesUrl($hours),
                'waiting'     => AssignedTickets::countWaiting(),
                'waiting_url' => AssignedTickets::waitingUrl(),
            ] : null,
            'agenda'       => $shown(WorkdaySettings::BLOCK_AGENDA) ? DayAgenda::today($now) : null,
            'challenges'   => $shown(TeamSettings::BLOCK_CHALLENGES) ? ChallengeBoard::view($now) : null,
            'badges'       => $shown(TeamSettings::BLOCK_BADGES) ? Badges::view(TeamSettings::get(), $now) : null,
            'badges_url'   => FrontUrl::get('badge.form.php'),
        ];
    }
}
