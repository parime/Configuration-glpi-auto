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

use GlpiPlugin\Configurationglpiauto\Audit\Exposure\WebProbe;
use GlpiPlugin\Configurationglpiauto\Compat\Http;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Issue #606 : contrôle des dossiers servis par le web, face à un faux serveur (aucun réseau). Le
 * faux serveur publie un dossier local, comme le ferait un serveur web bien ou mal réglé.
 */
final class WebProbeTest extends TestCase
{
    private const URL = 'https://glpi.example.test';

    private string $root;

    /** @var list<string> « MÉTHODE adresse » de chaque requête */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/cga606-' . bin2hex(random_bytes(6));
        foreach (['public/pics', 'files/_tmp', 'config'] as $dir) {
            mkdir($this->root . '/' . $dir, 0o700, true);
        }
        file_put_contents($this->root . '/public/pics/favicon.ico', 'fake icon');
        file_put_contents($this->root . '/config/glpicrypt.key', 'fake key');
        file_put_contents($this->root . '/config/config_db.php', 'fake');
        $this->requests = [];
    }

    protected function tearDown(): void
    {
        $this->assertSame([], glob($this->root . '/files/_tmp/*'), 'The probe file must always be deleted.');
        foreach (['public/pics/favicon.ico', 'config/glpicrypt.key', 'config/config_db.php'] as $file) {
            unlink($this->root . '/' . $file);
        }
        foreach (['public/pics', 'public', 'files/_tmp', 'files', 'config', ''] as $dir) {
            rmdir($this->root . '/' . $dir);
        }
    }

    /**
     * Faux serveur web dont la racine est $docroot ; $override répond à la place s'il rend un tableau.
     *
     * @param null|callable(string, string): ?array{int, string} $override
     * @return array{web_root: string, files: string, config: string, reasons: array<string, string>, headers: null|array<string, list<string>>}
     */
    private function probe(string $docroot, string $url = self::URL, ?callable $override = null): array
    {
        $transport = function (string $method, string $target) use ($docroot, $override): array {
            $this->requests[] = $method . ' ' . $target;
            $this->assertStringStartsWith(self::URL . '/', $target);
            $path = substr($target, strlen(self::URL));
            $answer = $override === null ? null : $override($method, $path);
            if ($answer === null) {
                $file = $docroot . rawurldecode($path);
                $answer = match (true) {
                    is_file($file)                            => [200, (string) file_get_contents($file)],
                    $path === '/' || $path === '/public/' => [200, 'home'],
                    default                                   => [404, 'not found'],
                };
            }

            return ['status' => $answer[0], 'headers' => ['x-test' => ['1']], 'body' => $method === 'HEAD' ? '' : $answer[1]];
        };

        return (new WebProbe($this->root, $this->root . '/files/_tmp', $transport))->run($url);
    }

    public function testCorrectWebRootIsCompliant(): void
    {
        $result = $this->probe($this->root . '/public');

        $this->assertSame(['ok', 'ok', 'ok', []], [$result['web_root'], $result['files'], $result['config'], $result['reasons']]);
        $this->assertSame(['x-test' => ['1']], $result['headers']);
    }

    public function testWebRootOnGlpiFolderIsCritical(): void
    {
        foreach ([self::URL, self::URL . '/public'] as $url) {
            $result = $this->probe($this->root, $url);
            $this->assertSame(['critical', 'critical'], [$result['files'], $result['config']], $url);
        }
        $this->assertSame('critical', $this->probe($this->root)['web_root']);
    }

    public function testConfigFilesAreOnlyRequestedWithHead(): void
    {
        $this->probe($this->root);
        $config = array_filter($this->requests, static fn (string $r): bool => str_contains($r, '/config/'));

        $this->assertNotSame([], $config);
        foreach ($config as $request) {
            $this->assertStringStartsWith('HEAD ', $request);
        }
        $this->assertSame(['config_db.php', 'glpicrypt.key'], array_values(array_diff((array) scandir($this->root . '/config'), ['.', '..'])));
    }

    public function testServerAnsweringOkToEverythingIsUnverifiable(): void
    {
        $icon = 'fake icon';
        $result = $this->probe($this->root . '/public', self::URL, static fn (string $m, string $p): array
            => [200, $p === '/pics/favicon.ico' ? $icon : 'welcome page']);

        $this->assertSame('ok', $result['files'], 'The probe file content did not come back.');
        $this->assertSame('unverifiable', $result['config']);
        $this->assertSame(WebProbe::REASON_AMBIGUOUS, $result['reasons']['config']);
    }

    public function testAnotherSiteIsUnverifiable(): void
    {
        $result = $this->probe($this->root . '/public', self::URL, static fn (): array => [404, 'another site']);

        $this->assertSame(['unverifiable', 'unverifiable', 'unverifiable', null], [$result['web_root'], $result['files'], $result['config'], $result['headers']]);
        $this->assertSame([WebProbe::REASON_OTHER_SITE], array_values(array_unique($result['reasons'])));
    }

    public function testRedirectAuthenticationAndServerErrorStopAtOnce(): void
    {
        foreach ([302 => WebProbe::REASON_REDIRECT, 401 => WebProbe::REASON_AUTH, 503 => WebProbe::REASON_SERVER_ERROR] as $status => $reason) {
            $this->requests = [];
            $result = $this->probe($this->root, self::URL, static fn (): array => [$status, '']);
            $this->assertCount(1, $this->requests);
            $this->assertSame('unverifiable', $result['files']);
            $this->assertSame([$reason], array_values(array_unique($result['reasons'])));
        }
    }

    public function testTimeoutDuringTheProbeDeletesTheFileAndIsUnverifiable(): void
    {
        $result = $this->probe($this->root, self::URL, static function (string $m, string $p): ?array {
            if (str_contains($p, 'cga-exposure-')) {
                throw new RuntimeException('Idle timeout reached');
            }

            return null;
        });

        $this->assertSame(['unverifiable', 'unverifiable', null], [$result['files'], $result['config'], $result['headers']]);
        $this->assertSame(WebProbe::REASON_UNREACHABLE, $result['reasons']['files']);
    }

    public function testNoRequestWithoutAnAddress(): void
    {
        $result = $this->probe($this->root, '');

        $this->assertSame([], $this->requests);
        $this->assertSame(WebProbe::REASON_NO_URL, $result['reasons']['files']);
    }

    public function testMissingTemporaryFolderIsUnverifiable(): void
    {
        $transport = static fn (string $m, string $u): array => ['status' => 200, 'headers' => [], 'body' => str_ends_with($u, '.test/pics/favicon.ico') ? 'fake icon' : ''];
        $result = (new WebProbe($this->root, $this->root . '/missing', $transport))->run(self::URL);

        $this->assertSame('unverifiable', $result['files']);
        $this->assertSame(WebProbe::REASON_WITNESS, $result['reasons']['files']);
    }

    public function testNetworkFailureReasonsNeverRepeatTheMessage(): void
    {
        $this->assertSame(WebProbe::REASON_NOT_ALLOWED, WebProbe::reason(new RuntimeException('x', Http::ERROR_URL_NOT_ALLOWED)));
        $this->assertSame(WebProbe::REASON_NOT_ALLOWED, WebProbe::reason(new RuntimeException('IP "10.0.0.1" is blocked for "https://glpi.example.test/".')));
        $this->assertSame(WebProbe::REASON_TLS, WebProbe::reason(new RuntimeException('SSL certificate problem: self-signed certificate')));
        $this->assertSame(WebProbe::REASON_UNREACHABLE, WebProbe::reason(new RuntimeException('Connection refused')));
    }
}
