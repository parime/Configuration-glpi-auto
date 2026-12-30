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

use GlpiPlugin\Configurationglpiauto\EntityInventoryRuleBuilder;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;

/**
 * Issue #609 : lecture d'un tableau de règles (une ligne = une règle), sans base ni GLPI (testée
 * unitairement). Critères, opérateurs et cibles sont limités à une liste fermée par type de règle ;
 * tout ce qui n'y est pas est refusé, rien n'est deviné. Les noms de groupes, d'entités et de
 * profils sont résolus ensuite par TargetResolver.
 */
final class RuleTableParser
{
    public const MAX_ROWS = 1000;

    public const MAX_BYTES = ReferentialParser::MAX_BYTES;

    private const MAX_LENGTH = 255;

    /** Natures de critère : elles fixent les opérateurs permis et la lecture de la valeur. */
    public const KIND_TEXT = 'text';

    public const KIND_GROUP = 'group';

    public const KIND_CATEGORY = 'category';

    public const KIND_USER = 'user';

    public const KIND_IP = 'ip';

    /** Opérateurs : clé => valeur de la constante de Rule (vérifiée par RuleImporterTest). */
    public const OPERATORS = [
        'is'       => 0,
        'contains' => 2,
        'begins'   => 4,
        'ends'     => 5,
        'regex'    => 6,
        'under'    => 11,
        'cidr'     => 333,
    ];

    /**
     * Aucun opérateur négatif (« n'est pas », « ne contient pas ») : une règle d'habilitation
     * négative donnerait des droits à presque tout le monde.
     */
    private const OPERATORS_BY_KIND = [
        self::KIND_TEXT     => ['is', 'contains', 'begins', 'ends', 'regex'],
        self::KIND_GROUP    => ['is', 'contains', 'begins', 'ends', 'regex'],
        self::KIND_CATEGORY => ['is', 'under', 'contains', 'begins', 'ends', 'regex'],
        self::KIND_USER     => ['is'],
        self::KIND_IP       => ['is', 'cidr', 'begins', 'regex'],
    ];

    private const OPERATOR_ALIASES = [
        'is'       => ['', 'est', 'is', 'egal', 'equals'],
        'contains' => ['contient', 'contains'],
        'begins'   => ['commence par', 'begins with', 'starts with', 'starting with'],
        'ends'     => ['finit par', 'se termine par', 'ends with', 'finished by'],
        'regex'    => ['expression reguliere', 'regex', 'regular expression', 'regular expression matches'],
        'under'    => ['sous', 'under'],
        'cidr'     => ['dans le reseau', 'in network', 'cidr', 'is cidr'],
    ];

    /**
     * Types de règle : clé => [classe GLPI, cibles possibles (colonnes d'action)].
     */
    public const TYPES = [
        'right'  => ['RuleRight', ['profile', 'entity', 'recursive', 'group']],
        'ticket' => ['RuleTicket', ['group']],
        'entity' => ['RuleImportEntity', ['entity']],
    ];

    /** Titres de colonne reconnus (comparés après CsvReader::slug()) ; le premier sert au modèle. */
    private const ALIASES = [
        'name'      => ['nom', 'name', 'nom de la regle', 'rule name'],
        'criterion' => ['critere', 'criterion', 'criteria', 'attribut', 'attribute'],
        'operator'  => ['operateur', 'operator', 'condition'],
        'value'     => ['valeur', 'value', 'motif', 'pattern'],
        'profile'   => ['profil', 'profile', 'habilitation'],
        'entity'    => ['entite', 'entity'],
        'recursive' => ['sous entites', 'recursif', 'recursive', 'child entities', 'sub entities'],
        'group'     => ['groupe', 'group', 'groupe technicien', 'technician group'],
        'comment'   => ['commentaire', 'comment', 'comments', 'description', 'notes'],
    ];

    /** Titres du modèle téléchargeable. */
    private const HEADERS = [
        'name' => 'nom', 'criterion' => 'critère', 'operator' => 'opérateur', 'value' => 'valeur',
        'profile' => 'profil', 'entity' => 'entité', 'recursive' => 'sous-entités', 'group' => 'groupe',
        'comment' => 'commentaire',
    ];

    /** Lignes d'exemple du modèle (données fictives). */
    private const EXAMPLES = [
        'right' => [
            ['', 'memberof', 'contient', 'GRP-COMPTA', '', '', '', 'Comptabilité', 'Le groupe seul, sans droit'],
            ['Techniciens du siège', 'memberof', 'contient', 'GRP-TECH', 'Technician', 'Siège', 'oui', '', ''],
            ['', 'title', 'commence par', 'Responsable', 'Self-Service', 'Siège', 'non', '', ''],
        ],
        'ticket' => [
            ['', 'catégorie', 'sous', 'Matériel', 'Support > Niveau 1', ''],
            ['Demandes de la comptabilité', 'groupe du demandeur', 'est', 'Comptabilité', 'Support', ''],
            ['', 'demandeur', 'est', 'jdupont', 'Support', 'Identifiant de connexion'],
        ],
        'entity' => [
            ['', 'adresse IP', 'dans le réseau', '192.0.2.0/24', 'Siège', ''],
            ['Agence Nord', 'tag', 'est', 'AGENCE-NORD', 'Siège > Agence Nord', ''],
        ],
    ];

