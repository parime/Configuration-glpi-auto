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

namespace GlpiPlugin\Configurationglpiauto\Audit;

use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomCheckRules;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomChecks;
use GlpiPlugin\Configurationglpiauto\Audit\Health\QueueHealth;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedRules;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\InstanceEnvironment;

/**
 * Issue #466 : poids, libellés et applicabilité des contrôles de l'audit, pour la note de
 * durcissement et la comparaison entre deux audits (voir HardeningScore).
 */
final class AuditControlCatalog
{
    public const WEIGHT_SECURITY   = 3;
    public const WEIGHT_OPERATIONS = 2;
    public const WEIGHT_DATA       = 1;

    /**
     * Poids des contrôles qui ne valent pas 1 (qualité des données).
     */
    private const WEIGHTS = [
        'default_credentials_still_active' => self::WEIGHT_SECURITY,
        'weak_password_policy'             => self::WEIGHT_SECURITY,
        'privileged_accounts_without_2fa'  => self::WEIGHT_SECURITY,
        'privileged_accounts_review'       => self::WEIGHT_SECURITY,
        'session_security'                 => self::WEIGHT_SECURITY,
        'end_of_life'                      => self::WEIGHT_SECURITY,
        'software_versions'                => self::WEIGHT_SECURITY,
        'failed_logins'                    => self::WEIGHT_SECURITY,
        'antivirus'                        => self::WEIGHT_SECURITY,
        'instance_exposure'                => self::WEIGHT_SECURITY,
        'web_exposure'                     => self::WEIGHT_SECURITY,
        'api_access'                       => self::WEIGHT_SECURITY,
        'cron_health'                      => self::WEIGHT_OPERATIONS,
        'notification_queue'               => self::WEIGHT_OPERATIONS,
        'database_state'                   => self::WEIGHT_OPERATIONS,
        'notifications_disabled'           => self::WEIGHT_OPERATIONS,
        'default_admin_email'              => self::WEIGHT_OPERATIONS,
        'ghost_assets'                     => self::WEIGHT_OPERATIONS,
        'warranty_expiring'                => self::WEIGHT_OPERATIONS,
        'network_consistency'              => self::WEIGHT_OPERATIONS,
        'mail_collectors'                  => self::WEIGHT_OPERATIONS,
        'blueprint_drift'                  => self::WEIGHT_OPERATIONS,
        'non_production_instance'          => self::WEIGHT_OPERATIONS,
    ];

    public static function weight(string $key): int
    {
        // Issue #614 : poids choisi par l'administrateur pour un contrôle personnalisé.
        if (CustomCheckRules::isKey($key)) {
            return CustomChecks::weight($key);
        }

        return self::WEIGHTS[$key] ?? self::WEIGHT_DATA;
    }

    /**
     * @param list<string> $keys
     * @return array<string, int>
     */
    public static function weights(array $keys): array
    {
        $weights = [];
        foreach ($keys as $key) {
            $weights[$key] = self::weight($key);
        }

        return $weights;
    }

    public static function label(string $key): string
    {
        if (CustomCheckRules::isKey($key)) {
            return CustomChecks::label($key);
        }
        $labels = [
            'notifications_disabled'           => __('Notifications activées', 'configurationglpiauto'),
            'entities_without_address'         => __('Adresse des entités', 'configurationglpiauto'),
            'default_admin_email'              => __('Adresse e-mail de l\'administrateur', 'configurationglpiauto'),
            'no_states_configured'             => __('Statuts des éléments définis', 'configurationglpiauto'),
            'missing_recommended_states'       => __('Statuts recommandés présents', 'configurationglpiauto'),
            'duplicate_dropdowns'              => __('Intitulés en double', 'configurationglpiauto'),
            'duplicate_software'               => __('Logiciels en double', 'configurationglpiauto'),
            'ghost_assets'                     => __('Matériel qui ne remonte plus', 'configurationglpiauto'),
            'warranty_expiring'                => __('Garanties expirées ou proches', 'configurationglpiauto'),
            'end_of_life'                      => __('Fin de support des systèmes et du matériel', 'configurationglpiauto'),
            'incomplete_assets'                => __('Fiches de matériel incomplètes', 'configurationglpiauto'),
            'network_consistency'              => __('Cohérence du réseau', 'configurationglpiauto'),
            'uncategorized_software'           => __('Logiciels sans catégorie', 'configurationglpiauto'),
            'no_active_calendar'               => __('Calendrier actif', 'configurationglpiauto'),
            'no_sla_configured'                => __('SLA définis', 'configurationglpiauto'),
            'no_ticket_categories_configured'  => __('Catégories de tickets définies', 'configurationglpiauto'),
            'default_credentials_still_active' => __('Comptes par défaut neutralisés', 'configurationglpiauto'),
            'weak_password_policy'             => __('Politique de mots de passe', 'configurationglpiauto'),
            'privileged_accounts_without_2fa'  => __('Double authentification des comptes à privilèges', 'configurationglpiauto'),
            'privileged_accounts_review'       => __('Revue des comptes à privilèges', 'configurationglpiauto'),
            'session_security'                 => __('Sessions et ré-authentification (GLPI 12)', 'configurationglpiauto'),
            'dictionary_rules'                 => __('Dictionnaires d\'inventaire', 'configurationglpiauto'),
            'mail_collectors'                  => __('Collecteurs de messagerie', 'configurationglpiauto'),
            'blueprint_drift'                  => __('Conformité au dernier Blueprint appliqué', 'configurationglpiauto'),
            'software_versions'                => __('Versions de GLPI et des plugins', 'configurationglpiauto'),
            'failed_logins'                    => __('Essais de connexion échoués', 'configurationglpiauto'),
            'non_production_instance'          => __('Instance hors production isolée', 'configurationglpiauto'),
            'antivirus'                        => __('Analyse antivirus des documents', 'configurationglpiauto'),
            'instance_exposure'                => __('Exposition de l\'instance : réglages', 'configurationglpiauto'),
            'web_exposure'                     => __('Exposition de l\'instance : dossiers servis par le web', 'configurationglpiauto'),
            'api_access'                       => __('Accès par API', 'configurationglpiauto'),
            'cron_health'                      => __('Actions automatiques', 'configurationglpiauto'),
            'notification_queue'               => __('File des notifications', 'configurationglpiauto'),
            'database_state'                   => __('État de la base de données', 'configurationglpiauto'),
            'database_retention'               => __('Conservation des journaux et taille de la base', 'configurationglpiauto'),
            'unused_configuration'             => __('Configuration inutilisée', 'configurationglpiauto'),
        ];

        return $labels[$key] ?? $key;
    }

