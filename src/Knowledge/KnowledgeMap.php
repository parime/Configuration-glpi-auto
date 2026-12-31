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

use DropdownTranslation;
use GlpiPlugin\Configurationglpiauto\Compat\GlpiVersion;
use KnowbaseItem;
use Session;

/**
 * Issue #349 : lit la base de connaissances pour la carte. Les articles viennent de la requête de GLPI
 * (KnowbaseItem::getListRequest(), type « browse ») : cibles, entités, FAQ, interface simplifiée et dates
 * de publication sont donc celles de la liste native. Rien n'est écrit.
 *
 * GLPI 11 range les articles dans des catégories ; GLPI 12 les range les uns sous les autres.
 */
final class KnowledgeMap
{
    /** Tables lues par leur nom : chacune n'existe que dans une des deux versions. */
    private const CATEGORIES = 'glpi_knowbaseitemcategories';
    private const CATEGORY_LINKS = 'glpi_knowbaseitems_knowbaseitemcategories';
    private const ARTICLE_LINKS = 'glpi_knowbaseitems_knowbaseitems';

    /** La base de connaissances est-elle ouverte à cette personne ? La FAQ publique, sans compte, ne l'est pas ici. */
    public static function canRead(): bool
    {
        return Session::getLoginUserID() !== false && (bool) KnowbaseItem::canView();
    }

    /**
     * @param list<string> $branches branches retenues dans les réglages (aucune : toutes)
     * @return array{nodes: list<array<string, mixed>>, count: int, truncated: bool, root_url: string|null}
     */
    public static function load(array $branches): array
    {
        if (!self::canRead()) {
            return ['nodes' => [], 'count' => 0, 'truncated' => false, 'root_url' => null];
        }
        $articles = self::articles();
        $builder = new TreeBuilder($articles);
        $root = 0;
        if (GlpiVersion::isAtLeast12()) {
            $root = (int) (\Config::getConfigurationValues('core', ['root_knowbaseitems_id'])['root_knowbaseitems_id'] ?? 0);
            $nodes = $builder->fromArticles(self::articleParents(), $root);
        } else {
            [$categories, $parents] = self::categories();
            $nodes = $builder->fromCategories(
                $categories,
                $parents,
                self::categoryLinks(),
                __('Sans catégorie', 'configurationglpiauto')
            );
        }
        $nodes = TreeBuilder::only($nodes, $branches);

        return [
            'nodes'     => $nodes,
            'count'     => TreeBuilder::countArticles($nodes),
            'truncated' => $builder->isTruncated(),
            'root_url'  => isset($articles[$root]) ? KnowbaseItem::getFormURLWithID($root) : null,
        ];
    }

    /**
     * Articles lisibles : identifiant => titre dans la langue de la personne.
     *
     * @return array<int, string>
     */
    private static function articles(): array
    {
        global $DB;

        $criteria = KnowbaseItem::getListRequest([], 'browse');
        $translations = 'glpi_knowbaseitemtranslations';
        // Le contenu des articles n'est pas lu : seuls l'identifiant et le titre servent ici.
        $criteria['SELECT'] = ['glpi_knowbaseitems.id', 'glpi_knowbaseitems.name'];
        if (isset($criteria['LEFT JOIN'][$translations])) {
            $criteria['SELECT'][] = $translations . '.name AS transname';
        }
        $articles = [];
        foreach ($DB->request($criteria) as $row) {
            $name = trim((string) ($row['transname'] ?? '')) ?: trim((string) $row['name']);
            $articles[(int) $row['id']] = $name !== '' ? $name : __('Sans titre', 'configurationglpiauto');
        }

        return $articles;
    }

    /**
     * Catégories des entités de la personne, et parent de chaque catégorie (toutes, sans leur nom).
     *
     * @return array{0: array<int, array{name: string, parent: int}>, 1: array<int, int>}
     */
    private static function categories(): array
    {
        global $DB;

        $parents = [];
        foreach ($DB->request(['SELECT' => ['id', 'knowbaseitemcategories_id'], 'FROM' => self::CATEGORIES]) as $row) {
            $parents[(int) $row['id']] = (int) $row['knowbaseitemcategories_id'];
        }
        $categories = [];
        $visible = $DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => self::CATEGORIES,
            'WHERE'  => getEntitiesRestrictCriteria(self::CATEGORIES, '', '', true),
        ]);
        foreach ($visible as $row) {
            $id = (int) $row['id'];
            $translated = (string) DropdownTranslation::getTranslatedValue($id, 'KnowbaseItemCategory');
            $categories[$id] = [
                'name'   => $translated !== '' ? $translated : (string) $row['name'],
                'parent' => $parents[$id] ?? 0,
            ];
        }

        return [$categories, $parents];
    }

    /**
     * @return array<int, list<int>> article => catégories
     */
    private static function categoryLinks(): array
    {
        return self::links(self::CATEGORY_LINKS, 'knowbaseitemcategories_id');
    }

    /**
     * @return array<int, list<int>> article => parents
     */
    private static function articleParents(): array
    {
        return self::links(self::ARTICLE_LINKS, 'knowbaseitems_id_parent');
    }

    /**
     * @return array<int, list<int>>
     */
    private static function links(string $table, string $field): array
    {
        global $DB;

        $links = [];
        foreach ($DB->request(['SELECT' => ['knowbaseitems_id', $field], 'FROM' => $table]) as $row) {
            $links[(int) $row['knowbaseitems_id']][] = (int) $row[$field];
        }

        return $links;
    }
}
