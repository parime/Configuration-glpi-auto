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

use GlpiPlugin\Configurationglpiauto\Referential\ReferentialImporter;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use Group;
use Rule;
use RuleAction;
use RuleCriteria;
use RuleTicket;
use Throwable;

/**
 * Issue #609 : simulation puis création de règles natives à partir des lignes lues par
 * RuleTableParser : habilitations (LDAP, SSO), règles métier des tickets, entité à l'inventaire.
 *
 * - Une règle d'habilitation donne des droits : la personne doit pouvoir créer ce type de règle, et
 *   ne peut attribuer que les profils, entités et groupes qu'elle pourrait attribuer dans GLPI.
 * - Les règles existantes ne sont ni modifiées ni supprimées. Une ligne qui redonne le contenu d'une
 *   règle existante est ignorée : relancer l'import ne crée pas de doublon.
 * - L'import est enregistré en entier ou pas du tout, et noté dans l'historique du plugin
 *   (RuleImportJournal), d'où il peut être annulé.
 */
final class RuleImporter
{
    public const ACTION_CREATE = 'create';

    public const ACTION_SAME = 'same';

    /** Valeur provisoire d'un groupe qui sera créé avec les règles. */
    private const NEW_GROUP = 'new:';

    private const MAX_NAME = 255;

    private const MAX_PREFIX = 50;

    /** Nature de l'objet cherché pour la valeur d'un critère. */
    private const VALUE_KINDS = [
        RuleTableParser::KIND_GROUP    => 'group',
        RuleTableParser::KIND_CATEGORY => 'category',
        RuleTableParser::KIND_USER     => 'user',
    ];

    public static function canImport(string $type): bool
    {
        $rule = RuleStore::newRule($type);

        return $rule !== null && (bool) $rule::canCreate();
    }

    /**
     * Types que la personne connectée a le droit de créer.
     *
     * @return array<string, string>
     */
    public static function importableTypes(): array
    {
        return array_filter(RuleImportLabels::types(), self::canImport(...), ARRAY_FILTER_USE_KEY);
    }

    /** Liste GLPI des règles de ce type, où les règles créées sont relues et activées. */
    public static function rulesUrl(string $type): string
    {
        return (string) RuleStore::newRule($type)?->getSearchURL();
    }

    public static function canCreateGroups(): bool
    {
        return (bool) Group::canCreate();
    }

    /**
     * Vrai si la personne a accès à l'entité où seront créés les règles de tickets et les groupes
     * manquants (et à ses sous-entités si elles sont incluses).
     *
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     */
    public static function isScopeAllowed(string $type, array $options): bool
    {
        return ($type !== 'ticket' && !$options['create_groups'])
            || TargetResolver::canUseEntity($options['entities_id'], $options['recursive']);
    }

