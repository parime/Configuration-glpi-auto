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
declare(strict_types=1);

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Compat\Http;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/Compat/Http.php';

/**
 * Compat\Http sans GLPI : la liste d'adresses de GLPI (doublure de Toolbox::isUrlSafe()) est
 * consultée avant tout accès réseau, et une cible de redirection ne peut être interne. Le même
 * comportement est vérifié face au vrai cœur par tests/Integration/HttpAllowlistTest.php.
 * Adresses fictives : aucun appel réseau, aucune résolution DNS réussie.
 */
final class HttpAllowlistTest extends TestCase
{
    /** Refusée par la liste par défaut (protocole hors liste). */
    private const REFUSED = 'ftp://allowlist.example.test/x';

    /** Liste restreinte d'un administrateur fictif. */
    private const ONLY = ['#^https://only\.example\.test/#'];

    public static function setUpBeforeClass(): void
    {
        if (class_exists(\Session::class)) {
            self::markTestSkipped('Cœur GLPI chargé : voir le test d\'intégration.');
        }
        require_once __DIR__ . '/fixtures/glpi-url-stubs.php';
    }

    public function testAllowlistDecidesOnSchemeAndHostNotPort(): void
    {
        $this->assertFalse(Http::isAllowedByGlpi(self::REFUSED));
        $this->assertTrue(Http::isAllowedByGlpi('https://allowlist.example.test/x'));
        $this->assertTrue(Http::isAllowedByGlpi('https://allowlist.example.test:8443/x'));
        $this->assertTrue(Http::isAllowedByGlpi('https://compte:secret@allowlist.example.test:2376/x'));

        $this->assertTrue(Http::isAllowedByGlpi('https://only.example.test/x', self::ONLY));
        $this->assertTrue(Http::isAllowedByGlpi('https://only.example.test:9443/x', self::ONLY));
        $this->assertFalse(Http::isAllowedByGlpi('https://other.example.test/x', self::ONLY));
        $this->assertFalse(Http::isAllowedByGlpi('https://other.example.test:9443/x', self::ONLY));
        $this->assertFalse(Http::isAllowedByGlpi('http://only.example.test/x', self::ONLY));
    }

    public function testNormalizedCopyDropsPortAndCredentialsOnly(): void
    {
        $this->assertSame(
            'https://[2001:db8::1]/api/v2?q=1',
            Http::forAllowlist('https://compte:secret@[2001:db8::1]:8443/api/v2?q=1#ancre')
        );
        $this->assertSame('http://allowlist.example.test', Http::forAllowlist('http://allowlist.example.test:80'));
        $this->assertSame('pas une adresse', Http::forAllowlist('pas une adresse'));
    }

    public function testRefusedBeforeAnyNetworkAccess(): void
    {
        $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $this->codeOf(static fn () => Http::get(self::REFUSED)));
        $this->assertSame(
            Http::ERROR_URL_NOT_ALLOWED,
            $this->codeOf(static fn () => Http::get(self::REFUSED . '?a=1', ['query' => ['q' => 'fictif']]))
        );
        $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $this->codeOf(static fn () => Http::getResponse(self::REFUSED)));
        $this->assertSame(0, $this->codeOf(static fn () => Http::assertAllowedByGlpi('https://allowlist.example.test:8443/x')));
    }

    public function testRedirectTargets(): void
    {
        $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $this->codeOf(static fn () => Http::assertRedirectAllowed(self::REFUSED)));
        foreach (['http://127.0.0.1/', 'http://10.1.2.3:8080/metadata', 'http://169.254.169.254/latest', 'http://nom-inconnu.invalid/'] as $refused) {
            $this->assertSame(
                Http::ERROR_REDIRECT_INTERNAL,
                $this->codeOf(static fn () => Http::assertRedirectAllowed($refused)),
                $refused
            );
        }
        $this->assertSame(0, $this->codeOf(static fn () => Http::assertRedirectAllowed('https://93.184.215.14:8443/page')));
    }

    private function codeOf(callable $call): int
    {
        try {
            $call();
        } catch (\RuntimeException $e) {
            return $e->getCode();
        }

        return 0;
    }
}
