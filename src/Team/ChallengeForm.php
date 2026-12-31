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

use Entity;
use GlpiPlugin\Configurationglpiauto\Compat\ReAuth;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use Group;
use Session;

/**
 * Issue #337 : sous-page « Défis et badges » des réglages. Elle prépare les défis ; leur progression et
 * leurs résultats sont dans l'onglet « Ma journée » de l'accueil.
 */
final class ChallengeForm
{
    /** @param array<string, mixed> $post */
    public static function isPost(array $post): bool
    {
        return isset($post['save_team']) || isset($post['save_challenge']) || isset($post['delete_challenge']);
    }

    /** @param array<string, mixed> $post */
    public static function handle(array $post): void
    {
        if (isset($post['save_team'])) {
            // Groupes déjà choisis dans une entité que la personne ne voit pas : gardés.
            $hidden = array_diff(TeamSettings::get()['groups'], array_keys(self::visibleGroups()));
            $posted = is_array($post['team_badge_groups'] ?? null) ? $post['team_badge_groups'] : [];
            TeamSettings::save(['team_badge_groups' => array_merge($posted, $hidden)] + $post);
        } elseif (isset($post['save_challenge'])) {
            self::saveChallenge($post);
        } else {
            $challenge = new Challenge();
            $id = (int) $post['delete_challenge'];
            $done = $challenge->can($id, PURGE) && $challenge->delete(['id' => $id], true);
            self::message($done ? __('Défi supprimé.', 'configurationglpiauto') : __('Ce défi n\'existe plus ou ne vous est pas accessible.', 'configurationglpiauto'), $done);
        }
    }

    private static function message(string $text, bool $done): void
    {
        Session::addMessageAfterRedirect(htmlescape($text), false, $done ? INFO : ERROR);
    }

    /** @param array<string, mixed> $post */
    private static function saveChallenge(array $post): void
    {
        $input = self::normalize($post);
        $challenge = new Challenge();
        $id = (int) ($post['challenge_id'] ?? 0);
        $error = self::error($input, date('Y-m-d'));
        if ($error === null && !self::isTeamGroup((int) $input['groups_id'], (int) $input['entities_id'])) {
            $error = __('Choisissez un groupe à qui l\'on peut attribuer des tickets dans cette entité.', 'configurationglpiauto');
        }
        if ($error === null && Challenge::countMembers((int) $input['groups_id']) < Challenge::MIN_MEMBERS) {
            $error = sprintf(__('Ce groupe a moins de %d membres actifs : le chiffre désignerait une personne.', 'configurationglpiauto'), Challenge::MIN_MEMBERS);
        }
        if ($error !== null) {
            self::message(__('Défi non enregistré.', 'configurationglpiauto') . ' ' . $error, false);

            return;
        }
        $candidate = $input;
        if ($id > 0) {
            // La nouvelle portée doit être permise, comme l'actuelle.
            $done = $challenge->can($id, UPDATE) && !$challenge->isFinal()
                && (new Challenge())->can(-1, CREATE, $candidate)
                && $challenge->update(['id' => $id] + $input);
        } else {
            $done = $challenge->can(-1, CREATE, $candidate) && $challenge->add($input) !== false;
        }
        self::message($done ? __('Défi enregistré.', 'configurationglpiauto') : __('Ce défi n\'existe plus ou ne vous est pas accessible.', 'configurationglpiauto'), $done);
    }

    /**
     * Champs postés, au bon type et bornés.
     *
     * @param array<string, mixed> $post
     * @return array<string, int|float|string>
     */
    public static function normalize(array $post): array
    {
        $text = static fn (string $key): string => is_scalar($post[$key] ?? null) ? trim((string) $post[$key]) : '';
        $indicator = in_array($text('indicator'), Indicator::ALL, true) ? $text('indicator') : '';

        return [
            'name'         => mb_substr($text('name'), 0, 100),
            'groups_id'    => max(0, (int) $text('groups_id')),
            'entities_id'  => (int) $text('entities_id'),
            'is_recursive' => $text('is_recursive') === '1' ? 1 : 0,
            'indicator'    => $indicator,
            'target'       => Indicator::floorTenth((float) str_replace(',', '.', $text('target'))),
            'begin_date'   => $text('begin_date'),
            'end_date'     => $text('end_date'),
            'min_tickets'  => max(Challenge::LEAST_MIN_TICKETS, min(10000, (int) ($text('min_tickets') ?: Challenge::DEFAULT_MIN_TICKETS))),
            'old_days'     => max(1, min(3650, (int) ($text('old_days') ?: Challenge::DEFAULT_OLD_DAYS))),
        ];
    }

