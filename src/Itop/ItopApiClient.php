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

namespace GlpiPlugin\Configurationglpiauto\Itop;

use GlpiPlugin\Configurationglpiauto\Compat\Http;

/**
 * Issue #617 : lecture des tickets, contacts et éléments de configuration d'iTop par son API
 * REST/JSON, en lecture seule : `core/get` est la seule opération envoyée. Le mot de passe ou le jeton
 * n'est jamais enregistré : il sert à cette lecture puis est oublié.
 *
 * Documentation officielle de Combodo :
 * - https://www.itophub.io/wiki/page?id=latest:advancedtopics:rest_json (adresse, paramètres
 *   d'authentification, codes d'erreur, core/get, pagination `limit` et `page`)
 * - versions de l'API (1.4 : pagination, iTop 2.5.2, 2.6.1, 2.7.0 et suivants) :
 *   https://github.com/Combodo/iTop/blob/3.2.2/core/restservices.class.inc.php
 * - attributs des classes : fichiers datamodel.*.xml de
 *   https://github.com/Combodo/iTop/tree/3.2.2/datamodels/2.x
 *
 * Les identifiants sont envoyés dans le corps de la requête (POST), jamais dans l'adresse. iTop répond
 * 200 même en cas de refus : c'est le champ `code` de la réponse qui compte.
 *
 * Le transport est injecté (testable sans réseau) ; par défaut Compat\Http::post(), qui passe par le
 * client HTTP de GLPI (proxy, adresses permises) et ne suit pas les redirections.
 */
final class ItopApiClient
{
    public const VERSION = '1.4';
    public const PATH = '/webservices/rest.php';
    public const PAGE_SIZE = 100;
    public const MAX_TICKETS = 5000;
    public const MAX_ASSETS = 1000;
    /** Nom de client générique, sans information sur l'instance ni sur la personne. */
    public const USER_AGENT = 'glpi-itop-import';

    /** Identifiants par requête sur les contacts. */
    private const IDS_PER_QUERY = 200;

    /** @var callable(string, array<string, string>, array<string, string>): string */
    private $transport;

    /**
     * @param array<string, string> $credentials auth_user et auth_pwd, ou auth_token
     * @param (callable(string, array<string, string>, array<string, string>): string)|null $transport
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter]
        private readonly array $credentials,
        ?callable $transport = null
    ) {
        $this->transport = $transport ?? static fn (string $url, array $fields, array $headers): string
            => Http::post($url, $fields, $headers, 60, ItopConnection::class);
    }

    /**
     * Paramètres d'authentification documentés : jeton (application ou personnel) s'il est donné, sinon
     * identifiant et mot de passe. Null si rien n'est complet.
     *
     * @return array<string, string>|null
     */
    public static function credentials(string $user, string $password, string $token): ?array
    {
        if ($token !== '') {
            return ['auth_token' => $token];
        }

        return $user !== '' && $password !== '' ? ['auth_user' => $user, 'auth_pwd' => $password] : null;
    }

    /**
     * @param array{opened_from?: string, opened_to?: string, updated_since?: string} $dates voir ItopQuery
     * @return array{issues: list<array<string, mixed>>, errors: list<array{line: int, message: string, detail: string}>,
     *     truncated: bool, assets: list<array<string, mixed>>, software: list<array<string, string>>}
     */
    public function fetch(array $dates, bool $withAssets): array
    {
        $result = ['issues' => [], 'errors' => [], 'truncated' => false, 'assets' => [], 'software' => []];
        $tickets = [];
        $missing = [];
        foreach (ItopMapper::TICKET_FIELDS as $class => $fields) {
            if (count($tickets) >= self::MAX_TICKETS) {
                $result['truncated'] = true;
                break;
            }
            try {
                $read = $this->readAll($class, ItopQuery::tickets($class, $dates), $fields, self::MAX_TICKETS - count($tickets));
            } catch (ItopApiError $e) {
                // La classe Incident n'existe que dans iTop installé avec la gestion ITIL.
                if ($e->getMessage() === 'api_unknown_class') {
                    $missing[] = self::error($e, $class);
                } else {
                    $result['errors'][] = self::error($e, $class);
                }
                continue;
            }
            $tickets = array_merge($tickets, $read['objects']);
            $result['errors'] = array_merge($result['errors'], $read['notes']);
            $result['truncated'] = $result['truncated'] || $read['truncated'];
        }
        if (count($missing) === count(ItopMapper::TICKET_FIELDS)) {
            $result['errors'] = $missing;
        }
        if ($tickets !== []) {
            $emails = $this->emails($tickets, $result['errors']);
            $result['issues'] = ItopMapper::tickets($tickets, $emails, $result['errors']);
        }
        if ($withAssets) {
            $this->fetchAssets($result);
        }

        return $result;
    }

