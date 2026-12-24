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

namespace GlpiPlugin\Configurationglpiauto\LoginProtection;

use Glpi\Exception\AuthenticationFailedException;
use Glpi\Kernel\Kernel;
use Session;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Issue #579 : point d'arrêt avant l'authentification.
 *
 * GLPI 11 et 12 n'offrent aucun crochet de plugin avant l'authentification. Le plugin écoute donc
 * la requête elle-même dans le noyau Symfony de GLPI : seul l'envoi du formulaire de connexion
 * (POST sur front/login.php avec un identifiant) est examiné. Quand l'identifiant est bloqué, la
 * requête s'arrête avant Auth::login() avec l'exception que front/login.php lève lui-même pour un
 * mauvais mot de passe : même page, même message, aucun annuaire LDAP ni serveur de messagerie
 * n'est interrogé. Toute autre requête (SSO, CAS, certificat, jeton d'API, cookie « Se souvenir de
 * moi », étape de double authentification) passe sans être examinée.
 */
final class LoginGuard
{
    /** Après les écouteurs du cœur (session, variables de session), avant le contrôleur. */
    public const REQUEST_PRIORITY = -10;

    private static bool $registered = false;

    /** Identifiant examiné par la requête en cours (pour journaliser un blocage qui commence). */
    private static ?string $pending = null;

    /**
     * Branche les écouteurs (une seule fois par processus).
     */
    public static function register(): void
    {
        /** @var mixed $kernel */
        global $kernel;

        if (self::$registered || !$kernel instanceof Kernel) {
            return;
        }
        $container = $kernel->getContainer();
        if (!$container->has('event_dispatcher')) {
            return;
        }
        /** @var \Symfony\Component\EventDispatcher\EventDispatcherInterface $dispatcher */
        $dispatcher = $container->get('event_dispatcher');
        $dispatcher->addListener(KernelEvents::REQUEST, [self::class, 'onRequest'], self::REQUEST_PRIORITY);
        $dispatcher->addListener(KernelEvents::RESPONSE, [self::class, 'onResponse']);
        self::$registered = true;
    }

    /**
     * Identifiant envoyé par le formulaire de connexion, ou null pour toute autre requête.
     */
    public static function submittedLogin(RequestEvent|ResponseEvent $event): ?string
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('POST') || !str_ends_with($request->getPathInfo(), '/front/login.php')) {
            return null;
        }
        $login = $request->request->all()['login_name'] ?? null;
        if (!is_string($login) || trim($login) === '') {
            return null;
        }

        return trim($login);
    }

    /**
     * Refuse l'envoi du formulaire de connexion d'un identifiant bloqué.
     *
     * @throws AuthenticationFailedException
     */
    public static function onRequest(RequestEvent $event): void
    {
        self::$pending = null;
        $login = self::submittedLogin($event);
        if ($login === null || !LoginProtection::isEnabled() || LoginProtection::isExcluded($login)) {
            return;
        }

        $until = LoginProtection::state($login)['until'];
        if ($until !== null) {
            LoginProtection::logRefusal($login, $until);

            throw new AuthenticationFailedException(authentication_errors: [LoginProtection::neutralMessage()]);
        }
        self::$pending = $login;
    }

    /**
     * Vrai si la requête vient d'ouvrir une session pour cet identifiant (connexion réussie).
     */
    private static function loggedInAs(string $login): bool
    {
        return Session::getLoginUserID() !== false
            && LoginThrottle::normalizeLogin((string) ($_SESSION['glpiname'] ?? '')) === LoginThrottle::normalizeLogin($login);
    }

    /**
     * Après un échec, journalise le blocage s'il vient de commencer.
     */
    public static function onResponse(ResponseEvent $event): void
    {
        $login = self::$pending;
        self::$pending = null;
        if ($login === null || self::submittedLogin($event) !== $login || self::loggedInAs($login)) {
            return;
        }

        $until = LoginProtection::state($login)['until'];
        if ($until !== null) {
            LoginProtection::logBlock($login, $until);
        }
    }
}
