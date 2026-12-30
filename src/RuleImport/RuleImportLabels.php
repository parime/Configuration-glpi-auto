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

use Entity;
use Group;
use ITILCategory;
use Profile;
use RuleRight;

/**
 * Issue #609 : libellés et messages de l'import de règles, dans la langue de la personne connectée.
 * Les noms de critères et d'opérateurs sont ceux de GLPI, pour retrouver les mêmes mots dans la
 * fiche de la règle.
 */
final class RuleImportLabels
{
    /** Critères des règles d'habilitation toujours proposés, en plus des attributs LDAP déclarés. */
    private const RIGHT_CRITERIA = [
        'LOGIN'      => [RuleTableParser::KIND_TEXT, ['identifiant', 'login']],
        'MAIL_EMAIL' => [RuleTableParser::KIND_TEXT, ['courriel', 'email', 'e mail']],
        '_groups_id' => [RuleTableParser::KIND_GROUP, ['groupe', 'groupe glpi', 'group', 'glpi group']],
    ];

    private const TICKET_CRITERIA = [
        'itilcategories_id'       => [RuleTableParser::KIND_CATEGORY, ['categorie', 'category']],
        '_users_id_requester'     => [RuleTableParser::KIND_USER, ['demandeur', 'requester']],
        '_groups_id_of_requester' => [RuleTableParser::KIND_GROUP, ['groupe du demandeur', 'requester group', 'requester in group']],
        'name'                    => [RuleTableParser::KIND_TEXT, ['titre', 'title']],
    ];

