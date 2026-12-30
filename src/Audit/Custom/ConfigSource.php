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

namespace GlpiPlugin\Configurationglpiauto\Audit\Custom;

/**
 * Issue #614 : valeurs de la configuration générale de GLPI utilisables par un contrôle
 * personnalisé. Liste fermée de réglages numériques, choisis un par un : un mot de passe, une clé,
 * un jeton, un identifiant de connexion ou une adresse n'y figure pas, donc n'est jamais proposé, lu
 * ni affiché. Une valeur qui n'est pas un nombre entier n'est pas non plus affichée.
 */
final class ConfigSource
{
    /** Réglages en nombre (durée, longueur, taille) ; les autres valent 1 (oui) ou 0 (non). */
    private const NUMBERS = [
        'password_min_length', 'password_expiration_delay', 'non_reusable_passwords_count', 'login_remember_time',
        'event_loglevel', 'document_max_size',
    ];

    public const KEYS = [
        'password_min_length', 'password_need_number', 'password_need_letter', 'password_need_caps',
        'password_need_symbol', 'password_expiration_delay', 'non_reusable_passwords_count', '2fa_enforced',
        'login_remember_time', 'enable_api', 'enable_api_login_credentials', 'enable_hlapi', 'use_notifications',
        'notifications_mailing', 'smtp_check_certificate', 'use_public_faq', 'use_anonymous_helpdesk',
        'use_anonymous_followups', 'allow_unauthenticated_uploads', 'is_users_auto_add', 'event_loglevel',
        'use_log_in_files', 'document_max_size', 'maintenance_mode',
    ];

    public static function isAllowed(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    public static function isNumber(string $key): bool
    {
        return in_array($key, self::NUMBERS, true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'password_min_length'           => __('Mots de passe : longueur minimale', 'configurationglpiauto'),
            'password_need_number'          => __('Mots de passe : chiffre obligatoire', 'configurationglpiauto'),
            'password_need_letter'          => __('Mots de passe : lettre minuscule obligatoire', 'configurationglpiauto'),
            'password_need_caps'            => __('Mots de passe : lettre majuscule obligatoire', 'configurationglpiauto'),
            'password_need_symbol'          => __('Mots de passe : symbole obligatoire', 'configurationglpiauto'),
            'password_expiration_delay'     => __('Mots de passe : expiration (jours, -1 = jamais)', 'configurationglpiauto'),
            'non_reusable_passwords_count'  => __('Mots de passe : nombre d\'anciens mots de passe refusés', 'configurationglpiauto'),
            '2fa_enforced'                  => __('Double authentification imposée à tous', 'configurationglpiauto'),
            'login_remember_time'           => __('Durée de « Se souvenir de moi » (secondes)', 'configurationglpiauto'),
            'enable_api'                    => __('API REST historique activée', 'configurationglpiauto'),
            'enable_api_login_credentials'  => __('Connexion à l\'API par mot de passe acceptée', 'configurationglpiauto'),
            'enable_hlapi'                  => __('API v2 activée', 'configurationglpiauto'),
            'use_notifications'             => __('Notifications activées', 'configurationglpiauto'),
            'notifications_mailing'         => __('Notifications par e-mail activées', 'configurationglpiauto'),
            'smtp_check_certificate'        => __('Certificat du serveur d\'envoi des e-mails vérifié', 'configurationglpiauto'),
            'use_public_faq'                => __('FAQ ouverte sans connexion', 'configurationglpiauto'),
            'use_anonymous_helpdesk'        => __('Création de tickets sans connexion', 'configurationglpiauto'),
            'use_anonymous_followups'       => __('Suivis de tickets sans connexion', 'configurationglpiauto'),
            'allow_unauthenticated_uploads' => __('Dépôt de fichiers sans connexion', 'configurationglpiauto'),
            'is_users_auto_add'             => __('Comptes créés automatiquement à la première connexion', 'configurationglpiauto'),
            'event_loglevel'                => __('Niveau du journal des événements (1 à 5)', 'configurationglpiauto'),
            'use_log_in_files'              => __('Journaux écrits dans des fichiers', 'configurationglpiauto'),
            'document_max_size'             => __('Taille maximale d\'un document (Mio)', 'configurationglpiauto'),
            'maintenance_mode'              => __('Mode maintenance activé', 'configurationglpiauto'),
        ];
    }

    /** Valeur lue en base ; null si la clé n'est pas admise, absente, ou si ce n'est pas un nombre entier. */
    public static function read(string $key): ?int
    {
        if (!self::isAllowed($key)) {
            return null;
        }
        $value = \Config::getConfigurationValues('core', [$key])[$key] ?? null;

        return is_scalar($value) && preg_match('/^-?\d{1,10}$/', (string) $value) === 1 ? (int) $value : null;
    }
}
