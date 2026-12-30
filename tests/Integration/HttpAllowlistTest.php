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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use GlpiPlugin\Configurationglpiauto\Compat\Http;
use PHPUnit\Framework\TestCase;

/**
 * Appels HTTP sortants (GLPI 11) : la liste GLPI_SERVERSIDE_URL_ALLOWLIST de l'administrateur
 * (protocole et hôte, port non contrôlé) s'applique aussi au plugin, avant tout accès réseau, et une redirection ne peut mener ni hors de
 * cette liste ni vers une adresse interne. Adresses fictives (.test, .invalid) : aucun appel réel.
 */
final class HttpAllowlistTest extends TestCase
{
    /** Refusée par la liste par défaut de GLPI 11 (protocole hors liste). */
    private const REFUSED = 'ftp://allowlist.example.test/x';

    /** Liste restreinte d'un administrateur fictif. */
    private const ONLY = ['#^https://only\.example\.test/#'];

    protected function setUp(): void
    {
        // @phpstan-ignore function.alreadyNarrowedType (toujours vrai en GLPI 11, faux en GLPI 12)
        if (!method_exists(\Toolbox::class, 'isUrlSafe')) {
            $this->markTestSkipped('GLPI 12 : liste GLPI_SERVERSIDE_URL_ALLOWLIST retirée du cœur.');
        }
    }

    public function testCoreAllowlistOnSchemeAndHostNotPort(): void
    {
        $this->assertFalse(Http::isAllowedByGlpi(self::REFUSED));
        $this->assertTrue(Http::isAllowedByGlpi('https://allowlist.example.test/x'));
        // Port explicite : refusé par la liste par défaut s'il était contrôlé, accepté ici.
        $this->assertTrue(Http::isAllowedByGlpi('https://allowlist.example.test:8443/x'));

        $this->assertTrue(Http::isAllowedByGlpi('https://only.example.test:9443/x', self::ONLY));
        $this->assertFalse(Http::isAllowedByGlpi('https://other.example.test/x', self::ONLY));
        $this->assertFalse(Http::isAllowedByGlpi('https://other.example.test:9443/x', self::ONLY));
    }

    public function testGetRefusesBeforeAnyNetworkAccess(): void
    {
        $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $this->codeOf(static fn () => Http::get(self::REFUSED)));
        $this->assertSame(
            Http::ERROR_URL_NOT_ALLOWED,
            $this->codeOf(static fn () => Http::get(self::REFUSED, ['query' => ['q' => 'fictif']]))
        );
        $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $this->codeOf(static fn () => Http::getResponse(self::REFUSED)));
        $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $this->codeOf(static fn () => Http::post(self::REFUSED, ['a' => 'b'], [], 5)));
    }

    public function testRedirectTargetsAreChecked(): void
    {
        $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $this->codeOf(static fn () => Http::assertRedirectAllowed(self::REFUSED)));
        foreach (['http://127.0.0.1/', 'http://10.1.2.3:8080/metadata', 'http://169.254.169.254/latest'] as $internal) {
            $this->assertSame(
                Http::ERROR_REDIRECT_INTERNAL,
                $this->codeOf(static fn () => Http::assertRedirectAllowed($internal)),
                $internal
            );
        }
        $this->assertSame(0, $this->codeOf(static fn () => Http::assertRedirectAllowed('https://93.184.215.14/page')));
    }

    /** Code de l'exception levée par $call (0 : aucune exception). */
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
