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

namespace GlpiPlugin\Configurationglpiauto\Compat;

/**
 * Outgoing HTTP GET through GLPI core's own client, on GLPI 11 (Toolbox::getGuzzleClient()) and
 * GLPI 12 (Glpi\Toolbox\HttpClient, which replaced it) alike: both honour GLPI's proxy settings.
 *
 * GLPI 11 : toute adresse (et toute cible de redirection) doit aussi être admise, protocole et hôte
 * (port non contrôlé, voir forAllowlist()), par la liste
 * GLPI_SERVERSIDE_URL_ALLOWLIST de l'administrateur (Toolbox::isUrlSafe(), la règle du cœur pour
 * les webhooks, flux RSS et calendriers externes), en plus des protections propres à chaque appel.
 * GLPI 12 a retiré cette liste et Toolbox::isUrlSafe() : son client applique à la place les
 * contextes de GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS, redirections comprises.
 */
final class Http
{
    /** Code de l'exception levée pour une adresse refusée par GLPI_SERVERSIDE_URL_ALLOWLIST. */
    public const ERROR_URL_NOT_ALLOWED = 1001;

    /** Code de l'exception levée pour une redirection vers une adresse interne. */
    public const ERROR_REDIRECT_INTERNAL = 1002;

    /**
     * L'adresse est-elle admise par la liste GLPI_SERVERSIDE_URL_ALLOWLIST (GLPI 11) ? Protocole,
     * hôte, chemin et requête sont contrôlés ; le port et les identifiants ne le sont pas (voir
     * forAllowlist()). Toujours vrai en GLPI 12, qui n'a plus cette liste.
     *
     * @param list<string>|null $allowlist null : liste de GLPI (constante)
     */
    public static function isAllowedByGlpi(string $url, ?array $allowlist = null): bool
    {
        // @phpstan-ignore function.alreadyNarrowedType (toujours vrai en GLPI 11, faux en GLPI 12)
        if (!method_exists(\Toolbox::class, 'isUrlSafe')) {
            return true;
        }
        $normalized = self::forAllowlist($url);

        return $allowlist === null
            ? \Toolbox::isUrlSafe($normalized)
            : \Toolbox::isUrlSafe($normalized, $allowlist);
    }

    /**
     * Copie de l'adresse soumise à la liste de GLPI : scheme://hôte[/chemin][?requête], sans port
     * ni identifiants (crochets d'une adresse IPv6 conservés). La liste par défaut de GLPI 11
     * refuse tout port explicite : la contrôler telle quelle couperait les connecteurs existants
     * (serveur Jira ou de géocodage sur un port dédié). La requête réelle garde l'adresse complète.
     */
    public static function forAllowlist(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return $url;
        }

        return $parts['scheme'] . '://' . $parts['host']
            . ($parts['path'] ?? '')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * Refuse, avant tout accès réseau (même DNS), une adresse que GLPI interdit.
     *
     * @throws \RuntimeException code ERROR_URL_NOT_ALLOWED
     */
    public static function assertAllowedByGlpi(string $url): void
    {
        if (!self::isAllowedByGlpi($url)) {
            throw new \RuntimeException(
                // Message du cœur GLPI (traduit dans toutes ses langues), le même que pour un flux
                // RSS ou un calendrier externe refusé.
                sprintf(__('URL "%s" is not considered safe and cannot be fetched from GLPI server.'), $url),
                self::ERROR_URL_NOT_ALLOWED
            );
        }
    }

