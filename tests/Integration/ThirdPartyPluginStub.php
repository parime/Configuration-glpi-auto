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

use Plugin;

/**
 * Plugin jumeau ou tiers (assetsign, vip, satisfaction, grcmanager) que la CI n'installe pas :
 * marqué actif pour la durée du test seulement (liste des plugins actifs de GLPI, en mémoire), et
 * ses tables réduites aux colonnes que ce plugin lit ou écrit, créées si elles manquent puis
 * supprimées. Une table déjà présente (instance où le plugin est vraiment installé) n'est jamais
 * créée ni supprimée : le test qui l'utilise est alors sauté.
 */
trait ThirdPartyPluginStub
{
    /** @var list<string> */
    private array $stubbedPlugins = [];

    /** @var list<string> */
    private array $stubbedTables = [];

    private function activatePluginStub(string $key): void
    {
        if (Plugin::isPluginActive($key)) {
            return;
        }
        $property = new \ReflectionProperty(Plugin::class, 'activated_plugins');
        $active = (array) $property->getValue();
        $active[] = $key;
        $property->setValue(null, $active);
        $this->stubbedPlugins[] = $key;
        $this->assertTrue(Plugin::isPluginActive($key), $key . ' marqué actif');
    }

    /**
     * Crée la table si elle manque ; saute le test si elle existe déjà.
     */
    private function createStubTable(string $table, string $columns): void
    {
        global $DB;

        if ($DB->tableExists($table, false)) {
            $this->markTestSkipped($table . ' existe déjà sur cette instance : table réelle, non touchée.');
        }
        $DB->doQuery("CREATE TABLE `{$table}` (`id` int unsigned NOT NULL AUTO_INCREMENT, {$columns}, PRIMARY KEY (`id`))");
        $this->stubbedTables[] = $table;
    }

    private function removeThirdPartyStubs(): void
    {
        global $DB;

        foreach (array_reverse($this->stubbedTables) as $table) {
            $DB->doQuery("DROP TABLE IF EXISTS `{$table}`");
        }
        if ($this->stubbedTables !== [] && property_exists($DB, 'table_cache')) {
            // Cache des tables de GLPI : la table supprimée ne doit plus y figurer.
            $cache = new \ReflectionProperty($DB, 'table_cache');
            $cache->setValue($DB, array_values(array_diff((array) $cache->getValue($DB), $this->stubbedTables)));
        }
        $this->stubbedTables = [];
        if ($this->stubbedPlugins !== []) {
            $property = new \ReflectionProperty(Plugin::class, 'activated_plugins');
            $property->setValue(null, array_values(array_diff((array) $property->getValue(), $this->stubbedPlugins)));
            $this->stubbedPlugins = [];
        }
    }
}
