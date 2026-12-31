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

namespace GlpiPlugin\Configurationglpiauto\Knowledge;

use Config as CoreConfig;
use Session;

/**
 * Issue #349 : réglages de la carte de la base de connaissances et des parcours guidés. Rangés dans la
 * configuration de GLPI (contexte « plugin:configurationglpiauto ») comme ceux de « Ma journée » : ils
 * citent des catégories et des articles de ce serveur, un Blueprint n'a pas à les transporter.
 *
 * Tout est désactivé par défaut.
 */
final class KnowledgeSettings
{
    public const CONTEXT = 'plugin:configurationglpiauto';

    /** Clés enregistrées dans glpi_configs (contexte CONTEXT). */
    public const KEYS = ['knowledge_map', 'knowledge_guides', 'knowledge_branches'];

    /**
     * Valeurs enregistrées ou postées rendues sûres. Une branche est la clé d'un nœud de premier niveau
     * de la carte : « c12 » (catégorie, GLPI 11) ou « a34 » (article, GLPI 12). Aucune : toutes.
     *
     * @param array<string, mixed> $raw
     * @return array{map: bool, guides: bool, branches: list<string>}
     */
    public static function normalize(array $raw): array
    {
        $branches = $raw['knowledge_branches'] ?? [];
        $branches = is_string($branches) ? json_decode($branches, true) : $branches;
        $valid = array_filter(
            is_array($branches) ? $branches : [],
            static fn (mixed $key): bool => is_string($key) && preg_match('/^[ac](0|[1-9][0-9]*)$/D', $key) === 1
        );

        return [
            'map'      => !empty($raw['knowledge_map']),
            'guides'   => !empty($raw['knowledge_guides']),
            'branches' => array_values(array_unique($valid)),
        ];
    }

    /**
     * @return array{map: bool, guides: bool, branches: list<string>}
     */
    public static function get(): array
    {
        return self::normalize(CoreConfig::getConfigurationValues(self::CONTEXT, self::KEYS));
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function isPost(array $post): bool
    {
        return isset($post['save_knowledge']);
    }

    /**
     * Enregistre le formulaire de l'onglet ; droits déjà vérifiés par ConfigSettings::handle().
     *
     * @param array<string, mixed> $post
     */
    public static function save(array $post): void
    {
        $settings = self::normalize([
            'knowledge_map'      => $post['knowledge_map'] ?? 0,
            'knowledge_guides'   => $post['knowledge_guides'] ?? 0,
            'knowledge_branches' => is_array($post['knowledge_branches'] ?? null) ? $post['knowledge_branches'] : [],
        ]);
        // Une branche retenue que cette personne ne peut pas lire ne lui est pas montrée : elle est gardée.
        $kept = array_diff(self::get()['branches'], array_column(self::branches(), 'key'));
        CoreConfig::setConfigurationValues(self::CONTEXT, [
            'knowledge_map'      => $settings['map'] ? 1 : 0,
            'knowledge_guides'   => $settings['guides'] ? 1 : 0,
            'knowledge_branches' => json_encode(array_values(array_unique([...$settings['branches'], ...$kept]))),
        ]);
        Session::addMessageAfterRedirect(htmlescape(
            __('Réglages de la base de connaissances enregistrés.', 'configurationglpiauto')
        ));
    }

    /**
     * Branches de premier niveau que la personne connectée peut lire.
     *
     * @return list<array{key: string, name: string, count: int}>
     */
    private static function branches(): array
    {
        $branches = [];
        foreach (KnowledgeMap::load([])['nodes'] as $node) {
            $branches[] = ['key' => $node['key'], 'name' => $node['name'], 'count' => $node['count']];
        }

        return $branches;
    }

    /**
     * Données de l'onglet de réglages (templates/knowledge/_settings.html.twig).
     *
     * @return array<string, mixed>
     */
    public static function view(): array
    {
        $settings = self::get();
        $branches = self::branches();

        return [
            'settings'    => $settings,
            'branches'    => $branches,
            'hidden'      => count(array_diff($settings['branches'], array_column($branches, 'key'))),
            'knowbase'    => \KnowbaseItem::getSearchURL(),
            'guides_url'  => $settings['guides'] && Guide::isManager() ? KnowledgePage::url(KnowledgePage::GUIDES) : null,
            'rights_url'  => \Toolbox::getItemTypeSearchURL(\Profile::class),
        ];
    }

    public static function uninstall(): void
    {
        CoreConfig::deleteConfigurationValues(self::CONTEXT, self::KEYS);
    }
}
