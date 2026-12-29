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

namespace GlpiPlugin\Configurationglpiauto\Audit\Api;

use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;

/**
 * Issue #612 : règles du contrôle « Accès par API ». Calcul pur, sans GLPI ni base de données,
 * testable seul : ApiAccess lit l'état réel.
 *
 * Aucun jeton n'entre ici : seulement « le client a un jeton », oui ou non. Ce que GLPI n'enregistre
 * pas (dernière utilisation d'un client sans historique) est « non vérifiable », jamais deviné.
 *
 * @phpstan-type Client array{id: int, name: string, ipv4_start: ?int, ipv4_end: ?int, ipv6: ?string, has_token: bool, logged: bool, last_change: ?string, last_call: ?string}
 * @phpstan-type OauthClientRow array{id: int, name: string, scopes: list<string>, grants: list<string>, restricted: bool, last_token: ?string}
 */
final class ApiAccessRules
{
    /** Contrôle sans objet : API désactivée, absente de cette version, ou délai réglé à 0. */
    public const STATUS_NOT_APPLICABLE = 'na';

    public const DEFAULT_DAYS = 90;
    public const MAX_DAYS     = 3650;

    /** Portées qui donnent accès aux données de GLPI (les autres : courriel, identité, inventaire, état). */
    public const EXTENDED_SCOPES = ['api', 'graphql'];

    /** Une plage d'au moins la moitié des adresses IPv4 ne filtre rien. */
    private const OPEN_RANGE = 2 ** 31 - 1;

    private const RANK = [
        ExposureRules::STATUS_OK       => 0,
        ExposureRules::STATUS_INFO     => 1,
        ExposureRules::STATUS_WARNING  => 2,
        ExposureRules::STATUS_CRITICAL => 3,
    ];

    /** Délai sans utilisation, en jours ; 0 = utilisation non contrôlée. */
    public static function days(mixed $value): int
    {
        return is_numeric($value) ? max(0, min(self::MAX_DAYS, (int) $value)) : self::DEFAULT_DAYS;
    }

    /**
     * Même règle que le cœur (Glpi\Api\API::initApi) : sans début de plage, toute adresse IPv4 passe.
     *
     * @param Client $client
     */
    public static function isIpv4Open(array $client): bool
    {
        if ($client['ipv4_start'] === null) {
            return true;
        }

        return $client['ipv4_end'] !== null && $client['ipv4_end'] - $client['ipv4_start'] >= self::OPEN_RANGE;
    }

    /**
     * Même règle que le cœur : sans adresse IPv6 enregistrée, tout appel en IPv6 passe, même si une
     * plage IPv4 est remplie.
     *
     * @param Client $client
     */
    public static function isIpv6Open(array $client): bool
    {
        return $client['ipv6'] === null;
    }

    /**
     * Client joignable depuis le serveur lui-même seulement (client fourni avec GLPI).
     *
     * @param Client $client
     */
    public static function isLoopbackOnly(array $client): bool
    {
        return in_array($client['ipv6'], ['', '::1'], true)
            && $client['ipv4_start'] !== null
            && $client['ipv4_end'] !== null
            && $client['ipv4_start'] >= ip2long('127.0.0.0')
            && $client['ipv4_end'] <= ip2long('127.255.255.255');
    }

    /** @param Client $client */
    public static function addressStatus(array $client): string
    {
        if (self::isIpv4Open($client)) {
            return $client['has_token'] ? ExposureRules::STATUS_WARNING : ExposureRules::STATUS_CRITICAL;
        }
        if (self::isIpv6Open($client)) {
            return $client['has_token'] ? ExposureRules::STATUS_INFO : ExposureRules::STATUS_WARNING;
        }

        return ExposureRules::STATUS_OK;
    }

    /** @param Client $client */
    public static function tokenStatus(array $client): string
    {
        if ($client['has_token']) {
            return ExposureRules::STATUS_OK;
        }

        return self::isLoopbackOnly($client) ? ExposureRules::STATUS_INFO : ExposureRules::STATUS_WARNING;
    }

