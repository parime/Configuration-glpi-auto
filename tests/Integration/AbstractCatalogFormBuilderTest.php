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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use Glpi\Form\Destination\CommonITILField\ContentField;
use Glpi\Form\Destination\CommonITILField\ITILCategoryField;
use Glpi\Form\Destination\CommonITILField\TitleField;
use Glpi\Form\Destination\FormDestination;
use Glpi\Form\Destination\FormDestinationTicket;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\Section;
use GlpiPlugin\Configurationglpiauto\CategoryBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\BreakRoomFormBuilder;
use ITILCategory;
use PHPUnit\Framework\TestCase;

/**
 * Déroulé commun des formulaires du catalogue (AbstractCatalogFormBuilder), vérifié sur l'un
 * d'eux (BreakRoomFormBuilder) : conditions d'activation, idempotence, section et destination
 * ticket. Les tests propres à chaque formulaire vérifient ses questions et ses tickets.
 */
final class AbstractCatalogFormBuilderTest extends TestCase
{
    private const FORM_NAME = "Signaler un problème lié à la pause ou à la restauration";

    private function buildConfig(array $overrides = []): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'category_branches' => json_encode(['services_generaux']),
            'service_catalog_enabled' => 1,
        ], $overrides);

        return $config;
    }

    private function countForms(): int
    {
        return count((new Form())->find(['name' => self::FORM_NAME]));
    }

    public function testCatalogDisabledBuildsNothing(): void
    {
        $before = $this->countForms();

        $built = (new BreakRoomFormBuilder())->build($this->buildConfig(['service_catalog_enabled' => 0]));

        $this->assertFalse($built);
        $this->assertSame($before, $this->countForms());
    }

    public function testUnselectedBranchBuildsNothing(): void
    {
        $before = $this->countForms();

        $built = (new BreakRoomFormBuilder())->build($this->buildConfig(['category_branches' => json_encode(['rh'])]));

        $this->assertFalse($built);
        $this->assertSame($before, $this->countForms());
    }

    public function testRebuildIsIdempotent(): void
    {
        $config = $this->buildConfig();
        (new CategoryBuilder())->build($config);

        $this->assertTrue((new BreakRoomFormBuilder())->build($config));
        $form = $this->loadForm();
        $questionCount = $this->countQuestions($form);

        $this->assertTrue((new BreakRoomFormBuilder())->build($config));
        $this->assertSame(1, $this->countForms(), 'Relancer le builder ne doit pas créer un second formulaire.');
        $this->assertSame($questionCount, $this->countQuestions($this->loadForm()));
    }

    public function testFormIsActiveRecursiveAndRoutedToItsCategory(): void
    {
        $config = $this->buildConfig();
        (new CategoryBuilder())->build($config);
        (new BreakRoomFormBuilder())->build($config);

        $form = $this->loadForm();
        $this->assertSame(1, (int) $form->fields['is_active']);
        $this->assertSame(1, (int) $form->fields['is_recursive']);
        $this->assertSame(0, (int) $form->fields['entities_id']);
        $this->assertSame('inventory', $form->fields['illustration']);

        $sections = (new Section())->find(['forms_forms_id' => $form->getID()]);
        $this->assertCount(1, $sections, 'La section créée par GLPI est réutilisée, pas doublée.');

        $destination = new FormDestination();
        $this->assertTrue($destination->getFromDBByCrit([
            'forms_forms_id' => $form->getID(),
            'itemtype' => FormDestinationTicket::class,
        ]));
        $destinationConfig = json_decode($destination->fields['config'], true);
        $this->assertIsArray($destinationConfig);

        $category = new ITILCategory();
        $this->assertTrue($category->getFromDBByCrit(['name' => 'Pause & Restauration']));
        $this->assertSame(
            (int) $category->getID(),
            (int) $destinationConfig[ITILCategoryField::getKey()]['specific_itilcategory_id']
        );
        $this->assertSame(1, (int) $destinationConfig[ContentField::getAutoConfigKey()]);
        // Titre calculé : balises du formulaire et d'une réponse, jamais un texte saisi à la main.
        $this->assertStringContainsString('data-form-tag', (string) json_encode($destinationConfig[TitleField::getKey()]));
    }

    private function loadForm(): Form
    {
        $form = new Form();
        $this->assertTrue($form->getFromDBByCrit(['name' => self::FORM_NAME]));

        return $form;
    }

    private function countQuestions(Form $form): int
    {
        $count = 0;
        foreach ((new Section())->find(['forms_forms_id' => $form->getID()]) as $section) {
            $count += count((new Question())->find(['forms_sections_id' => $section['id']]));
        }

        return $count;
    }
}
