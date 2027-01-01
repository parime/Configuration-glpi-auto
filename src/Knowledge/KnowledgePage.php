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

use Glpi\Form\ServiceCatalog\ServiceCatalog;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use Html;
use KnowbaseItem;
use Plugin;
use Session;

/**
 * Issue #349 : les deux vues (« Être guidé », « Carte ») et leur page, front/knowledge.php. Les mêmes vues
 * sont des onglets de la base de connaissances (KnowledgeTab) ; l'interface simplifiée a en plus une
 * entrée de menu, à côté de la FAQ.
 */
final class KnowledgePage
{
    public const MAP = 'map';
    public const GUIDES = 'guides';

    /** Clé de l'entrée dans le menu de l'interface simplifiée. */
    public const HELPDESK_MENU = 'configurationglpiauto_knowledge';

    public static function url(string $view): string
    {
        return FrontUrl::get('knowledge.php') . '?view=' . $view;
    }

    /** @return array<string, array{0: string, 1: string}> vue => [libellé, icône] */
    private static function labels(): array
    {
        return [
            self::GUIDES => [__('Être guidé', 'configurationglpiauto'), 'ti ti-route'],
            self::MAP    => [__('Carte', 'configurationglpiauto'), 'ti ti-sitemap'],
        ];
    }

    /**
     * Vues ouvertes à la personne connectée. « Être guidé » n'apparaît qu'avec un parcours à suivre (ou à
     * préparer) : rien ne change pour les utilisateurs tant qu'aucun parcours n'est publié.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function views(): array
    {
        $settings = KnowledgeSettings::get();
        $open = [
            self::GUIDES => $settings['guides'] && (Guide::isManager() || Guide::visible() !== []),
            self::MAP    => $settings['map'] && KnowledgeMap::canRead(),
        ];

        return array_filter(self::labels(), static fn (string $view): bool => $open[$view], ARRAY_FILTER_USE_KEY);
    }

    /**
     * Barre de la page : vues ouvertes, celle affichée marquée.
     *
     * @return list<array{label: string, icon: string, url: string, active: bool}>
     */
    public static function navigation(string $current): array
    {
        $items = [];
        foreach (self::views() as $view => [$label, $icon]) {
            $items[] = ['label' => $label, 'icon' => $icon, 'url' => self::url($view), 'active' => $view === $current];
        }

        return $items;
    }

    /**
     * Gabarit et données d'une vue.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public static function content(string $view): array
    {
        if ($view === self::MAP) {
            return ['@configurationglpiauto/knowledge/map.html.twig', [
                'map'          => KnowledgeMap::load(KnowledgeSettings::get()['branches']),
                'max_nodes'    => TreeBuilder::MAX_NODES,
                'article_url'  => KnowbaseItem::getFormURL(),
                'knowbase_url' => KnowbaseItem::getSearchURL(),
                'create_url'   => KnowbaseItem::canCreate() ? KnowbaseItem::getFormURL() : null,
                'settings_url' => ConfigSettings::canView() ? ConfigSettings::url(ConfigSettings::TAB_KNOWLEDGE) : null,
            ]];
        }

        return ['@configurationglpiauto/knowledge/guides.html.twig', [
            'guides'      => Guide::visible(),
            'can_create'  => Guide::canCreate(),
            'create_url'  => Guide::getFormURL(),
            'audience_all' => Guide::AUDIENCE_ALL,
        ]];
    }

    /** En-tête de page, à sa place dans le menu de chaque interface. */
    public static function header(string $title): void
    {
        if (Session::getCurrentInterface() === 'helpdesk') {
            Html::helpHeader($title, self::HELPDESK_MENU);

            return;
        }
        Html::header($title, '', 'tools', 'knowbaseitem');
    }

    public static function footer(): void
    {
        Session::getCurrentInterface() === 'helpdesk' ? Html::helpFooter() : Html::footer();
    }

    /**
     * Crochet « redefine_menus » : entrée « Trouver une solution » de l'interface simplifiée, juste après la
     * FAQ. Le menu de l'interface standard n'est pas modifié (les vues y sont des onglets).
     *
     * @param array<string, mixed> $menu
     * @return array<string, mixed>
     */
    public static function redefineMenus($menu)
    {
        if (Session::getCurrentInterface() !== 'helpdesk' || Session::getLoginUserID() === false) {
            return $menu;
        }
        $view = array_key_first(self::views());
        if ($view === null) {
            return $menu;
        }
        $entry = [self::HELPDESK_MENU => [
            // Adresse sans la racine de GLPI : le menu l'ajoute.
            'default' => '/plugins/configurationglpiauto/front/knowledge.php',
            'title'   => __('Trouver une solution', 'configurationglpiauto'),
            'icon'    => 'ti ti-route',
        ]];
        $rank = array_search('faq', array_keys($menu), true);
        $rank = $rank === false ? count($menu) : $rank + 1;

        return array_slice($menu, 0, $rank, true) + $entry + array_slice($menu, $rank, null, true);
    }

    /** Catalogue de services de GLPI, si la personne peut l'ouvrir. */
    public static function requestUrl(): ?string
    {
        return ServiceCatalog::canView() ? ServiceCatalog::getSearchURL() : null;
    }

    public static function register(): void
    {
        global $PLUGIN_HOOKS;

        $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::REDEFINE_MENUS]['configurationglpiauto'] = [self::class, 'redefineMenus'];
        // GLPI 11 : onglets de la base et de la FAQ ; GLPI 12 : onglets d'un article, la base s'ouvre sur l'un d'eux.
        Plugin::registerClass(KnowledgeTab::class, ['addtabon' => ['Knowbase', 'KnowbaseItem']]);
        Plugin::registerClass(Guide::class);
    }
}
