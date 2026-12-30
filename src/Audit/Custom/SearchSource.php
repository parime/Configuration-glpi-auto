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

namespace GlpiPlugin\Configurationglpiauto\Audit\Custom;

use CommonDBTM;
use Entity;
use SavedSearch;
use Search;
use Session;
use Throwable;

/**
 * Issue #614 : nombre de résultats d'une recherche enregistrée de GLPI, exécutée par le moteur de
 * recherche de GLPI. Seules les recherches publiques sont admises : une recherche privée ne regarde
 * que son auteur. Deux contextes, traités séparément :
 *
 * - une personne est connectée : elle doit pouvoir lire la recherche (`can($id, READ)`) et le type
 *   d'objet ; GLPI compte ce qu'elle voit, dans ses entités. Si elle ne voit pas toutes les entités,
 *   le décompte est déclaré partiel ;
 * - tâche planifiée ou console, sans personne : GLPI accorde alors tous les droits de profil, les
 *   vérifications de droits ne protègent donc plus rien. L'instance entière est comptée, mais le
 *   nombre n'est jamais rendu par CustomChecks : seul l'état (respecté ou non) sort de la tâche. Une
 *   recherche qui dépend de la personne connectée est « non vérifiable ».
 *
 * @phpstan-import-type Definition from CustomCheckRules
 * @phpstan-import-type Outcome from CustomCheckRules
 */
final class SearchSource
{
    /** Recherches proposées dans les réglages, au plus. */
    public const MAX_CHOICES = 500;

    /** Vrai sans personne connectée (tâche planifiée, console) : aucun droit de personne à appliquer. */
    public static function isSystem(): bool
    {
        return Session::isCron() || (isCommandLine() && !Session::getLoginUserID());
    }

    /**
     * Recherche désignée par un contrôle, ou null si elle n'existe plus. Sans identifiant (contrôle
     * venu d'un Blueprint), la seule recherche publique du même nom et du même type est retenue ; deux
     * recherches homonymes ne sont pas départagées.
     *
     * @param Definition $definition
     */
    public static function find(array $definition): ?SavedSearch
    {
        $wanted = $definition['search'];
        $search = new SavedSearch();
        if ($wanted['id'] > 0) {
            $found = $search->getFromDB($wanted['id']);
        } else {
            $rows  = $wanted['name'] === '' ? [] : $search->find([
                'name' => $wanted['name'], 'itemtype' => $wanted['itemtype'], 'is_private' => 0, 'type' => SavedSearch::SEARCH,
            ], [], 2);
            $found = count($rows) === 1 && $search->getFromDB((int) array_key_first($rows));
        }

        return $found && $search->fields['itemtype'] === $wanted['itemtype'] ? $search : null;
    }

    /** Recherche publique, d'un type connu, que la personne connectée peut lire. */
    public static function isReadable(SavedSearch $search): bool
    {
        $id = (int) $search->getID();
        // L'identifiant 0 est refusé à part : can() le traite comme un nouvel objet.
        if ($id <= 0 || !self::isUsable($search)) {
            return false;
        }
        $itemtype = $search->fields['itemtype'];

        if (self::isSystem()) {
            return true;
        }
        // can() laisse lire une recherche publique sans le droit « recherches publiques » ; la liste de
        // GLPI (SavedSearch::getVisibilityCriteria()), elle, l'exige : même règle ici.
        $listed = Session::haveRight(SavedSearch::$rightname, READ) || Session::haveRight(\Config::$rightname, UPDATE);

        return $listed && (new SavedSearch())->can($id, READ) && (bool) $itemtype::canView();
    }

    /** Publique, de type « recherche », sur un type d'objet installé. */
    private static function isUsable(SavedSearch $search): bool
    {
        return (int) $search->fields['is_private'] === 0
            && (int) $search->fields['type'] === SavedSearch::SEARCH
            && is_a((string) $search->fields['itemtype'], CommonDBTM::class, true)
            && !(new \ReflectionClass($search->fields['itemtype']))->isAbstract();
    }

    /**
     * Recherches proposées à la personne connectée.
     *
     * @return array<int, string> identifiant => « Type : nom »
     */
    public static function choices(): array
    {
        $choices = [];
        foreach ((new SavedSearch())->find(['is_private' => 0, 'type' => SavedSearch::SEARCH], ['itemtype', 'name'], self::MAX_CHOICES) as $row) {
            $search = new SavedSearch();
            if ($search->getFromDB((int) $row['id']) && self::isReadable($search)) {
                $choices[(int) $row['id']] = self::label($search);
            }
        }

        return $choices;
    }

