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

use GlpiPlugin\Configurationglpiauto\Audit\Custom\ConfigSource;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomCheckRules;
use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #614 : règles des contrôles personnalisés, sans GLPI.
 */
final class CustomCheckRulesTest extends TestCase
{
    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function raw(array $values = []): array
    {
        return $values + [
            'id' => '0a1b2c3d', 'name' => 'Règle', 'source' => 'search', 'operator' => 'max', 'threshold' => '0', 'enabled' => '1',
            'search' => ['id' => 12, 'name' => 'Sans lieu', 'itemtype' => 'Computer'], 'severity' => 'critical', 'weight' => '3',
        ];
    }

    public function testAValidCheckIsKept(): void
    {
        $check = CustomCheckRules::sanitize($this->raw(['name' => " <b>Règle</b>\n une ", 'references' => ['iso' => '8.5']]));
        $this->assertNotNull($check);
        $this->assertSame('Règle une', $check['name']);
        $this->assertSame(['id' => 12, 'name' => 'Sans lieu', 'itemtype' => 'Computer'], $check['search']);
        $this->assertSame([3, 0, true, 'critical', ['8.5']], [$check['weight'], $check['threshold'], $check['enabled'], $check['severity'], $check['references']['iso']]);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function refused(): array
    {
        return [
            'sans nom'            => [['name' => ' <i></i> ']],
            'source inconnue'     => [['source' => 'sql']],
            'type invalide'       => [['search' => ['id' => 1, 'name' => 'x', 'itemtype' => 'Computer; DROP TABLE']]],
            'recherche sans nom'  => [['search' => ['id' => 1, 'itemtype' => 'Computer']]],
            'seuil non numérique' => [['threshold' => '1 OR 1=1']],
            'mot de passe'        => [['source' => 'config', 'config' => 'smtp_passwd']],
            'clé'                 => [['source' => 'config', 'config' => 'glpinetwork_registration_key']],
            'réglage hors liste'  => [['source' => 'config', 'config' => 'url_base']],
        ];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('refused')]
    public function testAnUnsafeCheckIsRefused(array $values): void
    {
        $this->assertNull(CustomCheckRules::sanitize($this->raw($values)));
    }

    public function testUnknownChoicesFallBackAndIdentifiersAreGenerated(): void
    {
        $check = CustomCheckRules::sanitize($this->raw(['id' => '../x', 'operator' => 'like', 'severity' => 'x', 'weight' => 99, 'threshold' => -50, 'source' => 'config', 'config' => 'enable_api']));
        $this->assertNotNull($check);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}$/', $check['id']);
        $this->assertSame(['max', 'warning', 1, -1], [$check['operator'], $check['severity'], $check['weight'], $check['threshold']]);
        $this->assertSame(0, $check['search']['id']);
    }

    public function testTheListIsBoundedAndWithoutDuplicates(): void
    {
        $this->assertSame([], CustomCheckRules::sanitizeList('pas du JSON'));
        $this->assertCount(1, CustomCheckRules::sanitizeList([$this->raw(), $this->raw(), 'x']));
        $many = array_map(fn (int $i): array => $this->raw(['id' => sprintf('%08x', $i)]), range(1, 60));
        $this->assertCount(CustomCheckRules::MAX_CHECKS, CustomCheckRules::sanitizeList((string) json_encode($many)));
    }

    /** @return array<string, array{int, string, int, bool, string}> */
    public static function comparisons(): array
    {
        return [
            'au plus, respecté'              => [0, 'max', 0, false, 'ok'],
            'au plus, dépassé'               => [1, 'max', 0, false, 'failed'],
            'au moins, respecté'             => [8, 'min', 8, false, 'ok'],
            'au moins, insuffisant'          => [7, 'min', 8, false, 'failed'],
            'exactement'                     => [1, 'equal', 1, false, 'ok'],
            'différent'                      => [0, 'equal', 1, false, 'failed'],
            'partiel, au plus, dépassé'      => [3, 'max', 0, true, 'failed'],
            'partiel, au plus, indécis'      => [0, 'max', 0, true, 'unverifiable'],
            'partiel, au moins, atteint'     => [9, 'min', 8, true, 'ok'],
            'partiel, au moins, indécis'     => [7, 'min', 8, true, 'unverifiable'],
            'partiel, exactement, dépassé'   => [2, 'equal', 1, true, 'failed'],
            'partiel, exactement, indécis'   => [1, 'equal', 1, true, 'unverifiable'],
        ];
    }

    #[DataProvider('comparisons')]
    public function testComparison(int $value, string $operator, int $threshold, bool $partial, string $state): void
    {
        $outcome = CustomCheckRules::compare($value, $operator, $threshold, $partial);
        $this->assertSame($state, $outcome['state']);
        $this->assertSame($state === 'unverifiable' ? null : $value, $outcome['value']);
    }

    public function testPersonalCriteriaAreFoundAtAnyDepth(): void
    {
        $this->assertTrue(CustomCheckRules::isPersonal([['criteria' => [['field' => 4, 'value' => 'myself']]]]));
        $this->assertTrue(CustomCheckRules::isPersonal([['value' => 'mygroups']]));
        $this->assertFalse(CustomCheckRules::isPersonal([['field' => 4, 'value' => '2'], []]));
    }

    public function testNoSecretIsInTheListOfConfigurationValues(): void
    {
        foreach (ConfigSource::KEYS as $key) {
            // « password_... » : règles sur les mots de passe, jamais un mot de passe.
            $this->assertDoesNotMatchRegularExpression('/passwd|secret|token|_key|pass$|client_id|url|host|user$|login$/', $key);
        }
        $this->assertFalse(ConfigSource::isAllowed('proxy_passwd'));
        $this->assertNull(ConfigSource::read('smtp_passwd'));
        $this->assertTrue(ConfigSource::isNumber('password_min_length'));
        $this->assertFalse(ConfigSource::isNumber('enable_api'));
    }

    public function testABlueprintCarriesTheChecksWithoutTheSearchIdentifier(): void
    {
        $stored = (string) json_encode(CustomCheckRules::sanitizeList([$this->raw()]));
        $blueprint = BlueprintSerializer::export(['audit_custom_checks' => $stored], 'Test', '1.0.0');
        $this->assertSame(0, $blueprint['config']['audit_custom_checks'][0]['search']['id']);
        $this->assertSame('Sans lieu', $blueprint['config']['audit_custom_checks'][0]['search']['name']);

        $defaults = ['audit_custom_checks' => '[]', 'sla_enabled' => 1];
        $imported = BlueprintSerializer::import($blueprint, $defaults);
        $this->assertSame([], BlueprintSerializer::diff(['audit_custom_checks' => $stored, 'sla_enabled' => 1], $imported));
        $this->assertArrayHasKey('audit_custom_checks', BlueprintSerializer::diff(['audit_custom_checks' => '[]', 'sla_enabled' => 1], $imported));

        // Blueprint plus ancien : les contrôles déjà écrits ne sont pas effacés.
        unset($blueprint['config']['audit_custom_checks']);
        $this->assertArrayNotHasKey('audit_custom_checks', BlueprintSerializer::import($blueprint, $defaults));
    }
}
