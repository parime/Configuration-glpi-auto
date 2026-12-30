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

namespace GlpiPlugin\Configurationglpiauto\RuleImport;

use CommonDBTM;
use CommonDropdown;
use CommonTreeDropdown;
use Entity;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Configurationglpiauto\Compat\ReAuth;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use Group;
use ITILCategory;
use Profile;
use Profile_User;
use Session;
use Supplier;
use User;

/**
 * Issues #608 et #609 : retrouve par leur nom les objets cités dans un tableau, dans la limite de
 * ce que la personne connectée peut consulter et attribuer. Tous les noms d'une même nature sont
 * cherchés en une seule requête, quel que soit le nombre de lignes.
 *
 * Un nom complet (« Support > Niveau 1 ») l'emporte sur un nom court ; un nom qui désigne plusieurs
 * objets est refusé, jamais choisi au hasard.
 */
final class TargetResolver
{
    /** @var array<string, list<string>> noms cherchés, par nature */
    private array $wanted;

    /** @var array<string, list<array<string, list<int>>>> index par nature, du plus précis au plus large */
    private array $indexes = [];

    /** @var array<string, array<int, array<string, mixed>>> objets trouvés, par nature */
    private array $items = [];

    /** @var array<int, bool> */
    private array $grantable = [];

    /**
     * @param array<string, list<string>> $wanted nature (profile, entity, group, category, user,
     *        user_email, ou classe d'un intitulé) => noms à chercher
     * @param int|null $entitiesId entité où les groupes et intitulés seront utilisés (null : toutes
     *        celles de la session)
     */
    public function __construct(array $wanted, private readonly ?int $entitiesId = null)
    {
        $this->wanted = array_map(
            static fn (array $names): array => array_values(array_unique(array_filter($names, static fn (string $name): bool => $name !== ''))),
            $wanted
        );
    }

    /**
     * Identifiant de l'objet, ou code d'erreur (« group_unknown:Nom », « group_ambiguous:Nom »).
     */
    public function resolve(string $kind, string $name): int|string
    {
        $this->indexes[$kind] ??= $this->load($kind);
        foreach ($this->indexes[$kind] as $index) {
            $ids = $index[mb_strtolower($name)] ?? [];
            if ($ids !== []) {
                return count($ids) === 1 ? $ids[0] : $kind . '_ambiguous:' . $name;
            }
        }

        return $kind . '_unknown:' . $name;
    }

    /**
     * Champ d'un objet déjà retrouvé par resolve().
     */
    public function field(string $kind, int $id, string $field): string
    {
        return (string) ($this->items[$kind][$id][$field] ?? '');
    }

    /**
     * Même contrôle que GLPI quand on attribue une habilitation à la main (Profile_User) : personne
     * ne donne un profil qui a plus de droits que le sien. Une vérification par profil distinct.
     */
    public function canGrantProfile(int $profileId): bool
    {
        return $this->grantable[$profileId] ??= (bool) Profile::currentUserHaveMoreRightThan([$profileId => $profileId]);
    }

    /**
     * @return list<array<string, list<int>>>
     */
    private function load(string $kind): array
    {
        $names = $this->wanted[$kind] ?? [];
        if ($names === []) {
            return [];
        }

        return match ($kind) {
            'profile'    => $this->index($kind, $this->rows(Profile::getTable(), ['name' => $names]), ['name']),
            'entity'     => $this->loadEntities(),
            'group'      => $this->loadTree($kind, new Group(), $names),
            'category'   => $this->loadTree($kind, new ITILCategory(), $names),
            'user'       => $this->index($kind, $this->loadUsers($names), ['name']),
            'user_email' => $this->index($kind, $this->loadUserEmails($names), ['email']),
            default      => is_a($kind, CommonDropdown::class, true) || $kind === Supplier::class ? $this->loadItems($kind, $names) : [],
        };
    }

    /**
     * Entités de la session, retrouvées par leur nom complet, par leur chemin sans l'entité racine,
     * ou par leur nom court.
     *
     * @return list<array<string, list<int>>>
     */
    private function loadEntities(): array
    {
        $rows = $this->rows(Entity::getTable(), ['id' => array_values($_SESSION['glpiactiveentities'] ?? [])]);
        foreach ($rows as $index => $row) {
            $parts = explode(ReferentialParser::SEPARATOR, (string) $row['completename'], 2);
            $rows[$index]['relative'] = $parts[1] ?? '';
        }

        return $this->index('entity', $rows, ['completename', 'relative', 'name']);
    }

