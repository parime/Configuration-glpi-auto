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

use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\SatisfactionSurveyBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Same "third-party plugin not installed on this instance" scope limit as `TagBuilderTest`/
 * `VipBuilderTest` - see those tests' docblocks. Both of this class's own gates
 * (`satisfaction_plugin_survey_enabled` and the third-party plugin check) had zero coverage before
 * this test.
 */
final class SatisfactionSurveyBuilderTest extends TestCase
{
    use ThirdPartyPluginStub;

    protected function tearDown(): void
    {
        $this->removeThirdPartyStubs();
    }

    /**
     * Plugin Satisfaction marqué actif, tables réduites aux colonnes écrites ici : une enquête et
     * ses trois questions, une seule fois même si l'assistant est rejoué.
     */
    public function testTheStandardSurveyIsCreatedOnceWithItsQuestions(): void
    {
        global $DB;

        $this->createStubTable('glpi_plugin_satisfaction_surveys', '`name` varchar(255) NOT NULL DEFAULT \'\', '
            . '`comment` text, `entities_id` int unsigned NOT NULL DEFAULT 0, '
            . '`is_recursive` tinyint NOT NULL DEFAULT 0, `is_active` tinyint NOT NULL DEFAULT 0');
        $this->createStubTable('glpi_plugin_satisfaction_surveyquestions', '`plugin_satisfaction_surveys_id` int unsigned '
            . 'NOT NULL DEFAULT 0, `name` text, `type` varchar(32) NOT NULL DEFAULT \'\', '
            . '`number` int NOT NULL DEFAULT 0, `default_value` int NOT NULL DEFAULT 0');
        $this->activatePluginStub('satisfaction');

        $this->assertSame(1, (new SatisfactionSurveyBuilder())->build($this->buildConfig(true)));
        $this->assertSame(1, (new SatisfactionSurveyBuilder())->build($this->buildConfig(true)));

        $surveys = iterator_to_array($DB->request(['FROM' => 'glpi_plugin_satisfaction_surveys']));
        $this->assertCount(1, $surveys, 'assistant rejoué : pas de seconde enquête');
        $survey = reset($surveys);
        $this->assertSame([0, 1, 1], [(int) $survey['entities_id'], (int) $survey['is_recursive'], (int) $survey['is_active']]);
        $questions = iterator_to_array($DB->request([
            'FROM'  => 'glpi_plugin_satisfaction_surveyquestions',
            'WHERE' => ['plugin_satisfaction_surveys_id' => (int) $survey['id']],
            'ORDER' => 'id',
        ]));
        $this->assertSame(['note', 'yesno', 'textarea'], array_values(array_column($questions, 'type')));
        $this->assertSame([5, 1, 2], array_map('intval', array_values(array_column($questions, 'number'))));
    }

    private function buildConfig(bool $enabled): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'satisfaction_plugin_survey_enabled' => $enabled ? 1 : 0,
        ]);

        return $config;
    }

    public function testReturnsZeroWhenDisabled(): void
    {
        $count = (new SatisfactionSurveyBuilder())->build($this->buildConfig(false));

        $this->assertSame(0, $count);
    }

    public function testReturnsZeroWhenEnabledButThirdPartySatisfactionPluginIsNotActive(): void
    {
        $this->assertFalse(SatisfactionSurveyBuilder::isThirdPartyPluginActive(), 'This test instance has no "satisfaction" plugin installed.');

        $count = (new SatisfactionSurveyBuilder())->build($this->buildConfig(true));

        $this->assertSame(0, $count, 'Must not touch glpi_plugin_satisfaction_surveys when the owning plugin is not active.');
    }
}
