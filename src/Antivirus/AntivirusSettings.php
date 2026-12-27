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

namespace GlpiPlugin\Configurationglpiauto\Antivirus;

use Config as CoreConfig;

/**
 * Issue #580 : réglages de l'analyse antivirus des documents. Rangés dans la configuration de GLPI
 * (contexte « plugin:configurationglpiauto ») et non dans la table de configuration du plugin : ils
 * décrivent ce serveur (adresse du démon clamd), pas une configuration de GLPI qu'un Blueprint
 * devrait reproduire sur une autre instance.
 *
 * Désactivée par défaut. Quand clamd ne répond pas, le document est accepté et l'incident noté,
 * sauf si l'administrateur choisit de refuser : activer l'analyse ne doit jamais bloquer les dépôts
 * par surprise.
 */
final class AntivirusSettings
{
    public const CONTEXT = 'plugin:configurationglpiauto';

    public const ON_ERROR_ACCEPT = 'accept';
    public const ON_ERROR_REFUSE = 'refuse';

    public const DEFAULT_ADDRESS = 'tcp://127.0.0.1:3310';
    public const DEFAULT_TIMEOUT = 10;
    public const MIN_TIMEOUT = 1;
    public const MAX_TIMEOUT = 120;

    /** Clés enregistrées dans glpi_configs (contexte CONTEXT). */
    public const KEYS = ['antivirus_enabled', 'antivirus_address', 'antivirus_timeout', 'antivirus_on_error', 'antivirus_notify'];

    /**
     * @return array{enabled: bool, address: string, timeout: int, on_error: string, notify: bool}
     */
    public static function defaults(): array
    {
        return [
            'enabled'  => false,
            'address'  => self::DEFAULT_ADDRESS,
            'timeout'  => self::DEFAULT_TIMEOUT,
            'on_error' => self::ON_ERROR_ACCEPT,
            'notify'   => false,
        ];
    }

    /**
     * Valeurs enregistrées (clés KEYS) rendues sûres : adresse invalide remplacée par la valeur par
     * défaut, délai borné, comportement inconnu remplacé par « accepter ».
     *
     * @param array<string, mixed> $raw
     * @return array{enabled: bool, address: string, timeout: int, on_error: string, notify: bool}
     */
    public static function normalize(array $raw): array
    {
        $timeout = filter_var($raw['antivirus_timeout'] ?? null, FILTER_VALIDATE_INT);

        return [
            'enabled'  => !empty($raw['antivirus_enabled']),
            'address'  => self::normalizeAddress((string) ($raw['antivirus_address'] ?? '')) ?? self::DEFAULT_ADDRESS,
            'timeout'  => $timeout === false ? self::DEFAULT_TIMEOUT : max(self::MIN_TIMEOUT, min(self::MAX_TIMEOUT, $timeout)),
            'on_error' => ($raw['antivirus_on_error'] ?? '') === self::ON_ERROR_REFUSE ? self::ON_ERROR_REFUSE : self::ON_ERROR_ACCEPT,
            'notify'   => !empty($raw['antivirus_notify']),
        ];
    }

    /**
     * Adresse du démon : « tcp://hôte:port », « hôte:port » (TCP), « unix:///chemin/clamd.sock » ou
     * « /chemin/clamd.sock » (socket Unix). Null si elle ne correspond à aucune de ces formes : aucun
     * autre protocole n'est ouvert.
     */
    public static function normalizeAddress(string $address): ?string
    {
        $address = trim($address);
        if ($address === '' || preg_match('/[\s\x00-\x1f]/', $address) === 1) {
            return null;
        }
        if (str_starts_with($address, '/')) {
            $address = 'unix://' . $address;
        } elseif (!str_contains($address, '://')) {
            $address = 'tcp://' . $address;
        }
        if (preg_match('#^unix:///[^\x00]+$#', $address) === 1) {
            return str_contains($address, '/../') ? null : $address;
        }
        if (preg_match('#^tcp://(\[[0-9a-fA-F:.]+\]|[A-Za-z0-9.-]+):(\d{1,5})$#', $address, $match) !== 1) {
            return null;
        }
        $port = (int) $match[2];

        return $port >= 1 && $port <= 65535 ? 'tcp://' . $match[1] . ':' . $port : null;
    }

    /**
     * Le document doit-il être accepté ? Un fichier infecté est toujours refusé ; une analyse
     * impossible suit le réglage.
     */
    public static function accepts(ScanResult $result, string $onError): bool
    {
        return match ($result->status) {
            ScanResult::CLEAN    => true,
            ScanResult::INFECTED => false,
            default              => $onError !== self::ON_ERROR_REFUSE,
        };
    }

    /**
     * @return array{enabled: bool, address: string, timeout: int, on_error: string, notify: bool}
     */
    public static function get(): array
    {
        return self::normalize(CoreConfig::getConfigurationValues(self::CONTEXT, self::KEYS));
    }

    /**
     * @param array<string, mixed> $post
     * @return array{enabled: bool, address: string, timeout: int, on_error: string, notify: bool}
     */
    public static function store(array $post): array
    {
        $settings = self::normalize($post);
        CoreConfig::setConfigurationValues(self::CONTEXT, [
            'antivirus_enabled'  => $settings['enabled'] ? 1 : 0,
            'antivirus_address'  => $settings['address'],
            'antivirus_timeout'  => $settings['timeout'],
            'antivirus_on_error' => $settings['on_error'],
            'antivirus_notify'   => $settings['notify'] ? 1 : 0,
        ]);

        return $settings;
    }

    public static function uninstall(): void
    {
        CoreConfig::deleteConfigurationValues(self::CONTEXT, self::KEYS);
    }

    /**
     * @param array{address: string, timeout: int} $settings
     */
    public static function client(array $settings): ClamdClient
    {
        return new ClamdClient($settings['address'], $settings['timeout']);
    }
}
