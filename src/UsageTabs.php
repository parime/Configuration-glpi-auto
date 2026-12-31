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

namespace GlpiPlugin\Configurationglpiauto;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\AddressPlan\AddressPlanImporter;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImporter;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialImporter;
use GlpiPlugin\Configurationglpiauto\RuleImport\RuleImporter;
use Session;
use Ticket;

/**
 * Issue #495 : barre d'onglets commune des écrans d'usage, sous la seule entrée de menu du plugin
 * (Configuration > Configuration GLPI Auto). Chaque écran y est joignable depuis les autres, sans
 * connaître son adresse. Les réglages du plugin ne sont pas ici : ils sont dans sa page de
 * configuration (Configuration > Plugins, front/config.php).
 *
 * Un onglet n'apparaît qu'avec les droits que sa page exige (les mêmes contrôles que la page).
 */
final class UsageTabs
{
    /**
     * Onglets dans l'ordre d'affichage : clé => [libellé, page, icône]. Sept onglets, sept au plus
     * (charte, section 9). L'onglet « import » couvre tous les imports de tickets.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function tabs(): array
    {
        return [
            'wizard'      => [__('Assistant', 'configurationglpiauto'), 'wizard.php', 'ti ti-wand'],
            'profiles'    => [__('Profils et Blueprints', 'configurationglpiauto'), 'profile.php', 'ti ti-template'],
            'audit'       => [__('Audit de configuration', 'configurationglpiauto'), 'audit.php', 'ti ti-shield-check'],
            'history'     => [__('Historique', 'configurationglpiauto'), 'history.php', 'ti ti-history'],
            'addressplan' => [__('Plan d\'adressage', 'configurationglpiauto'), 'addressplan.php', 'ti ti-network'],
            'import'      => [__('Importer des tickets', 'configurationglpiauto'), 'jiraimport.php', 'ti ti-file-import'],
            // Issue #583 : import des référentiels depuis un tableau CSV.
            // Issues #608 et #609 : le même onglet couvre l'import du parc et des règles.
            'referentials' => [__('Référentiels', 'configurationglpiauto'), 'referentials.php', 'ti ti-table-import'],
        ];
    }

    /**
     * Vrai si la personne connectée peut ouvrir la page de l'onglet.
     */
    public static function canOpen(string $key): bool
    {
        $read = (bool) Session::haveRight(Config::$rightname, READ);
        $update = (bool) Session::haveRight(Config::$rightname, UPDATE);

        return match ($key) {
            'wizard', 'history' => $read,
            'profiles'          => (bool) Session::haveRight(ConfigurationProfile::$rightname, READ),
            'audit'             => $read && (bool) Session::haveRight('config', READ),
            'addressplan'       => $update && AddressPlanImporter::canImport(),
            'import'            => $update && (bool) Session::haveRight(Ticket::$rightname, CREATE),
            'referentials'      => $update && self::firstReferentialPage() !== null,
            default             => false,
        };
    }

    /** Droit natif exigé par chacune des pages de l'onglet « Référentiels ». */
    private static function canOpenPage(string $page): bool
    {
        return match ($page) {
            'assetimport.php' => AssetImporter::canImport(),
            'ruleimport.php'  => RuleImporter::importableTypes() !== [],
            default           => ReferentialImporter::importableTypes() !== [],
        };
    }

    /** Première page de l'onglet « Référentiels » que la personne peut ouvrir. */
    private static function firstReferentialPage(): ?string
    {
        foreach (['referentials.php', 'assetimport.php', 'ruleimport.php'] as $page) {
            if (self::canOpenPage($page)) {
                return $page;
            }
        }

        return null;
    }

    /**
     * Pages réunies sous un même onglet : choix affiché sous la barre d'onglets.
     *
     * @return array{label: string, pages: list<array{label: string, url: string, icon: string, active: bool}>}
     */
    public static function subPages(string $current, ?string $page): array
    {
        [$label, $pages] = match ($current) {
            // Issue #473 : espaces de service, à côté des Blueprints, sans onglet ni menu en plus.
            'profiles'     => [__('Profils, Blueprints et espaces', 'configurationglpiauto'), [
                'profile.php' => [__('Profils et Blueprints', 'configurationglpiauto'), 'ti ti-template'],
                'space.php'   => [__('Espaces de service', 'configurationglpiauto'), 'ti ti-layout-grid-add'],
            ]],
            'import'       => [__('Source des tickets', 'configurationglpiauto'), [
                'jiraimport.php' => [__('Depuis Jira', 'configurationglpiauto'), 'ti ti-transfer-in'],
                'itopimport.php' => [__('Depuis iTop', 'configurationglpiauto'), 'ti ti-cloud-download'],
                // Issue #575 : trois outils sur une même page, pour garder une barre courte.
                'helpdeskimport.php' => [__('Depuis Zendesk, Freshdesk ou Znuny', 'configurationglpiauto'), 'ti ti-headset'],
                'csvimport.php'  => [__('Depuis un fichier CSV', 'configurationglpiauto'), 'ti ti-file-spreadsheet'],
            ]],
            'referentials' => [__('Contenu à importer', 'configurationglpiauto'), array_filter([
                'referentials.php' => [__('Référentiels', 'configurationglpiauto'), 'ti ti-table-import'],
                'assetimport.php'  => [__('Parc', 'configurationglpiauto'), 'ti ti-devices'],
                'ruleimport.php'   => [__('Règles', 'configurationglpiauto'), 'ti ti-list-check'],
            ], self::canOpenPage(...), ARRAY_FILTER_USE_KEY)],
            default        => ['', []],
        };
        $subPages = [];
        foreach ($page === null ? [] : $pages as $file => [$title, $icon]) {
            $subPages[] = ['label' => $title, 'url' => FrontUrl::get($file), 'icon' => $icon, 'active' => $file === $page];
        }

        return ['label' => $label, 'pages' => $subPages];
    }

    /**
     * Onglets visibles pour la personne connectée, celui de la page courante marqué actif.
     *
     * @return list<array{key: string, label: string, url: string, icon: string, active: bool}>
     */
    public static function visible(string $current): array
    {
        $visible = [];
        foreach (self::tabs() as $key => [$label, $page, $icon]) {
            if ($key !== $current && !self::canOpen($key)) {
                continue;
            }
            $visible[] = [
                'key'    => $key,
                'label'  => $label,
                // Sans droit sur les référentiels, l'onglet ouvre la première page permise (parc, règles).
                'url'    => FrontUrl::get($key === 'referentials' ? self::firstReferentialPage() ?? $page : $page),
                'icon'   => $icon,
                'active' => $key === $current,
            ];
        }

        return $visible;
    }

    /**
     * Affiche la barre, juste après Html::header() de la page.
     *
     * @param string $current clé de l'onglet de la page (voir tabs())
     * @param string|null $page page affichée, pour les onglets qui en réunissent plusieurs (subPages())
     */
    public static function display(string $current, ?string $page = null): void
    {
        TemplateRenderer::getInstance()->display('@configurationglpiauto/_usage_tabs.html.twig', [
            'usage_tabs' => self::visible($current),
            'sub_pages'  => self::subPages($current, $page),
        ]);
    }
}
