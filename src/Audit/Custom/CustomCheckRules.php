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

use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Framework\AuditReferences;

/**
 * Issue #614 : règles des contrôles personnalisés, sans accès à GLPI. Un contrôle compare un nombre
 * (résultats d'une recherche enregistrée, ou valeur de configuration de la liste ConfigSource) à un
 * seuil. Aucun SQL, PHP ni expression : tout champ inconnu est ignoré, tout contrôle dont la source
 * n'est pas admise est écarté, y compris quand il vient d'un Blueprint importé.
 *
 * @phpstan-import-type References from AuditReferences
 * @phpstan-type Definition array{id: string, name: string, description: string, recommendation: string, severity: string, weight: int, source: string, search: array{id: int, name: string, itemtype: string}, config: string, operator: string, threshold: int, enabled: bool, references: References}
 * @phpstan-type Outcome array{state: string, reason: string, value: ?int}
 */
final class CustomCheckRules
{
    public const KEY_PREFIX = 'custom_';

    public const SOURCE_SEARCH = 'search';
    public const SOURCE_CONFIG = 'config';

    public const AT_MOST  = 'max';
    public const AT_LEAST = 'min';
    public const EQUAL    = 'equal';
    public const OPERATORS = [self::AT_MOST, self::AT_LEAST, self::EQUAL];

    public const SEVERITIES = [AuditFinding::SEVERITY_WARNING, AuditFinding::SEVERITY_CRITICAL, AuditFinding::SEVERITY_INFO];

    public const WEIGHTS = [AuditControlCatalog::WEIGHT_SECURITY, AuditControlCatalog::WEIGHT_OPERATIONS, AuditControlCatalog::WEIGHT_DATA];

    /** Résultats possibles. */
    public const STATE_OK           = 'ok';
    public const STATE_FAILED       = 'failed';
    public const STATE_UNVERIFIABLE = 'unverifiable';

    /** Causes d'un résultat non vérifiable. */
    public const REASON_NONE     = '';
    public const REASON_MISSING  = 'missing';
    public const REASON_RIGHTS   = 'rights';
    public const REASON_PARTIAL  = 'partial';
    public const REASON_PERSONAL = 'personal';
    public const REASON_BROKEN   = 'broken';

    public const MAX_CHECKS    = 50;
    public const MAX_NAME      = 100;
    public const MAX_TEXT      = 500;
    public const MAX_THRESHOLD = 1000000000;

    public static function isKey(string $checkKey): bool
    {
        return str_starts_with($checkKey, self::KEY_PREFIX);
    }

