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
use GlpiPlugin\Configurationglpiauto\Audit\Framework\FrameworkLabels;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use SavedSearch;
use Session;

/**
 * Issue #614 : contrôles d'audit définis par l'administrateur, gardés dans la configuration du
 * plugin (donc transportés par les Blueprints, l'historique et la sauvegarde).
 *
 * @phpstan-import-type Definition from CustomCheckRules
 * @phpstan-import-type Outcome from CustomCheckRules
 * @phpstan-import-type References from AuditReferences
 */
final class CustomChecks
{
    public const FIELD = 'audit_custom_checks';

    /** @var array<string, Outcome> résultats déjà calculés pendant cette requête */
    private static array $outcomes = [];

    /** @return list<Definition> */
    public static function all(): array
    {
        return CustomCheckRules::sanitizeList(Config::getConfig()->fields[self::FIELD] ?? '');
    }

    /** @return list<CustomCheck> contrôles actifs */
    public static function checks(): array
    {
        return array_map(
            static fn (array $definition): CustomCheck => new CustomCheck($definition),
            array_values(array_filter(self::all(), static fn (array $definition): bool => $definition['enabled']))
        );
    }

    /** @return Definition|null */
    public static function find(string $checkKey): ?array
    {
        foreach (self::all() as $definition) {
            if (CustomCheckRules::KEY_PREFIX . $definition['id'] === $checkKey) {
                return $definition;
            }
        }

        return null;
    }

    /** Nom affiché ; un contrôle supprimé reste dans l'historique des audits. */
    public static function label(string $checkKey): string
    {
        return self::find($checkKey)['name'] ?? __('Contrôle personnalisé supprimé', 'configurationglpiauto');
    }

    public static function weight(string $checkKey): int
    {
        return self::find($checkKey)['weight'] ?? AuditControlCatalog::WEIGHT_DATA;
    }

    /** @return References */
    public static function references(string $checkKey): array
    {
        return self::find($checkKey)['references'] ?? AuditReferences::NONE;
    }

    /**
     * Résultat d'un contrôle, calculé une fois par requête et par personne (page, rapport en
     * plusieurs langues...).
     *
     * @param Definition $definition
     * @return Outcome
     */
    public static function outcome(array $definition): array
    {
        $scope = SearchSource::isSystem() ? 'system' : implode(',', $_SESSION['glpiactiveentities'] ?? []);
        $cache = hash('sha256', $scope . '|' . Session::getLoginUserID() . '|' . ($_SESSION['glpiactiveprofile']['id'] ?? 0) . '|' . json_encode($definition));

        return self::$outcomes[$cache] ??= self::compute($definition);
    }

    /** Oublie les résultats déjà calculés. */
    public static function reset(): void
    {
        self::$outcomes = [];
    }

    /**
     * @param Definition $definition
     * @return Outcome
     */
    private static function compute(array $definition): array
    {
        if ($definition['source'] === CustomCheckRules::SOURCE_CONFIG) {
            $value = ConfigSource::read($definition['config']);

            return $value === null
                ? CustomCheckRules::unverifiable(CustomCheckRules::REASON_MISSING)
                : CustomCheckRules::compare($value, $definition['operator'], $definition['threshold']);
        }
        $outcome = SearchSource::evaluate($definition);
        if (SearchSource::isSystem()) {
            // Compté avec tous les droits : le nombre ne sort jamais, seul l'état est rendu.
            $outcome['value'] = null;
        }

        return $outcome;
    }

