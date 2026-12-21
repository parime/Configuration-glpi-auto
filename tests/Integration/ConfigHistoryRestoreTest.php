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

use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use PHPUnit\Framework\TestCase;

/**
 * Issue #558 : « Restaurer la sélection » (front/history_restore.php, via ConfigHistory::restoreBlueprint())
 * n'écrit que les champs cochés ; les autres gardent leur valeur actuelle au lieu de revenir à leur
 * valeur par défaut. Les trois champs touchés de la vraie ligne `Config` sont remis à leur valeur
 * d'origine dans tearDown(), et les sauvegardes automatiques créées ici sont supprimées.
 */
final class ConfigHistoryRestoreTest extends TestCase
{
    private const FIELDS = ['calendar_begin', 'calendar_end', 'branding_primary_color'];

    /** @var array<string, mixed> */
    private array $saved = [];
    private int $lastHistoryId = 0;

    protected function setUp(): void
    {
        global $DB;

        $config = Config::getConfig();
        $this->saved = array_intersect_key($config->fields, array_flip(self::FIELDS));
        $last = $DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => ConfigHistory::getTable()])->current();
        $this->lastHistoryId = (int) ($last['last'] ?? 0);
        // Valeurs actuelles, différentes à la fois du Blueprint et des valeurs par défaut.
        $DB->update(Config::getTable(), [
            'calendar_begin'         => '07:15',
            'calendar_end'           => '19:45',
            'branding_primary_color' => '#123456',
        ], ['id' => $config->getID()]);
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->update(Config::getTable(), $this->saved, ['id' => Config::getConfig()->getID()]);
        $DB->delete(ConfigHistory::getTable(), ['id' => ['>', $this->lastHistoryId]]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function blueprint(): array
    {
        $fields = Config::getConfig()->fields;
        $fields['calendar_begin'] = '09:30';
        $fields['calendar_end'] = '17:30';
        $fields['branding_primary_color'] = '#abcdef';

        return BlueprintSerializer::export($fields, 'Blueprint PHPUnit #558', '1.0.0');
    }

    /**
     * @return array<string, mixed>
     */
    private static function current(): array
    {
        return array_intersect_key(Config::getConfig()->fields, array_flip(self::FIELDS));
    }

    public function testRestoringOneFieldLeavesTheOthersUnchanged(): void
    {
        $this->assertSame(1, ConfigHistory::restoreBlueprint(self::blueprint(), ['calendar_begin']));

        $current = self::current();
        $this->assertSame('09:30', substr((string) $current['calendar_begin'], 0, 5));
        // Non cochés : valeur actuelle gardée, ni celle du Blueprint ni celle par défaut.
        $this->assertSame('19:45', substr((string) $current['calendar_end'], 0, 5));
        $this->assertSame('#123456', $current['branding_primary_color']);
        // L'état précédent est sauvegardé : la restauration reste annulable.
        $this->assertSame(1, countElementsInTable(ConfigHistory::getTable(), [
            'id'        => ['>', $this->lastHistoryId],
            'is_manual' => 0,
        ]));
    }

    public function testNoSelectedFieldWritesNothing(): void
    {
        $this->assertSame(0, ConfigHistory::restoreBlueprint(self::blueprint(), []));

        $this->assertSame('07:15', substr((string) self::current()['calendar_begin'], 0, 5));
        $this->assertSame(0, countElementsInTable(ConfigHistory::getTable(), ['id' => ['>', $this->lastHistoryId]]));
    }

    public function testRestoringEverythingStillWritesEveryField(): void
    {
        $this->assertGreaterThan(3, ConfigHistory::restoreBlueprint(self::blueprint()));

        $current = self::current();
        $this->assertSame('09:30', substr((string) $current['calendar_begin'], 0, 5));
        $this->assertSame('17:30', substr((string) $current['calendar_end'], 0, 5));
        $this->assertSame('#abcdef', $current['branding_primary_color']);
    }
}
