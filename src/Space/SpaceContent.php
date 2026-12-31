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

namespace GlpiPlugin\Configurationglpiauto\Space;

use GlpiPlugin\Configurationglpiauto\MailCollectorBuilder;

/**
 * Issue #473 : contenu d'un brouillon d'espace, c'est-à-dire les éléments retenus et leurs textes.
 * Aucune écriture ni lecture dans GLPI ici.
 *
 * Forme : `group`, `knowbase` et `collector` sont un élément ; `categories`, `articles` et `forms`
 * une liste indexée par la clé du catalogue. Seules les clés du catalogue sont gardées.
 */
final class SpaceContent
{
    private const NAME_LENGTH = 255;

    private const TEXT_LENGTH = 20000;

    /**
     * Contenu de départ : tout est retenu, sauf le collecteur (il lui faut une vraie boîte).
     *
     * @return array<string, mixed>
     */
    public static function defaults(string $service, string $language): array
    {
        $catalog = SpaceCatalog::get($service, $language);
        $content = [
            'group'      => ['include' => true, 'name' => $catalog['group']['name']],
            'categories' => [],
            'knowbase'   => ['include' => true, 'name' => $catalog['knowbase']['name']],
            'articles'   => [],
            'forms'      => [],
            'collector'  => ['include' => false, 'address' => '', 'server' => ''],
        ];
        foreach ($catalog['categories'] as $category) {
            $content['categories'][$category['key']] = ['include' => true, 'name' => $category['name']];
        }
        foreach ($catalog['articles'] as $article) {
            $content['articles'][$article['key']] = ['include' => true, 'name' => $article['name'], 'text' => $article['text']];
        }
        foreach ($catalog['forms'] as $form) {
            $content['forms'][$form['key']] = ['include' => true, 'name' => $form['name'], 'description' => $form['description']];
        }

        return $content;
    }

    /**
     * Contenu enregistré, complété par les clés du catalogue actuel (non retenues).
     *
     * @return array<string, mixed>
     */
    public static function decode(string $service, string $language, string $json): array
    {
        $stored = json_decode($json, true);

        return self::fromInput($service, $language, is_array($stored) ? $stored : []);
    }

    /**
     * Contenu saisi dans l'écran. Un nom vidé reprend celui du catalogue ; un élément déjà créé
     * dans GLPI ($locked) garde ses textes : c'est là-bas qu'il se modifie.
     *
     * @param array<array-key, mixed> $input
     * @param array<string, mixed> $previous
     * @param list<string> $locked clés de pieces()
     * @return array<string, mixed>
     */
    public static function fromInput(string $service, string $language, array $input, array $previous = [], array $locked = []): array
    {
        $content = self::defaults($service, $language);
        foreach (['group', 'knowbase', 'collector'] as $part) {
            $content[$part] = in_array($part, $locked, true)
                ? $previous[$part]
                : self::item((array) ($input[$part] ?? []), $content[$part]);
        }
        foreach (['categories' => 'category', 'articles' => 'article', 'forms' => 'form'] as $part => $kind) {
            foreach ($content[$part] as $key => $default) {
                $content[$part][$key] = in_array($kind . ':' . $key, $locked, true)
                    ? $previous[$part][$key]
                    : self::item((array) ($input[$part][$key] ?? []), $default);
            }
        }

        return $content;
    }