    private const YES = ['oui', 'yes', '1', 'o', 'y', 'x', 'true', 'vrai'];

    private const NO = ['', 'non', 'no', '0', 'n', 'false', 'faux'];

    public static function isType(string $type): bool
    {
        return array_key_exists($type, self::TYPES);
    }

    public static function itemtype(string $type): string
    {
        return self::TYPES[$type][0] ?? '';
    }

    /**
     * Cibles d'un type de règle, dans l'ordre du modèle.
     *
     * @return list<string>
     */
    public static function targets(string $type): array
    {
        return self::TYPES[$type][1] ?? [];
    }

    /**
     * Colonnes reconnues pour un type, dans l'ordre du modèle.
     *
     * @return list<string>
     */
    public static function fields(string $type): array
    {
        return array_merge(['name', 'criterion', 'operator', 'value'], self::targets($type), ['comment']);
    }

    /**
     * @return list<list<string>>
     */
    public static function template(string $type): array
    {
        $header = array_map(static fn (string $field): string => self::HEADERS[$field], self::fields($type));

        return array_merge([$header], self::EXAMPLES[$type] ?? []);
    }

    /**
     * Opérateurs permis pour une nature de critère.
     *
     * @return list<string>
     */
    public static function operators(string $kind): array
    {
        return self::OPERATORS_BY_KIND[$kind] ?? [];
    }

    /** Vrai si la valeur désigne un objet GLPI à retrouver (et non un texte à comparer). */
    public static function valueIsObject(string $kind, string $operator): bool
    {
        return in_array($kind, [self::KIND_GROUP, self::KIND_CATEGORY, self::KIND_USER], true)
            && in_array($operator, ['is', 'under'], true);
    }

    /**
     * @param array<string, array{kind: string, aliases: list<string>}> $criteria Critères permis
     *        pour ce type : clé GLPI => nature et noms reconnus.
     * @return array{
     *     header: list<string>,
     *     ignored: list<string>,
     *     missing: list<string>,
     *     truncated: bool,
     *     rows: list<array<string, mixed>>
     * }
     */
    public static function parse(string $content, string $type, array $criteria): array
    {
        $read = CsvReader::read($content, self::MAX_ROWS + 1);
        [$columns, $ignored] = self::columns($read['header'], self::fields($type));
        $missing = array_values(array_diff(['criterion', 'value'], array_keys($columns)));
        $names = self::criterionNames($criteria);
        $rows = [];
        if ($missing === []) {
            foreach (array_slice($read['rows'], 0, self::MAX_ROWS) as $raw) {
                if (trim(implode('', $raw['values'])) !== '') {
                    $rows[] = self::row($raw, $columns, $type, $criteria, $names);
                }
            }
        }

        return [
            'header'    => $read['header'],
            'ignored'   => $ignored,
            'missing'   => $missing,
            'truncated' => count($read['rows']) > self::MAX_ROWS,
            'rows'      => $rows,
        ];
    }

    /** Titre d'une colonne du modèle (messages de colonnes manquantes). */
    public static function headerLabel(string $field): string
    {
        return self::HEADERS[$field] ?? $field;
    }

    /**
     * Erreur d'une expression régulière, ou null. GLPI ajoute lui-même les options « si » après le
     * délimiteur de fin (RuleCriteria::match()). Une expression qui accepte une valeur vide
     * (« .* ») est refusée : la règle s'appliquerait à tout le monde.
     */
    public static function regexError(string $pattern): ?string
    {
        if (preg_match('/^[\/#~%!@]/', $pattern) !== 1) {
            return 'regex_invalid';
        }
        set_error_handler(static fn (): bool => true);
        try {
            $match = preg_match($pattern . 'si', '');
        } finally {
            restore_error_handler();
        }

        return match ($match) {
            false   => 'regex_invalid',
            1       => 'regex_matches_all',
            default => null,
        };
    }

    /**
     * @param list<string> $header
     * @param list<string> $allowed
     * @return array{0: array<string, int>, 1: list<string>} colonnes reconnues, titres ignorés
     */
    private static function columns(array $header, array $allowed): array
    {
        $columns = [];
        $ignored = [];
        foreach ($header as $index => $label) {
            $slug = CsvReader::slug($label);
            $field = null;
            foreach ($allowed as $candidate) {
                if (!isset($columns[$candidate]) && in_array($slug, self::ALIASES[$candidate], true)) {
                    $field = $candidate;
                    break;
                }
            }
            if ($field !== null) {
                $columns[$field] = $index;
            } elseif (trim($label) !== '') {
                $ignored[] = $label;
            }
        }

        return [$columns, $ignored];
    }

