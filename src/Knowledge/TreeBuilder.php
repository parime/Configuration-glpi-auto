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

/**
 * Issue #349 : assemble l'arbre de la carte à partir des seuls articles lisibles. Classe sans accès à la
 * base ni à GLPI : KnowledgeMap lui donne les lignes déjà limitées aux droits de la personne.
 *
 * Une branche sans article lisible n'est jamais rendue, et chaque compteur ne compte que des articles
 * lisibles, une fois chacun même s'ils sont rangés à plusieurs endroits.
 *
 * @phpstan-type Node array{key: string, type: string, id: int, name: string, count: int, children: list<array<string, mixed>>}
 */
final class TreeBuilder
{
    public const CATEGORY = 'category';
    public const ARTICLE = 'article';

    /** Nœuds rendus au plus : au-delà, la page deviendrait trop lourde pour un téléphone. */
    public const MAX_NODES = 3000;

    /** Clé de la branche des articles sans catégorie (lisible). */
    public const UNCATEGORIZED = 'c0';

    private int $nodes = 0;

    private bool $truncated = false;

    /**
     * @param array<int, string> $articles articles lisibles : identifiant => titre
     */
    public function __construct(private readonly array $articles, private readonly int $maxNodes = self::MAX_NODES)
    {
    }

    public function isTruncated(): bool
    {
        return $this->truncated;
    }

    /**
     * GLPI 11 : catégories, puis articles.
     *
     * @param array<int, array{name: string, parent: int}> $categories catégories lisibles
     * @param array<int, int> $parents parent de chaque catégorie, lisible ou non (pour remonter à la plus proche lisible)
     * @param array<int, list<int>> $links article => catégories
     * @return list<array<string, mixed>>
     */
    public function fromCategories(array $categories, array $parents, array $links, string $uncategorized): array
    {
        $articlesOf = [];
        foreach (array_keys($this->articles) as $article) {
            $homes = [];
            foreach ($links[$article] ?? [] as $category) {
                $homes[self::nearest($category, $parents, $categories)] = true;
            }
            // Rangé au moins une fois dans une catégorie lisible : inutile de le répéter hors catégorie.
            if (count($homes) > 1) {
                unset($homes[0]);
            }
            foreach (array_keys($homes === [] ? [0 => true] : $homes) as $home) {
                $articlesOf[$home][] = $article;
            }
        }
        $childrenOf = [];
        foreach (array_keys($categories) as $category) {
            $childrenOf[self::parentCategory($category, $parents, $categories)][] = $category;
        }

        $nodes = [];
        foreach ($childrenOf[0] ?? [] as $category) {
            $nodes[] = $this->category($category, $categories, $childrenOf, $articlesOf, []);
        }
        if (isset($articlesOf[0])) {
            $nodes[] = $this->node(self::CATEGORY, 0, $uncategorized, $this->leaves($articlesOf[0]));
        }

        return self::clean(self::sort($nodes, false));
    }

    /**
     * GLPI 12 : les articles sont rangés les uns sous les autres. L'article racine est le centre de la
     * carte et n'est donc pas une branche ; un article dont le parent n'est pas lisible remonte sous
     * l'ancêtre lisible le plus proche, sinon au premier niveau.
     *
     * @param array<int, list<int>> $parents article => parents directs, lisibles ou non
     * @return list<array<string, mixed>>
     */
    public function fromArticles(array $parents, int $root): array
    {
        $childrenOf = [];
        foreach (array_keys($this->articles) as $article) {
            if ($article === $root) {
                continue;
            }
            foreach ($this->visibleParents($article, $parents, $root) ?: [0] as $parent) {
                $childrenOf[$parent === $root ? 0 : $parent][] = $article;
            }
        }
        $nodes = [];
        $reached = [];
        foreach ($childrenOf[0] ?? [] as $article) {
            $nodes[] = $this->article($article, $childrenOf, [], $reached);
        }
        // Une boucle (données abîmées) n'est reliée à aucun premier niveau : ses articles restent visibles.
        foreach (array_keys($this->articles) as $article) {
            if ($article !== $root && !isset($reached[$article]) && !$this->truncated) {
                $nodes[] = $this->article($article, $childrenOf, [], $reached);
            }
        }

        return self::clean(self::sort($nodes, true));
    }

    /**
     * Ne garde que les branches de premier niveau retenues dans les réglages.
     *
     * @param list<array<string, mixed>> $nodes
     * @param list<string> $branches
     * @return list<array<string, mixed>>
     */
    public static function only(array $nodes, array $branches): array
    {
        return $branches === []
            ? $nodes
            : array_values(array_filter($nodes, static fn (array $node): bool => in_array($node['key'], $branches, true)));
    }

    /**
     * Articles différents dans ces nœuds.
     *
     * @param list<array<string, mixed>> $nodes
     */
    public static function countArticles(array $nodes): int
    {
        return count(self::articleIds($nodes));
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return array<int, true>
     */
    private static function articleIds(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            if ($node['type'] === self::ARTICLE) {
                $ids[$node['id']] = true;
            }
            $ids += self::articleIds($node['children']);
        }

        return $ids;
    }

    /**
     * Catégorie elle-même si elle est lisible, sinon son ancêtre lisible le plus proche, sinon 0.
     *
     * @param array<int, int> $parents
     * @param array<int, mixed> $visible
     */
    private static function nearest(int $category, array $parents, array $visible): int
    {
        $seen = [];
        while ($category > 0 && !isset($visible[$category])) {
            if (isset($seen[$category])) {
                return 0;
            }
            $seen[$category] = true;
            $category = $parents[$category] ?? 0;
        }

        return max(0, $category);
    }