    /**
     * Première erreur de saisie, ou null.
     *
     * @param array<string, int|float|string> $input
     */
    public static function error(array $input, string $today): ?string
    {
        $indicator = (string) $input['indicator'];
        if ($indicator === '') {
            return __('Choisissez un indicateur.', 'configurationglpiauto');
        }
        if ($input['target'] < 1 || $input['target'] > Indicator::max($indicator)) {
            return sprintf(__('L\'objectif doit être compris entre 1 et %d.', 'configurationglpiauto'), Indicator::max($indicator));
        }
        $begin = (string) $input['begin_date'];
        $end = (string) $input['end_date'];
        $days = ChallengePeriod::isDate($begin) && ChallengePeriod::isDate($end) ? ChallengePeriod::days($begin, $end) : 0;
        if ($days < 1 || $days > ChallengePeriod::MAX_DAYS || $end < $today) {
            return __('Indiquez un premier et un dernier jour, un an au plus, qui ne soient pas déjà passés.', 'configurationglpiauto');
        }

        return null;
    }

    /** Groupe lisible, à qui l'on attribue des tickets, disponible dans cette entité. */
    private static function isTeamGroup(int $groupId, int $entityId): bool
    {
        $group = new Group();
        if ($groupId <= 0 || !ReAuth::canRead($group, $groupId) || empty($group->fields['is_assign'])) {
            return false;
        }
        $owner = (int) $group->fields['entities_id'];

        return $owner === $entityId
            || (!empty($group->fields['is_recursive']) && in_array($owner, array_map('intval', getAncestorsOf('glpi_entities', $entityId)), true));
    }

    /**
     * Données de la sous-page (templates/team/_settings.html.twig).
     *
     * @return array<string, mixed>
     */
    public static function view(mixed $edited): array
    {
        $settings = TeamSettings::get();
        $descriptions = Indicator::descriptions();
        $canEdit = ConfigSettings::canEdit();
        $rows = [];
        foreach ((new Challenge())->find([], ['end_date DESC', 'id DESC'], 200) as $row) {
            $challenge = new Challenge();
            if (!$challenge->can((int) $row['id'], READ)) {
                continue;
            }
            $rows[] = ChallengeBoard::summary($challenge, $descriptions) + ['edit_url' => ConfigSettings::url(ConfigSettings::TAB_TEAM) . '&challenge=' . $challenge->getID() . '#cga-challenge-form'];
        }

        $form = [
            'id' => 0, 'name' => '', 'groups_id' => 0, 'entities_id' => (int) ($_SESSION['glpiactive_entity'] ?? 0), 'is_recursive' => 1,
            'indicator' => Indicator::LASTING, 'target' => 90, 'min_tickets' => Challenge::DEFAULT_MIN_TICKETS, 'old_days' => Challenge::DEFAULT_OLD_DAYS,
            'begin_date' => date('Y-m-01', (int) strtotime('first day of next month')), 'end_date' => date('Y-m-t', (int) strtotime('first day of next month')),
        ];
        $challenge = new Challenge();
        if (is_string($edited) && ctype_digit($edited) && $challenge->can((int) $edited, UPDATE) && !$challenge->isFinal()) {
            $form = array_intersect_key($challenge->fields, $form);
        }

        return [
            'settings'         => $settings,
            'badges'           => Badges::descriptions(),
            'max_threshold'    => TeamSettings::MAX_THRESHOLD,
            'indicators'       => $descriptions,
            'challenges'       => $rows,
            'form'             => $form,
            'zone'             => ChallengePeriod::serverZone()->getName(),
            'grace_days'       => ChallengePeriod::GRACE_DAYS,
            'min_members'      => Challenge::MIN_MEMBERS,
            'least_tickets'    => Challenge::LEAST_MIN_TICKETS,
            'workday_enabled'  => \GlpiPlugin\Configurationglpiauto\Workday\WorkdaySettings::get()['enabled'],
            'workday_url'      => ConfigSettings::url(ConfigSettings::TAB_WORKDAY),
            'new_url'          => ConfigSettings::url(ConfigSettings::TAB_TEAM),
            'group_dropdown'   => $canEdit ? Group::dropdown(['name' => 'groups_id', 'value' => $form['groups_id'], 'entity' => $_SESSION['glpiactiveentities'] ?? [], 'condition' => ['is_assign' => 1], 'width' => '100%', 'display' => false, 'comments' => false]) : '',
            'entity_dropdown'  => $canEdit ? Entity::dropdown(['name' => 'entities_id', 'value' => $form['entities_id'], 'entity' => $_SESSION['glpiactiveentities'] ?? [], 'width' => '100%', 'display' => false, 'comments' => false]) : '',
            'badge_groups_dropdown' => $canEdit ? (string) \Dropdown::showFromArray('team_badge_groups', self::visibleGroups(), ['multiple' => true, 'values' => $settings['groups'], 'width' => '100%', 'display' => false]) : '',
        ];
    }

    /** @return array<int, string> */
    private static function visibleGroups(): array
    {
        $names = [];
        foreach ((new Group())->find(['is_assign' => 1] + getEntitiesRestrictCriteria('glpi_groups', '', '', true), ['completename']) as $row) {
            $names[(int) $row['id']] = (string) $row['completename'];
        }

        return $names;
    }
}