    /**
     * @param array<string, array{kind: string, aliases: list<string>}> $criteria
     * @return array<string, string> nom comparable => clé GLPI
     */
    private static function criterionNames(array $criteria): array
    {
        $names = [];
        foreach ($criteria as $key => $definition) {
            foreach (array_merge([(string) $key], $definition['aliases']) as $alias) {
                $names[CsvReader::slug($alias)] ??= (string) $key;
            }
        }

        return $names;
    }

    /**
     * @param array{line: int, values: list<string>} $raw
     * @param array<string, int> $columns
     * @param array<string, array{kind: string, aliases: list<string>}> $criteria
     * @param array<string, string> $names
     * @return array<string, mixed>
     */
    private static function row(array $raw, array $columns, string $type, array $criteria, array $names): array
    {
        $cells = [];
        foreach (self::fields($type) as $field) {
            $cells[$field] = isset($columns[$field])
                ? ReferentialParser::cleanCell($raw['values'][$columns[$field]] ?? '')
                : '';
        }
        $criterion = $names[CsvReader::slug($cells['criterion'])] ?? null;
        $kind = $criterion === null ? self::KIND_TEXT : $criteria[$criterion]['kind'];
        $operator = self::operator($cells['operator']);

        $targets = [];
        foreach (self::targets($type) as $field) {
            $targets[$field] = in_array($field, ['entity', 'group'], true)
                ? ReferentialParser::normalizePath($cells[$field])
                : $cells[$field];
        }
        $recursive = CsvReader::slug($targets['recursive'] ?? '');
        if (isset($targets['recursive'])) {
            $targets['recursive'] = in_array($recursive, self::YES, true) ? '1' : '';
        }
        $value = $cells['value'];
        if ($operator !== null && self::valueIsObject($kind, $operator) && $kind !== self::KIND_USER) {
            $value = ReferentialParser::normalizePath($value);
        }

        return [
            'line'      => $raw['line'],
            'name'      => $cells['name'],
            'criterion' => $criterion,
            // Critère tel qu'il est écrit dans le tableau, montré quand il n'est pas accepté.
            'criterion_cell' => $cells['criterion'],
            'kind'      => $kind,
            'operator'  => $operator,
            'value'     => $value,
            'targets'   => $targets,
            'comment'   => $cells['comment'],
            'values'    => $raw['values'],
            'errors'    => array_merge(
                self::criterionErrors($cells, $criterion, $kind, $operator),
                self::valueErrors($value, $operator),
                self::targetErrors($targets, $recursive),
                self::lengthErrors($cells)
            ),
        ];
    }

    private static function operator(string $label): ?string
    {
        $slug = CsvReader::slug($label);
        foreach (self::OPERATOR_ALIASES as $operator => $aliases) {
            if (in_array($slug, $aliases, true)) {
                return $operator;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $cells
     * @return list<string>
     */
    private static function criterionErrors(array $cells, ?string $criterion, string $kind, ?string $operator): array
    {
        $errors = [];
        if ($criterion === null) {
            $errors[] = $cells['criterion'] === '' ? 'criterion_missing' : 'criterion_unknown:' . $cells['criterion'];
        }
        if ($operator === null) {
            $errors[] = 'operator_unknown:' . $cells['operator'];
        } elseif ($criterion !== null && !in_array($operator, self::operators($kind), true)) {
            $errors[] = 'operator_not_allowed:' . $cells['operator'];
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function valueErrors(string $value, ?string $operator): array
    {
        if ($value === '') {
            return ['value_missing'];
        }
        // « * » est le joker de GLPI : la règle s'appliquerait à tout le monde.
        if ($value === '*') {
            return ['value_wildcard'];
        }
        $regexError = $operator === 'regex' ? self::regexError($value) : null;
        if ($regexError !== null) {
            return [$regexError];
        }
        if ($operator === 'cidr' && EntityInventoryRuleBuilder::parseRanges($value) !== [$value]) {
            return ['cidr_invalid'];
        }

        return [];
    }

    /**
     * @param array<string, string> $targets
     * @return list<string>
     */
    private static function targetErrors(array $targets, string $recursive): array
    {
        $errors = [];
        if (implode('', array_diff_key($targets, ['recursive' => true])) === '') {
            $errors[] = 'target_missing';
        }
        if (!in_array($recursive, self::YES, true) && !in_array($recursive, self::NO, true)) {
            $errors[] = 'recursive_invalid';
        } elseif (($targets['recursive'] ?? '') === '1' && ($targets['entity'] ?? '') === '') {
            $errors[] = 'recursive_without_entity';
        }

        return $errors;
    }

    /**
     * @param array<string, string> $cells
     * @return list<string>
     */
    private static function lengthErrors(array $cells): array
    {
        $errors = [];
        foreach ($cells as $field => $value) {
            if (!in_array($field, ['comment', 'entity', 'group'], true) && mb_strlen($value) > self::MAX_LENGTH) {
                $errors[] = 'too_long:' . $field;
            }
        }

        return $errors;
    }
}
