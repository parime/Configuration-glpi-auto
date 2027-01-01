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

namespace GlpiPlugin\Configurationglpiauto;

use Dropdown;
use Entity;
use Group;
use Group_User;
use Session;

/**
 * Issue #687 : groupes des responsables des normes actives dans GRC Manager (RSSI, DPO, qualité,
 * environnement...), choisis et créés depuis l'étape « Réglages généraux » de l'assistant.
 *
 * Tout passe par le contrat public de GRC Manager (`GlpiPlugin\Grcmanager\ManagerGroups`, documenté en
 * tête de cette classe) : la liste des rôles, les noms proposés, les droits, la création et la
 * déclaration du groupe. Rien n'en est recopié ici. Jamais de `use` d'une classe d'un plugin qui peut
 * être absent : sans GRC Manager, sans cette classe, ou avec une autre version du contrat,
 * isAvailable() répond non et l'assistant garde son option « groupe RSSI » d'avant.
 *
 * GRC Manager reconnaît cette classe par MANAGER_GROUPS_CONTRACT et managerGroupsUrl() : il affiche
 * alors un lien vers l'étape à la place de ses propres boutons. Ces deux membres ne changent pas de nom.
 *
 * Les groupes se créent par le bouton de l'étape, jamais par « Terminer » : la personne a toujours la
 * liste sous les yeux, et il n'est pas nécessaire d'appliquer toute la configuration pour cela.
 */
final class GrcmanagerManagerGroups
{
    /** Version du contrat de GRC Manager utilisée ici. */
    public const MANAGER_GROUPS_CONTRACT = 1;

    /** Étape de l'assistant et son ancre. */
    public const STEP = 14;
    public const ANCHOR = 'cga-manager-groups';

    private const CONTRACT_CLASS = 'GlpiPlugin\\Grcmanager\\ManagerGroups';
    private const CISO_SLOT = 'role:ciso';
    private const SESSION_KEY = 'plugin_configurationglpiauto_manager_groups';

    /** Pour les tests : classe qui tient lieu de self::CONTRACT_CLASS. */
    public static ?string $contractClass = null;

    /** Adresse de l'étape, '' si la personne ne peut pas l'ouvrir pour y créer des groupes. */
    public static function managerGroupsUrl(): string
    {
        return self::isAvailable() && Session::haveRight(Config::$rightname, UPDATE) ? self::stepUrl() : '';
    }

    public static function stepUrl(): string
    {
        return FrontUrl::get('wizard.php') . '?step=' . self::STEP . '#' . self::ANCHOR;
    }

    public static function isAvailable(): bool
    {
        return self::contract() !== null;
    }

    /** Classe du contrat, null si GRC Manager ne peut pas être utilisé. */
    private static function contract(): ?string
    {
        $class = self::$contractClass ?? self::CONTRACT_CLASS;

        return GrcmanagerCisoGroupBuilder::isGrcmanagerActive()
            && class_exists($class)
            && defined($class . '::CONTRACT')
            && constant($class . '::CONTRACT') === self::MANAGER_GROUPS_CONTRACT
            ? $class
            : null;
    }

    /**
     * GLPI 12 fait confirmer le mot de passe avant de créer un groupe, puis rejoue la demande : à appeler
     * avant toute écriture. Sans effet en GLPI 11.
     */
    public static function checkReAuthentication(): void
    {
        $class = self::contract();
        if ($class !== null) {
            $class::checkReAuthentication();
        }
    }

    /**
     * Données de l'étape, null sans le contrat.
     *
     * @return array{roles: list<array<string, mixed>>, pending: int, missing: int, ciso_missing: bool,
     *     can_create: bool, entity: string, url: string, notices: list<array{ok: bool, text: string}>}|null
     */
    public static function viewData(): ?array
    {
        $class = self::contract();
        if ($class === null) {
            return null;
        }
        $entity = $class::defaultEntity();
        $previous = self::takeResult();
        $roles = [];
        $pending = 0;
        $missing = 0;
        $cisoMissing = false;
        foreach ($class::roles($entity) as $slot => $role) {
            if ($role['group_id'] > 0) {
                $roles[] = self::filledRow($class, $role);
                continue;
            }
            ++$missing;
            $pending += $role['covered'] ? 0 : 1;
            $cisoMissing = $cisoMissing || $slot === self::CISO_SLOT;
            $roles[] = self::missingRow($role, $previous['rows'][$slot] ?? null);
        }

        return [
            'roles'        => $roles,
            'pending'      => $pending,
            'missing'      => $missing,
            'ciso_missing' => $cisoMissing,
            'can_create'   => $class::canCreateIn($entity),
            'entity'       => (string) Dropdown::getDropdownName(Entity::getTable(), $entity),
            'url'          => self::stepUrl(),
            'notices'      => $previous['notices'],
        ];
    }

    /**
     * Rôle qui a déjà son groupe. Le nom et les membres ne sont donnés qu'à qui peut lire ce groupe :
     * membersUrl() le contrôle.
     *
     * @param array<string, mixed> $role
     * @return array<string, mixed>
     */
    private static function filledRow(string $class, array $role): array
    {
        $groupsId = (int) $role['group_id'];
        $url = (string) $class::membersUrl($groupsId);

        return [
            'slot'        => $role['slot'],
            'label'       => $role['label'],
            'filled'      => true,
            'group_name'  => $url === '' ? '' : (string) Dropdown::getDropdownName(Group::getTable(), $groupsId),
            'members_url' => $url,
            'is_empty'    => $url !== ''
                && countElementsInTable(Group_User::getTable(), ['groups_id' => $groupsId]) === 0,
        ];
    }