    /**
     * @param array{issues: list<array<string, mixed>>, errors: list<array{line: int, message: string, detail: string}>,
     *     truncated: bool, assets: list<array<string, mixed>>, software: list<array<string, string>>} $result complété
     */
    private function fetchAssets(array &$result): void
    {
        foreach (ItopMapper::ASSET_FIELDS as $class => $fields) {
            try {
                $read = $this->readAll($class, 'SELECT ' . $class, $fields, self::MAX_ASSETS);
            } catch (ItopApiError $e) {
                $result['errors'][] = self::error($e, $class);
                continue;
            }
            $result['errors'] = array_merge($result['errors'], $read['notes']);
            if ($read['truncated']) {
                $result['errors'][] = ['line' => 0, 'message' => 'api_assets_truncated', 'detail' => $class];
            }
            foreach ($read['objects'] as $object) {
                if ($class === 'Software') {
                    $result['software'][] = ItopMapper::software($object);
                } else {
                    $result['assets'][] = ItopMapper::asset($object);
                }
            }
        }
    }

    /**
     * Adresses e-mail des demandeurs, des agents et des auteurs du journal, seuls contacts lus. Un
     * compte sans droit sur les contacts laisse importer les tickets : les personnes sont alors
     * reconnues par leur nom.
     *
     * @param list<array{class: string, key: string, fields: array<string, mixed>}> $tickets
     * @param list<array{line: int, message: string, detail: string}> $errors complété
     * @return array{ids: array<int, string>, names: array<string, string>}
     */
    private function emails(array $tickets, array &$errors): array
    {
        $emails = ['ids' => [], 'names' => []];
        $people = ItopMapper::people($tickets);
        $queries = array_merge(
            array_map(ItopQuery::persons(...), array_chunk($people['persons'], self::IDS_PER_QUERY)),
            array_map(ItopQuery::personsOfUsers(...), array_chunk($people['users'], self::IDS_PER_QUERY))
        );
        foreach ($queries as $query) {
            try {
                $read = $this->readAll('Person', $query, ['friendlyname', 'email'], self::IDS_PER_QUERY);
            } catch (ItopApiError $e) {
                $errors[] = ['line' => 0, 'message' => 'contacts_unreadable', 'detail' => $e->detail];
                break;
            }
            foreach ($read['objects'] as $person) {
                $email = ItopMapper::text($person['fields']['email'] ?? '');
                $name = ItopMapper::text($person['fields']['friendlyname'] ?? '');
                $emails['ids'][(int) $person['key']] = $email;
                // Deux personnes du même nom : l'adresse ne désigne plus personne.
                $emails['names'][$name] = ($emails['names'][$name] ?? $email) === $email ? $email : '';
            }
        }

        return $emails;
    }

    /**
     * Tous les objets d'une requête, page par page, jusqu'à `$max`.
     *
     * @param list<string> $fields
     * @return array{objects: list<array{class: string, key: string, fields: array<string, mixed>}>, truncated: bool,
     *     notes: list<array{line: int, message: string, detail: string}>}
     */
    private function readAll(string $class, string $oql, array $fields, int $max): array
    {
        $objects = [];
        $notes = [];
        $page = 1;
        $found = 0;
        $size = 0;
        while (count($objects) < $max) {
            try {
                $answer = $this->get($class, $oql, $fields, $page);
            } catch (ItopApiError $e) {
                // Attribut retiré du modèle de données de cet iTop : lecture reprise sans lui.
                if ($e->getMessage() !== 'api_unknown_field' || !in_array($e->detail, $fields, true) || count($fields) === 1) {
                    throw $e;
                }
                $notes[] = ['line' => 0, 'message' => 'api_unknown_field', 'detail' => $class . '.' . $e->detail];
                $fields = array_values(array_diff($fields, [$e->detail]));
                continue;
            }
            $found = $answer['found'];
            $size = count($answer['objects']);
            foreach ($answer['objects'] as $object) {
                $objects[$object['class'] . '::' . $object['key']] = $object;
            }
            if ($size < self::PAGE_SIZE) {
                break;
            }
            $page++;
        }
        $truncated = $size === self::PAGE_SIZE && $found > count($objects) || count($objects) > $max;
        if (!$truncated && count($objects) < $found) {
            // Des objets ont changé de page pendant la lecture.
            $notes[] = ['line' => 0, 'message' => 'api_incomplete', 'detail' => $class];
        }

        return ['objects' => array_slice(array_values($objects), 0, max(0, $max)), 'truncated' => $truncated, 'notes' => $notes];
    }

