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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Data\FollowupLibraryCatalog;
use GlpiPlugin\Configurationglpiauto\Data\NotificationBrandingCatalog;
use GlpiPlugin\Configurationglpiauto\Data\SolutionLibraryCatalog;
use GlpiPlugin\Configurationglpiauto\Data\TaskTemplateCatalog;
use GlpiPlugin\Configurationglpiauto\TemplateGreeting;
use PHPUnit\Framework\TestCase;

/**
 * #529 : les catalogues de données sortis des builders (dossier `src/Data`) gardent exactement le
 * contenu d'avant, et la formule d'appel partagée produit au caractère près le Twig qui était
 * recopié dans `FollowupLibraryBuilder` et `SolutionLibraryBuilder`.
 */
final class CatalogDataTest extends TestCase
{
    private const LANGUAGES = ['en_GB', 'de_DE', 'it_IT', 'es_ES', 'pt_BR'];

    public function testGreetingIsTheTwigPreviouslyCopiedInBothBuilders(): void
    {
        $prefix = "{% set requesters = itemtype == 'Change' ? change.requesters.users : (itemtype == 'Problem' ? problem.requesters.users : ticket.requesters.users) %}{% if requesters|length > 0 %}";
        $expected = [
            TemplateGreeting::FR => 'Bonjour',
            TemplateGreeting::EN => 'Hello',
            TemplateGreeting::DE => 'Hallo',
            TemplateGreeting::IT => 'Buongiorno',
            TemplateGreeting::ES => 'Hola',
            TemplateGreeting::PT => 'Olá',
        ];
        foreach ($expected as $greeting => $word) {
            $this->assertSame($prefix . $word . ' {{ requesters|first.fullname }},{% else %}' . $word . ',{% endif %}', $greeting);
        }
    }

    public function testNotificationBrandingCoversTheSameEventsWithEveryLabelInEveryLanguage(): void
    {
        $templates = NotificationBrandingCatalog::TEMPLATES;
        $this->assertCount(23, $templates);
        $this->assertCount(23, array_unique(array_column($templates, 'event')));

        $languages = array_keys(NotificationBrandingCatalog::LABELS);
        $this->assertSame(['', 'en_GB', 'de_DE', 'it_IT', 'es_ES', 'pt_BR'], $languages);
        $keys = array_keys(NotificationBrandingCatalog::LABELS['']);
        foreach (NotificationBrandingCatalog::LABELS as $labels) {
            $this->assertSame($keys, array_keys($labels));
        }

        foreach ($templates as $template) {
            $used = [$template['meta_label'], $template['cta_label'], ...array_column($template['rows'], 0)];
            if ($template['highlight_label'] !== null) {
                $used[] = $template['highlight_label'];
            }
            foreach ($used as $label) {
                $this->assertContains($label, $keys, $template['event']);
            }
            $this->assertContains($template['cta_tag'], ['##ticket.url##', '##ticket.urlvalidation##']);
        }
    }

    public function testSolutionLibraryKeepsItsTypesTemplatesAndTranslations(): void
    {
        $types = SolutionLibraryCatalog::TYPES;
        // Types comparés par icône et par visibilité ITIL, jamais par libellé.
        $this->assertSame(['🙋', '🔧', '🔒', 'ℹ️', '🔑'], array_column($types, 'icon'));
        $this->assertSame([0, 1, 1, 0, 0], array_column($types, 'is_change'));
        $count = 0;
        foreach ($types as $type) {
            foreach ($type['templates'] as $template) {
                $this->assertSame(self::LANGUAGES, array_keys($template['translations']), $template['name']);
                $count++;
            }
        }
        $this->assertSame(12, $count);

        $first = $types[0]['templates'][0];
        $this->assertStringStartsWith(TemplateGreeting::FR . "\n\n", $first['content']);
        $this->assertStringStartsWith(TemplateGreeting::PT . "\n\n", $first['translations']['pt_BR']);
        // Rapport d'incident de sécurité : pas de formule d'appel, date de résolution selon l'objet.
        $security = $types[2]['templates'][0];
        $this->assertStringStartsNotWith(TemplateGreeting::FR, $security['content']);
        $this->assertStringEndsWith("{{ solve_date | date('d/m/Y H:i') }}", $security['content']);
    }

    public function testFollowupLibraryKeepsItsTemplatesAndTranslations(): void
    {
        $templates = FollowupLibraryCatalog::TEMPLATES;
        $this->assertCount(5, $templates);
        foreach ($templates as $template) {
            $this->assertSame(self::LANGUAGES, array_keys($template['translations']), $template['name']);
            $this->assertStringStartsWith(TemplateGreeting::FR . "\n\n", $template['content']);
            $this->assertStringStartsWith(TemplateGreeting::EN . "\n\n", $template['translations']['en_GB']);
        }
    }

    public function testTaskTemplatesKeepTheirTemplatesAndTranslations(): void
    {
        $templates = TaskTemplateCatalog::TEMPLATES;
        $this->assertCount(6, $templates);
        $this->assertSame('arrival', $templates[0]['staff_movement']);
        $this->assertSame('departure', $templates[1]['staff_movement']);
        foreach ($templates as $template) {
            $this->assertSame(self::LANGUAGES, array_keys($template['translations']), $template['name']);
        }
    }
}