    /**
     * Liste enregistrée (JSON) ou reçue (tableau), réduite aux contrôles valides.
     *
     * @return list<Definition>
     */
    public static function sanitizeList(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        $list = [];
        foreach (is_array($value) ? $value : [] as $raw) {
            $definition = is_array($raw) ? self::sanitize($raw) : null;
            if ($definition !== null) {
                $list[$definition['id']] ??= $definition;
            }
        }

        return array_slice(array_values($list), 0, self::MAX_CHECKS);
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return Definition|null null si le nom ou la source manque, ou si la source n'est pas admise
     */
    public static function sanitize(array $raw): ?array
    {
        $id     = is_string($raw['id'] ?? null) && preg_match('/^[0-9a-f]{8}$/', $raw['id']) === 1 ? $raw['id'] : bin2hex(random_bytes(4));
        $name   = self::text($raw['name'] ?? '', self::MAX_NAME);
        $source = $raw['source'] ?? '';
        $search = is_array($raw['search'] ?? null) ? $raw['search'] : [];
        $search = [
            'id'       => max(0, self::integer($search['id'] ?? 0) ?? 0),
            'name'     => self::text($search['name'] ?? '', 255),
            'itemtype' => self::itemtype($search['itemtype'] ?? ''),
        ];
        $config = is_string($raw['config'] ?? null) ? $raw['config'] : '';
        $valid  = match ($source) {
            self::SOURCE_SEARCH => $search['itemtype'] !== '' && $search['name'] !== '',
            self::SOURCE_CONFIG => ConfigSource::isAllowed($config),
            default             => false,
        };
        $threshold = self::integer($raw['threshold'] ?? 0);
        if ($name === '' || !$valid || $threshold === null) {
            return null;
        }
        $weight = self::integer($raw['weight'] ?? null);

        return [
            'id'             => $id,
            'name'           => $name,
            'description'    => self::text($raw['description'] ?? '', self::MAX_TEXT),
            'recommendation' => self::text($raw['recommendation'] ?? '', self::MAX_TEXT),
            'severity'       => self::choice($raw['severity'] ?? null, self::SEVERITIES),
            'weight'         => in_array($weight, self::WEIGHTS, true) ? $weight : AuditControlCatalog::WEIGHT_DATA,
            'source'         => $source,
            'search'         => $source === self::SOURCE_SEARCH ? $search : ['id' => 0, 'name' => '', 'itemtype' => ''],
            'config'         => $source === self::SOURCE_CONFIG ? $config : '',
            'operator'       => self::choice($raw['operator'] ?? null, self::OPERATORS),
            'threshold'      => max(-1, min(self::MAX_THRESHOLD, $threshold)),
            'enabled'        => !empty($raw['enabled']),
            'references'     => AuditReferences::sanitize($raw['references'] ?? []),
        ];
    }

    /**
     * Forme transportée par un Blueprint : l'identifiant d'une recherche n'a de sens que sur son
     * instance. Ailleurs, la recherche publique du même nom et du même type est utilisée.
     *
     * @return list<Definition>
     */
    public static function portable(mixed $value): array
    {
        return array_map(static function (array $definition): array {
            $definition['search']['id'] = 0;

            return $definition;
        }, self::sanitizeList($value));
    }

    /**
     * Compare un nombre au seuil. Un décompte partiel (l'utilisateur ne voit pas toutes les entités)
     * ne peut qu'augmenter : il ne permet de conclure que si le reste ne changerait rien.
     *
     * @return Outcome
     */
    public static function compare(int $value, string $operator, int $threshold, bool $partial = false): array
    {
        $passed = match ($operator) {
            self::AT_LEAST => $value >= $threshold,
            self::EQUAL    => $value === $threshold,
            default        => $value <= $threshold,
        };
        $certain = !$partial || match ($operator) {
            self::AT_LEAST => $passed,
            default        => $value > $threshold,
        };
        if (!$certain) {
            return self::unverifiable(self::REASON_PARTIAL);
        }

        return ['state' => $passed ? self::STATE_OK : self::STATE_FAILED, 'reason' => self::REASON_NONE, 'value' => $value];
    }

    /** @return Outcome */
    public static function unverifiable(string $reason): array
    {
        return ['state' => self::STATE_UNVERIFIABLE, 'reason' => $reason, 'value' => null];
    }

    /**
     * Vrai si la recherche dépend de la personne connectée (« moi-même », « mes groupes ») : sans
     * personne, dans une tâche planifiée, elle n'a pas de sens.
     */
    public static function isPersonal(mixed $criteria): bool
    {
        if (is_array($criteria)) {
            foreach ($criteria as $value) {
                if (self::isPersonal($value)) {
                    return true;
                }
            }

            return false;
        }

        return $criteria === 'myself' || $criteria === 'mygroups';
    }

    private static function text(mixed $value, int $max): string
    {
        $value = is_scalar($value) ? strip_tags((string) $value) : '';

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $max);
    }

    private static function integer(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && preg_match('/^-?\d{1,10}$/', trim($value)) === 1) ? (int) $value : null;
    }

    /** Nom de classe seulement : ni chemin, ni caractère particulier. */
    private static function itemtype(mixed $value): string
    {
        return is_string($value) && preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]{0,199}$/', $value) === 1 ? $value : '';
    }

    /** @param non-empty-list<string> $choices */
    private static function choice(mixed $value, array $choices): string
    {
        return in_array($value, $choices, true) ? $value : $choices[0];
    }
}