    /**
     * Rôle sans groupe : nom proposé par GRC Manager, ou saisie précédente si elle a été refusée.
     *
     * @param array<string, mixed> $role
     * @param array{name: string, checked: bool, existing_id: int}|null $previous
     * @return array<string, mixed>
     */
    private static function missingRow(array $role, ?array $previous): array
    {
        $name = $previous['name'] ?? ($role['existing_id'] > 0 ? $role['existing_name'] : $role['name']);
        $existingId = (int) ($previous['existing_id'] ?? 0);
        if ($existingId === 0 && $name === $role['existing_name']) {
            $existingId = (int) $role['existing_id'];
        }

        return [
            'slot'          => $role['slot'],
            'label'         => $role['label'],
            'filled'        => false,
            'covered'       => $role['covered'],
            'checked'       => $previous['checked'] ?? !$role['covered'],
            'name'          => $name,
            'existing_id'   => $existingId,
        ];
    }

    /**
     * Crée ou reprend les groupes cochés, et garde le résultat pour la page suivante. Les droits et les
     * doublons sont contrôlés par GRC Manager, rôle par rôle.
     *
     * @param array<mixed> $posted place du rôle => {checked, name, accepted}
     * @return int nombre de groupes créés ou repris
     */
    public static function createFromForm(array $posted): int
    {
        $class = self::contract();
        if ($class === null) {
            return 0;
        }
        $entity = $class::defaultEntity();
        $done = 0;
        $notices = [];
        $rows = [];
        foreach ($class::roles($entity) as $slot => $role) {
            $row = $posted[$slot] ?? null;
            if (!is_array($row)) {
                continue;
            }
            $name = is_string($row['name'] ?? null) ? $row['name'] : '';
            if (empty($row['checked'])) {
                $rows[$slot] = ['name' => $name, 'checked' => false, 'existing_id' => 0];
                continue;
            }
            $accepted = is_scalar($row['accepted'] ?? null) ? (int) $row['accepted'] : 0;
            $answer = $class::create($slot, $name, $entity, $accepted);
            $success = in_array($answer['result'], [$class::CREATED, $class::USED], true);
            // Un groupe du même nom que la personne ne peut pas lire n'est pas proposé à la reprise.
            $reusable = $answer['result'] === $class::EXISTS && $class::membersUrl($answer['id']) !== '';
            $notices[] = ['ok' => $success, 'text' => self::notice($class, $role['label'], $answer, $reusable)];
            if ($success) {
                ++$done;
                continue;
            }
            $rows[$slot] = [
                'name' => $answer['name'], 'checked' => true, 'existing_id' => $reusable ? $answer['id'] : 0,
            ];
        }
        if ($notices === []) {
            $notices[] = ['ok' => false, 'text' => __('Cochez au moins un rôle.', 'configurationglpiauto')];
        }
        $_SESSION[self::SESSION_KEY] = ['notices' => $notices, 'rows' => $rows];

        return $done;
    }

    /** @param array<mixed> $posted */
    public static function hasSelection(array $posted): bool
    {
        return array_filter($posted, static fn (mixed $row): bool => is_array($row) && !empty($row['checked'])) !== [];
    }

    /** @param array{result: string, id: int, name: string} $answer */
    private static function notice(string $class, string $label, array $answer, bool $reusable): string
    {
        $text = match ($answer['result']) {
            $class::CREATED => __('groupe « %s » créé et déclaré dans GRC Manager.', 'configurationglpiauto'),
            $class::USED    => __('groupe « %s » existant repris et déclaré dans GRC Manager.', 'configurationglpiauto'),
            $class::EXISTS  => $reusable
                ? __('un groupe « %s » existe déjà. Validez de nouveau pour l\'utiliser, ou changez le nom.', 'configurationglpiauto')
                : __('un groupe « %s » existe déjà et votre profil ne permet pas de l\'utiliser. Changez le nom.', 'configurationglpiauto'),
            $class::FILLED  => __('un groupe est déjà choisi, il n\'a pas été remplacé.', 'configurationglpiauto'),
            $class::NO_NAME => __('donnez un nom au groupe.', 'configurationglpiauto'),
            default         => __('groupe « %s » non créé : votre profil ne le permet pas.', 'configurationglpiauto'),
        };

        return $label . ' : ' . (str_contains($text, '%s') ? sprintf($text, $answer['name']) : $text);
    }

    /**
     * Résultat du dernier envoi, montré une seule fois.
     *
     * @return array{notices: list<array{ok: bool, text: string}>,
     *     rows: array<string, array{name: string, checked: bool, existing_id: int}>}
     */
    private static function takeResult(): array
    {
        $result = $_SESSION[self::SESSION_KEY] ?? ['notices' => [], 'rows' => []];
        unset($_SESSION[self::SESSION_KEY]);

        return $result;
    }

    /** Le groupe RSSI reste-t-il à créer ? Non sans le contrat. */
    public static function isCisoMissing(): bool
    {
        $class = self::contract();

        return $class !== null && isset($class::missing($class::defaultEntity())[self::CISO_SLOT]);
    }

    /**
     * Option « groupe RSSI » d'un Blueprint, montrée dans le récapitulatif du déploiement : même nom et
     * même réglage que sans le contrat, avec les contrôles de GRC Manager.
     */
    public static function createCiso(): bool
    {
        $class = self::contract();
        if ($class === null) {
            return false;
        }
        $entity = $class::defaultEntity();
        $role = $class::missing($entity)[self::CISO_SLOT] ?? null;
        if ($role === null) {
            return false;
        }
        $name = GrcmanagerCisoGroupBuilder::GROUP_NAME;
        $accepted = $role['existing_name'] === $name ? $role['existing_id'] : 0;

        return in_array(
            $class::create(self::CISO_SLOT, $name, $entity, $accepted)['result'],
            [$class::CREATED, $class::USED],
            true
        );
    }
}
