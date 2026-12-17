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

use GlpiPlugin\Configurationglpiauto\Data\SolutionLibraryCatalog;
use SolutionTemplate;
use SolutionType;

/**
 * Turns on `solution_library_enabled` into a real `SolutionType`/`SolutionTemplate` library
 * (Configuration > Intitulés > Assistance > "Types de solutions" / "Gabarits de solution"). GLPI
 * ships neither by default. Types and templates are built together: a template with no type to
 * belong to (or vice versa) isn't useful on its own, same reasoning `ServiceCatalogBuilder`
 * applies to categories+forms.
 *
 * Modeled on a real production GLPI export's own 5-type closure taxonomy (generalized: dropped
 * anything specific to that org's own incident-response tooling), cross-checked against standard
 * ITSM closure-code practice (ServiceNow/ITIL: resolution vs. workaround vs. informational vs.
 * duplicate all being distinct, auditable closure categories rather than one bucket): a resolution
 * always falls into "the user was helped" (no technical fix), "something was actually fixed",
 * "access/accounts changed", "a security incident was handled", or "no technical action was
 * needed" - and which of those is even *selectable* differs by ITIL object type (a security
 * closure makes sense on an Incident or a Change, not on a Request; access management doesn't
 * apply to a Change). `SolutionType`'s own `is_incident`/`is_request`/`is_problem`/`is_change`
 * flags encode exactly that per-type visibility.
 *
 * Distinct from `WaitReasonBuilder`'s `SolutionTemplate` rows (Sprint 24): those are single,
 * narrowly-scoped templates auto-linked to a specific `PendingReason`; this is a general-purpose
 * library any technician can pick from `SolutionTemplate`'s own dropdown when closing any ticket.
 * Idempotent by name, so the two never collide even if a name were to coincide.
 */
class SolutionLibraryBuilder
{
    /** Types, gabarits et traductions : données seules, dans `Data\SolutionLibraryCatalog` (#529). */
    private const TYPES = SolutionLibraryCatalog::TYPES;

    /**
     * @return int Number of solution templates created/reused (types are a means to that end, not
     *             counted on their own).
     */
    public function build(Config $config): int
    {
        if (empty($config->fields['solution_library_enabled'])) {
            return 0;
        }

        $withIcons = !empty($config->fields['solution_type_icons_enabled']);
        $withTemplateIcons = !empty($config->fields['solution_template_icons_enabled']);
        $count = 0;
        foreach (self::TYPES as $type) {
            $typeId = $this->getOrCreateType($type);
            // Always called (see StateBuilder::build() for the reasoning) so unchecking icons after
            // a prior run actually strips them instead of leaving old rows stuck.
            Translations::applyIcon(SolutionType::class, $typeId, $type['name'], $withIcons ? $type['icon'] : '');
            foreach ($type['templates'] as $template) {
                $templateId = $this->getOrCreateTemplate($template['name'], $template['content'], $typeId);
                // Always called (see StateBuilder::build() for the reasoning) so unchecking icons
                // after a prior run actually strips them instead of leaving old rows stuck.
                Translations::applyIcon(SolutionTemplate::class, $templateId, $template['name'], $withTemplateIcons ? $template['icon'] : '');
                Translations::applyContent(SolutionTemplate::class, $templateId, $template['translations']);
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array<int, array{name: string, icon: string, comment: string, templates: array<int, array{name: string, content: string, translations: array<string, string>}>}>
     */
    public static function getLibraryPreview(): array
    {
        return self::TYPES;
    }

    private function getOrCreateType(array $type): int
    {
        $item = new SolutionType();
        if (Lookup::loadFirst($item, ['name' => $type['name']])) {
            return (int) $item->getID();
        }

        return (int) $item->add([
            'name' => $type['name'],
            'comment' => $type['comment'],
            'entities_id' => 0,
            'is_recursive' => 1,
            'is_incident' => $type['is_incident'],
            'is_request' => $type['is_request'],
            'is_problem' => $type['is_problem'],
            'is_change' => $type['is_change'],
        ]);
    }

    private function getOrCreateTemplate(string $name, string $content, int $typeId): int
    {
        $item = new SolutionTemplate();
        if (Lookup::loadFirst($item, ['name' => $name])) {
            return (int) $item->getID();
        }

        return (int) $item->add([
            'name' => $name,
            'content' => $content,
            'solutiontypes_id' => $typeId,
            'entities_id' => 0,
            'is_recursive' => 1,
        ]);
    }
}