    /**
     * @param list<string> $names
     * @return list<array<string, list<int>>>
     */
    private function loadTree(string $kind, CommonTreeDropdown $item, array $names): array
    {
        $rows = $this->rows(
            $item::getTable(),
            ['OR' => ['name' => $names, 'completename' => $names]]
                + getEntitiesRestrictCriteria($item::getTable(), '', $this->entitiesId ?? '', true)
        );
        // Entité d'utilisation donnée : l'objet est seulement rattaché à un matériel, aucun droit n'est donné.
        $linkOnly = $this->entitiesId !== null;
        $readable = array_filter($rows, static function (array $row) use ($item, $linkOnly): bool {
            // Objet déjà lu : can() vérifie les droits sans nouvelle requête.
            $item->fields = $row;

            return $linkOnly ? ReAuth::canRead($item, (int) $row['id']) : (bool) $item->can((int) $row['id'], READ);
        });

        return $this->index($kind, array_values($readable), ['completename', 'name']);
    }

    /**
     * Intitulés (modèles, lieux, statuts...) et fournisseurs utilisables dans l'entité. Comme dans les
     * listes des fiches de GLPI, un intitulé visible dans l'entité ne demande pas de droit à part ;
     * un fournisseur doit être consultable.
     *
     * @param class-string<CommonDBTM> $itemtype
     * @param list<string> $names
     * @return list<array<string, list<int>>>
     */
    private function loadItems(string $itemtype, array $names): array
    {
        $item = getItemForItemtype($itemtype);
        if (!$item instanceof CommonDBTM) {
            return [];
        }
        $table = $itemtype::getTable();
        $tree = $item instanceof CommonTreeDropdown;
        $where = [$tree ? ['OR' => ['name' => $names, 'completename' => $names]] : ['name' => $names]];
        $where[] = $itemtype::getSystemSQLCriteria();
        if ($item->isEntityAssign()) {
            $where[] = getEntitiesRestrictCriteria($table, '', $this->entitiesId ?? '', $item->maybeRecursive());
        }
        if ($item->maybeDeleted()) {
            $where['is_deleted'] = 0;
        }
        $rows = $this->rows($table, array_filter($where, static fn (mixed $criteria): bool => $criteria !== []));
        if ($item instanceof Supplier) {
            $rows = array_values(array_filter($rows, static function (array $row) use ($item): bool {
                $item->fields = $row;

                return (bool) $item->can((int) $row['id'], READ);
            }));
        }

        return $this->index($itemtype, $rows, $tree ? ['completename', 'name'] : ['name']);
    }

    /**
     * Les mêmes utilisateurs que loadUsers(), retrouvés par une de leurs adresses de courriel.
     *
     * @param list<string> $emails
     * @return list<array<string, mixed>>
     */
    private function loadUserEmails(array $emails): array
    {
        global $DB;

        if (!User::canView()) {
            return [];
        }
        $rows = [];
        foreach ($DB->request([
            'SELECT'     => ['glpi_users.id', 'glpi_users.name', 'glpi_useremails.email'],
            'FROM'       => 'glpi_useremails',
            'INNER JOIN' => ['glpi_users' => ['ON' => ['glpi_useremails' => 'users_id', 'glpi_users' => 'id']]],
            'WHERE'      => [
                'glpi_useremails.email' => $emails,
                'glpi_users.is_deleted' => 0,
                'glpi_users.id'         => self::visibleUsers(),
            ],
        ]) as $row) {
            $rows[$row['id'] . ' ' . mb_strtolower((string) $row['email'])] = $row;
        }

        return array_values($rows);
    }

    private static function visibleUsers(): QuerySubQuery
    {
        return new QuerySubQuery([
            'SELECT' => 'users_id',
            'FROM'   => Profile_User::getTable(),
            'WHERE'  => getEntitiesRestrictCriteria(Profile_User::getTable(), '', '', true),
        ]);
    }

    /**
     * Utilisateurs actifs ayant une habilitation dans les entités de la session : l'équivalent de
     * User::canViewItem(), en une seule requête au lieu d'une par personne.
     *
     * @param list<string> $names
     * @return list<array<string, mixed>>
     */
    private function loadUsers(array $names): array
    {
        if (!User::canView()) {
            return [];
        }

        return $this->rows(User::getTable(), [
            'name'       => $names,
            'is_deleted' => 0,
            'id'         => self::visibleUsers(),
        ]);
    }

    /**
     * @param array<array-key, mixed> $where
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, array $where): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request(['FROM' => $table, 'WHERE' => $where])));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $fields du plus précis au plus large
     * @return list<array<string, list<int>>>
     */
    private function index(string $kind, array $rows, array $fields): array
    {
        $indexes = [];
        foreach ($fields as $field) {
            $index = [];
            foreach ($rows as $row) {
                $id = (int) $row['id'];
                $this->items[$kind][$id] = $row;
                if ((string) $row[$field] !== '') {
                    $index[mb_strtolower((string) $row[$field])][] = $id;
                }
            }
            $indexes[] = $index;
        }

        return $indexes;
    }

    /** Vrai si la personne peut donner des droits sur cette entité (et ses sous-entités). */
    public static function canUseEntity(int $entitiesId, bool $recursive): bool
    {
        return $recursive
            ? (bool) Session::haveRecursiveAccessToEntity($entitiesId)
            : (bool) Session::haveAccessToEntity($entitiesId);
    }
}
