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

use GlpiPlugin\Configurationglpiauto\Data\TaskTemplateCatalog;
use Planning;
use TaskCategory;
use TaskTemplate;

/**
 * Turns on `task_templates_enabled` into a real `TaskTemplate` library (Configuration >
 * Intitulés > Assistance > "Gabarits de tâche") : reusable checklists a technician attaches to a
 * ticket instead of retyping the same steps every time. GLPI ships none by default.
 *
 * Each template's `taskcategories_id` is resolved by name against whatever `TaskCategoryBuilder`
 * already created, independently re-looked-up rather than threading IDs through: same
 * independent-resolution pattern `ServiceCatalogBuilder` already uses against `CategoryBuilder`'s
 * tree. A template whose target category doesn't exist (category toggle off, or renamed) still
 * gets created, just without a category: never blocks on a missing dependency.
 */
class TaskTemplateBuilder
{
    /** Gabarits et traductions : données seules, dans `Data\TaskTemplateCatalog` (#529). */
    private const TEMPLATES = TaskTemplateCatalog::TEMPLATES;

    /**
     * @return int Number of task templates created/reused.
     */
    public function build(Config $config): int
    {
        if (empty($config->fields['task_templates_enabled'])) {
            return 0;
        }

        $withIcons = !empty($config->fields['task_template_icons_enabled']);
        $count = 0;
        foreach (self::TEMPLATES as $template) {
            $templateId = $this->getOrCreateTemplate($template['name'], $template['content'], $this->findCategoryId($template['category']));
            // grcmanager #362 : repérable par identifiant par les autres plugins (assetsign).
            if (isset($template['staff_movement'])) {
                StaffMovement::record($template['staff_movement'], TaskTemplate::class, $templateId);
            }
            // Always called (see StateBuilder for the reasoning) so unchecking icons after a prior
            // run actually strips them instead of leaving old rows stuck.
            Translations::applyIcon(TaskTemplate::class, $templateId, $template['name'], $withIcons ? $template['icon'] : '');
            Translations::applyContent(TaskTemplate::class, $templateId, $template['translations']);
            $count++;
        }

        return $count;
    }

    /**
     * @return array<int, array{name: string, icon: string, category: string, content: string, translations: array<string, string>}>
     */
    public static function getLibraryPreview(): array
    {
        return self::TEMPLATES;
    }

    private function findCategoryId(string $name): int
    {
        $category = new TaskCategory();

        return Lookup::loadFirst($category, ['name' => $name, 'taskcategories_id' => 0]) ? (int) $category->getID() : 0;
    }

    private function getOrCreateTemplate(string $name, string $content, int $categoryId): int
    {
        $item = new TaskTemplate();
        if (Lookup::loadFirst($item, ['name' => $name])) {
            // Self-heals a template left with `taskcategories_id = 0` by an earlier run where
            // `TaskCategoryBuilder` hadn't been run yet (the wizard's steps are independent and can
            // be run in any order, or re-run individually): see
            // `ProjectTaskTemplateBuilder::getOrCreateTemplate()`'s own docblock for the same
            // reasoning applied to project task templates.
            if ($categoryId > 0 && (int) $item->fields['taskcategories_id'] !== $categoryId) {
                $item->update(['id' => $item->getID(), 'taskcategories_id' => $categoryId]);
            }

            return (int) $item->getID();
        }

        return (int) $item->add([
            'name' => $name,
            'content' => $content,
            'taskcategories_id' => $categoryId,
            'state' => Planning::TODO,
            'entities_id' => 0,
            'is_recursive' => 1,
        ]);
    }
}