    /**
     * Parent lisible d'une catégorie ; 0 aussi si elle est prise dans une boucle (données abîmées), pour
     * que ses articles restent visibles au premier niveau.
     *
     * @param array<int, int> $parents
     * @param array<int, mixed> $visible
     */
    private static function parentCategory(int $category, array $parents, array $visible): int
    {
        $parent = $parents[$category] ?? 0;
        $seen = [];
        for ($current = $parent; $current > 0 && !isset($seen[$current]); $current = $parents[$current] ?? 0) {
            if ($current === $category) {
                return 0;
            }
            $seen[$current] = true;
        }

        return self::nearest($parent, $parents, $visible);
    }

    /**
     * Ancêtres lisibles les plus proches d'un article.
     *
     * @param array<int, list<int>> $parents
     * @return list<int>
     */
    private function visibleParents(int $article, array $parents, int $root): array
    {
        $seen = [$article => true];
        $level = [$article];
        while ($level !== []) {
            $visible = [];
            $next = [];
            foreach ($level as $current) {
                foreach ($parents[$current] ?? [] as $parent) {
                    if (isset($seen[$parent])) {
                        continue;
                    }
                    $seen[$parent] = true;
                    if ($parent === $root || isset($this->articles[$parent])) {
                        $visible[] = $parent;
                    } else {
                        $next[] = $parent;
                    }
                }
            }
            if ($visible !== []) {
                return $visible;
            }
            $level = $next;
        }

        return [];
    }

    /**
     * @param array<int, array{name: string, parent: int}> $categories
     * @param array<int, list<int>> $childrenOf
     * @param array<int, list<int>> $articlesOf
     * @param array<int, true> $path catégories déjà ouvertes au-dessus (protection contre une boucle)
     * @return array<string, mixed>
     */
    private function category(int $id, array $categories, array $childrenOf, array $articlesOf, array $path): array
    {
        $path[$id] = true;
        $children = [];
        foreach ($childrenOf[$id] ?? [] as $child) {
            if (!isset($path[$child])) {
                $children[] = $this->category($child, $categories, $childrenOf, $articlesOf, $path);
            }
        }

        return $this->node(
            self::CATEGORY,
            $id,
            $categories[$id]['name'],
            [...self::sort($children, false), ...$this->leaves($articlesOf[$id] ?? [])]
        );
    }

    /**
     * @param list<int> $articles
     * @return list<array<string, mixed>>
     */
    private function leaves(array $articles): array
    {
        $leaves = [];
        foreach ($articles as $article) {
            if ($this->isFull()) {
                break;
            }
            $leaves[] = $this->node(self::ARTICLE, $article, $this->articles[$article], []);
        }

        return self::sort($leaves, true);
    }

    /**
     * @param array<int, list<int>> $childrenOf
     * @param array<int, true> $path
     * @param array<int, true> $reached
     * @return array<string, mixed>
     */
    private function article(int $id, array $childrenOf, array $path, array &$reached): array
    {
        $path[$id] = true;
        $reached[$id] = true;
        $children = [];
        foreach ($childrenOf[$id] ?? [] as $child) {
            if (isset($path[$child])) {
                continue;
            }
            if ($this->isFull()) {
                break;
            }
            $children[] = $this->article($child, $childrenOf, $path, $reached);
        }

        return $this->node(self::ARTICLE, $id, $this->articles[$id], self::sort($children, true));
    }

    private function isFull(): bool
    {
        if ($this->nodes >= $this->maxNodes) {
            $this->truncated = true;
        }

        return $this->truncated;
    }

    /**
     * @param list<array<string, mixed>> $children
     * @return array<string, mixed>
     */
    private function node(string $type, int $id, string $name, array $children): array
    {
        $this->nodes++;

        return [
            'key'      => ($type === self::CATEGORY ? 'c' : 'a') . $id,
            'type'     => $type,
            'id'       => $id,
            'name'     => $name,
            // Articles sous ce nœud, sans le compter lui-même.
            'count'    => self::countArticles($children),
            'children' => $children,
        ];
    }

    /**
     * Retire les catégories sans article lisible, à tous les niveaux.
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    private static function clean(array $nodes): array
    {
        $kept = [];
        foreach ($nodes as $node) {
            if ($node['type'] === self::CATEGORY && $node['count'] === 0) {
                continue;
            }
            $node['children'] = self::clean($node['children']);
            $kept[] = $node;
        }

        return $kept;
    }

    /**
     * Ordre alphabétique naturel ; hors articles, « sans catégorie » reste en dernier.
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    private static function sort(array $nodes, bool $articles): array
    {
        usort($nodes, static fn (array $a, array $b): int => [
            !$articles && $a['id'] === 0,
            strnatcasecmp(self::sortable($a['name']), self::sortable($b['name'])),
        ] <=> [!$articles && $b['id'] === 0, 0]);

        return $nodes;
    }

    /** Titre sans accents pour le tri (« École » avec les E). */
    private static function sortable(string $name): string
    {
        $plain = function_exists('transliterator_transliterate')
            ? transliterator_transliterate('Any-Latin; Latin-ASCII', $name)
            : false;

        return is_string($plain) ? $plain : $name;
    }
}
