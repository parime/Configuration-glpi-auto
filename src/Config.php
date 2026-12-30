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

namespace GlpiPlugin\Configurationglpiauto;

use CommonDBTM;
use GlpiPlugin\Configurationglpiauto\Audit\Api\ApiAccessRules;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomCheckRules;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseReport;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseRules;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedRules;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedTypes;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialSets;

/**
 * Plugin-wide settings screen (Configuration > Plugins > wrench icon), a single row (id=1). For
 * now this only holds the entity-structure choice that will drive the future entity-creation
 * wizard (ROADMAP "Assistant de création des entités") : it does not create any Entity yet, it
 * only records the shape the wizard will build later and lets the admin preview it live.
 */
class Config extends Compat\Base\ConfigBase
{
    public const RIGHTNAME = Profile::RIGHT_CONFIG;

    public const MODE_MONO = 'mono';

    public const MODE_MULTI_SAME_COMPANY = 'multi_same_company';

    public const MODE_MULTI_MSP = 'multi_msp';

    public const MAX_LEVELS = 5;

    // GLPI's own priority scale (CommonITILObject::getPriorityName()): 6=Majeure down to
    // 1=Très basse, computed per ticket from the instance-wide urgency×impact matrix. Highest
    // first since that's also natural display order.
    public const PRIORITY_LEVELS = [6, 5, 4, 3, 2, 1];

    public const SINGLETON_ID = 1;

    // Stable keys for the 11 top-level category branches (CategoryBuilder::CATEGORIES): used to
    // validate category_branches against a whitelist, same role PRIORITY_LEVELS plays for tiers.
    public const CATEGORY_BRANCH_KEYS = [
        'it', 'batiment', 'flotte', 'rh', 'achats', 'securite',
        'services_generaux', 'administratif', 'communication', 'qualite', 'maintenance',
    ];

    // The 8 profiles GLPI 11 ships out of the box (confirmed on a fresh install): used to
    // validate ldap_rights_profile against a whitelist rather than trusting free text that could
    // reference a profile that doesn't exist (RuleRightBuilder would then have nothing to assign).
    public const NATIVE_PROFILE_NAMES = [
        'Super-Admin', 'Admin', 'Supervisor', 'Technician', 'Hotliner', 'Observer', 'Self-Service', 'Read-Only',
    ];

    // The 18 palette keys GLPI 11 ships out of the box (Glpi\UI\ThemeManager::getCoreThemes()) -
    // same whitelist role as NATIVE_PROFILE_NAMES above, kept here rather than re-querying
    // ThemeManager on every prepareInput() call for a fixed, rarely-changing list.
    public const NATIVE_PALETTE_KEYS = [
        'aerialgreen', 'auror', 'auror_dark', 'automn', 'classic', 'clockworkorange', 'dark',
        'darker', 'flood', 'greenflat', 'hipster', 'icecream', 'lightblue', 'midnight',
        'premiumred', 'purplehaze', 'teclib', 'vintage',
    ];

    // Starting point for a fresh sla_tiers table, editable by the admin afterward: same
    // philosophy as the plugin's other defaults (e.g. the old flat 4h/48h).
    private const DEFAULT_SLA_TIERS = [
        '6' => ['tto_hours' => 1, 'ttr_hours' => 4],
        '5' => ['tto_hours' => 2, 'ttr_hours' => 8],
        '4' => ['tto_hours' => 4, 'ttr_hours' => 24],
        '3' => ['tto_hours' => 8, 'ttr_hours' => 48],
        '2' => ['tto_hours' => 24, 'ttr_hours' => 72],
        '1' => ['tto_hours' => 48, 'ttr_hours' => 120],
    ];

    // OLA = internal commitment that has to land *before* the matching SLA deadline for the SLA
    // to actually be met (e.g. tier 1 support triage before the customer-facing clock runs out),
    // so tighter than DEFAULT_SLA_TIERS at every level: starting point, admin-editable.
    private const DEFAULT_OLA_TIERS = [
        '6' => ['tto_hours' => 1, 'ttr_hours' => 2],
        '5' => ['tto_hours' => 1, 'ttr_hours' => 4],
        '4' => ['tto_hours' => 2, 'ttr_hours' => 8],
        '3' => ['tto_hours' => 4, 'ttr_hours' => 24],
        '2' => ['tto_hours' => 8, 'ttr_hours' => 48],
        '1' => ['tto_hours' => 24, 'ttr_hours' => 72],
    ];

