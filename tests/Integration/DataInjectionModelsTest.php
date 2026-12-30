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

use GlpiPlugin\Configurationglpiauto\Referential\DataInjectionModels;
use PHPUnit\Framework\TestCase;
use Plugin;

/**
 * Issue #595 : modèles préparés dans Data Injection. Contre le vrai plugin s'il est actif sur
 * l'instance, sinon contre des doublures (tests/Support/datainjection-stubs.php).
 */
final class DataInjectionModelsTest extends TestCase
{
    use ThirdPartyPluginStub;

    private const RIGHT = 'plugin_datainjection_model';

    /** @var array<string, mixed> */
    private array $rights;

    private int $lastModel = 0;

    protected function setUp(): void
    {
        $this->rights = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        global $DB;

        $_SESSION['glpiactiveprofile'] = $this->rights;
        if ($DB->tableExists('glpi_plugin_datainjection_models', false)) {
            $created = array_column(iterator_to_array($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_plugin_datainjection_models', 'WHERE' => ['id' => ['>', $this->lastModel]]]), false), 'id');
            if ($created !== []) {
                $DB->delete('glpi_plugin_datainjection_mappings', ['models_id' => $created]);
                $DB->delete('glpi_plugin_datainjection_models', ['id' => $created]);
            }
        }
        $this->removeThirdPartyStubs();
    }

    private function useDataInjection(): bool
    {
        global $DB;

        $real = Plugin::isPluginActive('datainjection');
        if (!$real) {
            require_once dirname(__DIR__) . '/Support/datainjection-stubs.php';
            $this->createStubTable('glpi_plugin_datainjection_models', '`name` varchar(255), `comment` text, `filetype` varchar(255), `itemtype` varchar(255), `entities_id` int unsigned NOT NULL DEFAULT 0, `is_recursive` tinyint NOT NULL DEFAULT 0, `is_private` tinyint NOT NULL DEFAULT 1, `users_id` int unsigned NOT NULL DEFAULT 0, `step` int NOT NULL DEFAULT 0, `behavior_add` tinyint NOT NULL DEFAULT 1, `behavior_update` tinyint NOT NULL DEFAULT 0, `can_add_dropdown` tinyint NOT NULL DEFAULT 0');
            $this->createStubTable('glpi_plugin_datainjection_mappings', '`models_id` int unsigned NOT NULL DEFAULT 0, `itemtype` varchar(255), `rank` int NOT NULL DEFAULT 0, `name` varchar(255), `value` varchar(255), `is_mandatory` tinyint NOT NULL DEFAULT 0');
            $this->activatePluginStub('datainjection');
        }
        $_SESSION['glpiactiveprofile'][self::RIGHT] = READ | UPDATE | CREATE | PURGE;
        $this->lastModel = (int) ($DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => 'glpi_plugin_datainjection_models'])->current()['last'] ?? 0);

        return $real;
    }

    public function testWithoutThePluginNothingIsProposed(): void
    {
        if (Plugin::isPluginActive('datainjection')) {
            $this->markTestSkipped('Data Injection est actif sur cette instance.');
        }
        $this->assertContains(DataInjectionModels::status()['state'], [DataInjectionModels::MISSING, DataInjectionModels::INACTIVE]);
        $this->assertSame([], DataInjectionModels::all());
        $this->assertSame(0, DataInjectionModels::prepare('Supplier', true));
        $this->assertMatchesRegularExpression('/^2\\.1[56]\\.0$/', DataInjectionModels::minimalVersion());
    }

    public function testAModelIsReadyToUseAndPreparedOnlyOnce(): void
    {
        global $DB;

        $real = $this->useDataInjection();
        $this->assertSame(DataInjectionModels::READY, DataInjectionModels::status()['state']);
        $models = DataInjectionModels::all();
        $this->assertSame($real, isset($models['Phone']), 'Sans numéro de série importable, aucun modèle.');
        $this->assertSame('', $models['Contact']['url']);
        $this->assertCount(2, $models['Contact']['links']);
        $this->assertCount(7, $models['Contact']['columns']);

        $id = DataInjectionModels::prepare('Contact', false);
        $this->assertGreaterThan(0, $id);
        $this->assertSame($id, DataInjectionModels::prepare('Contact', true), 'Déjà préparé : rendu tel quel.');
        $model = $DB->request(['FROM' => 'glpi_plugin_datainjection_models', 'WHERE' => ['id' => $id]])->current();
        $this->assertSame([5, 1, 1, 0, 0], array_map(intval(...), [$model['step'], $model['is_private'], $model['behavior_add'], $model['behavior_update'], $model['can_add_dropdown']]));
        $mappings = iterator_to_array($DB->request(['FROM' => 'glpi_plugin_datainjection_mappings', 'WHERE' => ['models_id' => $id], 'ORDER' => 'rank']), false);
        $this->assertSame(['name', 'firstname', 'phone', 'mobile', 'email', 'comment', 'suppliers_id'], array_column($mappings, 'value'));
        $this->assertSame(['name', 'firstname'], array_column(array_filter($mappings, static fn (array $row): bool => (int) $row['is_mandatory'] === 1), 'value'));
        $this->assertStringContainsString('?sample=' . $id, DataInjectionModels::all()['Contact']['sample_url']);
    }

    public function testGlpiRightsDecide(): void
    {
        $this->useDataInjection();
        $_SESSION['glpiactiveprofile']['computer'] = READ;
        $this->assertArrayNotHasKey('Computer', DataInjectionModels::all());
        $this->assertSame(0, DataInjectionModels::prepare('Computer', true));
        $this->assertSame(0, DataInjectionModels::prepare('User', true), 'Type non proposé.');
        $_SESSION['glpiactiveprofile'][self::RIGHT] = READ;
        $this->assertSame(DataInjectionModels::DENIED, DataInjectionModels::status()['state']);
        $this->assertSame(0, DataInjectionModels::prepare('Supplier', true));
    }
}