    /**
     * Options d'un import, bornées et nettoyées.
     *
     * @return array{entities_id: int, recursive: bool, prefix: string, create_groups: bool}
     */
    public static function options(int $entitiesId, bool $recursive, string $prefix, bool $createGroups): array
    {
        return [
            'entities_id'   => $entitiesId,
            'recursive'     => $recursive,
            'prefix'        => mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $prefix), 0, self::MAX_PREFIX),
            'create_groups' => $createGroups && self::canCreateGroups(),
        ];
    }

    /**
     * Ajoute à chaque ligne le nom de la règle, sa lecture en clair, l'action prévue (création, déjà
     * présente) et les raisons de refus. N'écrit rien.
     *
     * @param list<array<string, mixed>> $rows Lignes de RuleTableParser::parse().
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return list<array<string, mixed>>
     */
    public static function preview(string $type, array $rows, array $options): array
    {
        $criteria = RuleImportLabels::criteria($type);
        $resolver = new TargetResolver(self::wantedNames($rows));
        foreach ($rows as $index => $row) {
            $label = $criteria[(string) $row['criterion']]['label'] ?? (string) $row['criterion_cell'];
            $rows[$index] = self::previewRow($type, $row, $label, $resolver, $options);
        }

        return self::markExisting($type, $rows, $options);
    }

    /**
     * Empreinte d'un aperçu : l'import n'est accepté que si le résultat est encore celui qui a été
     * montré (une règle, un groupe ou un droit a pu changer entre-temps).
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $options
     */
    public static function fingerprint(string $type, array $rows, array $options): string
    {
        $seen = array_map(static fn (array $row): array => [
            $row['line'], $row['action'], $row['rule_name'], $row['signature'], $row['errors'],
        ], $rows);

        return hash('sha256', (string) json_encode([$type, $options, $seen], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Profils attribués par les règles à créer, avec le nombre de règles, pour les montrer avant
     * l'import.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    public static function grantedProfiles(array $rows): array
    {
        $profiles = [];
        foreach ($rows as $row) {
            if ($row['action'] === self::ACTION_CREATE && isset($row['effects']['profile'])) {
                $name = (string) $row['effects']['profile'];
                $profiles[$name] = ($profiles[$name] ?? 0) + 1;
            }
        }
        ksort($profiles);

        return $profiles;
    }

    /**
     * Groupes à créer avec les règles.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<string>
     */
    public static function newGroups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if ($row['action'] === self::ACTION_CREATE && $row['new_group'] !== '') {
                $groups[mb_strtolower($row['new_group'])] ??= (string) $row['new_group'];
            }
        }

        return array_values($groups);
    }

    /**
     * Crée les règles des lignes valides (et les groupes manquants si l'option est cochée).
     *
     * @param list<array<string, mixed>> $rows Lignes de RuleTableParser::parse().
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return array{created: int, unchanged: int, groups: int, errors: list<string>, journal: int}
     */
    public static function import(string $type, array $rows, array $options, bool $activate): array
    {
        global $DB;

        $result = ['created' => 0, 'unchanged' => 0, 'groups' => 0, 'errors' => [], 'journal' => 0];
        if (!self::canImport($type) || !self::isScopeAllowed($type, $options)) {
            return $result;
        }
        $DB->beginTransaction();
        try {
            $previewed = self::preview($type, $rows, $options);
            $groups = self::newGroups($previewed);
            if ($groups !== []) {
                $created = self::createGroups($groups, $options);
                $result['groups'] = $created['created'];
                $result['errors'] = $created['errors'];
                // Les groupes existent : les lignes sont résolues de nouveau, sans création.
                $previewed = self::preview($type, $rows, ['create_groups' => false] + $options);
            }
            $done = [];
            foreach ($previewed as $row) {
                if ($row['action'] === self::ACTION_SAME) {
                    $result['unchanged']++;
                } elseif ($row['action'] === self::ACTION_CREATE) {
                    $rule = self::createRule($type, $row, $options, $activate);
                    if ($rule === null) {
                        $result['errors'][] = sprintf(__('Ligne %1$d : %2$s', 'configurationglpiauto'), $row['line'], __('création refusée par GLPI.', 'configurationglpiauto'));
                        continue;
                    }
                    $done[] = $rule;
                }
            }
            $result['created'] = count($done);
            $result['journal'] = $done === [] ? 0 : RuleImportJournal::record($type, $done);
            $DB->commit();
        } catch (Throwable $e) {
            $DB->rollBack();
            throw $e;
        }

        return $result;
    }

    /**
     * Noms à chercher dans GLPI, par nature d'objet.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, list<string>>
     */
    private static function wantedNames(array $rows): array
    {
        $wanted = [];
        foreach ($rows as $row) {
            foreach (['profile', 'entity', 'group'] as $kind) {
                $wanted[$kind][] = (string) ($row['targets'][$kind] ?? '');
            }
            if ($row['operator'] !== null && RuleTableParser::valueIsObject($row['kind'], $row['operator'])) {
                $wanted[self::VALUE_KINDS[$row['kind']]][] = (string) $row['value'];
            }
        }

        return $wanted;
    }

    /**
     * @param array<string, mixed> $row
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return array<string, mixed>
     */
    private static function previewRow(string $type, array $row, string $criterionLabel, TargetResolver $resolver, array $options): array
    {
        $row += ['action' => null, 'signature' => '', 'new_group' => '', 'existing' => '', 'pattern' => (string) $row['value']];
        $row['criterion_label'] = $criterionLabel;
        $row['operator_label'] = $row['operator'] === null ? '' : RuleImportLabels::operator($row['operator']);
        if ($row['operator'] !== null && $row['value'] !== '' && RuleTableParser::valueIsObject($row['kind'], $row['operator'])) {
            $id = $resolver->resolve(self::VALUE_KINDS[$row['kind']], (string) $row['value']);
            if (is_string($id)) {
                $row['errors'][] = $id;
            }
            $row['pattern'] = (string) $id;
        }
        $row = self::resolveTargets($type, $row, $resolver, $options);
        $row['rule_name'] = self::ruleName($row, $options['prefix']);
        if ($row['errors'] === []) {
            $row['signature'] = RuleStore::signature(
                RuleStore::scope($type, $options['entities_id']),
                [RuleStore::criterion($row['criterion'], RuleTableParser::OPERATORS[$row['operator']], $row['pattern'])],
                array_map(
                    static fn (string $field, string $value): string => RuleStore::action('assign', $field, $value),
                    array_keys($row['assign']),
                    $row['assign']
                )
            );
        }

        return $row;
    }

    /**
     * Traduit les colonnes d'action en actions de règle (`assign` : champ GLPI => valeur) et en texte
     * lisible (`effects`).
     *
     * @param array<string, mixed> $row
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return array<string, mixed>
     */
    private static function resolveTargets(string $type, array $row, TargetResolver $resolver, array $options): array
    {
        $row['assign'] = [];
        $row['effects'] = [];
        if (($row['targets']['profile'] ?? '') !== '') {
            $row = self::resolveProfile($row, $resolver);
        }
        if (($row['targets']['entity'] ?? '') !== '') {
            $row = self::resolveEntity($row, $resolver);
        }
        if (($row['targets']['group'] ?? '') !== '') {
            $row = self::resolveGroup($type, $row, $resolver, $options);
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function resolveProfile(array $row, TargetResolver $resolver): array
    {
        $name = (string) $row['targets']['profile'];
        $row['effects']['profile'] = $name;
        $id = $resolver->resolve('profile', $name);
        if (is_string($id)) {
            $row['errors'][] = $id;

            return $row;
        }
        $row['effects']['profile'] = $resolver->field('profile', $id, 'name');
        if (!$resolver->canGrantProfile($id)) {
            $row['errors'][] = 'profile_forbidden:' . $name;
        }
        // Un profil sans entité est donné par GLPI sur les entités des autres règles : n'importe lesquelles.
        if (($row['targets']['entity'] ?? '') === '' && !TargetResolver::canUseEntity(0, true)) {
            $row['errors'][] = 'profile_needs_entity';
        }
        $row['assign']['profiles_id'] = (string) $id;

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function resolveEntity(array $row, TargetResolver $resolver): array
    {
        $name = (string) $row['targets']['entity'];
        $row['effects']['entity'] = $name;
        $id = $resolver->resolve('entity', $name);
        if (is_string($id)) {
            $row['errors'][] = $id;

            return $row;
        }
        $row['effects']['entity'] = $resolver->field('entity', $id, 'completename');
        $row['assign']['entities_id'] = (string) $id;
        $recursive = ($row['targets']['recursive'] ?? '') === '1';
        if (!TargetResolver::canUseEntity($id, false)) {
            $row['errors'][] = 'entity_unknown:' . $name;
        } elseif ($recursive && !TargetResolver::canUseEntity($id, true)) {
            $row['errors'][] = 'entity_recursive_forbidden:' . $name;
        }
        if ($recursive) {
            $row['effects']['recursive'] = true;
            $row['assign']['is_recursive'] = '1';
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return array<string, mixed>
     */
    private static function resolveGroup(string $type, array $row, TargetResolver $resolver, array $options): array
    {
        $name = (string) $row['targets']['group'];
        // Champ d'action et case de la fiche du groupe exigée, comme dans les listes de GLPI.
        [$field, $flag, $flagError] = $type === 'ticket'
            ? ['_groups_id_assign', 'is_assign', 'group_no_assign']
            : ['specific_groups_id', 'is_usergroup', 'group_no_user'];
        $row['effects']['group'] = $name;
        $id = $resolver->resolve('group', $name);
        if (is_string($id)) {
            if (!$options['create_groups'] || !str_starts_with($id, 'group_unknown:')) {
                $row['errors'][] = $id;
            } elseif (str_contains($name, '>') || mb_strlen($name) > self::MAX_NAME) {
                $row['errors'][] = 'group_tree:' . $name;
            } else {
                $row['new_group'] = $name;
                $row['assign'][$field] = self::NEW_GROUP . mb_strtolower($name);
            }

            return $row;
        }
        $row['effects']['group'] = $resolver->field('group', $id, 'completename');
        if ($resolver->field('group', $id, $flag) !== '1') {
            $row['errors'][] = $flagError . ':' . $name;
        }
        $row['assign'][$field] = (string) $id;

        return $row;
    }

    /**
     * Nom de la règle : celui du tableau, sinon une lecture de la ligne (« memberof contient
     * GRP-COMPTA > Comptabilité »), précédé du préfixe choisi.
     *
     * @param array<string, mixed> $row
     */
    private static function ruleName(array $row, string $prefix): string
    {
        $name = (string) $row['name'];
        if ($name === '') {
            $name = trim(sprintf('%s %s %s', $row['criterion_label'], $row['operator_label'], $row['value']));
            $targets = array_filter([$row['effects']['profile'] ?? '', $row['effects']['entity'] ?? '', $row['effects']['group'] ?? '']);
            if ($targets !== []) {
                $name .= ReferentialParser::SEPARATOR . implode(', ', $targets);
            }
        }

        return mb_substr($prefix . $name, 0, self::MAX_NAME);
    }

    /**
     * Compare les lignes valides aux règles existantes et entre elles.
     *
     * @param list<array<string, mixed>> $rows
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return list<array<string, mixed>>
     */
    private static function markExisting(string $type, array $rows, array $options): array
    {
        $scope = RuleStore::scope($type, $options['entities_id']);
        $signatures = [];
        $names = [];
        foreach (RuleStore::load($type) as $rule) {
            $signatures[$rule['signature']] ??= (string) $rule['fields']['name'];
            if (RuleStore::scope($type, (int) $rule['fields']['entities_id']) === $scope) {
                $names[mb_strtolower((string) $rule['fields']['name'])] = true;
            }
        }
        $seen = [];
        $seenNames = [];
        foreach ($rows as $index => $row) {
            if ($row['errors'] !== []) {
                continue;
            }
            $name = mb_strtolower($row['rule_name']);
            if (isset($seen[$row['signature']])) {
                $rows[$index]['errors'][] = 'duplicate_in_file:' . $seen[$row['signature']];
                continue;
            }
            $seen[$row['signature']] = $row['line'];
            if (isset($signatures[$row['signature']])) {
                $rows[$index]['action'] = self::ACTION_SAME;
                $rows[$index]['existing'] = $signatures[$row['signature']];
            } elseif (isset($names[$name])) {
                $rows[$index]['errors'][] = 'name_taken:' . $row['rule_name'];
            } elseif (isset($seenNames[$name])) {
                $rows[$index]['errors'][] = 'name_in_file:' . $seenNames[$name];
            } else {
                $seenNames[$name] = $row['line'];
                $rows[$index]['action'] = self::ACTION_CREATE;
            }
        }

        return $rows;
    }

    /**
     * Groupes manquants, créés par l'import des référentiels (mêmes contrôles de droits).
     *
     * @param list<string> $names
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return array{created: int, updated: int, unchanged: int, errors: list<string>}
     */
    private static function createGroups(array $names, array $options): array
    {
        $rows = ReferentialParser::parse(self::groupTable($names), 'group')['rows'];

        return ReferentialImporter::import(
            'group',
            ReferentialImporter::preview('group', $rows, $options['entities_id']),
            $options['entities_id'],
            $options['recursive']
        );
    }

    /**
     * @param list<string> $names
     */
    private static function groupTable(array $names): string
    {
        $quoted = array_map(static fn (string $name): string => '"' . str_replace('"', '""', $name) . '"', $names);

        return implode("\n", array_merge(['nom'], $quoted));
    }

    /**
     * Règle, critère et actions ; rien ne reste si GLPI refuse une des parties.
     *
     * @param array<string, mixed> $row
     * @param array{entities_id: int, recursive: bool, prefix: string, create_groups: bool} $options
     * @return array{id: int, uuid: string, signature: string}|null
     */
    private static function createRule(string $type, array $row, array $options, bool $activate): ?array
    {
        $rule = RuleStore::newRule($type);
        if ($rule === null) {
            return null;
        }
        $input = [
            'name'      => $row['rule_name'],
            'sub_type'  => $rule::class,
            'match'     => Rule::AND_MATCHING,
            'is_active' => $activate ? 1 : 0,
            'comment'   => $row['comment'],
        ];
        if ($rule instanceof RuleTicket) {
            $input += [
                'entities_id'  => $options['entities_id'],
                'is_recursive' => $options['recursive'] ? 1 : 0,
                'condition'    => RuleTicket::ONADD,
            ];
        }
        if (!$rule->can(-1, CREATE, $input)) {
            return null;
        }
        $id = (int) $rule->add($input);
        if ($id <= 0) {
            return null;
        }
        if (!self::addParts($id, $row)) {
            $rule->delete(['id' => $id], true);

            return null;
        }

        return ['id' => $id, 'uuid' => (string) $rule->fields['uuid'], 'signature' => (string) $row['signature']];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function addParts(int $rulesId, array $row): bool
    {
        $added = (int) (new RuleCriteria())->add([
            'rules_id'  => $rulesId,
            'criteria'  => $row['criterion'],
            'condition' => RuleTableParser::OPERATORS[$row['operator']],
            'pattern'   => $row['pattern'],
        ]) > 0;
        foreach ($row['assign'] as $field => $value) {
            $added = $added && (int) (new RuleAction())->add([
                'rules_id'    => $rulesId,
                'action_type' => 'assign',
                'field'       => $field,
                'value'       => $value,
            ]) > 0;
        }

        return $added;
    }
}