    /**
     * Cases à cocher de l'assistant, enregistrées en 1 ou 0 par prepareInput() quand elles sont
     * envoyées (#529 : une seule liste au lieu d'un bloc `if` recopié par champ).
     */
    private const BOOLEAN_FIELDS = [
        'calendar_enabled', 'calendar_lunch_break_enabled', 'branding_enabled', 'sla_enabled', 'sla_astreinte', 'sla_escalation_enabled', 'ola_enabled', 'category_enabled', 'category_icons_enabled', 'state_enabled', 'state_icons_enabled', 'ticket_template_enabled', 'helpdesk_form_hide_fields', 'service_catalog_enabled', 'abroad_mission_form_enabled', 'wait_reasons_enabled', 'ldap_rights_enabled',
        'general_ui_enabled', 'notifications_enabled', 'financial_info_enabled', 'project_task_states_enabled', 'satisfaction_survey_enabled', 'committee_validation_enabled', 'dashboard_enabled', 'audit_watch_enabled', 'audit_report_only_on_change', 'inventory_enabled', 'twofa_enforcement_enabled', 'audit_eol_enabled', 'audit_eol_offline', 'audit_exposure_http',
        'task_categories_enabled', 'task_templates_enabled', 'solution_library_enabled', 'solution_type_icons_enabled', 'followup_library_enabled', 'validation_templates_enabled', 'change_problem_templates_enabled', 'locations_enabled', 'manufacturers_enabled', 'manufacturer_icons_enabled', 'kb_categories_enabled', 'kb_faq_enabled', 'project_taxonomy_enabled', 'project_taxonomy_icons_enabled', 'project_task_templates_enabled', 'entity_logos_enabled', 'wait_reason_icons_enabled', 'escalation_enabled', 'escalation_includes_n0', 'escalation_auto_n1_n2', 'escalation_auto_n2_n3', 'support_tier_icons_enabled', 'ticket_template_icons_enabled', 'task_template_icons_enabled', 'solution_template_icons_enabled', 'followup_library_icons_enabled', 'validation_template_icons_enabled', 'change_problem_template_icons_enabled', 'project_task_template_icons_enabled', 'custom_palette_enabled', 'document_management_enabled', 'document_management_icons_enabled', 'planning_events_enabled', 'planning_events_icons_enabled', 'branding_per_client_enabled', 'notification_branding_enabled', 'manufacturer_dictionary_enabled', 'dropdown_unicity_enabled', 'software_dictionary_enabled', 'os_dictionary_enabled', 'virtual_printers_ignored', 'software_categories_enabled', 'entity_inventory_rules_enabled', 'location_geocoding_enabled', 'project_templates_enabled', 'request_type_translations_enabled', 'entity_native_address_enabled', 'user_categories_enabled', 'user_category_icons_enabled', 'field_unicity_enabled', 'rss_feeds_enabled', 'line_operators_enabled', 'asset_types_enabled', 'asset_type_icons_enabled', 'software_license_types_enabled', 'software_license_type_icons_enabled', 'certificate_types_enabled', 'certificate_type_icons_enabled', 'recurring_ticket_library_enabled', 'country_holidays_enabled', 'satisfaction_plugin_survey_enabled', 'vip_group_enabled', 'tag_library_enabled', 'assetsign_triggers_enabled', 'grcmanager_ciso_group_enabled', 'grcmanager_periodic_reviews_enabled', 'grcmanager_risk_catalog_enabled', 'grcmanager_ai_risks_enabled', 'assetsign_setup_enabled', 'validation_supervisor_routing_enabled', 'change_management_enabled', 'fire_safety_assets_enabled', 'fire_safety_asset_icons_enabled', 'physical_security_assets_enabled', 'physical_security_asset_icons_enabled', 'request_type_icons_enabled', 'mail_collectors_enabled', 'webhook_templates_enabled', 'webhook_teams_enabled', 'webhook_mattermost_enabled', 'webhook_siem_enabled', 'mail_reject_auto_replies', 'mail_reject_x_auto_response_suppress',
    ];

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_configurationglpiauto_configs';
    }

    public static function getTypeName($nb = 0): string
    {
        return __('Configuration', 'configurationglpiauto');
    }

    public static function getModes(): array
    {
        return [
            self::MODE_MONO => __('Mono-entité : une seule structure, pas de sous-entités', 'configurationglpiauto'),
            self::MODE_MULTI_SAME_COMPANY => __('Multi-entité : plusieurs sites ou services d\'une même entreprise', 'configurationglpiauto'),
            self::MODE_MULTI_MSP => __('Multi-entité : infogérance de plusieurs entreprises clientes (MSP)', 'configurationglpiauto'),
        ];
    }

    /**
     * Always returns the single settings row, creating it with defaults if it doesn't exist yet
     * (belt and braces alongside Installer seeding it: keeps this safe to call even if the
     * plugin was ever activated before this feature existed).
     */
    public static function getConfig(): self
    {
        $config = new self();
        if (!$config->getFromDB(self::SINGLETON_ID)) {
            $config->add(self::getDefaults() + ['id' => self::SINGLETON_ID]);
            $config->getFromDB(self::SINGLETON_ID);
        }

        return $config;
    }

    public static function getDefaults(): array
    {
        return [
            'entity_mode' => self::MODE_MONO,
            'entity_tree' => json_encode([]),
            'configurationprofiles_id' => 0,
            'calendar_enabled' => 1,
            'calendar_name' => __('Horaires standard', 'configurationglpiauto'),
            'calendar_days' => json_encode([1, 2, 3, 4, 5]),
            'calendar_begin' => '08:00',
            'calendar_end' => '18:00',
            'calendar_day_hours' => '{}',
            'calendar_lunch_break_enabled' => 0,
            'calendar_lunch_begin' => '12:00',
            'calendar_lunch_end' => '13:00',
            'branding_enabled' => 0,
            'branding_primary_color' => '#206bc4',
            'custom_palette_enabled' => 0,
            'native_palette' => '',
            'branding_per_client_enabled' => 0,
            'sla_enabled' => 1,
            'sla_tiers' => json_encode(self::DEFAULT_SLA_TIERS),
            'sla_astreinte' => 0,
            'sla_escalation_enabled' => 1,
            'sla_escalation_threshold_percent' => 75,
            'escalation_enabled' => 1,
            'escalation_includes_n0' => 0,
            'escalation_auto_n1_n2' => 1,
            'escalation_auto_n2_n3' => 1,
            'support_tier_icons_enabled' => 1,
            'ola_enabled' => 1,
            'ola_tiers' => json_encode(self::DEFAULT_OLA_TIERS),
            'category_enabled' => 1,
            'category_branches' => json_encode(self::CATEGORY_BRANCH_KEYS),
            'category_icons_enabled' => 1,
            'state_enabled' => 1,
            'state_icons_enabled' => 1,
            // JSON_UNESCAPED_UNICODE: several state names carry accents (Attribué, Obsolète...),
            // and this default value also gets embedded literally in a SQL DEFAULT clause on
            // upgrade (Installer.php's addField() call): a `\uXXXX` escape sequence there is
            // fragile (confirmed: MySQL's own backslash-escaping in a DEFAULT literal ate the
            // backslash, corrupting "Attribué" into "Attribuu00e9"). Storing the raw UTF-8
            // character instead sidesteps the whole class of problem.
            'state_names' => json_encode(StateBuilder::getStateNames(), JSON_UNESCAPED_UNICODE),
            'general_ui_enabled' => 1,
            'notifications_enabled' => 1,
            'financial_info_enabled' => 1,
            'project_task_states_enabled' => 1,
            'satisfaction_survey_enabled' => 1,
            'committee_validation_enabled' => 1,
            // Guide ITIL complet (issue #124) : crée un tableau de bord GLPI natif dédié, jamais
            // recréé ensuite (voir DashboardBuilder) : purement additif, même raisonnement de
            // défaut que les autres réglages généraux ci-dessus.
            'dashboard_enabled' => 1,
            // Analyse continue (issue #131) : active une tâche planifiée GLPI native (voir
            // AuditWatchCron) qui ré-exécute l'audit existant et accumule un compteur de nouveaux
            // constats critiques, affiché en bannière sur front/audit.php : purement additif,
            // aucune correction ni notification externe, même raisonnement de défaut que les
            // autres réglages généraux ci-dessus. `audit_watch_state` (l'état accumulé lui-même)
            // n'a volontairement pas de valeur par défaut ici : jamais saisi via l'assistant,
            // uniquement écrit par AuditWatchCron/remis à zéro par front/audit.php.
            'audit_watch_enabled' => 1,
            // Issue #285 : rapport d'audit périodique par e-mail (voir AuditReportCron) : la tâche
            // planifiée reste désactivée tant que l'administrateur ne l'active pas sur front/audit.php.
            'audit_report_only_on_change' => 1,
            'audit_report_emails' => '',
            // Décoché par défaut, contrairement au reste des réglages généraux : ouvre un vrai
            // point d'entrée réseau (l'endpoint d'inventaire) plutôt que de générer du contenu,
            // même raisonnement que validation_supervisor_routing_enabled ci-dessous.
            'inventory_enabled' => 0,
            // Issue #464 : décochée par défaut, comme inventory_enabled : imposer la double
            // authentification change la connexion de vraies personnes, l'administrateur choisit.
            'twofa_enforcement_enabled' => 0,
            'ticket_template_enabled' => 1,
            'ticket_template_icons_enabled' => 1,
            'helpdesk_form_hide_fields' => 1,
            'service_catalog_enabled' => 1,
            'abroad_mission_form_enabled' => 1,
            'wait_reasons_enabled' => 1,
            'ldap_rights_enabled' => 1,
            'ldap_rights_group_template' => 'GLPI_{ENTITY}',
            // Native "Admin" - deliberately not "Super-Admin" (fifth completeness audit, Sprint 35):
            // the single most severe GLPI pain point found in web research is orgs defaulting too
            // many people to Super-Admin out of convenience, since it's the only native profile
            // with enough day-to-day capability. Confirmed by diffing glpi_profilerights: Admin
            // already lacks `profile` write access (can't edit profile definitions, so can't grant
            // itself more), `rule_ldap`/`rule_import` (can't rewrite the very sync rules this
            // toggle creates), and `config` (no general instance configuration): the exact
            // self-elevation vectors, without inventing a new bespoke rights bitmask.
            'ldap_rights_profile' => 'Admin',
            'ldap_function_rights' => '[]',
            // Issue #429 : réception des tickets par e-mail (collecteurs et règles), opt-in.
            'mail_collectors_enabled' => 0,
            'mail_collectors' => '[]',
            'mail_reject_auto_replies' => 1,
            'mail_reject_x_auto_response_suppress' => 0,
            'mail_allowed_domains' => '',
            // Issue #471 : modèles de webhooks natifs, opt-in ; chaque webhook est créé désactivé,
            // avec une adresse d'exemple jamais résolue (WebhookTemplateBuilder).
            'webhook_templates_enabled' => 0,
            'webhook_teams_enabled' => 1,
            'webhook_mattermost_enabled' => 1,
            'webhook_siem_enabled' => 1,
            'task_categories_enabled' => 1,
            'task_templates_enabled' => 1,
            'task_template_icons_enabled' => 1,
            'solution_library_enabled' => 1,
            'solution_type_icons_enabled' => 1,
            'solution_template_icons_enabled' => 1,
            'followup_library_enabled' => 1,
            'followup_library_icons_enabled' => 1,
            'validation_templates_enabled' => 1,
            'validation_template_icons_enabled' => 1,
            'change_problem_templates_enabled' => 1,
            'change_problem_template_icons_enabled' => 1,
            'locations_enabled' => 1,
            'manufacturers_enabled' => 1,
            'manufacturer_icons_enabled' => 1,
            'manufacturer_dictionary_enabled' => 1,
            'dropdown_unicity_enabled' => 1,
            // #498 : composant commun « Version du plugin », désactivable pour un serveur hors ligne.
            'version_check' => 1,
            'software_dictionary_enabled' => 1,
            'os_dictionary_enabled' => 1,
            'virtual_printers_ignored' => 1,
            'software_categories_enabled' => 1,
            'entity_inventory_rules_enabled' => 0,
            'audit_ghost_days' => 30,
            'audit_warranty_days' => 30,
            'audit_eol_enabled' => 0,
            'audit_eol_offline' => 0,
            'audit_eol_days' => 180,
            'audit_eol_mapping' => '',
            'audit_versions_gap' => 3,
            'audit_exposure_http' => 1,
            'audit_exposure_exceptions' => '',
            'audit_api_days' => ApiAccessRules::DEFAULT_DAYS,
            'audit_cron_late_factor' => HealthRules::DEFAULT_LATE_FACTOR,
            'audit_cron_stuck_hours' => HealthRules::DEFAULT_STUCK_HOURS,
            // #605 : null = liste d'actions indispensables par défaut.
            'audit_cron_essential' => null,
            'audit_queue_max_pending' => HealthRules::DEFAULT_MAX_PENDING,
            'audit_queue_max_age' => HealthRules::DEFAULT_MAX_AGE,
            'audit_health_exceptions' => '',
            'audit_db_autoincrement' => DatabaseRules::DEFAULT_AUTO_INCREMENT,
            'audit_db_big_table' => DatabaseRules::DEFAULT_BIG_TABLE,
            'audit_retention_min' => DatabaseRules::DEFAULT_MIN,
            'audit_retention_min_other' => DatabaseRules::DEFAULT_MIN_OTHER,
            'audit_retention_max' => DatabaseRules::DEFAULT_MAX,
            'audit_database_exceptions' => '',
            'audit_unused_months' => UnusedRules::DEFAULT_MONTHS,
            'audit_unused_exceptions' => '',
            // Issue #614 : contrôles personnalisés de l'audit (JSON, CustomCheckRules).
            'audit_custom_checks' => '[]',
            // Issue #595 : référentiels importés, créés au déploiement (JSON, ReferentialSets).
            'referentials' => '[]',
            // Issue #581 : environnement de l'instance, production par défaut (aucun bandeau).
            'instance_environment' => 'production',
            'instance_environment_label' => '',
            'instance_banner_text' => '',
            'instance_banner_login' => 0,
            'instance_production_url' => '',
            // Issue #579 : protection des connexions, désactivée par défaut.
            'loginguard_enabled' => 0,
            'loginguard_threshold' => 5,
            'loginguard_window' => 15,
            'loginguard_duration' => 15,
            'loginguard_password_reset' => 1,
            'loginguard_notify' => 0,
            'loginguard_trusted' => '',
            'loginguard_proxies' => '',
            'loginguard_excluded' => '',
            'kb_categories_enabled' => 1,
            'kb_faq_enabled' => 1,
            'document_management_enabled' => 1,
            'document_management_icons_enabled' => 1,
            'planning_events_enabled' => 1,
            'planning_events_icons_enabled' => 1,
            'project_taxonomy_enabled' => 1,
            'project_taxonomy_icons_enabled' => 1,
            'project_task_templates_enabled' => 1,
            'project_task_template_icons_enabled' => 1,
            'entity_logos_enabled' => 0,
            'wait_reason_icons_enabled' => 1,
            'notification_branding_enabled' => 0,
            'location_geocoding_enabled' => 1,
            'location_geocoding_endpoint' => 'https://nominatim.openstreetmap.org',
            'project_templates_enabled' => 1,
            'request_type_translations_enabled' => 1,
            'request_type_icons_enabled' => 1,
            'entity_native_address_enabled' => 1,
            'user_categories_enabled' => 1,
            'user_category_icons_enabled' => 1,
            'field_unicity_enabled' => 1,
            'rss_feeds_enabled' => 1,
            'line_operators_enabled' => 1,
            'asset_types_enabled' => 1,
            'asset_type_icons_enabled' => 1,
            'software_license_types_enabled' => 1,
            'software_license_type_icons_enabled' => 1,
            'certificate_types_enabled' => 1,
            'certificate_type_icons_enabled' => 1,
            'recurring_ticket_library_enabled' => 1,
            'country_holidays_enabled' => 1,
            'satisfaction_plugin_survey_enabled' => 1,
            'vip_group_enabled' => 1,
            'tag_library_enabled' => 1,
            // Issue #283 : déclencheurs assetsign, tous cochés par défaut (sans effet si le plugin
            // assetsign est absent, voir AssetsignTriggerBuilder).
            'assetsign_triggers_enabled' => 1,
            'assetsign_trigger_fields' => json_encode(array_keys(AssetsignTriggerBuilder::TRIGGERS)),
            // Issue #339 : groupe RSSI de GRC Manager (sans effet si le plugin est absent).
            'grcmanager_ciso_group_enabled' => 1,
            // Opt-in : activer les revues périodiques crée des tickets récurrents.
            'grcmanager_periodic_reviews_enabled' => 0,
            // Opt-in : crée des risques (à évaluer) dans le registre sensible de GRC Manager.
            'grcmanager_risk_catalog_enabled' => 0,
            'grcmanager_ai_risks_enabled' => 0,
            // Issue #339 : réglages d'assetsign encore vides (sans effet si le plugin est absent).
            'assetsign_setup_enabled' => 1,
            'assetsign_company_name' => '',
            'assetsign_charter_url' => '',
            // Opt-in, not opt-out like the rest of this list: a real ticket-workflow behavior
            // change (mandatory approval on every matching ticket), not content scaffolding: same
            // exception already applied to branding.
            'validation_supervisor_routing_enabled' => 0,
            // Issue #472 : décochée par défaut pour la même raison : la règle soumet les changements
            // normaux et urgents à l'approbation du groupe CAB (vrai circuit, pas seulement du contenu).
            'change_management_enabled' => 0,
            // ESM custom asset types (forum-sourced, see FireSafetyAssetBuilder/
            // PhysicalSecurityAssetBuilder docblocks): opt-out like the rest of this list, but each
            // ALSO requires its own category branch ("batiment"/"securite" respectively) to be
            // selected, unlike VehicleAssetBuilder/ServerAssetBuilder/BuildingAssetBuilder which have
            // no dedicated toggle of their own (see those two builders' docblocks for why this pair
            // gets one).
            'fire_safety_assets_enabled' => 1,
            'fire_safety_asset_icons_enabled' => 1,
            'physical_security_assets_enabled' => 1,
            'physical_security_asset_icons_enabled' => 1,
        ];
    }

    /**
     * Weekday numbers this calendar covers, PHP date('w') convention (0=Sunday..6=Saturday) -
     * matches GLPI core's own Toolbox::getDaysOfWeekArray()/CalendarSegment.day.
     */
    public function getCalendarDays(): array
    {
        $days = json_decode((string) ($this->fields['calendar_days'] ?? '[]'), true);

        return is_array($days) ? array_map('intval', $days) : [];
    }

    /**
     * Per-day overrides of the shared calendar's opening hours (e.g. "vendredi 9h-12h seulement")
     * - only days that actually differ from `calendar_begin`/`calendar_end` need an entry here;
     * CalendarBuilder falls back to the shared begin/end for any day missing from this map, so a
     * single uniform schedule (the common case) needs no per-day data at all.
     *
     * @return array<int, array{begin: string, end: string}>
     */
    public function getCalendarDayHours(): array
    {
        $raw = json_decode((string) ($this->fields['calendar_day_hours'] ?? '{}'), true);
        if (!is_array($raw)) {
            return [];
        }

        $hours = [];
        foreach ($raw as $day => $range) {
            if (!is_array($range)) {
                continue;
            }
            $hours[(int) $day] = [
                'begin' => (string) ($range['begin'] ?? '08:00'),
                'end' => (string) ($range['end'] ?? '18:00'),
            ];
        }

        return $hours;
    }

    /**
     * The shared/default SLA table: one `['tto_hours' => int, 'ttr_hours' => int]` pair per
     * priority level (string keys matching PRIORITY_LEVELS): a site/client with no override of
     * its own (see sanitizeClientSettings()) uses this. Missing/invalid levels fall back to
     * DEFAULT_SLA_TIERS rather than leaving a gap.
     *
     * @return array<int, array{tto_hours: int, ttr_hours: int}>
     */
    public function getSlaTiers(): array
    {
        $tiers = json_decode((string) ($this->fields['sla_tiers'] ?? '[]'), true);

        return $this->sanitizeSlaTiers(is_array($tiers) ? $tiers : [], self::DEFAULT_SLA_TIERS);
    }

    /**
     * The built-in starting-point tier table: exposed so getSuggestedDefaults() of ConfigurationProfile
     * can reuse it instead of duplicating the same 6 numbers a second time.
     *
     * @return array<int, array{tto_hours: int, ttr_hours: int}>
     */
    public static function getDefaultSlaTiers(): array
    {
        return self::DEFAULT_SLA_TIERS;
    }

    /**
     * Same as getSlaTiers(), for the OLA (internal commitment) table: see class docs on
     * sanitizeSlaSettings() for why OLA lives alongside SLA rather than as its own concept.
     *
     * @return array<int, array{tto_hours: int, ttr_hours: int}>
     */
    public function getOlaTiers(): array
    {
        $tiers = json_decode((string) ($this->fields['ola_tiers'] ?? '[]'), true);

        return $this->sanitizeSlaTiers(is_array($tiers) ? $tiers : [], self::DEFAULT_OLA_TIERS);
    }

    /**
     * @return array<int, array{tto_hours: int, ttr_hours: int}>
     */
    public static function getDefaultOlaTiers(): array
    {
        return self::DEFAULT_OLA_TIERS;
    }

    /**
     * Which of CategoryBuilder's 11 top-level branches the admin wants created: a client with an
     * empty/malformed value gets none rather than a guess, but a fresh install defaults to all of
     * them (see getDefaults()) since that's a more useful starting point than an empty wizard step.
     *
     * @return string[]
     */
    public function getCategoryBranches(): array
    {
        $branches = json_decode((string) ($this->fields['category_branches'] ?? '[]'), true);

        return is_array($branches) ? array_values(array_intersect(self::CATEGORY_BRANCH_KEYS, $branches)) : [];
    }

    /**
     * Which of `StateBuilder`'s 15 states the admin wants created: same "whitelist-intersect,
     * empty rather than a guess" reasoning as `getCategoryBranches()`.
     *
     * @return string[]
     */
    public function getStateNames(): array
    {
        $names = json_decode((string) ($this->fields['state_names'] ?? '[]'), true);

        return is_array($names) ? array_values(array_intersect(StateBuilder::getStateNames(), $names)) : [];
    }

    /**
     * Familles comparées au dernier Blueprint appliqué (issue #468). Colonne vide (installation ou
     * mise à jour) : toutes ; liste JSON sinon, éventuellement vide si l'administrateur a tout décoché.
     *
     * @return list<string>
     */
    public function getDriftObjects(): array
    {
        $raw = $this->fields['audit_drift_objects'] ?? null;
        if ($raw === null || $raw === '') {
            return \GlpiPlugin\Configurationglpiauto\Audit\BlueprintDrift::OBJECTS;
        }
        $objects = json_decode((string) $raw, true);

        return is_array($objects)
            ? array_values(array_intersect(\GlpiPlugin\Configurationglpiauto\Audit\BlueprintDrift::OBJECTS, $objects))
            : \GlpiPlugin\Configurationglpiauto\Audit\BlueprintDrift::OBJECTS;
    }

    /**
     * Adresses supplémentaires du rapport d'audit (issue #285).
     *
     * @return list<string>
     */
    public function getAuditReportEmails(): array
    {
        return self::parseEmails((string) ($this->fields['audit_report_emails'] ?? ''));
    }

    /**
     * @return list<string> adresses valides, sans doublon, 20 au plus
     */
    public static function parseEmails(string $raw): array
    {
        $emails = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[strtolower($candidate)] = $candidate;
            }
        }

        return array_slice(array_values($emails), 0, 20);
    }

    /**
     * Déclencheurs assetsign cochés dans l'assistant (issue #283), filtrés par la même liste
     * blanche que prepareInput().
     *
     * @return string[]
     */
    public function getAssetsignTriggerFields(): array
    {
        $fields = json_decode((string) ($this->fields['assetsign_trigger_fields'] ?? '[]'), true);

        return is_array($fields)
            ? array_values(array_intersect(array_keys(AssetsignTriggerBuilder::TRIGGERS), $fields))
            : [];
    }

    /**
     * The entity tree the admin has built, root-relative: an array of nodes, each
     * `['name' => string, 'children' => Node[]]` - arbitrary shape, every node can have a
     * different number of children at a different depth (e.g. "test1" has 2 children, one of
     * which has 3 children of its own, while "test2" has none). Empty means "nothing built yet".
     */
    public function getEntityTree(): array
    {
        $tree = json_decode((string) ($this->fields['entity_tree'] ?? '[]'), true);

        return is_array($tree) ? $tree : [];
    }

    /**
     * @return array<int, array{group: string, profile: string}>
     */
    public function getLdapFunctionRights(): array
    {
        $rights = json_decode((string) ($this->fields['ldap_function_rights'] ?? '[]'), true);

        return is_array($rights) ? $rights : [];
    }

    /**
     * Issue #429 : boîtes à relever (sans mot de passe), relues et normalisées à chaque lecture.
     *
     * @return list<array<string, mixed>>
     */
    public function getMailCollectors(): array
    {
        return MailCollectorBuilder::sanitizeMailboxes((string) ($this->fields['mail_collectors'] ?? '[]'));
    }

    public function prepareInputForUpdate($input)
    {
        return $this->prepareInput($input);
    }

    public function prepareInputForAdd($input)
    {
        return $this->prepareInput($input);
    }

    private function prepareInput(array $input): array
    {
        if (isset($input['entity_mode']) && !array_key_exists($input['entity_mode'], self::getModes())) {
            $input['entity_mode'] = self::MODE_MONO;
        }

        if (isset($input['configurationprofiles_id'])) {
            $input['configurationprofiles_id'] = (int) $input['configurationprofiles_id'];
        }

        if (isset($input['entity_tree_json'])) {
            $tree = json_decode((string) $input['entity_tree_json'], true);
            $input['entity_tree'] = json_encode(is_array($tree) ? $this->sanitizeTree($tree) : []);
            unset($input['entity_tree_json']);
        } elseif (array_key_exists('entity_tree', $input)) {
            // A request naming the COLUMN directly (entity_tree) rather than the form field
            // (entity_tree_json) would otherwise reach CommonDBTM::update() unsanitized: same
            // fix as calendar_days/calendar_day_hours below, re-normalize unconditionally.
            $tree = is_string($input['entity_tree']) ? json_decode($input['entity_tree'], true) : $input['entity_tree'];
            $input['entity_tree'] = json_encode(is_array($tree) ? $this->sanitizeTree($tree) : []);
        }

        if (isset($input['ldap_function_rights'])) {
            $input['ldap_function_rights'] = json_encode($this->sanitizeLdapFunctionRights($input['ldap_function_rights']));
        }

        // Issue #429 : boîtes à relever, jamais de mot de passe (MailCollectorBuilder::sanitizeMailboxes()
        // ignore la clé `passwd`). `mail_collectors_form` signale que l'étape a été envoyée : une
        // liste dont toutes les lignes ont été retirées vide alors bien la configuration.
        if (array_key_exists('mail_collectors', $input)) {
            $input['mail_collectors'] = json_encode(MailCollectorBuilder::sanitizeMailboxes($input['mail_collectors']));
        } elseif (!empty($input['mail_collectors_form'])) {
            $input['mail_collectors'] = '[]';
        }
        unset($input['mail_collectors_form']);
        if (isset($input['mail_allowed_domains'])) {
            $input['mail_allowed_domains'] = implode(', ', MailCollectorBuilder::parseDomains((string) $input['mail_allowed_domains']));
        }

        if (isset($input['calendar_day'])) {
            $input['calendar_days'] = json_encode(array_values(array_map('intval', (array) $input['calendar_day'])));
            unset($input['calendar_day']);
        } elseif (array_key_exists('calendar_days', $input)) {
            // A request naming the COLUMN directly (calendar_days) rather than the form field
            // (calendar_day, singular) would otherwise reach CommonDBTM::update() unsanitized -
            // this is also what templates/wizard.html.twig emits raw into a <script> block, so an
            // unsanitized value here is a stored-XSS sink, not just a data-integrity issue.
            // Re-normalize unconditionally, falling back to an empty array on anything malformed.
            $days = is_string($input['calendar_days']) ? json_decode($input['calendar_days'], true) : $input['calendar_days'];
            $input['calendar_days'] = json_encode(is_array($days) ? array_values(array_map('intval', $days)) : []);
        }

        if (isset($input['calendar_day_hours'])) {
            // Same bypass as calendar_days above: the previous `is_array()` guard let a scalar
            // (e.g. a POST field literally named calendar_day_hours) through untouched.
            $dayHours = is_array($input['calendar_day_hours'])
                ? $input['calendar_day_hours']
                : (is_string($input['calendar_day_hours']) ? json_decode($input['calendar_day_hours'], true) : null);
            $input['calendar_day_hours'] = json_encode(is_array($dayHours) ? $this->sanitizeDayHours($dayHours) : []);
        }

        if (isset($input['calendar_begin'])) {
            $input['calendar_begin'] = $this->sanitizeTimeString((string) $input['calendar_begin']);
        }

        if (isset($input['calendar_end'])) {
            $input['calendar_end'] = $this->sanitizeTimeString((string) $input['calendar_end']);
        }

        if (isset($input['calendar_lunch_begin'])) {
            $input['calendar_lunch_begin'] = $this->sanitizeTimeString((string) $input['calendar_lunch_begin']);
        }

        if (isset($input['calendar_lunch_end'])) {
            $input['calendar_lunch_end'] = $this->sanitizeTimeString((string) $input['calendar_lunch_end']);
        }

        if (isset($input['branding_primary_color']) && !preg_match('/^#[0-9a-fA-F]{6}$/', $input['branding_primary_color'])) {
            $input['branding_primary_color'] = '#206bc4';
        }

        if (isset($input['sla_tiers'])) {
            // Same column-vs-form-field bypass as calendar_days/calendar_day_hours above: the
            // previous is_array() guard let a scalar (a POST field literally named sla_tiers)
            // through unsanitized. Not currently rendered |raw anywhere (only read back through
            // getSlaTiers(), which re-sanitizes), but fixed here too rather than left as a latent
            // hazard for the next template that reads this column directly.
            $tiers = is_array($input['sla_tiers'])
                ? $input['sla_tiers']
                : (is_string($input['sla_tiers']) ? json_decode($input['sla_tiers'], true) : null);
            $input['sla_tiers'] = json_encode($this->sanitizeSlaTiers(is_array($tiers) ? $tiers : [], self::DEFAULT_SLA_TIERS));
        }

        if (isset($input['sla_escalation_threshold_percent'])) {
            // Below 50%: escalating before half the delay has even elapsed is noise, not an
            // early warning. Above 95%: leaves no meaningful time to act before breach.
            $input['sla_escalation_threshold_percent'] = max(50, min(95, (int) $input['sla_escalation_threshold_percent']));
        }

        if (isset($input['ola_tiers'])) {
            $tiers = is_array($input['ola_tiers'])
                ? $input['ola_tiers']
                : (is_string($input['ola_tiers']) ? json_decode($input['ola_tiers'], true) : null);
            $input['ola_tiers'] = json_encode($this->sanitizeSlaTiers(is_array($tiers) ? $tiers : [], self::DEFAULT_OLA_TIERS));
        }

        if (isset($input['category_branches'])) {
            // Two different shapes reach here: a real array from the wizard form's
            // `category_branches[]` checkboxes, or the JSON-encoded string getDefaults() uses for
            // the fresh-install seed row (add()'s own prepareInputForAdd() call). `(array) $string`
            // would wrap the whole JSON string as a single bogus element instead of decoding it -
            // confirmed as a real bug (a fresh install silently got zero branches selected instead
            // of all 11) via the empty-DB reset done this session, which finally surfaced it.
            $branches = is_string($input['category_branches'])
                ? (json_decode($input['category_branches'], true) ?? [])
                : $input['category_branches'];
            $input['category_branches'] = json_encode(array_values(array_intersect(
                self::CATEGORY_BRANCH_KEYS,
                is_array($branches) ? $branches : []
            )));
        }

        if (isset($input['state_names'])) {
            // Same two shapes as category_branches (real array from the form vs. the JSON string
            // getDefaults() seeds a fresh row with): decode explicitly rather than `(array)`
            // casting a string, which would wrap it as one bogus element instead of decoding it
            // (the exact bug fixed in category_branches this same session).
            $names = is_string($input['state_names']) ? (json_decode($input['state_names'], true) ?? []) : $input['state_names'];
            $input['state_names'] = json_encode(array_values(array_intersect(
                StateBuilder::getStateNames(),
                is_array($names) ? $names : []
            )), JSON_UNESCAPED_UNICODE);
        }

        // Issue #283 : même double forme (tableau du formulaire / JSON des valeurs par défaut) et
        // même liste blanche que state_names.
        if (isset($input['assetsign_trigger_fields'])) {
            $fields = is_string($input['assetsign_trigger_fields'])
                ? (json_decode($input['assetsign_trigger_fields'], true) ?? [])
                : $input['assetsign_trigger_fields'];
            $input['assetsign_trigger_fields'] = json_encode(array_values(array_intersect(
                array_keys(AssetsignTriggerBuilder::TRIGGERS),
                is_array($fields) ? $fields : []
            )));
        }

        // Issue #285 : adresses supplémentaires du rapport d'audit : seules des adresses valides
        // sont conservées (séparateurs : retour à la ligne, virgule, point-virgule, espace).
        if (isset($input['audit_report_emails'])) {
            $input['audit_report_emails'] = implode("\n", self::parseEmails((string) $input['audit_report_emails']));
        }

        // Issue #467 : correspondances endoflife.date rangées (lignes valides seulement), délai borné.
        if (isset($input['audit_eol_mapping'])) {
            $input['audit_eol_mapping'] = \GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeMapping::normalize((string) $input['audit_eol_mapping']);
        }
        if (isset($input['audit_eol_days'])) {
            $input['audit_eol_days'] = max(0, min(3650, (int) $input['audit_eol_days']));
        }
        // Issue #582 : seuil d'écart de versions borné (0 = contrôle désactivé).
        if (isset($input['audit_versions_gap'])) {
            $input['audit_versions_gap'] = \GlpiPlugin\Configurationglpiauto\Audit\SoftwareVersions::threshold($input['audit_versions_gap']);
        }

        // Issue #612 : délai sans utilisation d'un accès par API, borné (0 = utilisation non contrôlée).
        if (isset($input['audit_api_days'])) {
            $input['audit_api_days'] = ApiAccessRules::days($input['audit_api_days']);
        }

        // Issue #605 : seuils de santé bornés (0 = contrôle désactivé), actions indispensables et
        // exceptions justifiées connues.
        foreach (
            [
                'audit_cron_late_factor'  => [HealthRules::DEFAULT_LATE_FACTOR, HealthRules::MAX_LATE_FACTOR],
                'audit_cron_stuck_hours'  => [HealthRules::DEFAULT_STUCK_HOURS, HealthRules::MAX_HOURS],
                'audit_queue_max_pending' => [HealthRules::DEFAULT_MAX_PENDING, HealthRules::MAX_PENDING],
                'audit_queue_max_age'     => [HealthRules::DEFAULT_MAX_AGE, HealthRules::MAX_HOURS],
                // Issue #616 : période regardée par « Configuration inutilisée ».
                'audit_unused_months'     => [UnusedRules::DEFAULT_MONTHS, UnusedRules::MAX_MONTHS],
                // Issues #607 et #613 : base de données et conservation des journaux.
            ] + DatabaseReport::SETTINGS as $field => [$default, $max]
        ) {
            if (isset($input[$field])) {
                $input[$field] = HealthRules::bounded($input[$field], $default, $max);
            }
        }
        if (isset($input['audit_cron_essential'])) {
            $input['audit_cron_essential'] = json_encode(HealthRules::essential($input['audit_cron_essential']));
        }
        if (isset($input['audit_health_exceptions'])) {
            $exceptions = HealthRules::exceptions($input['audit_health_exceptions']);
            $input['audit_health_exceptions'] = $exceptions === [] ? '' : json_encode($exceptions, JSON_UNESCAPED_UNICODE);
        }

        if (isset($input['audit_database_exceptions'])) {
            $exceptions = HealthRules::exceptions($input['audit_database_exceptions'], DatabaseReport::exceptionKeys());
            $input['audit_database_exceptions'] = $exceptions === [] ? '' : json_encode($exceptions, JSON_UNESCAPED_UNICODE);
        }

        if (isset($input['audit_unused_exceptions'])) {
            $exceptions = HealthRules::exceptions($input['audit_unused_exceptions'], UnusedTypes::keys());
            $input['audit_unused_exceptions'] = $exceptions === [] ? '' : json_encode($exceptions, JSON_UNESCAPED_UNICODE);
        }

        // Issue #614 : contrôles personnalisés, réduits aux sources et valeurs admises (formulaire,
        // Blueprint importé ou restauration).
        if (isset($input['audit_custom_checks'])) {
            $input['audit_custom_checks'] = json_encode(CustomCheckRules::sanitizeList($input['audit_custom_checks']), JSON_UNESCAPED_UNICODE);
        }

        if (isset($input[ReferentialSets::FIELD])) {
            $input[ReferentialSets::FIELD] = json_encode(ReferentialSets::sanitize($input[ReferentialSets::FIELD]), JSON_UNESCAPED_UNICODE);
        }

        // Issue #606 : exceptions justifiées de l'exposition (contrôles connus, texte sans balise).
        if (isset($input['audit_exposure_exceptions'])) {
            $exceptions = ExposureRules::exceptions($input['audit_exposure_exceptions']);
            $input['audit_exposure_exceptions'] = $exceptions === [] ? '' : json_encode($exceptions, JSON_UNESCAPED_UNICODE);
        }

        // Issue #581 : environnement connu (production sinon), textes sur une ligne sans balise,
        // adresse de production http(s) valide ou vide.
        if (isset($input['instance_environment'])) {
            $input['instance_environment'] = InstanceEnvironment::normalize($input['instance_environment']);
        }
        if (isset($input['instance_environment_label'])) {
            $input['instance_environment_label'] = InstanceEnvironment::cleanText($input['instance_environment_label'], InstanceEnvironment::LABEL_MAX);
        }
        if (isset($input['instance_banner_text'])) {
            $input['instance_banner_text'] = InstanceEnvironment::cleanText($input['instance_banner_text'], InstanceEnvironment::TEXT_MAX);
        }
        if (isset($input['instance_banner_login'])) {
            $input['instance_banner_login'] = empty($input['instance_banner_login']) ? 0 : 1;
        }
        if (isset($input['instance_production_url'])) {
            $input['instance_production_url'] = InstanceEnvironment::normalizeUrl($input['instance_production_url']);
        }

        // Issue #579 : réglages de la protection des connexions bornés, listes rangées (entrées
        // valides seulement).
        foreach (['loginguard_trusted', 'loginguard_proxies'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = \GlpiPlugin\Configurationglpiauto\LoginGuard\Networks::normalize((string) $input[$field]);
            }
        }
        if (isset($input['loginguard_excluded'])) {
            $input['loginguard_excluded'] = implode("\n", \GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy::parseLogins((string) $input['loginguard_excluded']));
        }
        foreach (
            [
                'loginguard_threshold' => [\GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy::DEFAULT_THRESHOLD, 3, 100],
                'loginguard_window'    => [\GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy::DEFAULT_WINDOW, 1, 1440],
                'loginguard_duration'  => [\GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy::DEFAULT_DURATION, 1, \GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy::MAX_BLOCK_MINUTES],
            ] as $field => [$default, $min, $max]
        ) {
            if (isset($input[$field])) {
                $input[$field] = \GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy::bounded($input[$field], $default, $min, $max);
            }
        }

        // Issue #464 : profils retenus pour la double authentification, en JSON de noms.
        if (isset($input['twofa_profiles'])) {
            $input['twofa_profiles'] = json_encode(TwoFactorBuilder::normalizeProfileNames($input['twofa_profiles']));
        }

        // Issue #468 : liste blanche des familles surveillées, enregistrée en JSON.
        if (isset($input['audit_drift_objects'])) {
            $input['audit_drift_objects'] = json_encode(array_values(array_intersect(
                \GlpiPlugin\Configurationglpiauto\Audit\BlueprintDrift::OBJECTS,
                is_array($input['audit_drift_objects']) ? array_map('strval', $input['audit_drift_objects']) : []
            )));
        }

        if (isset($input['ldap_rights_group_template'])) {
            $template = trim((string) $input['ldap_rights_group_template']);
            $input['ldap_rights_group_template'] = str_contains($template, '{ENTITY}') ? $template : 'GLPI_{ENTITY}';
        }

        if (isset($input['ldap_rights_profile']) && !$this->isAssignableProfileName((string) $input['ldap_rights_profile'])) {
            $input['ldap_rights_profile'] = 'Admin';
        }

        // Issue #339 : texte libre recopié dans assetsign, lien de charte valide ou vide.
        if (isset($input['assetsign_company_name'])) {
            $input['assetsign_company_name'] = mb_substr(trim((string) $input['assetsign_company_name']), 0, 255);
        }
        if (isset($input['assetsign_charter_url'])) {
            $url = trim((string) $input['assetsign_charter_url']);
            $input['assetsign_charter_url'] = AssetsignSetupBuilder::isValidUrl($url) ? mb_substr($url, 0, 255) : '';
        }

        if (isset($input['location_geocoding_endpoint'])) {
            // Only ever an admin-typed URL, never request data reaching ajax/geocode.php: but
            // validated here too (not just there) since this is the one place that actually
            // writes it to storage. https:// only: the proxy forwards this over the network,
            // an http:// (or any other scheme, including file:// gadgets) endpoint has no
            // legitimate use here.
            $endpoint = rtrim(trim((string) $input['location_geocoding_endpoint']), '/');
            $input['location_geocoding_endpoint'] = preg_match('#^https://[^\s]+$#', $endpoint)
                ? $endpoint
                : 'https://nominatim.openstreetmap.org';
        }

        // Empty string (no native palette chosen) is always valid: only a non-empty value has to
        // match a real GLPI palette key, same "trust nothing free-text" reasoning as
        // ldap_rights_profile above.
        if (isset($input['native_palette']) && $input['native_palette'] !== '' && !in_array($input['native_palette'], self::NATIVE_PALETTE_KEYS, true)) {
            $input['native_palette'] = '';
        }

        foreach (self::BOOLEAN_FIELDS as $field) {
            if (isset($input[$field])) {
                $input[$field] = !empty($input[$field]) ? 1 : 0;
            }
        }

        return $input;
    }

    /**
     * Recursively trims node names, drops nodes left with an empty name, and caps depth at
     * MAX_LEVELS (guards against a malicious/malformed deeply-nested payload, not a realistic
     * admin use case). Top-level nodes only (depth 1: the MSP "client" nodes a calendar/SLA
     * actually gets assigned to) may also carry an optional per-client `settings` override
     * (calendar and/or SLA); dropped silently at any deeper depth since sub-entities always
     * inherit from their parent.
     */
    private function sanitizeTree(array $nodes, int $depth = 1): array
    {
        if ($depth > self::MAX_LEVELS) {
            return [];
        }

        $clean = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }

            $name = trim((string) ($node['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $children = is_array($node['children'] ?? null) ? $node['children'] : [];

            $cleanNode = [
                'name' => $name,
                'children' => $this->sanitizeTree($children, $depth + 1),
            ];

            if ($depth === 1 && is_array($node['settings'] ?? null)) {
                $settings = $this->sanitizeClientSettings($node['settings']);
                if ($settings !== []) {
                    $cleanNode['settings'] = $settings;
                }
            }

            $clean[] = $cleanNode;
        }

        return $clean;
    }

    /**
     * Drops any row with an empty group name or a profile outside NATIVE_PROFILE_NAMES: same
     * "trust nothing free-text" reasoning as ldap_rights_profile/native_palette, applied per-row
     * since this is a user-supplied list rather than a single field.
     *
     * @param mixed $rights Raw $_POST['ldap_function_rights'] shape: array<int, array{group?: string, profile?: string}>
     * @return array<int, array{group: string, profile: string}>
     */
    private function sanitizeLdapFunctionRights($rights): array
    {
        if (!is_array($rights)) {
            return [];
        }

        $clean = [];
        foreach ($rights as $row) {
            if (!is_array($row)) {
                continue;
            }
            $group = trim((string) ($row['group'] ?? ''));
            $profile = (string) ($row['profile'] ?? '');
            if ($group === '' || !$this->isAssignableProfileName($profile)) {
                continue;
            }
            $clean[] = ['group' => $group, 'profile' => $profile];
        }

        return $clean;
    }

    /**
     * A `RuleRight` built from `ldap_rights_profile`/`ldap_function_rights` auto-assigns whichever
     * profile is named here to any LDAP-imported user matching the configured group: including on
     * their very next sync, with no further review. Restricting "Super-Admin" to operators who
     * already hold that profile themselves closes the privilege-escalation path a delegated
     * `plugin_configurationglpiauto_config` holder (a right explicitly meant to be grantable to a
     * non-super-admin profile, see Profile.php) would otherwise have: grant yourself an LDAP group
     * you belong to, assign it "Super-Admin", wait for the next sync. Every other native profile
     * name is unaffected: this only narrows the one value that grants full instance control.
     */
    private function isAssignableProfileName(string $profile): bool
    {
        if (!in_array($profile, self::NATIVE_PROFILE_NAMES, true)) {
            return false;
        }

        return $profile !== 'Super-Admin' || $this->currentUserHoldsSuperAdminProfile();
    }

    private function currentUserHoldsSuperAdminProfile(): bool
    {
        global $DB;

        $usersId = (int) ($_SESSION['glpiID'] ?? 0);
        if ($usersId === 0) {
            return false;
        }

        $superAdmin = new \Profile();
        if (!Lookup::loadFirst($superAdmin, ['name' => 'Super-Admin'])) {
            return false;
        }

        $rows = $DB->request([
            'FROM' => \Profile_User::getTable(),
            'WHERE' => ['users_id' => $usersId, 'profiles_id' => $superAdmin->getID()],
            'LIMIT' => 1,
        ]);

        return $rows->count() > 0;
    }

    /**
     * @return array{calendar?: array, sla?: array} Only the sub-keys that were actually present
     *         and valid: a client with no override at all in $settings ends up with an empty
     *         array here, which sanitizeTree() then drops entirely rather than storing `{}`.
     */
    private function sanitizeClientSettings(array $settings): array
    {
        $clean = [];

        if (is_array($settings['calendar'] ?? null)) {
            $clean['calendar'] = $this->sanitizeCalendarSettings($settings['calendar']);
        }

        if (is_array($settings['sla'] ?? null)) {
            $clean['sla'] = $this->sanitizeSlaSettings($settings['sla']);
        }

        if (is_array($settings['escalation'] ?? null)) {
            $clean['escalation'] = $this->sanitizeEscalationSettings($settings['escalation']);
        }

        return $clean;
    }

    /**
     * @return array{enabled: bool, includes_n0: bool, auto_n1_n2: bool, auto_n2_n3: bool}
     */
    private function sanitizeEscalationSettings(array $escalation): array
    {
        return [
            'enabled' => !empty($escalation['enabled']),
            'includes_n0' => !empty($escalation['includes_n0']),
            'auto_n1_n2' => !empty($escalation['auto_n1_n2']),
            'auto_n2_n3' => !empty($escalation['auto_n2_n3']),
        ];
    }

    private function sanitizeCalendarSettings(array $calendar): array
    {
        return [
            'enabled' => !empty($calendar['enabled']),
            'days' => is_array($calendar['days'] ?? null)
                ? array_values(array_map('intval', $calendar['days']))
                : [1, 2, 3, 4, 5],
            'begin' => $this->sanitizeTimeString((string) ($calendar['begin'] ?? '08:00')),
            'end' => $this->sanitizeTimeString((string) ($calendar['end'] ?? '18:00')),
            'dayHours' => is_array($calendar['dayHours'] ?? null)
                ? $this->sanitizeDayHours($calendar['dayHours'])
                : [],
            'lunchBreakEnabled' => !empty($calendar['lunchBreakEnabled']),
            'lunchBegin' => $this->sanitizeTimeString((string) ($calendar['lunchBegin'] ?? '12:00')),
            'lunchEnd' => $this->sanitizeTimeString((string) ($calendar['lunchEnd'] ?? '13:00')),
        ];
    }

    /**
     * OLA (internal commitment) is kept as sibling keys here rather than its own top-level
     * `settings.ola` - it only ever exists attached to the same client's SLA (same SLM
     * container in SlaBuilder), so nesting it separately would just be two objects that always
     * have to agree on which client they belong to.
     *
     * @return array{enabled: bool, astreinte: bool, tiers: array<int, array{tto_hours: int, ttr_hours: int}>, ola_enabled: bool, ola_tiers: array<int, array{tto_hours: int, ttr_hours: int}>}
     */
    private function sanitizeSlaSettings(array $sla): array
    {
        return [
            'enabled' => !empty($sla['enabled']),
            'astreinte' => !empty($sla['astreinte']),
            'tiers' => $this->sanitizeSlaTiers(is_array($sla['tiers'] ?? null) ? $sla['tiers'] : [], self::DEFAULT_SLA_TIERS),
            'ola_enabled' => !empty($sla['ola_enabled']),
            'ola_tiers' => $this->sanitizeSlaTiers(is_array($sla['ola_tiers'] ?? null) ? $sla['ola_tiers'] : [], self::DEFAULT_OLA_TIERS),
        ];
    }

    /**
     * Fills in every level from PRIORITY_LEVELS, falling back to $defaults for any level missing
     * or malformed in $tiers rather than leaving a gap a ticket could fall through. Shared by SLA
     * and OLA tables: same shape, different starting-point numbers ($defaults).
     *
     * @param array<int, array{tto_hours: int, ttr_hours: int}> $defaults
     * @return array<int, array{tto_hours: int, ttr_hours: int}>
     */
    private function sanitizeSlaTiers(array $tiers, array $defaults): array
    {
        $clean = [];
        foreach (self::PRIORITY_LEVELS as $key) {
            // PRIORITY_LEVELS is already a list of ints: a former `(string) $level` cast here was
            // misleading, not just redundant: PHP always normalizes a numeric-string array key back
            // to int (confirmed by PHPStan, which infers `array<int, ...>` for this method's actual
            // return shape despite the `array<string, ...>` docblock this cast was written to
            // match), so the cast never achieved a string-keyed array in the first place.
            $tier = is_array($tiers[$key] ?? null) ? $tiers[$key] : [];

            $clean[$key] = [
                'tto_hours' => max(1, (int) ($tier['tto_hours'] ?? $defaults[$key]['tto_hours'])),
                'ttr_hours' => max(1, (int) ($tier['ttr_hours'] ?? $defaults[$key]['ttr_hours'])),
            ];
        }

        return $clean;
    }

    private function sanitizeTimeString(string $time): string
    {
        return preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '08:00';
    }

    /**
     * @param array<mixed, mixed> $dayHours Raw POST shape: {day => {begin, end}}.
     * @return array<int, array{begin: string, end: string}>
     */
    private function sanitizeDayHours(array $dayHours): array
    {
        $clean = [];
        foreach ($dayHours as $day => $range) {
            $day = (int) $day;
            if ($day < 0 || $day > 6 || !is_array($range)) {
                continue;
            }
            $clean[$day] = [
                'begin' => $this->sanitizeTimeString((string) ($range['begin'] ?? '08:00')),
                'end' => $this->sanitizeTimeString((string) ($range['end'] ?? '18:00')),
            ];
        }

        return $clean;
    }
}