    /**
     * Une page de `core/get`.
     *
     * @param list<string> $fields
     * @return array{objects: list<array{class: string, key: string, fields: array<string, mixed>}>, found: int}
     */
    private function get(string $class, string $oql, array $fields, int $page): array
    {
        $body = [
            'version'   => self::VERSION,
            'json_data' => (string) json_encode([
                'operation'     => 'core/get',
                'class'         => $class,
                'key'           => $oql,
                'output_fields' => implode(',', $fields),
                'limit'         => self::PAGE_SIZE,
                'page'          => $page,
            ]),
        ];
        try {
            $answer = json_decode(
                ($this->transport)($this->baseUrl . self::PATH, $body + $this->credentials, ['User-Agent' => self::USER_AGENT]),
                true
            );
        } catch (\Throwable $e) {
            throw self::transportError($e);
        }
        if (!is_array($answer) || !is_int($answer['code'] ?? null)) {
            throw new ItopApiError('api_unexpected');
        }
        $message = ItopMapper::text($answer['message'] ?? '');
        if ($answer['code'] !== 0) {
            throw $this->refusal($answer['code'], $message);
        }
        $objects = [];
        foreach (is_array($answer['objects'] ?? null) ? $answer['objects'] : [] as $object) {
            if (is_array($object) && is_array($object['fields'] ?? null)) {
                $objects[] = [
                    'class'  => ItopMapper::text($object['class'] ?? $class),
                    'key'    => ItopMapper::text($object['key'] ?? ''),
                    'fields' => $object['fields'],
                ];
            }
        }

        return [
            'objects' => $objects,
            'found'   => preg_match('/Found: (\d+)/', $message, $match) === 1 ? (int) $match[1] : count($objects),
        ];
    }

    /** Refus rendu par iTop (codes de RestResult, voir la documentation), sans les identifiants envoyés. */
    private function refusal(int $code, string $message): ItopApiError
    {
        if (preg_match('/invalid attribute code \'(\w+)\'/', $message, $match) === 1) {
            return new ItopApiError('api_unknown_field', $match[1]);
        }
        if (str_contains($message, 'is not a valid class')) {
            return new ItopApiError('api_unknown_class', $message);
        }
        $detail = mb_strimwidth(str_replace(array_values($this->credentials), '***', $message), 0, 300, '...');

        return new ItopApiError(match ($code) {
            1, 5, 6 => 'api_unauthorized',
            10      => 'api_version',
            default => 'api_refused',
        }, $detail);
    }

    private static function transportError(\Throwable $e): ItopApiError
    {
        $message = $e->getMessage();
        // Adresse refusée par la liste GLPI_SERVERSIDE_URL_ALLOWLIST avant tout appel réseau : message du
        // cœur GLPI, traduit, qui cite l'adresse (jamais les identifiants).
        if ($e->getCode() === Http::ERROR_URL_NOT_ALLOWED) {
            return new ItopApiError('api_not_allowed', $message);
        }
        // GLPI 12 : appel vers un réseau privé refusé (voir ItopConnection).
        if (str_contains($message, 'is blocked for')) {
            return new ItopApiError('api_private_network');
        }
        if (preg_match('/\b(401|403)\b/', $message) === 1) {
            return new ItopApiError('api_unauthorized');
        }

        return new ItopApiError(preg_match('/\b(30\d|404)\b/', $message) === 1 ? 'api_not_found' : 'api_unreachable');
    }

    /** @return array{line: int, message: string, detail: string} */
    private static function error(ItopApiError $e, string $class): array
    {
        return ['line' => 0, 'message' => $e->getMessage(), 'detail' => $e->detail !== '' ? $class . ' : ' . $e->detail : $class];
    }
}
