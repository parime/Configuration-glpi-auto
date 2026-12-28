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

use GlpiPlugin\Configurationglpiauto\Audit\Api\ApiAccessRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #612 : règles pures du contrôle « Accès par API ».
 *
 * @phpstan-import-type Client from ApiAccessRules
 * @phpstan-import-type OauthClientRow from ApiAccessRules
 */
final class ApiAccessRulesTest extends TestCase
{
    private const NOW = 1_700_000_000;

    private static function ago(int $days): string
    {
        return date('Y-m-d H:i:s', self::NOW - $days * 86400);
    }

    /**
     * @param array<string, mixed> $values
     * @return Client
     */
    private static function client(array $values = []): array
    {
        /** @var Client $client */
        $client = $values + [
            'id' => 1, 'name' => 'fictitious', 'ipv4_start' => ip2long('192.0.2.10'), 'ipv4_end' => ip2long('192.0.2.20'), 'ipv6' => '::1',
            'has_token' => true, 'logged' => true, 'last_change' => self::ago(200), 'last_call' => null,
        ];

        return $client;
    }

    /**
     * @param array<string, mixed> $values
     * @return OauthClientRow
     */
    private static function oauth(array $values = []): array
    {
        /** @var OauthClientRow $client */
        $client = $values + ['id' => 1, 'name' => 'fictitious', 'scopes' => ['user'], 'grants' => ['authorization_code'], 'restricted' => false, 'last_token' => null];

        return $client;
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function clients(): array
    {
        $loopback = ['ipv4_start' => ip2long('127.0.0.1'), 'ipv4_end' => ip2long('127.0.0.1')];

        return [
            'limited, with a token'              => [[], 'ok', 'ok'],
            'limited, no token'                  => [['has_token' => false], 'ok', 'warning'],
            'local client shipped with GLPI'     => [$loopback + ['has_token' => false], 'ok', 'info'],
            'local in IPv4, any IPv6'            => [$loopback + ['ipv6' => null, 'has_token' => false], 'warning', 'warning'],
            'any IPv6, with a token'             => [['ipv6' => null], 'info', 'ok'],
            'any IPv4, with a token'             => [['ipv4_start' => null, 'ipv4_end' => null], 'warning', 'ok'],
            'any address, no token'              => [['ipv4_start' => null, 'ipv4_end' => null, 'ipv6' => null, 'has_token' => false], 'critical', 'warning'],
            'range covering the whole Internet'  => [['ipv4_start' => 1, 'ipv4_end' => ip2long('255.255.255.255')], 'warning', 'ok'],
            'range without an end matches no one' => [['ipv4_end' => null], 'ok', 'ok'],
        ];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('clients')]
    public function testClientRestrictions(array $values, string $address, string $token): void
    {
        $this->assertSame($address, ApiAccessRules::addressStatus(self::client($values)));
        $this->assertSame($token, ApiAccessRules::tokenStatus(self::client($values)));
    }

    public function testUnusedNeedsAProofForEveryClient(): void
    {
        $usage = static fn (array $clients, int $days = 90, int $months = 0): string => ApiAccessRules::legacyUsage(array_map(self::client(...), $clients), $days, $months, self::NOW);

        $this->assertSame('warning', $usage([]), 'enabled API nobody can call');
        $this->assertSame('warning', $usage([[]]));
        $this->assertSame('warning', $usage([['last_call' => self::ago(120)]]));
        $this->assertSame('ok', $usage([['last_call' => self::ago(3)], ['logged' => false]]));
        $this->assertSame('na', $usage([[]], 0));
        // Pas de preuve : jamais « inutilisée », jamais « conforme ».
        $this->assertSame('unverifiable', $usage([['logged' => false]]));
        $this->assertSame('unverifiable', $usage([[], ['logged' => false]]));
        $this->assertSame('unverifiable', $usage([['last_change' => self::ago(10)]]), 'logging may have just been enabled');
        $this->assertSame('unverifiable', $usage([['last_change' => null]]));
        $this->assertSame('unverifiable', $usage([[]], 90, 2), 'history kept for 2 months only');
        $this->assertSame('unverifiable', $usage([[]], 90, -1), 'history always purged');
        $this->assertSame('warning', $usage([[]], 90, 12));
    }

    public function testOnlyAClientWithoutAnyCallCanBeDisabled(): void
    {
        $this->assertTrue(ApiAccessRules::isNeverUsed(self::client(), 90, 0, self::NOW));
        $this->assertFalse(ApiAccessRules::isNeverUsed(self::client(['last_call' => self::ago(400)]), 90, 0, self::NOW));
        $this->assertFalse(ApiAccessRules::isNeverUsed(self::client(), 90, 12, self::NOW), 'older calls may have been purged');
        $this->assertFalse(ApiAccessRules::isNeverUsed(self::client(['logged' => false]), 90, 0, self::NOW));
        $this->assertFalse(ApiAccessRules::isNeverUsed(self::client(), 0, 0, self::NOW));
    }

    public function testOauthScopesAndGrants(): void
    {
        $this->assertSame('ok', ApiAccessRules::oauthStatus(self::oauth()));
        $this->assertSame('warning', ApiAccessRules::oauthStatus(self::oauth(['scopes' => ['api']])));
        $this->assertSame('info', ApiAccessRules::oauthStatus(self::oauth(['scopes' => ['graphql'], 'restricted' => true])));
        $this->assertSame('warning', ApiAccessRules::oauthStatus(self::oauth(['grants' => ['password'], 'restricted' => true])));
    }

    public function testOauthUsageIsNeverGuessed(): void
    {
        $this->assertSame('ok', ApiAccessRules::oauthUsage(self::oauth(['last_token' => self::ago(1)]), null, 90, self::NOW));
        $this->assertSame('unverifiable', ApiAccessRules::oauthUsage(self::oauth(), null, 90, self::NOW));
        $this->assertSame('unverifiable', ApiAccessRules::oauthUsage(self::oauth(), self::ago(5), 90, self::NOW));
        $this->assertSame('warning', ApiAccessRules::oauthUsage(self::oauth(), self::ago(120), 90, self::NOW));
    }

    public function testWorstStatusAndDelay(): void
    {
        $this->assertSame('ok', ApiAccessRules::worst([]));
        $this->assertSame('critical', ApiAccessRules::worst(['info', 'critical', 'warning']));
        $this->assertSame([90, 0, 3650, 30, 90], array_map(ApiAccessRules::days(...), [null, -5, 99999, '30', 'abc']));
    }
}