    /**
     * Contrôles désactivés dans les réglages du plugin (délai à 0, contrôle non activé) ou sans
     * objet sur la version de GLPI installée (issue #470 : sessions propres à GLPI 12) : ils sont
     * exclus de la note au lieu de la gonfler par une absence de constat.
     *
     * @param array<string, mixed> $configFields
     * @return list<string>
     */
    public static function notApplicable(array $configFields, bool $sessionTracking = true): array
    {
        $keys = [];
        if ((int) ($configFields['audit_ghost_days'] ?? 30) === 0) {
            $keys[] = 'ghost_assets';
        }
        if ((int) ($configFields['audit_warranty_days'] ?? 30) === 0) {
            $keys[] = 'warranty_expiring';
        }
        if (array_key_exists('audit_eol_enabled', $configFields) && empty($configFields['audit_eol_enabled'])) {
            $keys[] = 'end_of_life';
        }
        if ((int) ($configFields['audit_versions_gap'] ?? SoftwareVersions::DEFAULT_GAP) === 0) {
            $keys[] = 'software_versions';
        }
        // Issue #616 : période regardée à 0.
        if ((int) ($configFields['audit_unused_months'] ?? UnusedRules::DEFAULT_MONTHS) === 0) {
            $keys[] = 'unused_configuration';
        }
        if (!$sessionTracking) {
            $keys[] = 'session_security';
        }
        // Issue #606 : requêtes vers la propre adresse de GLPI désactivées.
        if (array_key_exists('audit_exposure_http', $configFields) && empty($configFields['audit_exposure_http'])) {
            $keys[] = 'web_exposure';
        }
        // Issue #581 : contrôles de l'instance hors production sans objet en production ; hors
        // production, des notifications désactivées sont l'état voulu, pas un défaut.
        if (array_key_exists('instance_environment', $configFields)) {
            $keys[] = InstanceEnvironment::isProduction(InstanceEnvironment::settings($configFields))
                ? 'non_production_instance'
                : 'notifications_disabled';
        }

        return $keys;
    }

    /**
     * Exécute l'audit (lecture seule) et calcule la note globale et par domaine.
     *
     * @return array{
     *     score: ?int,
     *     level: string,
     *     statuses: array<string, string>,
     *     domains: list<array{domain: string, score: int, controls: int, level: string}>,
     *     applicable: int,
     *     not_applicable: list<string>,
     *     unverifiable: list<string>,
     *     findings: list<AuditFinding>
     * }
     */
    public static function evaluate(): array
    {
        $keys    = [];
        $domains = [];
        foreach (AuditService::checks() as $check) {
            $keys[] = $check->getKey();
            $domains[$check->getKey()] = $check->getDomain();
        }

        $findings      = AuditService::runAll();
        $notApplicable = self::notApplicable(Config::getConfig()->fields, SessionSecurity::isAvailable());
        // Issue #605 : sans envoi par e-mail, la file des notifications n'a pas à se vider.
        if (!QueueHealth::isActive()) {
            $notApplicable[] = 'notification_queue';
        }
        $statuses      = HardeningScore::statuses($keys, $findings, $notApplicable);
        $weights       = self::weights($keys);
        $score         = HardeningScore::score($statuses, $weights);
        $unverifiable  = array_keys($statuses, HardeningScore::STATUS_UNVERIFIABLE, true);

        return [
            'score'          => $score,
            'level'          => HardeningScore::level($score),
            'statuses'       => $statuses,
            'domains'        => array_map(
                static fn (array $d): array => $d + ['level' => HardeningScore::level($d['score'])],
                HardeningScore::byDomain($statuses, $weights, $domains)
            ),
            'applicable'     => count($keys) - count(array_intersect($notApplicable, $keys)) - count($unverifiable),
            'not_applicable' => array_values(array_map(self::label(...), array_intersect($notApplicable, $keys))),
            'unverifiable'   => array_map(self::label(...), $unverifiable),
            'findings'       => $findings,
        ];
    }
}
