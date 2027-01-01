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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Fake;

/**
 * Doublure en mémoire du contrat de GRC Manager (`GlpiPlugin\Grcmanager\ManagerGroups`, CONTRACT = 1) :
 * mêmes membres et mêmes réponses, sans norme réelle. Données fictives.
 */
class GrcManagerGroups
{
    public const CONTRACT = 1;

    public const CREATED = 'created';
    public const USED = 'used';
    public const EXISTS = 'exists';
    public const FILLED = 'filled';
    public const REFUSED = 'refused';
    public const NO_NAME = 'no_name';

    /** @var array<string, string> place => nom proposé */
    public static array $names = [];

    /** @var array<string, int> place => groupe choisi */
    public static array $chosen = [];

    /** @var array<int, string> groupes de l'entité */
    public static array $groups = [];

    /** @var list<int> groupes que la session ne peut pas lire */
    public static array $hidden = [];

    /** @var list<string> places déjà couvertes par un autre responsable */
    public static array $covered = [];

    public static bool $canCreate = true;
    public static int $passwordChecks = 0;

    public static function reset(): void
    {
        self::$names = [
            'role:ciso' => 'RSSI', 'role:dpo' => 'DPO fictif', 'standard:iso9001' => 'Qualité fictive',
        ];
        self::$chosen = [];
        self::$groups = [];
        self::$hidden = [];
        self::$covered = [];
        self::$canCreate = true;
        self::$passwordChecks = 0;
    }

    public static function defaultEntity(): int
    {
        return 0;
    }

    public static function canCreateIn(int $entity): bool
    {
        return self::$canCreate && $entity === 0;
    }

    public static function checkReAuthentication(): void
    {
        ++self::$passwordChecks;
    }

    /** @return array<string, array<string, mixed>> */
    public static function roles(int $entity): array
    {
        $roles = [];
        foreach (self::$names as $slot => $name) {
            $chosen = self::$chosen[$slot] ?? 0;
            $existing = $chosen > 0 ? 0 : self::find($name);
            $existing = in_array($existing, self::$hidden, true) ? 0 : $existing;
            $roles[$slot] = [
                'slot' => $slot, 'label' => 'Rôle ' . $slot, 'name' => $name, 'group_id' => $chosen,
                'existing_id' => $existing, 'existing_name' => $existing > 0 ? $name : '',
                'covered' => $chosen === 0 && in_array($slot, self::$covered, true),
            ];
        }

        return $roles;
    }

    /** @return array<string, array<string, mixed>> */
    public static function missing(int $entity): array
    {
        return array_filter(self::roles($entity), static fn (array $role): bool => $role['group_id'] === 0);
    }

    /** @return array{result: string, id: int, name: string} */
    public static function create(string $slot, string $name, int $entity, int $acceptedId = 0): array
    {
        $name = trim($name);
        $existing = self::find($name);
        [$result, $id] = match (true) {
            !isset(self::missing($entity)[$slot])            => [self::FILLED, 0],
            $name === ''                                     => [self::NO_NAME, 0],
            $existing > 0 && $existing !== $acceptedId       => [self::EXISTS, $existing],
            $existing > 0                                    => [self::USED, $existing],
            !self::canCreateIn($entity)                      => [self::REFUSED, 0],
            default                                          => [self::CREATED, 900000 + count(self::$groups)],
        };
        if (in_array($result, [self::CREATED, self::USED], true)) {
            self::$groups[$id] = $name;
            self::$chosen[$slot] = $id;
        }

        return ['result' => $result, 'id' => $id, 'name' => $name];
    }

    public static function membersUrl(int $groupsId): string
    {
        return in_array($groupsId, self::$hidden, true) ? '' : '/front/group.form.php?id=' . $groupsId;
    }

    private static function find(string $name): int
    {
        return (int) array_search($name, self::$groups, true);
    }
}
