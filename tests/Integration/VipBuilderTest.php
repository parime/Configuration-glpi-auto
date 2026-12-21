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
use GlpiPlugin\Configurationglpiauto\VipBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Same "third-party plugin not installed on this instance" scope limit as `TagBuilderTest` - see
 * that test's docblock. Both of this class's own gates (`vip_group_enabled` and the third-party
 * plugin check) had zero coverage before this test.
 */
final class VipBuilderTest extends TestCase
{
    use ThirdPartyPluginStub;

    protected function tearDown(): void
    {
        $this->removeThirdPartyStubs();
    }

    /**
     * Plugin VIP marqué actif, table de ses groupes réduite aux colonnes écrites ici : le groupe
     * « VIP » est créé (ou repris) et marqué VIP, une seconde fois sans doublon, en rétablissant
     * la marque retirée à la main.
     */
    public function testTheVipGroupIsCreatedAndMarkedOnce(): void
    {
        global $DB;

        $this->createStubTable('glpi_plugin_vip_groups', '`name` varchar(255) NOT NULL DEFAULT \'\', '
            . '`isvip` tinyint NOT NULL DEFAULT 0, `vip_color` varchar(16) NOT NULL DEFAULT \'\', '
            . '`vip_icon` varchar(64) NOT NULL DEFAULT \'\'');
        $this->activatePluginStub('vip');
        $group = new \Group();
        $existed = $group->getFromDBByCrit(['name' => 'VIP', 'entities_id' => 0]);
        try {
            $this->assertSame(1, (new VipBuilder())->build($this->buildConfig(true)));
            $this->assertTrue($group->getFromDBByCrit(['name' => 'VIP', 'entities_id' => 0]));
            $groupId = (int) $group->getID();
            $rows = iterator_to_array($DB->request(['FROM' => 'glpi_plugin_vip_groups']));
            $this->assertCount(1, $rows);
            $row = reset($rows);
            $this->assertSame([$groupId, 1, '#ff0000'], [(int) $row['id'], (int) $row['isvip'], $row['vip_color']]);

            $DB->update('glpi_plugin_vip_groups', ['isvip' => 0], ['id' => $groupId]);
            $this->assertSame(1, (new VipBuilder())->build($this->buildConfig(true)));
            $this->assertSame(1, countElementsInTable('glpi_plugin_vip_groups', ['id' => $groupId, 'isvip' => 1]));
            $this->assertSame(1, countElementsInTable(\Group::getTable(), ['name' => 'VIP', 'entities_id' => 0]));
        } finally {
            if (!$existed && $group->getFromDBByCrit(['name' => 'VIP', 'entities_id' => 0])) {
                $group->delete(['id' => $group->getID()], true);
            }
        }
    }

    private function buildConfig(bool $enabled): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'vip_group_enabled' => $enabled ? 1 : 0,
        ]);

        return $config;
    }

    public function testReturnsZeroWhenDisabled(): void
    {
        $count = (new VipBuilder())->build($this->buildConfig(false));

        $this->assertSame(0, $count);
    }

    public function testReturnsZeroWhenEnabledButThirdPartyVipPluginIsNotActive(): void
    {
        $this->assertFalse(VipBuilder::isThirdPartyPluginActive(), 'This test instance has no "vip" plugin installed.');

        $count = (new VipBuilder())->build($this->buildConfig(true));

        $this->assertSame(0, $count, 'Must not touch glpi_plugin_vip_groups when the owning plugin is not active.');
    }
}
