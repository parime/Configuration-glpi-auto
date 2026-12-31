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

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Compat\GlpiVersion;
use KnowbaseItem;

/**
 * Issue #349 : onglets « Être guidé » et « Carte » de la base de connaissances. GLPI 11 : à côté de
 * « Rechercher » et « Parcourir » (base et FAQ). GLPI 12, qui n'a plus cette page : à côté de l'article.
 */
class KnowledgeTab extends CommonGLPI
{
    /** Numéro d'onglet => vue. */
    private const TABS = [1 => KnowledgePage::GUIDES, 2 => KnowledgePage::MAP];

    public static function getTypeName($nb = 0)
    {
        return __('Trouver une solution', 'configurationglpiauto');
    }

    private static function isHost(CommonGLPI $item): bool
    {
        return GlpiVersion::isAtLeast12()
            ? $item instanceof KnowbaseItem && !$item->isNewItem()
            : $item::class === \Knowbase::class;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::isHost($item)) {
            return '';
        }
        $tabs = [];
        $views = KnowledgePage::views();
        foreach (self::TABS as $number => $view) {
            if (isset($views[$view])) {
                $tabs[$number] = self::createTabEntry($views[$view][0], 0, null, $views[$view][1]);
            }
        }

        return $tabs;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans appeler getTabNameForItem().
        $view = self::TABS[(int) $tabnum] ?? '';
        if (!self::isHost($item) || !isset(KnowledgePage::views()[$view])) {
            return false;
        }
        [$template, $data] = KnowledgePage::content($view);
        TemplateRenderer::getInstance()->display($template, $data);

        return true;
    }
}
