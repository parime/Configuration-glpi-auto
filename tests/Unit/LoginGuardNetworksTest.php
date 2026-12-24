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

use GlpiPlugin\Configurationglpiauto\LoginGuard\Networks;
use PHPUnit\Framework\TestCase;

/**
 * Issue #579 : réseaux de confiance, proxys déclarés et adresse réelle du client (adresses de
 * documentation uniquement : 192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24, 2001:db8::/32).
 */
final class LoginGuardNetworksTest extends TestCase
{
    public function testParseKeepsValidEntriesOnly(): void
    {
        $this->assertSame(
            ['192.0.2.0/24', '198.51.100.7', '2001:db8::/32'],
            Networks::parse("192.0.2.0/24\n pas-une-adresse ; 198.51.100.7,192.0.2.0/24\n10.0.0.0/33\n2001:DB8::/32\n1.2.3.4/x")
        );
        $this->assertSame("192.0.2.0/24\n198.51.100.7", Networks::normalize("192.0.2.0/24 198.51.100.7"));
        $this->assertSame([], Networks::parse(''));
    }

    public function testContainsMatchesAddressesAndNetworks(): void
    {
        $entries = ['192.0.2.0/24', '198.51.100.7', '2001:db8::/32', '203.0.113.128/25'];

        $this->assertTrue(Networks::contains($entries, '192.0.2.200'));
        $this->assertTrue(Networks::contains($entries, '198.51.100.7'));
        $this->assertFalse(Networks::contains($entries, '198.51.100.8'));
        $this->assertTrue(Networks::contains($entries, '2001:db8:1::5'));
        $this->assertFalse(Networks::contains($entries, '2001:db9::1'));
        $this->assertTrue(Networks::contains($entries, '203.0.113.200'));
        $this->assertFalse(Networks::contains($entries, '203.0.113.5'));
        $this->assertFalse(Networks::contains($entries, 'pas-une-adresse'));
        $this->assertFalse(Networks::contains([], '192.0.2.1'));
    }

    public function testForwardedHeaderIsIgnoredWithoutDeclaredProxy(): void
    {
        $this->assertSame('203.0.113.9', Networks::clientAddress('203.0.113.9', '198.51.100.1', []));
        // Connexion directe d'un visiteur qui forge l'en-tête : la connexion n'est pas un proxy déclaré.
        $this->assertSame('203.0.113.9', Networks::clientAddress('203.0.113.9', '198.51.100.1', ['192.0.2.10']));
    }

    public function testRealAddressIsReadBehindDeclaredProxies(): void
    {
        $proxies = ['192.0.2.10', '192.0.2.11'];

        $this->assertSame('198.51.100.1', Networks::clientAddress('192.0.2.10', '198.51.100.1', $proxies));
        // L'adresse ajoutée par le visiteur à gauche n'est jamais retenue.
        $this->assertSame('198.51.100.1', Networks::clientAddress('192.0.2.10', '203.0.113.66, 198.51.100.1, 192.0.2.11', $proxies));
        // En-tête absent ou mal formé : adresse de la connexion.
        $this->assertSame('192.0.2.10', Networks::clientAddress('192.0.2.10', null, $proxies));
        $this->assertSame('192.0.2.10', Networks::clientAddress('192.0.2.10', 'nimporte-quoi', $proxies));
    }
}
