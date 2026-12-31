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

use CommonDBTM;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\Workday\AssignedTickets;
use Session;

/**
 * Issue #337 : défi d'une équipe (un groupe, une période, un indicateur, un objectif). La ligne garde le
 * résultat du groupe une fois la période terminée ; aucun chiffre par personne n'est calculé ni enregistré.
 *
 * Qui voit un défi : les membres du groupe, et les personnes qui règlent le plugin, à condition d'avoir
 * accès à TOUTES les entités comptées (un total ne doit rien apprendre sur une entité interdite). Qui le
 * règle : les droits de la page du plugin, avec le même accès aux entités.
 */
class Challenge extends CommonDBTM
{
    public const TABLE = 'glpi_plugin_configurationglpiauto_challenges';

    /** En dessous de cet effectif, un chiffre d'équipe désignerait une personne. */
    public const MIN_MEMBERS = 3;

    public const DEFAULT_MIN_TICKETS = 20;
    public const LEAST_MIN_TICKETS = 5;
    public const DEFAULT_OLD_DAYS = 30;

    public static function getTable($classname = null)
    {
        return self::TABLE;
    }

    public static function getTypeName($nb = 0): string
    {
        return _n('Défi d\'équipe', 'Défis d\'équipe', $nb, 'configurationglpiauto');
    }

    public static function getIcon(): string
    {
        return 'ti ti-target-arrow';
    }

    /** Liste et réglage des défis : onglet « Défis et badges » de la page du plugin. */
    public static function getSearchURL($full = true): string
    {
        return ConfigSettings::url(ConfigSettings::TAB_TEAM);
    }

    public static function getFormURL($full = true): string
    {
        return self::getSearchURL($full);
    }

    public static function getFormURLWithID($id = 0, $full = true): string
    {
        return self::getSearchURL($full) . '&challenge=' . (int) $id;
    }

    /**
     * Le nom de la table ne suit pas celui de la classe : GLPI ne sait construire le lien du nom que si le type
     * est donné.
     */
    public function rawSearchOptions(): array
    {
        return array_map(
            static fn (array $option): array => ($option['datatype'] ?? '') === 'itemlink' && $option['table'] === self::TABLE
                ? $option + ['itemtype' => self::class]
                : $option,
            parent::rawSearchOptions()
        );
    }

    public function isEntityAssign()
    {
        return true;
    }

    public function maybeRecursive()
    {
        return true;
    }

    public static function canView(): bool
    {
        return Session::getCurrentInterface() === 'central' && (AssignedTickets::canView() || ConfigSettings::canEdit());
    }

    public static function canCreate(): bool
    {
        return Session::getCurrentInterface() === 'central' && ConfigSettings::canEdit();
    }

    public static function canUpdate(): bool
    {
        return self::canCreate();
    }

    public static function canDelete(): bool
    {
        return self::canCreate();
    }

    public static function canPurge(): bool
    {
        return self::canCreate();
    }

    public function canViewItem(): bool
    {
        return $this->hasWholeScope()
            && (ConfigSettings::canEdit() || in_array((int) $this->fields['groups_id'], self::sessionGroups(), true));
    }

    public function canCreateItem(): bool
    {
        return $this->hasWholeScope();
    }

    public function canUpdateItem(): bool
    {
        return $this->hasWholeScope();
    }

    public function canDeleteItem(): bool
    {
        return $this->hasWholeScope();
    }

    public function canPurgeItem(): bool
    {
        return $this->hasWholeScope();
    }

    private function hasWholeScope(): bool
    {
        return (bool) Session::haveAccessToAllOfEntities($this->entities());
    }

    /** @return list<int> groupes de la personne connectée */
    public static function sessionGroups(): array
    {
        return array_values(array_map('intval', (array) ($_SESSION['glpigroups'] ?? [])));
    }

    /**
     * Entités dont les tickets sont comptés.
     *
     * @return list<int>
     */
    public function entities(): array
    {
        $entity = (int) $this->fields['entities_id'];

        return array_values(array_map('intval', empty($this->fields['is_recursive']) ? [$entity] : getSonsOf('glpi_entities', $entity)));
    }

    public function period(): ChallengePeriod
    {
        return new ChallengePeriod((string) $this->fields['begin_date'], (string) $this->fields['end_date'], ChallengePeriod::serverZone());
    }

    public function isFinal(): bool
    {
        return !empty($this->fields['date_result']);
    }

    /**
     * Mesure actuelle ; la valeur manque tant qu'il n'y a pas assez de tickets ou de membres.
     *
     * @return array{total: int, good: int, value: float|null}
     */
    public function measure(): array
    {
        $result = Indicator::measure(
            (string) $this->fields['indicator'],
            (int) $this->fields['groups_id'],
            $this->entities(),
            $this->period(),
            (int) $this->fields['old_days']
        );
        if ($result['total'] < (int) $this->fields['min_tickets'] || self::countMembers((int) $this->fields['groups_id']) < self::MIN_MEMBERS) {
            $result['value'] = null;
        }

        return $result;
    }

    /** Membres dont le compte est actif. */
    public static function countMembers(int $groupId): int
    {
        global $DB;

        return (int) ($DB->request([
            'COUNT'      => 'nb',
            'FROM'       => 'glpi_groups_users',
            'INNER JOIN' => ['glpi_users' => ['ON' => ['glpi_groups_users' => 'users_id', 'glpi_users' => 'id']]],
            'WHERE'      => ['glpi_groups_users.groups_id' => $groupId, 'glpi_users.is_active' => 1, 'glpi_users.is_deleted' => 0],
        ])->current()['nb'] ?? 0);
    }

    /**
     * Enregistre les résultats des défis terminés depuis ChallengePeriod::GRACE_DAYS jours.
     *
     * @return int nombre de résultats enregistrés
     */
    public static function closeFinished(int $now): int
    {
        $count = 0;
        // Le jour exact dépend du fuseau : la comparaison précise est faite par finalAt().
        foreach ((new self())->find(['date_result' => null, 'end_date' => ['<', date('Y-m-d', $now)]]) as $row) {
            $challenge = new self();
            if (!$challenge->getFromDB((int) $row['id']) || $now < $challenge->period()->finalAt()) {
                continue;
            }
            $result = $challenge->measure();
            $count += (int) $challenge->update([
                'id'           => $challenge->getID(),
                'result_total' => $result['total'],
                'result_good'  => $result['good'],
                'date_result'  => ChallengePeriod::sql($now),
            ] + ($result['value'] === null ? [] : ['result_value' => $result['value']]));
        }

        return $count;
    }

    /** Groupe ou entité supprimé de GLPI : ses défis n'ont plus de sens. */
    public static function ownerPurged(CommonDBTM $item): void
    {
        global $DB;

        $DB->delete(self::TABLE, [$item instanceof \Group ? 'groups_id' : 'entities_id' => $item->getID()]);
    }
}