    /**
     * Vrai si les droits de la personne connectée empêchent de conclure un contrôle : son audit est
     * alors incomplet et ne remplace pas la photo du jour prise avec plus de droits.
     */
    public static function limitedByRights(): bool
    {
        foreach (self::all() as $definition) {
            if ($definition['enabled'] && in_array(self::outcome($definition)['reason'], [CustomCheckRules::REASON_RIGHTS, CustomCheckRules::REASON_PARTIAL], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clés dont l'historique, enregistré par une autre personne ou par la tâche planifiée, ne doit pas
     * être montré à la personne connectée : elle n'a pas le droit de lire la recherche.
     *
     * @return list<string>
     */
    public static function hiddenKeys(): array
    {
        $hidden = [];
        foreach (self::all() as $definition) {
            if ($definition['source'] === CustomCheckRules::SOURCE_SEARCH) {
                $search = SearchSource::find($definition);
                if ($search !== null && !SearchSource::isReadable($search)) {
                    $hidden[] = CustomCheckRules::KEY_PREFIX . $definition['id'];
                }
            }
        }

        return $hidden;
    }

    /**
     * Ce qui a été constaté, en clair. Le nombre n'apparaît que s'il a été compté avec les droits de la
     * personne connectée.
     *
     * @param Definition $definition
     * @param Outcome    $outcome
     */
    public static function observed(array $definition, array $outcome): string
    {
        if ($outcome['state'] === CustomCheckRules::STATE_UNVERIFIABLE) {
            return self::reasonText($outcome['reason']);
        }
        $expected = self::expected($definition);
        if ($outcome['value'] === null) {
            return sprintf(__('Attendu : %s.', 'configurationglpiauto'), $expected);
        }

        return $definition['source'] === CustomCheckRules::SOURCE_CONFIG
            ? sprintf(__('Valeur actuelle : %1$d, attendu : %2$s.', 'configurationglpiauto'), $outcome['value'], $expected)
            : sprintf(__('Éléments trouvés avec vos droits : %1$d, attendu : %2$s.', 'configurationglpiauto'), $outcome['value'], $expected);
    }

    /** @param Definition $definition */
    public static function expected(array $definition): string
    {
        return match ($definition['operator']) {
            CustomCheckRules::AT_LEAST => sprintf(__('au moins %d', 'configurationglpiauto'), $definition['threshold']),
            CustomCheckRules::EQUAL    => sprintf(__('exactement %d', 'configurationglpiauto'), $definition['threshold']),
            default                    => sprintf(__('au plus %d', 'configurationglpiauto'), $definition['threshold']),
        };
    }

    private static function reasonText(string $reason): string
    {
        return match ($reason) {
            CustomCheckRules::REASON_RIGHTS   => __('Votre profil ne permet pas de lire cette recherche ou ces éléments.', 'configurationglpiauto'),
            CustomCheckRules::REASON_PARTIAL  => __('Vous ne voyez pas toutes les entités : le résultat serait incomplet.', 'configurationglpiauto'),
            CustomCheckRules::REASON_PERSONAL => __('Cette recherche dépend de la personne connectée (« moi-même » ou « mes groupes ») : elle n\'a pas de sens dans une tâche automatique.', 'configurationglpiauto'),
            CustomCheckRules::REASON_BROKEN   => __('GLPI n\'a pas pu exécuter cette recherche : un de ses critères n\'existe plus ou n\'est pas accessible.', 'configurationglpiauto'),
            default                           => __('La recherche enregistrée ou la valeur de configuration n\'existe plus, ou la recherche n\'est plus publique.', 'configurationglpiauto'),
        };
    }

    public static function reasonAdvice(string $reason): string
    {
        return match ($reason) {
            CustomCheckRules::REASON_RIGHTS,
            CustomCheckRules::REASON_PARTIAL  => __('Demandez à un administrateur qui voit toutes les entités d\'ouvrir l\'audit.', 'configurationglpiauto'),
            CustomCheckRules::REASON_PERSONAL => __('Remplacez ce critère de la recherche par une personne ou un groupe précis.', 'configurationglpiauto'),
            default                           => __('Choisissez une autre recherche ou une autre valeur dans les réglages du plugin.', 'configurationglpiauto'),
        };
    }

    /**
     * Lignes de la section « Contrôles personnalisés » de la page d'audit.
     *
     * @return array{rows: list<array<string, mixed>>, settings_url: string}
     */
    public static function view(): array
    {
        $rows = [];
        foreach (self::all() as $definition) {
            if (!$definition['enabled']) {
                continue;
            }
            $outcome = self::outcome($definition);
            $links   = [];
            if ($definition['source'] === CustomCheckRules::SOURCE_SEARCH) {
                $search = SearchSource::find($definition);
                if ($search !== null && SearchSource::isReadable($search)) {
                    $links[__('Ouvrir la recherche', 'configurationglpiauto')] = SavedSearch::getSearchURL() . '?action=load&id=' . $search->getID();
                }
            }
            $rows[] = [
                'key'         => CustomCheckRules::KEY_PREFIX . $definition['id'],
                'label'       => $definition['name'],
                'icon'        => $definition['source'] === CustomCheckRules::SOURCE_CONFIG ? 'ti-adjustments' : 'ti-search',
                'status'      => match ($outcome['state']) {
                    CustomCheckRules::STATE_OK     => 'ok',
                    CustomCheckRules::STATE_FAILED => $definition['severity'],
                    default                        => 'unverifiable',
                },
                'value'       => self::observed($definition, $outcome),
                'title'       => '',
                'description' => '',
                'exception'   => '',
                'advice'      => match ($outcome['state']) {
                    CustomCheckRules::STATE_OK     => '',
                    CustomCheckRules::STATE_FAILED => $definition['recommendation'],
                    default                        => self::reasonAdvice($outcome['reason']),
                },
                'links'       => $links,
            ];
        }

        return ['rows' => $rows, 'settings_url' => ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-custom-checks'];
    }

    /**
     * Données du bloc de réglages. Une recherche que la personne ne peut pas lire n'est ni proposée
     * ni nommée.
     *
     * @return array<string, mixed>
     */
    public static function settingsView(string $editedId): array
    {
        $labels = ConfigSource::labels();
        $list   = [];
        $edited = null;
        foreach (self::all() as $definition) {
            $search = $definition['source'] === CustomCheckRules::SOURCE_SEARCH ? SearchSource::find($definition) : null;
            $readable = $search !== null && SearchSource::isReadable($search);
            if ($definition['source'] === CustomCheckRules::SOURCE_CONFIG) {
                $source = $labels[$definition['config']];
            } else {
                $source = $readable ? SearchSource::label($search) : __('Recherche introuvable ou non accessible', 'configurationglpiauto');
            }
            $definition['search']['id'] = $readable ? (int) $search->getID() : 0;
            $list[] = $definition + [
                'source_label' => $source,
                'expected'     => self::expected($definition),
                'shorts'       => AuditReferences::shorts($definition['references']),
                'edit_url'     => ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '&custom_check=' . $definition['id'] . '#cga-custom-check-form',
            ];
            if ($definition['id'] === $editedId) {
                $edited = $definition;
            }
        }
        $configs = [];
        foreach ($labels as $key => $label) {
            $configs[$key] = ConfigSource::isNumber($key) ? $label : sprintf(__('%s (1 = oui, 0 = non)', 'configurationglpiauto'), $label);
        }

        return [
            'list'       => $list,
            'edited'     => $edited,
            'full'       => count($list) >= CustomCheckRules::MAX_CHECKS,
            'searches'   => SearchSource::choices(),
            'configs'    => $configs,
            'frameworks' => FrameworkLabels::frameworks(),
            'operators'  => [
                CustomCheckRules::AT_MOST  => __('au plus', 'configurationglpiauto'),
                CustomCheckRules::AT_LEAST => __('au moins', 'configurationglpiauto'),
                CustomCheckRules::EQUAL    => __('exactement', 'configurationglpiauto'),
            ],
            'severities' => [
                AuditFinding::SEVERITY_WARNING  => __('À surveiller', 'configurationglpiauto'),
                AuditFinding::SEVERITY_CRITICAL => __('Critique', 'configurationglpiauto'),
                AuditFinding::SEVERITY_INFO     => __('Information', 'configurationglpiauto'),
            ],
            'weights'    => [
                AuditControlCatalog::WEIGHT_SECURITY   => __('Sécurité', 'configurationglpiauto'),
                AuditControlCatalog::WEIGHT_OPERATIONS => __('Exploitation', 'configurationglpiauto'),
                AuditControlCatalog::WEIGHT_DATA       => __('Qualité des données', 'configurationglpiauto'),
            ],
            'max'        => ['name' => CustomCheckRules::MAX_NAME, 'text' => CustomCheckRules::MAX_TEXT, 'threshold' => CustomCheckRules::MAX_THRESHOLD],
            'searches_url' => SavedSearch::getSearchURL(),
            'cancel_url' => ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-custom-checks',
        ];
    }

    /**
     * Ajoute ou modifie un contrôle depuis le formulaire. La recherche doit être lisible par la
     * personne qui enregistre ; l'identifiant 0 est refusé.
     *
     * @param array<string, mixed> $post
     * @return bool faux si le contrôle est refusé (rien n'est alors changé)
     */
    public static function save(array $post): bool
    {
        $raw = is_array($post['custom_check'] ?? null) ? $post['custom_check'] : [];
        unset($raw['search']);
        if (($raw['source'] ?? '') === CustomCheckRules::SOURCE_SEARCH) {
            $searchId = is_scalar($raw['search_id'] ?? null) ? (int) $raw['search_id'] : 0;
            $search   = new SavedSearch();
            if ($searchId <= 0 || !$search->getFromDB($searchId) || !SearchSource::isReadable($search)) {
                return false;
            }
            $raw['search'] = ['id' => $searchId, 'name' => $search->fields['name'], 'itemtype' => $search->fields['itemtype']];
        }
        $definition = CustomCheckRules::sanitize($raw);
        if ($definition === null) {
            return false;
        }

        $list = self::all();
        $ids  = array_column($list, 'id');
        $position = array_search($definition['id'], $ids, true);
        if ($position === false) {
            if (count($list) >= CustomCheckRules::MAX_CHECKS) {
                return false;
            }
            $list[] = $definition;
        } else {
            $list[$position] = $definition;
        }

        return self::store($list);
    }

    public static function delete(string $id): bool
    {
        $list = self::all();
        $kept = array_values(array_filter($list, static fn (array $definition): bool => $definition['id'] !== $id));

        return count($kept) < count($list) && self::store($kept);
    }

    /** @param list<Definition> $list */
    private static function store(array $list): bool
    {
        self::reset();
        $config = Config::getConfig();

        return (bool) $config->update(['id' => $config->getID(), self::FIELD => $list]);
    }
}