    /**
     * Portée étendue ouverte à toutes les adresses, ou échange direct d'un mot de passe.
     *
     * @param OauthClientRow $client
     */
    public static function oauthStatus(array $client): string
    {
        $extended = array_intersect(self::EXTENDED_SCOPES, $client['scopes']) !== [];
        if (in_array('password', $client['grants'], true) || ($extended && !$client['restricted'])) {
            return ExposureRules::STATUS_WARNING;
        }

        return $extended ? ExposureRules::STATUS_INFO : ExposureRules::STATUS_OK;
    }

    /** @param list<string> $statuses */
    public static function worst(array $statuses): string
    {
        $worst = ExposureRules::STATUS_OK;
        foreach ($statuses as $status) {
            if ((self::RANK[$status] ?? 0) > self::RANK[$worst]) {
                $worst = $status;
            }
        }

        return $worst;
    }

    /**
     * Utilisation de l'API historique. « Inutilisée » demande une preuve pour chaque client.
     *
     * @param list<Client> $clients clients actifs
     * @param int          $historyMonths durée de conservation de l'historique (réglage purge_all de GLPI)
     */
    public static function legacyUsage(array $clients, int $days, int $historyMonths, int $now): string
    {
        if ($clients === []) {
            return ExposureRules::STATUS_WARNING;
        }
        if ($days === 0) {
            return self::STATUS_NOT_APPLICABLE;
        }
        $allIdle = true;
        foreach ($clients as $client) {
            if (self::isRecent($client['last_call'], $days, $now)) {
                return ExposureRules::STATUS_OK;
            }
            $allIdle = $allIdle && self::isIdle($client, $days, $historyMonths, $now);
        }

        return $allIdle ? ExposureRules::STATUS_WARNING : ExposureRules::STATUS_UNVERIFIABLE;
    }

    /**
     * Preuve qu'un client n'a pas servi depuis N jours : ses appels vont dans l'historique de GLPI,
     * sa fiche n'a pas changé depuis (le réglage de journalisation non plus) et l'historique est
     * gardé au moins aussi longtemps.
     *
     * @param Client $client
     */
    public static function isIdle(array $client, int $days, int $historyMonths, int $now): bool
    {
        return $days > 0
            && $client['logged']
            && $client['last_change'] !== null
            && !self::isRecent($client['last_change'], $days, $now)
            && !self::isRecent($client['last_call'], $days, $now)
            && ($historyMonths === 0 || $historyMonths * 28 >= $days);
    }

    /**
     * Client qui n'a jamais servi depuis son dernier changement : le seul cas où le désactiver ne
     * laisse aucun doute. Exige un historique jamais purgé.
     *
     * @param Client $client
     */
    public static function isNeverUsed(array $client, int $days, int $historyMonths, int $now): bool
    {
        return $client['last_call'] === null && $historyMonths === 0 && self::isIdle($client, $days, $historyMonths, $now);
    }

    /**
     * Utilisation d'un client OAuth. GLPI supprime tous les jetons expirés chaque fois qu'il en crée
     * un : si un jeton expiré est encore là, aucun client n'en a obtenu depuis son expiration.
     *
     * @param OauthClientRow $client
     * @param ?string     $quietSince expiration du plus ancien jeton encore enregistré, si elle est passée
     */
    public static function oauthUsage(array $client, ?string $quietSince, int $days, int $now): string
    {
        if (self::isRecent($client['last_token'], $days, $now)) {
            return ExposureRules::STATUS_OK;
        }

        return $quietSince !== null && !self::isRecent($quietSince, $days, $now)
            ? ExposureRules::STATUS_WARNING
            : ExposureRules::STATUS_UNVERIFIABLE;
    }

    private static function isRecent(?string $date, int $days, int $now): bool
    {
        $time = $date === null ? false : strtotime($date);

        return $time !== false && $time >= $now - $days * 86400;
    }
}
