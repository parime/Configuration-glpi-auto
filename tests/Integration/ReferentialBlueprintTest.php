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

use Entity;
use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialBlueprint;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialImporter;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialParser;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialSets;
use Location;
use PHPUnit\Framework\TestCase;

/**
 * Issue #595 : import repris dans un Blueprint, puis rejoué au déploiement. Données fictives.
 */
final class ReferentialBlueprintTest extends TestCase
{
    private string $prefix;

    private mixed $configured;

    protected function setUp(): void
    {
        $this->prefix = 'PHPUNIT Bp ' . random_int(1000, 9999);
        // Un nouveau Blueprint reprend la configuration en cours : sans référentiels pour ce test.
        $this->configured = Config::getConfig()->fields[ReferentialSets::FIELD];
        $this->configure('[]');
    }

    protected function tearDown(): void
    {
        $this->configure($this->configured);
        $this->removeCreated();
    }

    private function configure(mixed $value): void
    {
        global $DB;

        $DB->update(Config::getTable(), [ReferentialSets::FIELD => $value], ['id' => Config::getConfig()->getID()]);
    }

    private function removeCreated(): void
    {
        global $DB;

        foreach ([Location::class, Entity::class, ConfigurationProfile::class] as $class) {
            $order = $class === ConfigurationProfile::class ? 'id DESC' : 'level DESC';
            foreach (iterator_to_array($DB->request(['FROM' => $class::getTable(), 'WHERE' => ['name' => ['LIKE', $this->prefix . '%']], 'ORDER' => $order]), false) as $row) {
                (new $class())->delete(['id' => $row['id']], true);
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function import(string $type, string $csv, int $entitiesId): array
    {
        $rows = ReferentialParser::parse($csv, $type)['rows'];
        ReferentialImporter::import($type, ReferentialImporter::preview($type, $rows, $entitiesId), $entitiesId, true);

        return ReferentialImporter::preview($type, $rows, $entitiesId);
    }

    public function testAnImportIsCarriedThenReplayedWithoutDuplicate(): void
    {
        $p = $this->prefix;
        $entities = $this->import('entity', "nom;parent;ville\n{$p} Client;;Lille\n{$p} Agence;{$p} Client;\n", 0);
        $agency = ReferentialImporter::find('entity', "{$p} Client > {$p} Agence", 0)['id'] ?? 0;
        $this->assertGreaterThan(0, $agency);
        // Le parent existe déjà et n'est pas dans le second tableau : il est gardé quand même.
        $this->import('location', "nom\n{$p} Siège\n", $agency);
        $locations = $this->import('location', "nom;parent;ville;latitude\n{$p} Bât A;{$p} Siège;Lille;\n{$p} Faux;;;999\n", $agency);

        $entitySet = ReferentialBlueprint::carry('entity', $entities, 0, true);
        $locationSet = ReferentialBlueprint::carry('location', $locations, $agency, true);
        $this->assertNotNull($entitySet);
        $this->assertNotNull($locationSet);
        $this->assertSame("{$p} Client > {$p} Agence", $locationSet['entity']);
        $this->assertEquals([['name' => "{$p} Siège"], ['name' => "{$p} Bât A", 'parent' => "{$p} Siège", 'town' => 'Lille']], $locationSet['rows']);

        // Nouveau Blueprint, puis complété ; le reste de son contenu ne change pas.
        $stored = ReferentialBlueprint::store($entitySet, 0, "{$p} Blueprint");
        $this->assertSame('', $stored['error']);
        $this->assertSame($stored, ReferentialBlueprint::store($locationSet, $stored['id'], ''));
        $this->assertArrayHasKey($stored['id'], ReferentialBlueprint::choices());
        $profile = new ConfigurationProfile();
        $profile->getFromDB($stored['id']);
        $blueprint = json_decode((string) $profile->fields['snapshot'], true);
        $this->assertNotSame('', ReferentialBlueprint::describeSnapshot($profile->fields['snapshot']));
        $this->assertSame('', ReferentialBlueprint::describeSnapshot(null));
        $applied = (new Config())->prepareInputForUpdate(BlueprintSerializer::import($blueprint, Config::getDefaults()));
        $sets = ReferentialSets::sanitize($applied[ReferentialSets::FIELD]);
        $this->assertSame(['entity' => 2, 'location' => 2], ReferentialSets::counts($sets));

        // Sur l'instance d'origine : rien à faire.
        $this->assertSame([[0, 2], [0, 2]], array_map(static fn (array $set): array => [$set['create'], $set['same']], ReferentialBlueprint::preview($sets)));

        // Instance vierge : l'entité cible sera créée par le même déploiement.
        $this->removeCreated();
        $preview = ReferentialBlueprint::preview($sets);
        $this->assertSame([[2, []], [2, []]], array_map(static fn (array $set): array => [$set['create'], $set['errors']], $preview));
        $this->assertSame(['created' => 4, 'updated' => 0, 'unchanged' => 0, 'errors' => []], ReferentialBlueprint::deploy($sets));
        $agency = ReferentialImporter::find('entity', "{$p} Client > {$p} Agence", 0)['id'] ?? 0;
        $this->assertSame('Lille', ReferentialImporter::find('location', "{$p} Siège > {$p} Bât A", $agency)['fields']['town'] ?? null);
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 4, 'errors' => []], ReferentialBlueprint::deploy($sets));
    }

    public function testMissingEntityErrorsAndRightsAreReportedWithoutWriting(): void
    {
        $p = $this->prefix;
        $sets = ReferentialSets::sanitize([
            ['type' => 'location', 'entity' => "{$p} Absente", 'rows' => [['name' => "{$p} A"]]],
            ['type' => 'location', 'entity' => '', 'rows' => [['name' => "{$p} B", 'latitude' => '999']]],
        ]);
        $this->assertSame([1, 1], array_map(static fn (array $set): int => count($set['errors']), ReferentialBlueprint::preview($sets)));
        $result = ReferentialBlueprint::deploy($sets);
        $this->assertSame(0, $result['created']);
        $this->assertCount(2, $result['errors']);

        $this->assertNull(ReferentialBlueprint::carry('location', [], 0, true));
        $valid = ReferentialSets::sanitize([['type' => 'location', 'entity' => '', 'rows' => [['name' => "{$p} C"]]]]);
        $this->withoutRights(['location', ConfigurationProfile::$rightname], function () use ($valid, $p): void {
            $this->assertCount(1, ReferentialBlueprint::preview($valid)[0]['errors']);
            $this->assertCount(1, ReferentialBlueprint::deploy($valid)['errors']);
            $this->assertSame(['id' => 0, 'error' => 'denied'], ReferentialBlueprint::store($valid[0], 0, "{$p} Refusé"));
            $this->assertFalse(ReferentialBlueprint::canCreate());
            $this->assertSame([], ReferentialBlueprint::choices());
        });
        $this->assertNull(ReferentialImporter::find('location', "{$p} C", 0));
    }

    public function testAnUnusableOrFullBlueprintIsLeftUntouched(): void
    {
        $set = ReferentialSets::sanitize([['type' => 'location', 'entity' => '', 'rows' => [['name' => 'x']]]])[0];
        $profile = new ConfigurationProfile();
        $id = (int) $profile->add(['name' => "{$this->prefix} Vide", 'type' => 'custom', 'snapshot' => '{}']);
        $this->assertSame(['id' => 0, 'error' => 'unusable'], ReferentialBlueprint::store($set, $id, ''));

        $rows = array_map(static fn (int $i): array => ['name' => 'Lieu ' . $i], range(1, ReferentialParser::MAX_ROWS));
        $full = ['format_version' => 1, 'config' => [ReferentialSets::FIELD => [['rows' => $rows] + $set]]];
        $profile->update(['id' => $id, 'snapshot' => json_encode($full)]);
        $this->assertSame(['id' => 0, 'error' => 'full'], ReferentialBlueprint::store($set, $id, ''));
    }

    public function testThePreviewFingerprintFollowsWhatWasShown(): void
    {
        $rows = ReferentialImporter::preview('location', ReferentialParser::parse("nom\n{$this->prefix}\n", 'location')['rows'], 0);
        $seen = ReferentialImporter::fingerprint('location', $rows, 0, true);
        $this->assertSame($seen, ReferentialImporter::fingerprint('location', $rows, 0, true));
        $this->assertNotSame($seen, ReferentialImporter::fingerprint('location', $rows, 0, false));
        $rows[0]['fields']['town'] = 'Paris';
        $this->assertNotSame($seen, ReferentialImporter::fingerprint('location', $rows, 0, true));
    }

    /**
     * @param list<string> $names
     */
    private function withoutRights(array $names, \Closure $check): void
    {
        $before = $_SESSION['glpiactiveprofile'];
        try {
            foreach ($names as $name) {
                $_SESSION['glpiactiveprofile'][$name] = 0;
            }
            $check();
        } finally {
            $_SESSION['glpiactiveprofile'] = $before;
        }
    }
}
