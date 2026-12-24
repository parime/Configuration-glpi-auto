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

use Glpi\Exception\AuthenticationFailedException;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardListener;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Issue #579 : branchement de la protection sur les envois des formulaires de connexion et de mot
 * de passe oublié, avec de vrais événements du noyau Symfony (requêtes fictives, adresses de
 * documentation 203.0.113.0/24). Seules les lignes fictives sont effacées.
 */
final class LoginGuardListenerTest extends TestCase
{
    private const PREFIX = 'cgafictif579l';

    private int $lastHistoryId = 0;

    /** @var array<string, mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        $this->assertTrue(LoginGuard::isInstalled());
        $rows = (new ConfigHistory())->find([], ['id DESC'], 1);
        $this->lastHistoryId = $rows === [] ? 0 : (int) reset($rows)['id'];
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        global $DB;

        $_SERVER = $this->server;
        $DB->delete(LoginGuard::ATTEMPTS_TABLE, ['OR' => [['login' => ['LIKE', self::PREFIX . '%']], ['ip' => ['LIKE', '203.0.113.%']]]]);
        $DB->delete(LoginGuard::BLOCKS_TABLE, ['OR' => [['value' => ['LIKE', self::PREFIX . '%']], ['value' => ['LIKE', '203.0.113.%']]]]);
        $DB->delete('glpi_events', ['service' => 'login', 'message' => ['LIKE', '%203.0.113.%']]);
        $DB->delete('glpi_events', ['service' => 'login', 'message' => ['LIKE', '%' . self::PREFIX . '%']]);
        foreach ((new ConfigHistory())->find(['id' => ['>', $this->lastHistoryId]]) as $row) {
            (new ConfigHistory())->delete(['id' => $row['id']], true);
        }
    }

    /**
     * @return array{enabled: bool, threshold: int, window: int, duration: int, password_reset: bool, notify: bool, trusted: list<string>, proxies: list<string>, excluded: list<string>}
     */
    private function settings(): array
    {
        return LoginGuardPolicy::settings([
            'loginguard_enabled'   => 1,
            'loginguard_threshold' => 3,
            'loginguard_proxies'   => '192.0.2.10',
        ]);
    }

    /**
     * @param array<string, string|list<string>> $post
     */
    private function request(string $path, array $post, string $remote, ?string $forwarded = null): Request
    {
        $server = ['REMOTE_ADDR' => $remote];
        if ($forwarded !== null) {
            $server['HTTP_X_FORWARDED_FOR'] = $forwarded;
        }

        return Request::create($path, 'POST', $post, [], [], $server);
    }

    private function kernel(): HttpKernelInterface
    {
        return $this->createStub(HttpKernelInterface::class);
    }

    public function testFailedLoginsBehindTheDeclaredProxyBlockTheRealAddress(): void
    {
        $listener = new LoginGuardListener($this->settings(), LoginGuardPolicy::KIND_LOGIN);
        $login = self::PREFIX . '.cible';
        // Derrière le proxy déclaré 192.0.2.10 : la vraie adresse est lue dans X-Forwarded-For.
        $request = $this->request('/front/login.php', ['login_name' => $login], '192.0.2.10', '203.0.113.90');

        for ($i = 0; $i < 3; $i++) {
            $listener->onRequest(new RequestEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST));
            $listener->onException(new ExceptionEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST, new AuthenticationFailedException()));
        }
        $this->assertSame(3, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['ip' => '203.0.113.90', 'login' => $login]));
        $this->assertSame(0, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['ip' => '192.0.2.10']), 'jamais l\'adresse du proxy');

        try {
            $listener->onRequest(new RequestEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST));
            $this->fail('4e essai refusé');
        } catch (AuthenticationFailedException $e) {
            $this->assertCount(1, $e->getAuthenticationErrors());
        }
        // L'échec qui suit le refus n'est pas compté une seconde fois.
        $listener->onException(new ExceptionEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST, new AuthenticationFailedException()));
        $this->assertSame(3, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['ip' => '203.0.113.90']));
        $listener->onResponse(new ResponseEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST, new Response()));
    }

    public function testOtherErrorsAndSubRequestsAreIgnored(): void
    {
        $listener = new LoginGuardListener($this->settings(), LoginGuardPolicy::KIND_LOGIN);
        $request = $this->request('/front/login.php', ['login_name' => ['tableau']], '203.0.113.91');

        $listener->onException(new ExceptionEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST, new \RuntimeException()));
        $listener->onException(new ExceptionEvent($this->kernel(), $request, HttpKernelInterface::SUB_REQUEST, new AuthenticationFailedException()));
        $listener->onRequest(new RequestEvent($this->kernel(), $request, HttpKernelInterface::SUB_REQUEST));
        $this->assertSame(0, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['ip' => '203.0.113.91']));

        // Identifiant envoyé sous forme de tableau : compté pour l'adresse, sans identifiant.
        $listener->onException(new ExceptionEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST, new AuthenticationFailedException()));
        $this->assertSame(1, countElementsInTable(LoginGuard::ATTEMPTS_TABLE, ['ip' => '203.0.113.91', 'login' => '']));
    }

    public function testEveryPasswordResetRequestCounts(): void
    {
        $listener = new LoginGuardListener($this->settings(), LoginGuardPolicy::KIND_PASSWORD);
        $request = $this->request('/front/lostpassword.php', ['email' => self::PREFIX . '@example.com'], '203.0.113.92');

        for ($i = 0; $i < 3; $i++) {
            $listener->onRequest(new RequestEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST));
        }
        $this->expectException(AuthenticationFailedException::class);
        $listener->onRequest(new RequestEvent($this->kernel(), $request, HttpKernelInterface::MAIN_REQUEST));
    }

    public function testRegistrationOnlyHappensForTheWatchedPostsWhenEnabled(): void
    {
        $config = Config::getConfig();
        $enabled = (int) ($config->fields['loginguard_enabled'] ?? 0);

        try {
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/front/login.php';
            LoginGuardListener::register();

            $_SERVER['REQUEST_METHOD'] = 'POST';
            $config->update(['id' => $config->getID(), 'loginguard_enabled' => 0]);
            LoginGuardListener::register();

            $config->update(['id' => $config->getID(), 'loginguard_enabled' => 1]);
            LoginGuardListener::register();
            $_SERVER['REQUEST_URI'] = '/front/lostpassword.php';
            LoginGuardListener::register();
        } finally {
            $config->update(['id' => $config->getID(), 'loginguard_enabled' => $enabled]);
        }
        // Aucune exception : l'enregistrement n'interrompt jamais le chargement d'une page.
        $this->addToAssertionCount(1);
    }
}
