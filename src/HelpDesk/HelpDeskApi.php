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

namespace GlpiPlugin\Configurationglpiauto\HelpDesk;

use GlpiPlugin\Configurationglpiauto\Compat\Http;

/**
 * Issue #575 : requêtes de lecture vers l'API d'un outil d'assistance : réponse décodée, refus ramenés à
 * un code court, limites de débit respectées. Les identifiants restent dans cet objet, le temps d'une
 * requête de GLPI : ils ne sont ni enregistrés ni repris dans un message.
 *
 * Limites de débit documentées :
 * - Zendesk : https://developer.zendesk.com/api-reference/introduction/rate-limits/ (429 et `Retry-After` ;
 *   `X-Rate-Limit`, `X-Rate-Limit-Remaining` et `ratelimit-reset` sur les réponses normales)
 * - Freshdesk : https://developers.freshdesk.com/api/#ratelimit (429 et `Retry-After` ;
 *   `X-RateLimit-Total` et `X-RateLimit-Remaining` sur les réponses normales)
 *
 * Le transport est injecté (testable sans réseau) ; par défaut Compat\Http::readApi(), qui passe par le
 * client HTTP de GLPI (proxy, adresses permises) et ne suit pas les redirections.
 */
final class HelpDeskApi
{
    /** Nom de client générique, sans information sur l'instance ni sur la personne. */
    public const USER_AGENT = 'glpi-ticket-import';

    /** Délai d'une requête, en secondes : avec HelpDeskReading::BUDGET, loin des délais d'un serveur web. */
    public const TIMEOUT = 20;

    /** Attente avant de recommencer après une coupure ou une erreur du serveur. */
    private const RETRY_DELAY = 10;

    /** Attente quand un 429 ne dit pas combien de temps patienter, et attente la plus longue acceptée. */
    private const DEFAULT_WAIT = 60;
    private const MAX_WAIT = 3600;

    /** En-têtes documentés : [requêtes permises, requêtes restantes]. */
    private const LIMITS = [['x-rate-limit', 'x-rate-limit-remaining'], ['x-ratelimit-total', 'x-ratelimit-remaining']];

    /** @var array<string, string> en-têtes de la dernière réponse, en minuscules */
    private array $last = [];

    /** @var callable(string, array<string, string>, array<string, mixed>|null): array{status: int, body: string, headers: array<string, string>} */
    private $transport;

    /**
     * @param array<string, string> $headers authentification comprise
     * @param array<string, string> $body identifiants envoyés dans le corps d'un POST (Znuny)
     * @param (callable(string, array<string, string>, array<string, mixed>|null): array{status: int, body: string, headers: array<string, string>})|null $transport
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter]
        private readonly array $headers,
        #[\SensitiveParameter]
        private readonly array $body = [],
        ?callable $transport = null
    ) {
        $this->transport = $transport ?? static fn (string $url, array $headers, ?array $json): array
            => Http::readApi($url, $headers, $json, self::TIMEOUT, HelpDeskConnection::class);
    }

    /**
     * @param array<string, int|string> $query
     * @return array<array-key, mixed>
     * @throws HelpDeskError
     */
    public function get(string $path, array $query = []): array
    {
        return $this->read($path . ($query === [] ? '' : '?' . http_build_query($query)), null);
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<array-key, mixed>
     * @throws HelpDeskError
     */
    public function post(string $path, array $parameters): array
    {
        return $this->read($path, $parameters + $this->body);
    }

    /** Page suivante annoncée par l'en-tête `Link` (Freshdesk : absent de la dernière page). */
    public function hasNextPage(): bool
    {
        return str_contains((string) preg_replace('/[\s"]/', '', $this->last['link'] ?? ''), 'rel=next');
    }

    /**
     * Secondes à attendre avant la requête suivante : il reste moins d'un dixième des requêtes permises,
     * gardé pour les personnes qui se servent encore de l'outil.
     */
    public function pause(): int
    {
        foreach (self::LIMITS as [$total, $remaining]) {
            if (isset($this->last[$total], $this->last[$remaining])) {
                $low = (float) $this->last[$remaining] < max(2.0, (float) $this->last[$total] / 10);

                return $low ? self::seconds($this->last['ratelimit-reset'] ?? '', self::RETRY_DELAY) : 0;
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array<array-key, mixed>
     */
    private function read(string $path, ?array $json): array
    {
        $this->last = [];
        try {
            $response = ($this->transport)(
                $this->baseUrl . $path,
                $this->headers + ['Accept' => 'application/json', 'User-Agent' => self::USER_AGENT],
                $json
            );
        } catch (\Throwable $e) {
            throw self::transportError($e);
        }
        $this->last = $response['headers'];
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw $this->refusal($response['status']);
        }
        $answer = json_decode($response['body'], true);
        if (!is_array($answer)) {
            throw new HelpDeskError('api_unexpected');
        }

        return $answer;
    }

    private function refusal(int $status): HelpDeskError
    {
        $wait = $this->last['retry-after'] ?? '';

        return match (true) {
            $status === 429                  => new HelpDeskError('api_rate_limited', '', self::seconds($wait, self::DEFAULT_WAIT)),
            $status >= 500                   => new HelpDeskError('api_unreachable', 'HTTP ' . $status, self::seconds($wait, self::RETRY_DELAY)),
            $status === 401                  => new HelpDeskError('api_unauthorized'),
            $status === 403                  => new HelpDeskError('api_forbidden'),
            $status === 404, $status < 400   => new HelpDeskError('api_not_found'),
            default                          => new HelpDeskError('api_refused', 'HTTP ' . $status),
        };
    }

    private static function transportError(\Throwable $e): HelpDeskError
    {
        // Adresse refusée par la liste GLPI_SERVERSIDE_URL_ALLOWLIST avant tout appel réseau : message du
        // cœur GLPI, traduit, qui cite l'adresse (jamais les identifiants, envoyés en en-tête ou en corps).
        if ($e->getCode() === Http::ERROR_URL_NOT_ALLOWED) {
            return new HelpDeskError('api_not_allowed', $e->getMessage());
        }
        // GLPI 12 : appel vers un réseau privé refusé (voir HelpDeskConnection).
        if (str_contains($e->getMessage(), 'is blocked for')) {
            return new HelpDeskError('api_private_network');
        }

        return new HelpDeskError('api_unreachable', '', self::RETRY_DELAY);
    }

    /** Durée en secondes d'un en-tête, une au moins ; `$default` si ce n'est pas un nombre. */
    private static function seconds(string $value, int $default): int
    {
        return is_numeric($value) ? (int) min(self::MAX_WAIT, max(1, ceil((float) $value))) : $default;
    }
}