    private const ENTITY_CRITERIA = [
        'ip'     => [RuleTableParser::KIND_IP, ['adresse ip', 'ip address']],
        'tag'    => [RuleTableParser::KIND_TEXT, ['tag', 'tag d inventaire', 'inventory tag']],
        'domain' => [RuleTableParser::KIND_TEXT, ['domaine', 'domain']],
        'name'   => [RuleTableParser::KIND_TEXT, ['nom du materiel', 'nom de la machine', 'equipment name']],
        'serial' => [RuleTableParser::KIND_TEXT, ['numero de serie', 'serial number']],
    ];

    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            'right'  => __('Habilitations : profil, entité ou groupe donnés à la connexion (LDAP, SSO)', 'configurationglpiauto'),
            'ticket' => __('Tickets : groupe de techniciens selon la catégorie ou le demandeur', 'configurationglpiauto'),
            'entity' => __('Inventaire : entité du matériel selon son adresse IP ou son tag', 'configurationglpiauto'),
        ];
    }

    /** Nom court d'un type (journal, résumés). */
    public static function shortType(string $type): string
    {
        return match ($type) {
            'right'  => __('Règles d\'habilitation', 'configurationglpiauto'),
            'ticket' => __('Règles de tickets', 'configurationglpiauto'),
            'entity' => __('Règles d\'entité à l\'inventaire', 'configurationglpiauto'),
            default  => $type,
        };
    }

    /**
     * Critères permis pour un type : la liste fermée du plugin et, pour les habilitations, les
     * attributs LDAP déclarés dans GLPI (Administration > Règles > critères LDAP).
     *
     * @return array<string, array{kind: string, aliases: list<string>, label: string}>
     */
    public static function criteria(string $type): array
    {
        $rule = RuleStore::newRule($type);
        if ($rule === null) {
            return [];
        }
        $native = $rule->getCriterias();
        $allowed = match ($type) {
            'right'  => self::RIGHT_CRITERIA,
            'ticket' => self::TICKET_CRITERIA,
            default  => self::ENTITY_CRITERIA,
        };
        if ($rule instanceof RuleRight) {
            foreach (getAllDataFromTable('glpi_rulerightparameters') as $parameter) {
                $allowed[(string) $parameter['value']] ??= [RuleTableParser::KIND_TEXT, []];
            }
        }
        $criteria = [];
        foreach ($allowed as $key => [$kind, $aliases]) {
            if (isset($native[$key]['name'])) {
                $label = (string) $native[$key]['name'];
                $criteria[(string) $key] = ['kind' => $kind, 'aliases' => array_merge($aliases, [$label]), 'label' => $label];
            }
        }

        return $criteria;
    }

    /** Libellé GLPI d'un opérateur. */
    public static function operator(string $operator): string
    {
        return match ($operator) {
            'is'       => __('is'),
            'contains' => __('contains'),
            'begins'   => __('starting with'),
            'ends'     => __('finished by'),
            'regex'    => __('regular expression matches'),
            'under'    => __('under'),
            'cidr'     => __('is CIDR'),
            default    => $operator,
        };
    }

    public static function target(string $field): string
    {
        return match ($field) {
            'profile'   => Profile::getTypeName(1),
            'entity'    => Entity::getTypeName(1),
            'group'     => Group::getTypeName(1),
            'category'  => ITILCategory::getTypeName(1),
            'user'      => __('Utilisateur', 'configurationglpiauto'),
            'name'      => __('Nom', 'configurationglpiauto'),
            'criterion' => __('Critère', 'configurationglpiauto'),
            'operator'  => __('Opérateur', 'configurationglpiauto'),
            'value'     => __('Valeur', 'configurationglpiauto'),
            default     => $field,
        };
    }

    /**
     * Ajoute à chaque ligne ses messages lisibles.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function withMessages(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index]['messages'] = array_map(self::error(...), $row['errors']);
        }

        return $rows;
    }

    public static function error(string $code): string
    {
        [$key, $detail] = array_pad(explode(':', $code, 2), 2, '');

        return self::lookupError($key, $detail) ?? self::rightError($key, $detail) ?? self::cellError($key, $detail) ?? $code;
    }

    /** Objet cité introuvable ou ambigu. */
    private static function lookupError(string $key, string $detail): ?string
    {
        [$kind, $problem] = array_pad(explode('_', $key, 2), 2, '');
        if (!in_array($kind, ['profile', 'entity', 'group', 'category', 'user'], true)) {
            return null;
        }

        return match ($problem) {
            'unknown'   => sprintf(__('%1$s « %2$s » introuvable parmi ceux que vous pouvez consulter.', 'configurationglpiauto'), self::target($kind), $detail),
            'ambiguous' => sprintf(__('%1$s « %2$s » : plusieurs portent ce nom, écrivez le nom complet (par exemple Support > Niveau 1).', 'configurationglpiauto'), self::target($kind), $detail),
            default     => null,
        };
    }

    /** Droits de la personne et usage permis des objets. */
    private static function rightError(string $key, string $detail): ?string
    {
        return match ($key) {
            'profile_forbidden'          => sprintf(__('Vous ne pouvez pas attribuer le profil « %s » : il donne plus de droits que le vôtre.', 'configurationglpiauto'), $detail),
            'profile_needs_entity'       => __('Indiquez une entité : sans elle, le profil s\'appliquerait à toutes les entités, ce qui demande un accès à l\'entité racine et à ses sous-entités.', 'configurationglpiauto'),
            'entity_recursive_forbidden' => sprintf(__('Vous n\'avez pas accès aux sous-entités de « %s » : écrivez « non » dans la colonne « sous-entités ».', 'configurationglpiauto'), $detail),
            'group_no_user'              => sprintf(__('Le groupe « %s » n\'accepte pas d\'utilisateurs (réglage de sa fiche).', 'configurationglpiauto'), $detail),
            'group_no_assign'            => sprintf(__('Le groupe « %s » ne peut pas être chargé d\'un ticket (réglage de sa fiche).', 'configurationglpiauto'), $detail),
            'group_tree'                 => sprintf(__('Groupe « %s » introuvable : un sous-groupe se crée avec l\'import des référentiels.', 'configurationglpiauto'), $detail),
            default                      => null,
        };
    }

    /** Contenu des cellules et doublons. */
    private static function cellError(string $key, string $detail): ?string
    {
        return match ($key) {
            'criterion_missing'        => __('Critère manquant.', 'configurationglpiauto'),
            'criterion_unknown'        => sprintf(__('Critère « %s » non accepté : voir la liste des critères de cette page.', 'configurationglpiauto'), $detail),
            'operator_unknown'         => sprintf(__('Opérateur « %s » inconnu : voir la liste des opérateurs de cette page.', 'configurationglpiauto'), $detail),
            'operator_not_allowed'     => sprintf(__('Opérateur « %s » non accepté pour ce critère.', 'configurationglpiauto'), $detail),
            'value_missing'            => __('Valeur manquante.', 'configurationglpiauto'),
            'value_wildcard'           => __('La valeur « * » appliquerait la règle à tout le monde.', 'configurationglpiauto'),
            'regex_invalid'            => __('Expression régulière invalide : écrivez-la entre deux barres, par exemple /^GRP-/.', 'configurationglpiauto'),
            'regex_matches_all'        => __('Cette expression régulière accepte une valeur vide : la règle s\'appliquerait à tout le monde.', 'configurationglpiauto'),
            'cidr_invalid'             => __('Plage d\'adresses invalide : écrivez-la sous la forme 192.0.2.0/24.', 'configurationglpiauto'),
            'target_missing'           => __('Aucune action : indiquez ce que la règle doit attribuer.', 'configurationglpiauto'),
            'recursive_invalid'        => __('Colonne « sous-entités » : écrivez « oui » ou « non ».', 'configurationglpiauto'),
            'recursive_without_entity' => __('« Sous-entités » demande une entité sur la même ligne.', 'configurationglpiauto'),
            'too_long'                 => sprintf(__('Valeur trop longue (255 caractères au plus) : %s.', 'configurationglpiauto'), self::target($detail)),
            'duplicate_in_file'        => sprintf(__('Doublon de la ligne %s du tableau.', 'configurationglpiauto'), $detail),
            'name_in_file'             => sprintf(__('Même nom que la ligne %s du tableau, avec un contenu différent.', 'configurationglpiauto'), $detail),
            'name_taken'               => sprintf(__('Une règle « %s » existe déjà avec un autre contenu : elle n\'est pas modifiée. Changez le nom ou le préfixe.', 'configurationglpiauto'), $detail),
            default                    => null,
        };
    }
}
