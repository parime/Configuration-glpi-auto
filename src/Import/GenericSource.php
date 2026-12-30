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

namespace GlpiPlugin\Configurationglpiauto\Import;

use GlpiPlugin\Configurationglpiauto\PluginTemplate;
use ITILCategory;

/**
 * Issue #617 : ce que partagent les imports de tickets autres que Jira (fichier CSV, iTop) : nom de
 * l'outil d'origine dans les textes, correspondance des priorités et des catégories. À utiliser dans
 * une classe TicketImporter, qui renseigne $sourceName.
 */
trait GenericSource
{
    private string $sourceName;

    /** @var array<string, int> cache valeur|entité => catégorie proposée */
    private array $categories = [];

    public function sourceName(): string
    {
        return $this->sourceName;
    }

    /**
     * Issue #430 : valeurs d'origine pour l'aperçu : priorités et catégories du fichier
     * (avec la correspondance proposée), groupes de techniciens reconnus ou non.
     *
     * @param list<array<string, mixed>> $issues
     * @return array{priorities: array<string, array{count: int, default: int}>,
     *     categories: array<string, array{count: int, default: int}>, groups_found: array<string, int>,
     *     groups_missing: list<string>}
     */
    public function previewValues(array $issues, int $entitiesId): array
    {
        $priorities = [];
        $categories = [];
        $groupsFound = [];
        $groupsMissing = [];
        foreach ($issues as $issue) {
            $priority = (string) $issue['priority'];
            if ($priority !== '') {
                $priorities[$priority] ??= ['count' => 0, 'default' => TicketMapping::defaultPriority($priority)];
                $priorities[$priority]['count']++;
            }
            $category = (string) ($issue['category'] ?? '');
            if ($category !== '') {
                $categories[$category] ??= ['count' => 0, 'default' => $this->suggestCategory($category, $entitiesId)];
                $categories[$category]['count']++;
            }
            $group = (string) ($issue['group'] ?? '');
            if ($group !== '' && !isset($groupsFound[$group]) && !in_array($group, $groupsMissing, true)) {
                $groupsId = $this->resolveGroup($group, $entitiesId);
                if ($groupsId > 0) {
                    $groupsFound[$group] = $groupsId;
                } else {
                    $groupsMissing[] = $group;
                }
            }
        }
        sort($groupsMissing);
        ksort($categories, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'priorities'     => $priorities,
            'categories'     => $categories,
            'groups_found'   => $groupsFound,
            'groups_missing' => $groupsMissing,
        ];
    }

    /**
     * Catégorie GLPI du même nom (ou nom complet, « Parent > Enfant »), visible depuis l'entité,
     * seulement s'il n'y en a qu'une.
     */
    public function suggestCategory(string $value, int $entitiesId): int
    {
        global $DB;

        $slug = CsvReader::slug($value);
        $cacheKey = $slug . '|' . $entitiesId;
        if ($slug === '') {
            return 0;
        }
        if (isset($this->categories[$cacheKey])) {
            return $this->categories[$cacheKey];
        }
        $table = ITILCategory::getTable();
        $matches = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'completename'],
                'FROM'   => $table,
                'WHERE'  => getEntitiesRestrictCriteria($table, '', $entitiesId, true),
            ]) as $row
        ) {
            if (in_array($slug, [CsvReader::slug((string) $row['name']), CsvReader::slug((string) $row['completename'])], true)) {
                $matches[] = (int) $row['id'];
            }
        }

        return $this->categories[$cacheKey] = count($matches) === 1 ? $matches[0] : 0;
    }

    /**
     * Correspondance de valeurs lue dans le formulaire de l'aperçu (clés TicketMapping::projectKey()
     * de chaque valeur, qui peut contenir n'importe quel caractère) => valeur d'origine => choix.
     *
     * @param list<string> $values valeurs d'origine
     * @param array<mixed> $posted
     * @return array<string, mixed>
     */
    public static function valueMap(array $values, array $posted): array
    {
        $map = [];
        foreach ($values as $value) {
            $key = TicketMapping::projectKey((string) $value);
            if (isset($posted[$key]) && is_scalar($posted[$key])) {
                $map[(string) $value] = $posted[$key];
            }
        }

        return $map;
    }

    /**
     * Catégories choisies dans l'aperçu, seulement si elles sont visibles depuis l'entité de l'import.
     *
     * @param list<string> $values
     * @param array<mixed> $posted
     * @return array<string, int>
     */
    public static function categoryMap(array $values, array $posted, int $entitiesId): array
    {
        $map = [];
        foreach (self::valueMap($values, $posted) as $value => $categoryId) {
            $categoryId = (int) $categoryId;
            if (self::categoryVisible($categoryId, $entitiesId)) {
                $map[$value] = $categoryId;
            }
        }

        return $map;
    }

    protected function ticketContent(array $issue): string
    {
        return PluginTemplate::render('csvimport/ticket_content.html.twig', [
            'text'     => trim((string) $issue['description']) !== ''
                ? (string) $issue['description']
                : (string) $issue['summary'],
            'key'      => (string) $issue['key'],
            'source'   => $this->sourceName,
            'labels'   => $issue['labels'],
        ]);
    }

    protected function commentContent(string $author, string $body): string
    {
        return PluginTemplate::render('csvimport/comment.html.twig', ['author' => $author, 'body' => $body]);
    }

    protected function notRetainedText(): string
    {
        return sprintf(__('Demande non retenue (importé de %s).', 'configurationglpiauto'), $this->sourceName);
    }

    protected function labelComment(): string
    {
        return sprintf(__('Étiquette importée de %s', 'configurationglpiauto'), $this->sourceName);
    }

    protected function attachmentMarker(string $key, string $file): string
    {
        return sprintf('%s : %s / %s', $this->sourceName, $key, $file);
    }
}