    public static function label(SavedSearch $search): string
    {
        $itemtype = $search->fields['itemtype'];

        return sprintf('%s : %s', $itemtype::getTypeName(2), $search->fields['name']);
    }

    /**
     * @param Definition $definition
     * @return Outcome
     */
    public static function evaluate(array $definition): array
    {
        $search = self::find($definition);
        if ($search === null) {
            return CustomCheckRules::unverifiable(CustomCheckRules::REASON_MISSING);
        }
        if (!self::isReadable($search)) {
            return CustomCheckRules::unverifiable(self::isUsable($search) ? CustomCheckRules::REASON_RIGHTS : CustomCheckRules::REASON_MISSING);
        }
        parse_str((string) $search->fields['query'], $query);
        $system = self::isSystem();
        if ($system && CustomCheckRules::isPersonal([$query['criteria'] ?? [], $query['metacriteria'] ?? []])) {
            return CustomCheckRules::unverifiable(CustomCheckRules::REASON_PERSONAL);
        }

        try {
            $count = $system ? self::asSystem(static fn (): ?int => self::count($search, $query)) : self::count($search, $query);
        } catch (Throwable $e) {
            // Recherche refusée ou cassée : le contrôle le dit, l'audit continue.
            trigger_error(sprintf('Custom audit check, saved search #%d: %s', $search->getID(), $e->getMessage()), E_USER_WARNING);
            $count = null;
        }
        if ($count === null) {
            return CustomCheckRules::unverifiable(CustomCheckRules::REASON_BROKEN);
        }

        return CustomCheckRules::compare(
            $count,
            $definition['operator'],
            $definition['threshold'],
            !$system && self::isPartial($search->fields['itemtype'])
        );
    }

    /** @param array<array-key, mixed> $query */
    private static function count(SavedSearch $search, array $query): ?int
    {
        // GLPI ignore un critère inconnu (plugin retiré, champ devenu invisible) : la recherche
        // compterait alors autre chose que ce qui a été demandé.
        if (!self::criteriaAreKnown((string) $search->fields['itemtype'], $query['criteria'] ?? [])
            || !self::criteriaAreKnown((string) $search->fields['itemtype'], $query['metacriteria'] ?? [])) {
            return null;
        }
        $data = $search->execute(true);

        return isset($data['data']['totalcount']) ? (int) $data['data']['totalcount'] : null;
    }

    private static function criteriaAreKnown(string $itemtype, mixed $criteria): bool
    {
        if (!is_array($criteria)) {
            return false;
        }
        foreach ($criteria as $criterion) {
            if (!is_array($criterion)) {
                return false;
            }
            if (isset($criterion['criteria'])) {
                if (!self::criteriaAreKnown($itemtype, $criterion['criteria'])) {
                    return false;
                }
                continue;
            }
            $field = (string) ($criterion['field'] ?? '');
            $type  = empty($criterion['itemtype']) ? $itemtype : (string) $criterion['itemtype'];
            if (!is_a($type, CommonDBTM::class, true) || ($type !== $itemtype && !$type::canView())) {
                return false;
            }
            if (!in_array($field, ['view', 'all'], true) && !isset(Search::getOptions($type)[$field]['table'])) {
                return false;
            }
        }

        return true;
    }

    /** Vrai si la personne connectée ne voit pas toutes les entités, pour un objet qui en a une. */
    private static function isPartial(string $itemtype): bool
    {
        $item = getItemForItemtype($itemtype);

        return $item instanceof CommonDBTM
            && ($item->isEntityAssign() || $item instanceof Entity || $item instanceof \User)
            && count($_SESSION['glpiactiveentities'] ?? []) < countElementsInTable(Entity::getTable());
    }

    /**
     * Exécute la recherche sans personne, sur toutes les entités, puis remet la session telle quelle :
     * une tâche planifiée peut s'exécuter dans la session de la personne dont la page l'a lancée.
     *
     * @param callable(): ?int $count
     */
    private static function asSystem(callable $count): ?int
    {
        global $DB;

        $session  = $_SESSION;
        $entities = [];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => Entity::getTable()]) as $row) {
            $entities[(int) $row['id']] = (int) $row['id'];
        }
        try {
            $_SESSION['glpiactiveentities'] = $entities;
            $_SESSION['glpiparententities'] = [];
            $_SESSION['glpishowallentities'] = 1;
            $_SESSION['glpigroups']         = [];
            $_SESSION['glpiname']           = 'cron';
            $_SESSION['glpilist_limit']     ??= 1;
            unset($_SESSION['glpiID']);

            return Session::isRightChecksDisabled() ? $count() : Session::callAsSystem($count);
        } finally {
            $_SESSION = $session;
        }
    }
}
