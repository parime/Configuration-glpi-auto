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

use GlpiPlugin\Configurationglpiauto\Data\FollowupLibraryCatalog;
use ITILFollowupTemplate;

/**
 * Turns on `followup_library_enabled` into a general-purpose `ITILFollowupTemplate` library
 * (Configuration > Intitulés > Assistance > "Gabarits de suivis"): ready-to-use "keep the
 * requester informed" messages any technician can pick when adding a followup to any ticket.
 *
 * Distinct from `WaitReasonBuilder`'s own `ITILFollowupTemplate` rows (Sprint 24): those exist
 * only to auto-attach to a specific `PendingReason` when a ticket is put on hold, named after that
 * reason. These are named after the *communication moment* instead (requesting info, notifying of
 * a delay...) so they read sensibly when picked manually mid-ticket, independent of any pending
 * status: deliberately different names from `WaitReasonBuilder`'s so the two libraries never
 * collide even though they cover overlapping situations.
 */
class FollowupLibraryBuilder
{
    /** Gabarits et traductions : données seules, dans `Data\FollowupLibraryCatalog` (#529). */
    private const TEMPLATES = FollowupLibraryCatalog::TEMPLATES;

    /**
     * @return int Number of followup templates created/reused.
     */
    public function build(Config $config): int
    {
        if (empty($config->fields['followup_library_enabled'])) {
            return 0;
        }

        $withIcons = !empty($config->fields['followup_library_icons_enabled']);
        $count = 0;
        foreach (self::TEMPLATES as $template) {
            $templateId = $this->getOrCreateTemplate($template['name'], $template['content']);
            // Always called (see StateBuilder for the reasoning) so unchecking icons after a prior
            // run actually strips them instead of leaving old rows stuck.
            Translations::applyIcon(ITILFollowupTemplate::class, $templateId, $template['name'], $withIcons ? $template['icon'] : '');
            Translations::applyContent(ITILFollowupTemplate::class, $templateId, $template['translations']);
            $count++;
        }

        return $count;
    }

    /**
     * @return array<int, array{name: string, icon: string, content: string, translations: array<string, string>}>
     */
    public static function getLibraryPreview(): array
    {
        return self::TEMPLATES;
    }

    private function getOrCreateTemplate(string $name, string $content): int
    {
        $item = new ITILFollowupTemplate();
        if (Lookup::loadFirst($item, ['name' => $name])) {
            return (int) $item->getID();
        }

        return (int) $item->add([
            'name' => $name,
            'content' => $content,
            'entities_id' => 0,
            'is_recursive' => 1,
        ]);
    }
}