    /**
     * @param array<array-key, mixed> $input
     * @param array<string, mixed> $default
     * @return array<string, mixed>
     */
    private static function item(array $input, array $default): array
    {
        $item = ['include' => !empty($input['include'])];
        foreach (array_diff_key($default, $item) as $field => $value) {
            $raw = is_scalar($input[$field] ?? null) ? (string) $input[$field] : '';
            if ($field === 'text') {
                $text = trim(str_replace(["\r\n", "\r"], "\n", $raw));
                $item[$field] = $text === '' ? $value : mb_substr($text, 0, self::TEXT_LENGTH);
                continue;
            }
            $line = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $raw));
            if ($field === 'name') {
                // GLPI sépare les niveaux d'une arborescence par « > ».
                $line = trim(str_replace('>', '-', $line));
                $line = $line === '' ? $value : $line;
            }
            $item[$field] = mb_substr($line, 0, self::NAME_LENGTH);
        }

        return $item;
    }

    /**
     * Éléments retenus, dans l'ordre de création : chacun nomme ceux dont il dépend (`requires`).
     *
     * @param array<string, mixed> $content
     * @return list<array<string, mixed>>
     */
    public static function pieces(string $service, string $language, array $content): array
    {
        $catalog = SpaceCatalog::get($service, $language);
        $pieces = [];
        $group = $content['group']['include'] ? ['group'] : [];
        if ($group !== []) {
            $pieces[] = ['key' => 'group', 'kind' => 'group', 'name' => $content['group']['name'], 'requires' => [],
                'comment' => $catalog['group']['comment']];
        }

        $parents = array_column($catalog['categories'], 'parent', 'key');
        foreach ($catalog['categories'] as $category) {
            $item = $content['categories'][$category['key']];
            if (!$item['include']) {
                continue;
            }
            $parent = self::nearestCategory($category['parent'], $parents, $content);
            $pieces[] = ['key' => 'category:' . $category['key'], 'kind' => 'category', 'name' => $item['name'],
                'parent' => $parent, 'requires' => [...$group, ...($parent === null ? [] : [$parent])]];
        }

        $rubric = $content['knowbase']['include'] ? 'knowbase' : null;
        if ($rubric !== null) {
            $pieces[] = ['key' => 'knowbase', 'kind' => 'knowbase', 'name' => $content['knowbase']['name'], 'requires' => []];
        }
        foreach ($content['articles'] as $key => $item) {
            if ($item['include']) {
                $pieces[] = ['key' => 'article:' . $key, 'kind' => 'article', 'name' => $item['name'], 'text' => $item['text'],
                    'parent' => $rubric, 'requires' => $rubric === null ? [] : [$rubric]];
            }
        }

        foreach ($catalog['forms'] as $form) {
            $item = $content['forms'][$form['key']];
            if (!$item['include']) {
                continue;
            }
            $category = self::nearestCategory($form['category'], $parents, $content);
            $pieces[] = ['key' => 'form:' . $form['key'], 'kind' => 'form', 'name' => $item['name'],
                'form' => $form['key'], 'description' => $item['description'], 'questions' => $form['questions'],
                'illustration' => $form['illustration'], 'parent' => $category,
                'requires' => [...$group, ...($category === null ? [] : [$category])]];
        }

        if ($content['collector']['include']) {
            $mailbox = self::mailbox($content);
            $pieces[] = ['key' => 'collector', 'kind' => 'collector', 'name' => $content['collector']['address'],
                'mailbox' => $mailbox, 'server' => $content['collector']['server'], 'requires' => []];
            $pieces[] = ['key' => 'rule:entity', 'kind' => 'rule', 'name' => $content['collector']['address'], 'requires' => ['collector']];
            $category = self::nearestCategory('root', $parents, $content);
            $targets = [...$group, ...($category === null ? [] : [$category])];
            if ($targets !== []) {
                $pieces[] = ['key' => 'rule:ticket', 'kind' => 'rule', 'name' => $content['collector']['address'],
                    'parent' => $category, 'requires' => ['collector', ...$targets]];
            }
        }

        return $pieces;
    }

    /**
     * Catégorie retenue la plus proche, en remontant l'arborescence du catalogue.
     *
     * @param array<string, string> $parents
     * @param array<string, mixed> $content
     */
    private static function nearestCategory(string $key, array $parents, array $content): ?string
    {
        while ($key !== '') {
            if ($content['categories'][$key]['include']) {
                return 'category:' . $key;
            }
            $key = $parents[$key];
        }

        return null;
    }

    /**
     * Boîte du collecteur, contrôlée comme à l'assistant ; null si l'adresse ou le serveur manque.
     * Aucun identifiant n'est supposé : le compte de la boîte est laissé vide.
     *
     * @param array<string, mixed> $content
     * @return array<string, mixed>|null
     */
    public static function mailbox(array $content): ?array
    {
        $mailbox = MailCollectorBuilder::sanitizeMailboxes([[
            'address' => $content['collector']['address'],
            'server'  => $content['collector']['server'],
        ]])[0] ?? null;

        return $mailbox === null || $mailbox['server'] === '' ? null : ['login' => '', 'activate' => false] + $mailbox;
    }

    /**
     * Texte simple d'un article, découpé pour le gabarit : les lignes qui commencent par « - »
     * forment une liste, une ligne vide sépare deux paragraphes.
     *
     * @return list<array{list: bool, lines: list<string>}>
     */
    public static function blocks(string $text): array
    {
        $blocks = [];
        foreach (preg_split('/\n\s*\n/', $text) ?: [] as $paragraph) {
            foreach (array_filter(array_map('trim', explode("\n", $paragraph)), static fn (string $line): bool => $line !== '') as $index => $line) {
                $isItem = str_starts_with($line, '- ');
                $last = array_key_last($blocks);
                if ($index === 0 || $last === null || $blocks[$last]['list'] !== $isItem) {
                    $blocks[] = ['list' => $isItem, 'lines' => []];
                    $last = array_key_last($blocks);
                }
                $blocks[$last]['lines'][] = $isItem ? trim(substr($line, 2)) : $line;
            }
        }

        return $blocks;
    }
}
