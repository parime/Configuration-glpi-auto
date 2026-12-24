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

namespace GlpiPlugin\Configurationglpiauto\LoginGuard;

use Glpi\Exception\AuthenticationFailedException;
use Session;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\KernelInterface;
use Throwable;

/**
 * Issue #579 : branche la protection sur les deux seules pages concernées, l'envoi du formulaire de
 * connexion (front/login.php) et celui du mot de passe oublié (front/lostpassword.php).
 *
 * Rien n'est enregistré si la protection est désactivée (réglage par défaut) ou coupée par la
 * constante de secours, ni pour une autre page. En cas d'erreur interne, la connexion suit son cours
 * normal : la protection ne doit jamais empêcher de se connecter par accident.
 */
final class LoginGuardListener
{
    private const LOGIN_PAGE = '/front/login.php';
    private const PASSWORD_PAGE = '/front/lostpassword.php';

    private bool $refused = false;

    /**
     * Construit par register() (aussi par les tests, avec des réglages fictifs).
     *
     * @param array{enabled: bool, threshold: int, window: int, duration: int, password_reset: bool, notify: bool, trusted: list<string>, proxies: list<string>, excluded: list<string>} $settings
     */
    public function __construct(private readonly array $settings, private readonly string $kind)
    {
    }

    /**
     * Appelée à l'initialisation du plugin, à chaque page : ne fait rien hors des envois des deux
     * formulaires visés.
     */
    public static function register(): void
    {
        global $kernel;

        $kind = self::kindFor((string) ($_SERVER['REQUEST_METHOD'] ?? ''), (string) ($_SERVER['REQUEST_URI'] ?? ''));
        if ($kind === null || !($kernel instanceof KernelInterface)) {
            return;
        }

        try {
            if (!LoginGuard::isInstalled()) {
                return;
            }
            $settings = LoginGuard::settings();
            if (!LoginGuardPolicy::isActive($settings) || ($kind === LoginGuardPolicy::KIND_PASSWORD && !$settings['password_reset'])) {
                return;
            }
            $dispatcher = $kernel->getContainer()->get('event_dispatcher');
            if (!$dispatcher instanceof \Symfony\Component\EventDispatcher\EventDispatcherInterface) {
                return;
            }
            $listener = new self($settings, $kind);
            $dispatcher->addListener(KernelEvents::REQUEST, $listener->onRequest(...), 0);
            // Avant l'écouteur de GLPI qui affiche l'échec de connexion (priorité 1) et arrête la
            // propagation de l'événement.
            $dispatcher->addListener(KernelEvents::EXCEPTION, $listener->onException(...), 20);
            $dispatcher->addListener(KernelEvents::RESPONSE, $listener->onResponse(...), 0);
        } catch (Throwable $e) {
            self::logError($e);
        }
    }

    /**
     * Type d'essai visé par une requête, ou null pour toute autre page.
     */
    public static function kindFor(string $method, string $uri): ?string
    {
        if (strtoupper($method) !== 'POST') {
            return null;
        }
        $path = (string) parse_url($uri, PHP_URL_PATH);
        if (str_ends_with($path, self::LOGIN_PAGE)) {
            return LoginGuardPolicy::KIND_LOGIN;
        }
        if (str_ends_with($path, self::PASSWORD_PAGE)) {
            return LoginGuardPolicy::KIND_PASSWORD;
        }

        return null;
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();

        try {
            $ip = $this->clientIp($request);
            $login = $this->login($request);
            $block = LoginGuard::blockingFor($this->settings, $this->kind, $login, $ip, time());
            if ($block === null) {
                if ($this->kind === LoginGuardPolicy::KIND_PASSWORD) {
                    // Chaque demande de réinitialisation compte : réussie ou non, elle envoie un
                    // e-mail et révèle si l'adresse existe.
                    LoginGuard::recordAttempt($this->settings, $this->kind, $login, $ip, time());
                }

                return;
            }
        } catch (Throwable $e) {
            self::logError($e);

            return;
        }

        $this->refused = true;
        $minutes = max(1, (int) ceil(($block['until'] - time()) / 60));
        throw new AuthenticationFailedException(authentication_errors: [
            sprintf(
                _n(
                    'Trop d\'essais successifs : réessayez dans %d minute, ou demandez à votre administrateur de débloquer l\'accès.',
                    'Trop d\'essais successifs : réessayez dans %d minutes, ou demandez à votre administrateur de débloquer l\'accès.',
                    $minutes,
                    'configurationglpiauto'
                ),
                $minutes
            ),
        ]);
    }

    public function onException(ExceptionEvent $event): void
    {
        if (
            $this->refused
            || $this->kind !== LoginGuardPolicy::KIND_LOGIN
            || !$event->isMainRequest()
            || !$event->getThrowable() instanceof AuthenticationFailedException
        ) {
            return;
        }

        try {
            $request = $event->getRequest();
            LoginGuard::recordAttempt($this->settings, $this->kind, $this->login($request), $this->clientIp($request), time());
        } catch (Throwable $e) {
            self::logError($e);
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        if ($this->refused || $this->kind !== LoginGuardPolicy::KIND_LOGIN || !$event->isMainRequest() || Session::getLoginUserID() === false) {
            return;
        }

        try {
            LoginGuard::recordSuccess($this->login($event->getRequest()));
        } catch (Throwable $e) {
            self::logError($e);
        }
    }

    private function clientIp(Request $request): string
    {
        $forwarded = $request->headers->get('X-Forwarded-For');

        return Networks::clientAddress((string) $request->server->get('REMOTE_ADDR', ''), $forwarded, $this->settings['proxies']);
    }

    private function login(Request $request): string
    {
        $field = $this->kind === LoginGuardPolicy::KIND_LOGIN ? 'login_name' : 'email';
        $value = $request->request->all()[$field] ?? '';

        return is_string($value) ? $value : '';
    }

    private static function logError(Throwable $e): void
    {
        \Toolbox::logInFile('php-errors', sprintf("[configurationglpiauto] protection des connexions : %s\n", $e->getMessage()));
    }
}
