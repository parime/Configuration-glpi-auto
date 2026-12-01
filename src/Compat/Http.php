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
 */
final class Http
{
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
            'allow_redirects' => $followRedirects,
            'http_errors' => true,
        ] + ($resolve !== null ? ['curl' => [CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $resolve['host'], $resolve['port'], $resolve['ip'])]]] : []))->getBody();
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
        $timeout = max(1, $timeout);

        return class_exists(\Glpi\Toolbox\HttpClient::class)
            ? self::getResponseWithGlpi12($url, $headers, $timeout)
            : self::getResponseWithGlpi11($url, $headers, $timeout);
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private static function getResponseWithGlpi12(string $url, array $headers, int $timeout): array
    {
        // Garde répétée ici pour que l'analyse statique (cœur GLPI 11) sache que la classe existe.
        if (!class_exists(\Glpi\Toolbox\HttpClient::class)) {
            return self::getResponseWithGlpi11($url, $headers, $timeout);
        }
        $options = [
            'headers'       => $headers,
            'timeout'       => $timeout,
            'max_duration'  => $timeout,
            'max_redirects' => 0,
        ];
        try {
            $response = (new \Glpi\Toolbox\HttpClient())->request('GET', $url, $options);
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
            $flat[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }

        return [
            'status'  => (int) $response->getStatusCode(),
            'body'    => (string) $response->getContent(false),
            'headers' => $flat,
        ];
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private static function getResponseWithGlpi11(string $url, array $headers, int $timeout): array
    {
        $response = \Toolbox::getGuzzleClient(['timeout' => $timeout, 'connect_timeout' => $timeout])
            ->request('GET', $url, [
                'headers'         => $headers,
                'timeout'         => $timeout,
                'allow_redirects' => false,
                'http_errors'     => false,
            ]);
        $flat = [];
        foreach ($response->getHeaders() as $name => $values) {
            $flat[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }

        return [
            'status'  => $response->getStatusCode(),
            'body'    => (string) $response->getBody(),
            'headers' => $flat,
        ];
    }
}