    /**
     * Cible d'une redirection (GLPI 11) : mêmes contrôles qu'une adresse de départ, et jamais une
     * adresse interne (boucle locale, réseau privé, lien local, adresse réservée). Un nom que le
     * serveur ne sait pas résoudre n'est accepté que derrière le proxy de GLPI, qui le résout.
     *
     * @throws \RuntimeException code ERROR_URL_NOT_ALLOWED ou ERROR_REDIRECT_INTERNAL
     */
    public static function assertRedirectAllowed(string $url): void
    {
        global $CFG_GLPI;

        self::assertAllowedByGlpi($url);
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $ips = [$host];
        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            $ips = gethostbynamel($host) ?: [];
        }
        $public = $host !== '' && ($ips !== [] || !empty($CFG_GLPI['proxy_name']));
        foreach ($ips as $ip) {
            $public = $public && filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) !== false;
        }
        if (!$public) {
            throw new \RuntimeException('Redirect to an internal address refused.', self::ERROR_REDIRECT_INTERNAL);
        }
    }

    /**
     * @param array{query?: array<string, scalar>, headers?: array<string, string>, timeout?: int, follow_redirects?: bool, resolve?: array{host: string, port: int, ip: string}, context?: class-string<\CommonGLPI>} $options
     *        `follow_redirects` defaults to true; set it to false where a redirect could reopen an
     *        SSRF the caller already guards against (see ajax/geocode.php). `resolve` pins the
     *        connection to an address the caller already validated, so a second DNS lookup by the
     *        client (DNS rebinding) cannot swap it for another one in between. `context` (GLPI 12)
     *        is the class an administrator may list in GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS
     *        to let this call reach a private network.
     * @return string The response body.
     * @throws \Throwable On any transport failure or non-2xx response.
     */
    public static function get(string $url, array $options = []): string
    {
        $query = $options['query'] ?? [];
        $headers = $options['headers'] ?? [];
        $timeout = $options['timeout'] ?? 5;
        $followRedirects = $options['follow_redirects'] ?? true;
        $resolve = $options['resolve'] ?? null;
        $fullUrl = $url;
        if ($query !== []) {
            $fullUrl .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }
        self::assertAllowedByGlpi($fullUrl);

        if (class_exists(\Glpi\Toolbox\HttpClient::class)) {
            return (new \Glpi\Toolbox\HttpClient($options['context'] ?? null))->get($url, [
                'query' => $query,
                'headers' => $headers,
                'timeout' => $timeout,
                'max_redirects' => $followRedirects ? 5 : 0,
            ] + ($resolve !== null ? ['resolve' => [$resolve['host'] => $resolve['ip']]] : []))->getContent();
        }

        return (string) \Toolbox::getGuzzleClient()->request('GET', $url, [
            'query' => $query,
            'headers' => $headers,
            'timeout' => $timeout,
            // Chaque cible de redirection repasse les contrôles (liste de GLPI, adresse interne).
            'allow_redirects' => $followRedirects ? [
                'max'         => 5,
                'protocols'   => ['http', 'https'],
                'on_redirect' => static function (mixed $request, mixed $response, mixed $uri): void {
                    self::assertRedirectAllowed((string) $uri);
                },
            ] : false,
            'http_errors' => true,
        ] + ($resolve !== null ? ['curl' => [CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $resolve['host'], $resolve['port'], $resolve['ip'])]]] : []))->getBody();
    }

    /**
     * Issue #617 : envoi d'un formulaire (POST) dont les valeurs restent hors de l'adresse, et donc hors
     * des journaux des serveurs : utilisé quand une API reçoit ses identifiants en paramètres. Mêmes
     * contrôles que get(), redirections jamais suivies.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     * @param class-string<\CommonGLPI>|null $context voir get()
     * @throws \Throwable échec réseau ou réponse autre que 2xx
     */
    public static function post(string $url, array $fields, array $headers, int $timeout, ?string $context = null): string
    {
        self::assertAllowedByGlpi($url);
        if (class_exists(\Glpi\Toolbox\HttpClient::class)) {
            return (new \Glpi\Toolbox\HttpClient($context))->post($url, [
                'body'          => $fields,
                'headers'       => $headers,
                'timeout'       => $timeout,
                'max_redirects' => 0,
            ])->getContent();
        }

        $response = \Toolbox::getGuzzleClient()->request('POST', $url, [
            'form_params'     => $fields,
            'headers'         => $headers,
            'timeout'         => $timeout,
            'allow_redirects' => false,
            'http_errors'     => true,
        ]);
        if ($response->getStatusCode() >= 300) {
            throw new \RuntimeException('HTTP ' . $response->getStatusCode());
        }

        return (string) $response->getBody();
    }

    /**
     * GET dont le code HTTP (2xx à 5xx) est renvoyé tel quel, jamais levé en exception : utilisé
     * par le composant commun « Version du plugin » (PluginVersion), qui doit distinguer une
     * réponse 304 (ETag), 403/429 (limite de l'API GitHub) ou 404. Un échec réseau (nom inconnu,
     * connexion refusée, délai dépassé) lève toujours une exception. Redirections jamais suivies,
     * délai total borné.
     *
     * @param array<string, string> $headers
     * @return array{status: int, body: string, headers: array<string, string>} en-têtes en minuscules
     */
    public static function getResponse(string $url, array $headers = [], int $timeout = 10): array
    {
        return self::firstHeaders(self::send('GET', $url, $headers, $timeout, null));
    }

    /**
     * Issue #575 : lecture d'une API dont il faut connaître le code et les en-têtes (limites de débit,
     * page suivante). Avec $json, la requête est un POST dont le corps porte les paramètres, hors de
     * l'adresse. Mêmes règles que getResponse().
     *
     * @param array<string, string> $headers
     * @param array<string, mixed>|null $json
     * @param class-string<\CommonGLPI>|null $context voir get()
     * @return array{status: int, body: string, headers: array<string, string>} en-têtes en minuscules
     */
    public static function readApi(string $url, array $headers, ?array $json, int $timeout, ?string $context = null): array
    {
        $body = $json === null ? null : (string) json_encode($json);
        $headers += $body === null ? [] : ['Content-Type' => 'application/json'];

        return self::firstHeaders(self::send($body === null ? 'GET' : 'POST', $url, $headers, $timeout, $context, $body));
    }

    /**
     * @param array{status: int, body: string, headers: array<string, list<string>>} $response
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private static function firstHeaders(array $response): array
    {
        return [
            'status'  => $response['status'],
            'body'    => $response['body'],
            'headers' => array_map(static fn (array $values): string => $values[0] ?? '', $response['headers']),
        ];
    }

    /**
     * Issue #606 : requête GET ou HEAD dont tous les en-têtes sont renvoyés (Set-Cookie compris),
     * pour les contrôles d'exposition de l'audit. Mêmes règles que getResponse() : adresse admise
     * par GLPI, redirections jamais suivies, certificat vérifié, délai total borné.
     *
     * @param class-string<\CommonGLPI>|null $context voir get()
     * @return array{status: int, body: string, headers: array<string, list<string>>} en-têtes en minuscules
     */
    public static function probe(string $method, string $url, int $timeout, ?string $context = null): array
    {
        return self::send($method === 'HEAD' ? 'HEAD' : 'GET', $url, [], $timeout, $context);
    }

    /**
     * @param 'GET'|'HEAD'|'POST' $method
     * @param array<string, string> $headers
     * @param class-string<\CommonGLPI>|null $context
     * @return array{status: int, body: string, headers: array<string, list<string>>}
     */
    private static function send(
        string $method,
        string $url,
        array $headers,
        int $timeout,
        ?string $context,
        ?string $body = null
    ): array {
        self::assertAllowedByGlpi($url);
        $timeout = max(1, $timeout);

        return class_exists(\Glpi\Toolbox\HttpClient::class)
            ? self::sendWithGlpi12($method, $url, $headers, $timeout, $context, $body)
            : self::sendWithGlpi11($method, $url, $headers, $timeout, $body);
    }

    /**
     * @param 'GET'|'HEAD'|'POST' $method
     * @param array<string, string> $headers
     * @param class-string<\CommonGLPI>|null $context
     * @return array{status: int, body: string, headers: array<string, list<string>>}
     */
    private static function sendWithGlpi12(
        string $method,
        string $url,
        array $headers,
        int $timeout,
        ?string $context,
        ?string $body
    ): array {
        // Garde répétée ici pour que l'analyse statique (cœur GLPI 11) sache que la classe existe.
        if (!class_exists(\Glpi\Toolbox\HttpClient::class)) {
            return self::sendWithGlpi11($method, $url, $headers, $timeout, $body);
        }
        $options = [
            'headers'       => $headers,
            'timeout'       => $timeout,
            'max_duration'  => $timeout,
            'max_redirects' => 0,
        ] + ($body === null ? [] : ['body' => $body]);
        try {
            $response = (new \Glpi\Toolbox\HttpClient($context))->request($method, $url, $options);
        } catch (\Throwable $e) {
            // Le client du cœur lève une exception pour toute réponse 3xx, 4xx ou 5xx, qui porte la
            // réponse (HttpExceptionInterface de Symfony) ; sans réponse, c'est un échec réseau.
            $response = method_exists($e, 'getResponse') ? $e->getResponse() : null;
            if (!is_object($response) || !method_exists($response, 'getStatusCode')) {
                throw $e;
            }
        }
        $flat = [];
        foreach ($response->getHeaders(false) as $name => $values) {
            $flat[strtolower((string) $name)] = array_map('strval', array_values($values));
        }

        return [
            'status'  => (int) $response->getStatusCode(),
            'body'    => (string) $response->getContent(false),
            'headers' => $flat,
        ];
    }

    /**
     * @param 'GET'|'HEAD'|'POST' $method
     * @param array<string, string> $headers
     * @return array{status: int, body: string, headers: array<string, list<string>>}
     */
    private static function sendWithGlpi11(string $method, string $url, array $headers, int $timeout, ?string $body): array
    {
        $response = \Toolbox::getGuzzleClient(['timeout' => $timeout, 'connect_timeout' => $timeout])
            ->request($method, $url, [
                'headers'         => $headers,
                'timeout'         => $timeout,
                'allow_redirects' => false,
                'http_errors'     => false,
            ] + ($body === null ? [] : ['body' => $body]));
        $flat = [];
        foreach ($response->getHeaders() as $name => $values) {
            $flat[strtolower((string) $name)] = array_map('strval', array_values($values));
        }

        return [
            'status'  => $response->getStatusCode(),
            'body'    => (string) $response->getBody(),
            'headers' => $flat,
        ];
    }
}
