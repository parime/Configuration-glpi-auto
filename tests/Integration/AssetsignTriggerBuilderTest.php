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

use GlpiPlugin\Configurationglpiauto\AssetsignTriggerBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\Lookup;
use PHPUnit\Framework\TestCase;
use State;

/**
 * Same "sibling plugin not installed on this instance" scope limit as SatisfactionSurveyBuilderTest:
 * the actual write path is covered by the pure plan() tests (tests/Unit) and checked live on an
 * instance with assetsign installed.
 */
final class AssetsignTriggerBuilderTest extends TestCase
{
    use ThirdPartyPluginStub;

    /** @var list<int> */
    private array $createdStates = [];

    protected function tearDown(): void
    {
        $this->removeThirdPartyStubs();
        foreach ($this->createdStates as $id) {
            (new State())->delete(['id' => $id], true);
        }
    }

    /**
     * Statut du nom donné, créé s'il manque (supprimé à la fin) : ID.
     */
    private function state(string $name): int
    {
        $state = new State();
        if (Lookup::loadFirst($state, ['name' => $name])) {
            return (int) $state->getID();
        }
        $id = (int) $state->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $id);
        $this->createdStates[] = $id;

        return $id;
    }

    /**
     * assetsign marqué actif, sa table de configuration réduite aux colonnes des déclencheurs.
     */
    private function stubAssetsign(): void
    {
        $columns = ['`entities_id` int unsigned NOT NULL DEFAULT 0', '`date_mod` timestamp NULL DEFAULT NULL'];
        foreach (array_keys(AssetsignTriggerBuilder::TRIGGERS) as $field) {
            $columns[] = "`{$field}` text";
        }
        $this->createStubTable(AssetsignTriggerBuilder::TABLE, implode(', ', $columns));
        $this->activatePluginStub('assetsign');
    }

    /**
     * @return array<string, mixed>
     */
    private static function rootRow(): array
    {
        global $DB;

        return (array) $DB->request(['FROM' => AssetsignTriggerBuilder::TABLE, 'WHERE' => ['entities_id' => 0]])->current();
    }

    /**
     * Sans ligne racine (assetsign pas encore configuré), rien n'est écrit ; avec elle, seuls les
     * déclencheurs cochés et vides reçoivent leur statut, jamais un réglage existant, et l'audit
     * relie ensuite les déclencheurs restés vides.
     */
    public function testEmptySelectedTriggersReceiveTheirStateAndExistingSettingsAreKept(): void
    {
        global $DB;

        $this->stubAssetsign();
        $assigned = $this->state(AssetsignTriggerBuilder::TRIGGERS['handover_states']);
        $waiting = $this->state(AssetsignTriggerBuilder::TRIGGERS['return_states']);
        $sold = $this->state(AssetsignTriggerBuilder::TRIGGERS['vente_states']);
        $config = $this->buildConfig(true);
        $config->fields['assetsign_trigger_fields'] = json_encode(['handover_states', 'return_states', 'donation_states']);

        $this->assertSame(0, (new AssetsignTriggerBuilder())->build($config), 'pas de ligne racine');
        $this->assertSame([], AssetsignTriggerBuilder::getLinkableEmptyTriggers());
        $this->assertSame(0, AssetsignTriggerBuilder::linkEmptyTriggers());
        $this->assertSame(array_keys(AssetsignTriggerBuilder::TRIGGERS), array_keys(AssetsignTriggerBuilder::preview()));

        $DB->insert(AssetsignTriggerBuilder::TABLE, ['entities_id' => 0, 'donation_states' => '[987654]']);
        $this->assertSame(2, (new AssetsignTriggerBuilder())->build($config));
        $row = self::rootRow();
        $this->assertSame([$assigned], json_decode((string) $row['handover_states'], true));
        $this->assertSame([$waiting], json_decode((string) $row['return_states'], true));
        $this->assertSame('[987654]', $row['donation_states'], 'réglage existant gardé');
        $this->assertNull($row['vente_states'], 'déclencheur non coché');
        $this->assertNotNull($row['date_mod']);
        $this->assertSame(0, (new AssetsignTriggerBuilder())->build($config), 'second passage : rien à faire');

        $preview = AssetsignTriggerBuilder::preview();
        $this->assertSame(AssetsignTriggerBuilder::ACTION_KEPT, $preview['handover_states']['action']);
        $this->assertSame(AssetsignTriggerBuilder::ACTION_SET, $preview['vente_states']['action']);

        // Audit : tous les déclencheurs vides dont le statut existe sont reliés, puis plus aucun.
        $linkable = AssetsignTriggerBuilder::getLinkableEmptyTriggers();
        $this->assertContains('vente_states', $linkable);
        $this->assertNotContains('handover_states', $linkable);
        $this->assertSame(count($linkable), AssetsignTriggerBuilder::linkEmptyTriggers());
        $this->assertSame([], AssetsignTriggerBuilder::getLinkableEmptyTriggers());
        $this->assertSame([$sold], json_decode((string) self::rootRow()['vente_states'], true));
    }
    private function buildConfig(bool $enabled): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'assetsign_triggers_enabled' => $enabled ? 1 : 0,
        ]);

        return $config;
    }

    public function testReturnsZeroWhenDisabled(): void
    {
        $this->assertSame(0, (new AssetsignTriggerBuilder())->build($this->buildConfig(false)));
    }

    public function testReturnsZeroAndNoPreviewWhenAssetsignIsNotActive(): void
    {
        if (AssetsignTriggerBuilder::isThirdPartyPluginActive()) {
            $this->markTestSkipped('assetsign est actif sur cette instance : cas couvert en CI, sans assetsign.');
        }

        $this->assertSame(0, (new AssetsignTriggerBuilder())->build($this->buildConfig(true)));
        $this->assertSame([], AssetsignTriggerBuilder::preview());
    }

    public function testDefaultsSelectEveryTrigger(): void
    {
        $this->assertSame(array_keys(AssetsignTriggerBuilder::TRIGGERS), $this->buildConfig(true)->getAssetsignTriggerFields());
    }
}
