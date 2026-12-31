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

namespace GlpiPlugin\Configurationglpiauto\Install;

use CronTask;
use DBConnection;
use DropdownTranslation;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusLog;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusSettings;
use GlpiPlugin\Configurationglpiauto\Antivirus\DocumentScanner;
use GlpiPlugin\Configurationglpiauto\AssetsignTriggerBuilder;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\Audit\AuditWatchCron;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\Knowledge\Guide;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgeSettings;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardCron;
use GlpiPlugin\Configurationglpiauto\Lookup;
use GlpiPlugin\Configurationglpiauto\NotificationTargetConfig;
use GlpiPlugin\Configurationglpiauto\PluginTemplate;
use GlpiPlugin\Configurationglpiauto\Profile;
use GlpiPlugin\Configurationglpiauto\Space\ServiceSpace;
use GlpiPlugin\Configurationglpiauto\StateBuilder;
use GlpiPlugin\Configurationglpiauto\Team\BadgeShare;
use GlpiPlugin\Configurationglpiauto\Team\Challenge;
use GlpiPlugin\Configurationglpiauto\Team\ChallengeCron;
use Migration;
use Notification;
use NotificationTemplate;

/**
 * Handles plugin install/uninstall. Kept out of hook.php so it can evolve independently, same
 * split as the sibling glpi-vulnerability-manager plugin.
 */
final class Installer
{
    private const PROFILES_TABLE = 'glpi_plugin_configurationglpiauto_profiles';

    private const CONFIGS_TABLE = 'glpi_plugin_configurationglpiauto_configs';

    private const FUELTYPES_TABLE = 'glpi_plugin_configurationglpiauto_fueltypes';

    private const HISTORY_TABLE = 'glpi_plugin_configurationglpiauto_history';

    // Issue #345 : cle Jira -> ticket GLPI importe (un nouvel import met a jour au lieu de recreer).
    private const JIRA_IMPORTS_TABLE = 'glpi_plugin_configurationglpiauto_jiraimports';
    private const EOL_CACHE_TABLE = \GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeCache::TABLE;

    private const CSV_IMPORT_PROFILES_TABLE = 'glpi_plugin_configurationglpiauto_csvimportprofiles';

    // Issue #320 : formulaires du catalogue construits par le plugin (mise à jour sans doublon).
    private const MANAGED_FORMS_TABLE = 'glpi_plugin_configurationglpiauto_managedforms';

    /**
     * Issue #572 : toutes les tables du plugin, sauvegardées avant la désinstallation et avant chaque
     * migration (Backup::TABLES) puis supprimées par uninstall(). Noms écrits en clair : les classes
     * qui les déclarent héritent du cœur, que les tests unitaires (sans GLPI) ne chargent pas ;
     * BackupTest vérifie qu'ils correspondent aux constantes de ces classes et aux tables installées.
     */
    public const TABLES = [
        self::PROFILES_TABLE,
        self::CONFIGS_TABLE,
        self::FUELTYPES_TABLE,
        self::HISTORY_TABLE,
        self::JIRA_IMPORTS_TABLE,
        self::CSV_IMPORT_PROFILES_TABLE,
        'glpi_plugin_configurationglpiauto_eolcaches',
        self::MANAGED_FORMS_TABLE,
        'glpi_plugin_configurationglpiauto_auditruns',
        'glpi_plugin_configurationglpiauto_loginattempts',
        'glpi_plugin_configurationglpiauto_loginblocks',
        'glpi_plugin_configurationglpiauto_antiviruslogs',
        'glpi_plugin_configurationglpiauto_guides',
        'glpi_plugin_configurationglpiauto_spaces',
        'glpi_plugin_configurationglpiauto_challenges',
        'glpi_plugin_configurationglpiauto_badgeshares',
    ];

    public function install(Migration $migration): bool
    {
        global $DB;

        $migration->setVersion(PLUGIN_CONFIGURATIONGLPIAUTO_VERSION);

        // Issue #390 : renomme d'abord les objets créés avec un tiret cadratin, pour que la suite
        // (et l'assistant) les retrouve sous leur nom actuel au lieu d'en créer un second.
        EmDashRename::migrate();

        $slaTiersSeed = null;
        $generalSettingsSeed = null;

        if (!$DB->tableExists(self::PROFILES_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::PROFILES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL,
                `description` text,
                `type` varchar(32) NOT NULL DEFAULT 'custom',
                `is_active` tinyint NOT NULL DEFAULT 1,
                `sort_order` int NOT NULL DEFAULT 0,
                `comment` text,
                `snapshot` longtext,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `type` (`type`),
                KEY `is_active` (`is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", self::PROFILES_TABLE, $DB->error()));

                return false;
            }

            $this->insertDefaultProfiles();
        } else {
            // Système de Blueprints (issue #113) : une ligne dont `snapshot` est renseigné EST un
            // Blueprint complet (instantané de `Config::getDefaults()`), pas seulement un
            // pointeur vers un `type` figé : voir GlpiPlugin\Configurationglpiauto\Blueprint\
            // BlueprintSerializer. `longtext` (pas `text`) : un `Config` complet avec ses ~8
            // champs déjà JSON-imbriqués peut dépasser la limite de 64 Ko de `text` une fois
            // réencodé (même leçon que la corrélation CPE d'un plugin jumeau de cet auteur cette
            // même session, qui a réellement dépassé cette limite sur une vraie donnée).
            // addField() est idempotent (no-op si la colonne existe déjà), pas besoin de
            // fieldExists() en plus, même convention que le reste de ce fichier.
            $migration->addField(self::PROFILES_TABLE, 'snapshot', 'longtext');
        }

        if (!$DB->tableExists(self::CONFIGS_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::CONFIGS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entity_mode` varchar(32) NOT NULL DEFAULT 'mono',
                `entity_tree` text,
                `configurationprofiles_id` int {$keySign} NOT NULL DEFAULT 0,
                `calendar_enabled` tinyint NOT NULL DEFAULT 0,
                `calendar_name` varchar(255) NOT NULL DEFAULT 'Horaires standard',
                `calendar_days` text,
                `calendar_begin` varchar(5) NOT NULL DEFAULT '08:00',
                `calendar_end` varchar(5) NOT NULL DEFAULT '18:00',
                `calendar_day_hours` text,
                `calendar_lunch_break_enabled` tinyint NOT NULL DEFAULT 0,
                `calendar_lunch_begin` varchar(5) NOT NULL DEFAULT '12:00',
                `calendar_lunch_end` varchar(5) NOT NULL DEFAULT '13:00',
                `calendar_holidays_enabled` tinyint NOT NULL DEFAULT 0,
                `branding_enabled` tinyint NOT NULL DEFAULT 0,
                `branding_primary_color` varchar(7) NOT NULL DEFAULT '#206bc4',
                `custom_palette_enabled` tinyint NOT NULL DEFAULT 0,
                `native_palette` varchar(32) NOT NULL DEFAULT '',
                `branding_per_client_enabled` tinyint NOT NULL DEFAULT 0,
                `sla_enabled` tinyint NOT NULL DEFAULT 0,
                `sla_tiers` text,
                `sla_astreinte` tinyint NOT NULL DEFAULT 0,
                `sla_escalation_enabled` tinyint NOT NULL DEFAULT 0,
                `sla_escalation_threshold_percent` int NOT NULL DEFAULT 75,
                `escalation_enabled` tinyint NOT NULL DEFAULT 0,
                `escalation_includes_n0` tinyint NOT NULL DEFAULT 0,
                `escalation_auto_n1_n2` tinyint NOT NULL DEFAULT 1,
                `escalation_auto_n2_n3` tinyint NOT NULL DEFAULT 1,
                `support_tier_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `ola_enabled` tinyint NOT NULL DEFAULT 0,
                `ola_tiers` text,
                `category_enabled` tinyint NOT NULL DEFAULT 0,
                `category_branches` text,
                `category_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `state_enabled` tinyint NOT NULL DEFAULT 0,
                `state_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `state_names` text,
                `general_ui_enabled` tinyint NOT NULL DEFAULT 0,
                `notifications_enabled` tinyint NOT NULL DEFAULT 0,
                `financial_info_enabled` tinyint NOT NULL DEFAULT 0,
                `project_task_states_enabled` tinyint NOT NULL DEFAULT 0,
                `satisfaction_survey_enabled` tinyint NOT NULL DEFAULT 0,
                `committee_validation_enabled` tinyint NOT NULL DEFAULT 0,
                `dashboard_enabled` tinyint NOT NULL DEFAULT 0,
                `audit_watch_enabled` tinyint NOT NULL DEFAULT 0,
                `audit_watch_state` text,
                `audit_report_only_on_change` tinyint NOT NULL DEFAULT 1,
                `audit_report_emails` text,
                `audit_report_state` text,
                `inventory_enabled` tinyint NOT NULL DEFAULT 0,
                `twofa_enforcement_enabled` tinyint NOT NULL DEFAULT 0,
                `twofa_profiles` text,
                `ticket_template_enabled` tinyint NOT NULL DEFAULT 0,
                `ticket_template_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `helpdesk_form_hide_fields` tinyint NOT NULL DEFAULT 0,
                `service_catalog_enabled` tinyint NOT NULL DEFAULT 0,
                `abroad_mission_form_enabled` tinyint NOT NULL DEFAULT 0,
                `wait_reasons_enabled` tinyint NOT NULL DEFAULT 0,
                `ldap_rights_enabled` tinyint NOT NULL DEFAULT 0,
                `ldap_rights_group_template` varchar(255) NOT NULL DEFAULT 'GLPI_{ENTITY}',
                `ldap_rights_profile` varchar(255) NOT NULL DEFAULT 'Admin',
                `ldap_function_rights` text,
                `mail_collectors_enabled` tinyint NOT NULL DEFAULT 0,
                `mail_collectors` text,
                `mail_reject_auto_replies` tinyint NOT NULL DEFAULT 1,
                `mail_reject_x_auto_response_suppress` tinyint NOT NULL DEFAULT 0,
                `mail_allowed_domains` varchar(255) NOT NULL DEFAULT '',
                `webhook_templates_enabled` tinyint NOT NULL DEFAULT 0,
                `webhook_teams_enabled` tinyint NOT NULL DEFAULT 1,
                `webhook_mattermost_enabled` tinyint NOT NULL DEFAULT 1,
                `webhook_siem_enabled` tinyint NOT NULL DEFAULT 1,
                `task_categories_enabled` tinyint NOT NULL DEFAULT 0,
                `task_templates_enabled` tinyint NOT NULL DEFAULT 0,
                `task_template_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `solution_library_enabled` tinyint NOT NULL DEFAULT 0,
                `solution_type_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `solution_template_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `followup_library_enabled` tinyint NOT NULL DEFAULT 0,
                `followup_library_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `validation_templates_enabled` tinyint NOT NULL DEFAULT 0,
                `validation_template_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `change_problem_templates_enabled` tinyint NOT NULL DEFAULT 0,
                `change_problem_template_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `locations_enabled` tinyint NOT NULL DEFAULT 0,
                `manufacturers_enabled` tinyint NOT NULL DEFAULT 0,
                `manufacturer_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `manufacturer_dictionary_enabled` tinyint NOT NULL DEFAULT 0,
                `dropdown_unicity_enabled` tinyint NOT NULL DEFAULT 1,
                `version_check` tinyint NOT NULL DEFAULT 1,
                `software_dictionary_enabled` tinyint NOT NULL DEFAULT 1,
                `os_dictionary_enabled` tinyint NOT NULL DEFAULT 1,
                `virtual_printers_ignored` tinyint NOT NULL DEFAULT 1,
                `software_categories_enabled` tinyint NOT NULL DEFAULT 1,
                `entity_inventory_rules_enabled` tinyint NOT NULL DEFAULT 0,
                `audit_ghost_days` int NOT NULL DEFAULT 30,
                `audit_warranty_days` int NOT NULL DEFAULT 30,
                `audit_eol_enabled` tinyint NOT NULL DEFAULT 0,
                `audit_eol_offline` tinyint NOT NULL DEFAULT 0,
                `audit_eol_days` int NOT NULL DEFAULT 180,
                `audit_eol_mapping` text,
                `audit_versions_gap` int NOT NULL DEFAULT 3,
                `audit_exposure_http` tinyint NOT NULL DEFAULT 1,
                `audit_exposure_exceptions` text,
                `audit_api_days` int NOT NULL DEFAULT 90,
                `audit_cron_late_factor` int NOT NULL DEFAULT 3,
                `audit_cron_stuck_hours` int NOT NULL DEFAULT 2,
                `audit_cron_essential` text,
                `audit_queue_max_pending` int NOT NULL DEFAULT 100,
                `audit_queue_max_age` int NOT NULL DEFAULT 2,
                `audit_health_exceptions` text,
                `audit_db_autoincrement` int NOT NULL DEFAULT 80,
                `audit_db_big_table` int NOT NULL DEFAULT 1024,
                `audit_retention_min` int NOT NULL DEFAULT 12,
                `audit_retention_min_other` int NOT NULL DEFAULT 1,
                `audit_retention_max` int NOT NULL DEFAULT 60,
                `audit_database_exceptions` text,
                `audit_unused_months` int NOT NULL DEFAULT 12,
                `audit_unused_exceptions` text,
                `audit_custom_checks` mediumtext,
                `referentials` mediumtext,
                `instance_environment` varchar(255) NOT NULL DEFAULT 'production',
                `instance_environment_label` varchar(255) NOT NULL DEFAULT '',
                `instance_banner_text` text,
                `instance_banner_login` tinyint NOT NULL DEFAULT 0,
                `instance_production_url` varchar(255) NOT NULL DEFAULT '',
                `loginguard_enabled` tinyint NOT NULL DEFAULT 0,
                `loginguard_threshold` int NOT NULL DEFAULT 5,
                `loginguard_window` int NOT NULL DEFAULT 15,
                `loginguard_duration` int NOT NULL DEFAULT 15,
                `loginguard_password_reset` tinyint NOT NULL DEFAULT 1,
                `loginguard_notify` tinyint NOT NULL DEFAULT 0,
                `loginguard_trusted` text,
                `loginguard_proxies` text,
                `loginguard_excluded` text,
                `audit_drift_objects` text,
                `kb_categories_enabled` tinyint NOT NULL DEFAULT 0,
                `kb_faq_enabled` tinyint NOT NULL DEFAULT 0,
                `document_management_enabled` tinyint NOT NULL DEFAULT 0,
                `document_management_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `planning_events_enabled` tinyint NOT NULL DEFAULT 0,
                `planning_events_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `project_taxonomy_enabled` tinyint NOT NULL DEFAULT 0,
                `project_taxonomy_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `project_task_templates_enabled` tinyint NOT NULL DEFAULT 0,
                `project_task_template_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `entity_logos_enabled` tinyint NOT NULL DEFAULT 0,
                `wait_reason_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `notification_branding_enabled` tinyint NOT NULL DEFAULT 0,
                `location_geocoding_enabled` tinyint NOT NULL DEFAULT 0,
                `location_geocoding_endpoint` varchar(255) NOT NULL DEFAULT 'https://nominatim.openstreetmap.org',
                `project_templates_enabled` tinyint NOT NULL DEFAULT 0,
                `request_type_translations_enabled` tinyint NOT NULL DEFAULT 0,
                `request_type_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `entity_native_address_enabled` tinyint NOT NULL DEFAULT 0,
                `user_categories_enabled` tinyint NOT NULL DEFAULT 0,
                `user_category_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `field_unicity_enabled` tinyint NOT NULL DEFAULT 0,
                `rss_feeds_enabled` tinyint NOT NULL DEFAULT 0,
                `line_operators_enabled` tinyint NOT NULL DEFAULT 0,
                `asset_types_enabled` tinyint NOT NULL DEFAULT 0,
                `asset_type_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `country_holidays_enabled` tinyint NOT NULL DEFAULT 0,
                `satisfaction_plugin_survey_enabled` tinyint NOT NULL DEFAULT 0,
                `vip_group_enabled` tinyint NOT NULL DEFAULT 0,
                `tag_library_enabled` tinyint NOT NULL DEFAULT 0,
                `assetsign_triggers_enabled` tinyint NOT NULL DEFAULT 0,
                `assetsign_trigger_fields` text,
                `grcmanager_ciso_group_enabled` tinyint NOT NULL DEFAULT 0,
                `grcmanager_periodic_reviews_enabled` tinyint NOT NULL DEFAULT 0,
                `grcmanager_risk_catalog_enabled` tinyint NOT NULL DEFAULT 0,
                `grcmanager_ai_risks_enabled` tinyint NOT NULL DEFAULT 0,
                `assetsign_setup_enabled` tinyint NOT NULL DEFAULT 0,
                `assetsign_company_name` varchar(255) NOT NULL DEFAULT '',
                `assetsign_charter_url` varchar(255) NOT NULL DEFAULT '',
                `validation_supervisor_routing_enabled` tinyint NOT NULL DEFAULT 0,
                `change_management_enabled` tinyint NOT NULL DEFAULT 0,
                `fire_safety_assets_enabled` tinyint NOT NULL DEFAULT 0,
                `fire_safety_asset_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `physical_security_assets_enabled` tinyint NOT NULL DEFAULT 0,
                `physical_security_asset_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `certificate_types_enabled` tinyint NOT NULL DEFAULT 0,
                `software_license_types_enabled` tinyint NOT NULL DEFAULT 0,
                `software_license_type_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `certificate_type_icons_enabled` tinyint NOT NULL DEFAULT 0,
                `recurring_ticket_library_enabled` tinyint NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", self::CONFIGS_TABLE, $DB->error()));

                return false;
            }

            (new Config())->add(Config::getDefaults() + ['id' => 1]);
        } else {
            // sla_tto_hours/sla_ttr_hours (flat) replaced by sla_tiers (JSON, one row per
            // priority level, Sprint 14): read the old singleton's flat value first (while the
            // columns still exist) so upgrading doesn't silently lose the existing setting; the
            // actual UPDATE happens after executeMigration() below, once sla_tiers physically
            // exists to write into.
            if ($DB->fieldExists(self::CONFIGS_TABLE, 'sla_tto_hours') && $DB->fieldExists(self::CONFIGS_TABLE, 'sla_ttr_hours')) {
                $row = $DB->request(['FROM' => self::CONFIGS_TABLE, 'WHERE' => ['id' => 1]])->current();
                if ($row !== null) {
                    $slaTiersSeed = array_fill_keys(
                        array_map('strval', Config::PRIORITY_LEVELS),
                        ['tto_hours' => max(1, (int) $row['sla_tto_hours']), 'ttr_hours' => max(1, (int) $row['sla_ttr_hours'])]
                    );
                }
            }
            $migration->dropField(self::CONFIGS_TABLE, 'sla_tto_hours');
            $migration->dropField(self::CONFIGS_TABLE, 'sla_ttr_hours');
            $migration->addField(self::CONFIGS_TABLE, 'sla_tiers', 'text');

            // Upgrade path for instances installed before these columns existed: addField() is
            // idempotent, unlike the raw CREATE TABLE above, same pattern already used on the
            // sibling glpi-vulnerability-manager plugin.
            $migration->addField(
                self::CONFIGS_TABLE,
                'configurationprofiles_id',
                'integer',
                ['value' => 0]
            );
            // entity_levels/level_labels/top_level_names (uniform-tree model) replaced by
            // entity_tree (arbitrary per-node tree, Sprint 9): dropField() is idempotent
            // (no-op if the column is already gone), same as addField().
            $migration->dropField(self::CONFIGS_TABLE, 'entity_levels');
            $migration->dropField(self::CONFIGS_TABLE, 'level_labels');
            $migration->dropField(self::CONFIGS_TABLE, 'top_level_names');
            $migration->addField(self::CONFIGS_TABLE, 'entity_tree', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'calendar_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'calendar_name', 'string', ['value' => 'Horaires standard']);
            $migration->addField(self::CONFIGS_TABLE, 'calendar_days', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'calendar_begin', 'string', ['value' => '08:00']);
            $migration->addField(self::CONFIGS_TABLE, 'calendar_end', 'string', ['value' => '18:00']);
            $migration->addField(self::CONFIGS_TABLE, 'calendar_holidays_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'branding_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'branding_primary_color', 'string', ['value' => '#206bc4']);
            $migration->addField(self::CONFIGS_TABLE, 'custom_palette_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'native_palette', 'string', ['value' => '']);
            $migration->addField(self::CONFIGS_TABLE, 'sla_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'sla_astreinte', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'sla_escalation_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'sla_escalation_threshold_percent', 'integer', ['value' => 75]);
            $migration->addField(self::CONFIGS_TABLE, 'escalation_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'escalation_includes_n0', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'escalation_auto_n1_n2', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'escalation_auto_n2_n3', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'support_tier_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'ola_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'ola_tiers', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'state_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'state_icons_enabled', 'bool', ['value' => 0]);
            // Explicit default (unlike category_branches's precedent, which addField()s with no
            // value and so comes back empty on upgrade): state_enabled alone used to create all 14
            // states unconditionally, so an upgrading install needs state_names seeded to "all 14"
            // to keep behaving the same on its next wizard run, not silently start creating zero.
            $migration->addField(self::CONFIGS_TABLE, 'state_names', 'text', ['value' => json_encode(StateBuilder::getStateNames(), JSON_UNESCAPED_UNICODE)]);
            $migration->addField(self::CONFIGS_TABLE, 'category_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'category_branches', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'category_icons_enabled', 'bool', ['value' => 0]);

            // general_settings_enabled (single all-or-nothing toggle) replaced by 6 independently
            // gated groups (Sprint 26): an admin could not, e.g., accept the satisfaction survey
            // without also getting the committee validation step. Read the old singleton's value
            // first (while the column still exists) so upgrading doesn't silently turn every group
            // off for an instance that had it on; the actual backfill happens after
            // executeMigration() below, same pattern as sla_tiers above.
            if ($DB->fieldExists(self::CONFIGS_TABLE, 'general_settings_enabled')) {
                $row = $DB->request(['FROM' => self::CONFIGS_TABLE, 'WHERE' => ['id' => 1]])->current();
                if ($row !== null) {
                    $generalSettingsSeed = (int) $row['general_settings_enabled'];
                }
            }
            $migration->addField(self::CONFIGS_TABLE, 'general_ui_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'notifications_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'financial_info_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'project_task_states_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'satisfaction_survey_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'committee_validation_enabled', 'bool', ['value' => 0]);
            $migration->dropField(self::CONFIGS_TABLE, 'general_settings_enabled');

            $migration->addField(self::CONFIGS_TABLE, 'ticket_template_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'ticket_template_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'helpdesk_form_hide_fields', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'service_catalog_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'wait_reasons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'ldap_rights_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'ldap_rights_group_template', 'string', ['value' => 'GLPI_{ENTITY}']);
            $migration->addField(self::CONFIGS_TABLE, 'ldap_rights_profile', 'string', ['value' => 'Admin']);
            $migration->addField(self::CONFIGS_TABLE, 'ldap_function_rights', 'text', ['value' => '[]']);
            $migration->addField(self::CONFIGS_TABLE, 'task_categories_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'task_templates_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'task_template_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'solution_library_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'solution_type_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'solution_template_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'followup_library_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'followup_library_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'validation_templates_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'validation_template_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'change_problem_templates_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'change_problem_template_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'locations_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'manufacturers_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'manufacturer_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'manufacturer_dictionary_enabled', 'bool', ['value' => 0]);
            // #298 : actif aussi sur une instance mise à jour : refuser un fabricant ou un modèle
            // en double n'enlève rien à personne, et c'est ce que l'administrateur attend.
            $migration->addField(self::CONFIGS_TABLE, 'dropdown_unicity_enabled', 'bool', ['value' => 1]);
            // #498 : composant commun « Version du plugin » (vérification de la dernière version sur
            // GitHub), activé par défaut comme dans les autres plugins ; désactivable sur la page de
            // configuration pour un serveur sans accès à Internet.
            $migration->addField(self::CONFIGS_TABLE, 'version_check', 'bool', ['value' => 1]);
            // #303 : coché par défaut, mais rien n'est créé avant que l'administrateur relance l'assistant.
            $migration->addField(self::CONFIGS_TABLE, 'software_dictionary_enabled', 'bool', ['value' => 1]);
            // #315 : cochés par défaut, rien n'est créé avant que l'administrateur relance l'assistant.
            $migration->addField(self::CONFIGS_TABLE, 'os_dictionary_enabled', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'virtual_printers_ignored', 'bool', ['value' => 1]);
            // #304 : catégories des logiciels courants.
            $migration->addField(self::CONFIGS_TABLE, 'software_categories_enabled', 'bool', ['value' => 1]);
            // #307 : règles d'entité à l'inventaire (plage IP, tag), saisies par entité.
            $migration->addField(self::CONFIGS_TABLE, 'entity_inventory_rules_enabled', 'bool', ['value' => 0]);
            // #306 : délais des contrôles du parc du mode Audit (jours, 0 = contrôle désactivé).
            $migration->addField(self::CONFIGS_TABLE, 'audit_ghost_days', 'integer', ['value' => 30]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_warranty_days', 'integer', ['value' => 30]);
            // #467 : fin de support (endoflife.date), facultative : rien n'est téléchargé avant activation.
            $migration->addField(self::CONFIGS_TABLE, 'audit_eol_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_eol_offline', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_eol_days', 'integer', ['value' => 180]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_eol_mapping', 'text');
            // #582 : écart (en versions publiées) qui rend critique le retard de GLPI ou d'un plugin, 0 = contrôle désactivé.
            $migration->addField(self::CONFIGS_TABLE, 'audit_versions_gap', 'integer', ['value' => 3]);
            // #606 : requêtes de l'audit vers la propre adresse de GLPI, exceptions justifiées (JSON).
            $migration->addField(self::CONFIGS_TABLE, 'audit_exposure_http', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_exposure_exceptions', 'text');
            // #612 : délai (en jours) sans utilisation d'un accès par API, 0 = utilisation non contrôlée.
            $migration->addField(self::CONFIGS_TABLE, 'audit_api_days', 'integer', ['value' => 90]);
            // #605 : santé des actions automatiques et de la file des notifications (seuils, 0 =
            // contrôle désactivé ; liste d'actions indispensables et exceptions en JSON).
            $migration->addField(self::CONFIGS_TABLE, 'audit_cron_late_factor', 'integer', ['value' => 3]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_cron_stuck_hours', 'integer', ['value' => 2]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_cron_essential', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'audit_queue_max_pending', 'integer', ['value' => 100]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_queue_max_age', 'integer', ['value' => 2]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_health_exceptions', 'text');
            // #607 et #613 : seuils de la base (%, Mio), durées conseillées des journaux (mois),
            // 0 = contrôle désactivé ; exceptions justifiées en JSON.
            $migration->addField(self::CONFIGS_TABLE, 'audit_db_autoincrement', 'integer', ['value' => 80]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_db_big_table', 'integer', ['value' => 1024]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_retention_min', 'integer', ['value' => 12]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_retention_min_other', 'integer', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_retention_max', 'integer', ['value' => 60]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_database_exceptions', 'text');
            // #616 : période regardée par « Configuration inutilisée » (mois, 0 = contrôle désactivé) et
            // exceptions justifiées en JSON.
            $migration->addField(self::CONFIGS_TABLE, 'audit_unused_months', 'integer', ['value' => 12]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_unused_exceptions', 'text');
            // #614 : contrôles personnalisés de l'audit (JSON).
            $migration->addField(self::CONFIGS_TABLE, 'audit_custom_checks', 'mediumtext');
            // #595 : référentiels importés repris dans un Blueprint (JSON).
            $migration->addField(self::CONFIGS_TABLE, 'referentials', 'mediumtext');
            // #581 : environnement de l'instance ; production par défaut, donc aucun bandeau sur
            // une instance mise à jour tant que l'administrateur ne choisit pas un autre environnement.
            $migration->addField(self::CONFIGS_TABLE, 'instance_environment', 'string', ['value' => 'production']);
            $migration->addField(self::CONFIGS_TABLE, 'instance_environment_label', 'string', ['value' => '']);
            $migration->addField(self::CONFIGS_TABLE, 'instance_banner_text', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'instance_banner_login', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'instance_production_url', 'string', ['value' => '']);
            // #579 : protection facultative contre les essais répétés de mot de passe, désactivée.
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_threshold', 'integer', ['value' => 5]);
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_window', 'integer', ['value' => 15]);
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_duration', 'integer', ['value' => 15]);
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_password_reset', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_notify', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_trusted', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_proxies', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'loginguard_excluded', 'text');
            // #468 : familles comparées au dernier Blueprint appliqué (vide = toutes).
            $migration->addField(self::CONFIGS_TABLE, 'audit_drift_objects', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'kb_categories_enabled', 'bool', ['value' => 0]);
            // #143/#144: explicit default 1 (unlike the plain addField()-with-no-value precedent
            // above): this seeds two ready-to-read FAQ articles, not an empty structure an admin
            // still has to fill in themselves, so an upgrading instance gets them the same as a
            // fresh install unless the admin actively unchecks the wizard's new checkbox.
            $migration->addField(self::CONFIGS_TABLE, 'kb_faq_enabled', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'document_management_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'document_management_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'planning_events_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'planning_events_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'branding_per_client_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'project_taxonomy_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'project_taxonomy_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'project_task_templates_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'project_task_template_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'entity_logos_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'wait_reason_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'notification_branding_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'location_geocoding_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'location_geocoding_endpoint', 'string', ['value' => 'https://nominatim.openstreetmap.org']);
            $migration->addField(self::CONFIGS_TABLE, 'project_templates_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'request_type_translations_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'entity_native_address_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'user_categories_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'user_category_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'field_unicity_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'rss_feeds_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'line_operators_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'asset_types_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'asset_type_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'country_holidays_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'satisfaction_plugin_survey_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'vip_group_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'tag_library_enabled', 'bool', ['value' => 0]);
            // Issue #283 : décoché à la mise à jour (comme les autres intégrations de plugins tiers),
            // liste des déclencheurs pré-remplie pour qu'il suffise de cocher la case.
            $migration->addField(self::CONFIGS_TABLE, 'assetsign_triggers_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'assetsign_trigger_fields', 'text', ['value' => json_encode(array_keys(AssetsignTriggerBuilder::TRIGGERS))]);
            $migration->addField(self::CONFIGS_TABLE, 'validation_supervisor_routing_enabled', 'bool', ['value' => 0]);
            // Issue #472 : groupe CAB, approbation des changements normaux, changements standard.
            $migration->addField(self::CONFIGS_TABLE, 'change_management_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'calendar_day_hours', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'calendar_lunch_break_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'calendar_lunch_begin', 'string', ['value' => '12:00']);
            $migration->addField(self::CONFIGS_TABLE, 'calendar_lunch_end', 'string', ['value' => '13:00']);
            $migration->addField(self::CONFIGS_TABLE, 'software_license_types_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'software_license_type_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'fire_safety_assets_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'fire_safety_asset_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'physical_security_assets_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'physical_security_asset_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'request_type_icons_enabled', 'bool', ['value' => 0]);
            // Issue #339 : décoché à la mise à jour, comme les autres intégrations de plugins.
            $migration->addField(self::CONFIGS_TABLE, 'grcmanager_ciso_group_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'grcmanager_periodic_reviews_enabled', 'bool', ['value' => 0]);
            // Issue #339 : risques types du catalogue de GRC Manager dans son registre (opt-in).
            $migration->addField(self::CONFIGS_TABLE, 'grcmanager_risk_catalog_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'grcmanager_ai_risks_enabled', 'bool', ['value' => 0]);
            // Issue #339 : entreprise et lien de la charte pour assetsign.
            $migration->addField(self::CONFIGS_TABLE, 'assetsign_setup_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'assetsign_company_name', 'string', ['value' => '']);
            $migration->addField(self::CONFIGS_TABLE, 'assetsign_charter_url', 'string', ['value' => '']);
            $migration->addField(self::CONFIGS_TABLE, 'inventory_enabled', 'bool', ['value' => 0]);
            // Issue #464 : double authentification des profils à privilèges, décochée par défaut.
            $migration->addField(self::CONFIGS_TABLE, 'twofa_enforcement_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'twofa_profiles', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'certificate_types_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'certificate_type_icons_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'recurring_ticket_library_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'abroad_mission_form_enabled', 'bool', ['value' => 0]);
            // Guide ITIL complet (issue #124) : voir DashboardBuilder : purement additif, même
            // valeur par défaut que les autres réglages généraux.
            $migration->addField(self::CONFIGS_TABLE, 'dashboard_enabled', 'bool', ['value' => 1]);
            // Analyse continue (issue #131) : voir AuditWatchCron : purement additif, même valeur
            // par défaut que les autres réglages généraux. `audit_watch_state` n'a volontairement
            // pas de valeur par défaut : jamais saisi via l'assistant, uniquement écrit par
            // AuditWatchCron/remis à zéro par front/audit.php.
            $migration->addField(self::CONFIGS_TABLE, 'audit_watch_enabled', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_watch_state', 'text');
            // Issue #285 : rapport d'audit périodique (voir AuditReportCron).
            $migration->addField(self::CONFIGS_TABLE, 'audit_report_only_on_change', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'audit_report_emails', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'audit_report_state', 'text');
            // Issue #429 : réception des tickets par e-mail (collecteurs et règles).
            $migration->addField(self::CONFIGS_TABLE, 'mail_collectors_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'mail_collectors', 'text');
            $migration->addField(self::CONFIGS_TABLE, 'mail_reject_auto_replies', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'mail_reject_x_auto_response_suppress', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'mail_allowed_domains', 'string', ['value' => '']);
            // Issue #471 : modèles de webhooks natifs (Teams, Mattermost, SIEM), créés désactivés.
            $migration->addField(self::CONFIGS_TABLE, 'webhook_templates_enabled', 'bool', ['value' => 0]);
            $migration->addField(self::CONFIGS_TABLE, 'webhook_teams_enabled', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'webhook_mattermost_enabled', 'bool', ['value' => 1]);
            $migration->addField(self::CONFIGS_TABLE, 'webhook_siem_enabled', 'bool', ['value' => 1]);
        }

        // Flat CommonDropdown table, GLPI has no native "fuel type" concept: same minimal shape
        // as glpi_manufacturers (id/name/comment/dates), no entities_id: a fuel type is a universal
        // reference value, not scoped to any one entity. Target of VehicleAssetBuilder's
        // "Type de carburant" DropdownType custom field.
        if (!$DB->tableExists(self::FUELTYPES_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::FUELTYPES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) DEFAULT NULL,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", self::FUELTYPES_TABLE, $DB->error()));

                return false;
            }
        }

        // Fonctionnalité de Rollback (issue #114) : une ligne EST un Blueprint complet (même format
        // que GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer::export(), voir
        // ConfigHistory dans le même namespace) - `is_manual=0` pour un instantané automatique
        // (capturé juste avant chaque écrasement réel de Config, purgé au-delà des 20 plus récents),
        // `is_manual=1` pour un point de sauvegarde créé explicitement par un administrateur (jamais
        // purgé automatiquement). `longtext`, même raison que PROFILES_TABLE.snapshot ci-dessus.
        if (!$DB->tableExists(self::HISTORY_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::HISTORY_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `is_manual` tinyint NOT NULL DEFAULT 0,
                `label` varchar(255) DEFAULT NULL,
                `snapshot` longtext,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `is_manual` (`is_manual`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", self::HISTORY_TABLE, $DB->error()));

                return false;
            }
        }

        // Historique lisible : les sauvegardes automatiques sans libellé reçoivent le leur, et la
        // liste affiche par défaut le type et la date (elle n'affichait qu'un numéro).
        $DB->update(self::HISTORY_TABLE, ['label' => ConfigHistory::automaticLabel()], ['is_manual' => 0, 'OR' => [['label' => null], ['label' => '']]]);
        if (countElementsInTable('glpi_displaypreferences', ['itemtype' => ConfigHistory::class, 'users_id' => 0]) === 0) {
            foreach ([2 => 1, 19 => 2] as $num => $rank) {
                $DB->insert('glpi_displaypreferences', ['itemtype' => ConfigHistory::class, 'num' => $num, 'rank' => $rank, 'users_id' => 0, 'interface' => 'central']);
            }
        }

        if (!$DB->tableExists(self::JIRA_IMPORTS_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::JIRA_IMPORTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `source` varchar(255) NOT NULL DEFAULT 'jira',
                `jira_key` varchar(100) NOT NULL,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `last_comment_date` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `source_key` (`source`, `jira_key`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", self::JIRA_IMPORTS_TABLE, $DB->error()));

                return false;
            }
        }
        // Issue #430 : la table sert aussi à l'import CSV générique. L'identifiant d'origine est
        // unique par source (« jira », « csv:<outil> ») : un ticket « 42 » d'un tableur ne se
        // confond pas avec la clé Jira « 42 ». Les correspondances existantes restent « jira ».
        $migration->addField(self::JIRA_IMPORTS_TABLE, 'source', 'string', ['value' => 'jira', 'after' => 'id']);
        $migration->dropKey(self::JIRA_IMPORTS_TABLE, 'jira_key');
        $migration->addKey(self::JIRA_IMPORTS_TABLE, ['source', 'jira_key'], 'source_key', 'UNIQUE');

        // Issue #467 : cache des dates endoflife.date, par produit.
        if (!$DB->tableExists(self::EOL_CACHE_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::EOL_CACHE_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `product` varchar(64) NOT NULL,
                `cycles` longtext,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `product` (`product`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s
", self::EOL_CACHE_TABLE, $DB->error()));

                return false;
            }
        }

        // Issue #430 : modèles de correspondance des colonnes de l'import CSV générique.
        if (!$DB->tableExists(self::CSV_IMPORT_PROFILES_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::CSV_IMPORT_PROFILES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `type` varchar(255) NOT NULL DEFAULT 'ticket',
                `name` varchar(255) NOT NULL DEFAULT '',
                `settings` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `type_name` (`type`,`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", self::CSV_IMPORT_PROFILES_TABLE, $DB->error()));

                return false;
            }
        } else {
            // Issue #595 : la table garde aussi les correspondances de l'import des référentiels ; le
            // même nom peut servir pour chaque type d'import.
            $migration->addField(self::CSV_IMPORT_PROFILES_TABLE, 'type', 'string', ['value' => 'ticket', 'after' => 'id']);
            $migration->dropKey(self::CSV_IMPORT_PROFILES_TABLE, 'name');
            $migration->addKey(self::CSV_IMPORT_PROFILES_TABLE, ['type', 'name'], 'type_name', 'UNIQUE');
        }

        // Issue #320 : empreintes des formulaires du catalogue construits par le plugin, pour les
        // mettre à jour à la relance de l'assistant sans écraser les retouches d'un administrateur
        // (voir GlpiPlugin\Configurationglpiauto\ManagedForm).
        if (!$DB->tableExists(self::MANAGED_FORMS_TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . self::MANAGED_FORMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `form_key` varchar(100) NOT NULL,
                `forms_forms_id` int {$keySign} NOT NULL DEFAULT 0,
                `definition_hash` varchar(64) NOT NULL DEFAULT '',
                `structure_hash` varchar(64) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `form_key` (`form_key`),
                KEY `forms_forms_id` (`forms_forms_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", self::MANAGED_FORMS_TABLE, $DB->error()));

                return false;
            }
        }

        // ITIL/ISO27001 ne sont pas des tailles d'organisation, ce sont des cadres de bonnes
        // pratiques que n'importe quel profil peut suivre : retires de la liste des profils
        // proposes (Sprint 11, voir ConfigurationProfile::getSuggestedDefaults()). Desactivation,
        // pas suppression : une Config existante pourrait encore pointer dessus via
        // configurationprofiles_id, et l'etape 1 du wizard filtre deja is_active=1 donc l'effet
        // visible est immediat sans perte de donnees.
        $DB->update(self::PROFILES_TABLE, ['is_active' => 0], ['type' => ['iso27001', 'itil']]);

        // PME/ETI/Grande entreprise renvoyaient des suggestions identiques une fois taille et
        // cadre de bonnes pratiques distingues (Sprint 11) : trois options avec des sigles
        // differents qui font la meme chose, c'est trompeur. Fusionnees en une seule option en
        // francais clair (Sprint 12), meme logique de desactivation que ci-dessus.
        $DB->update(self::PROFILES_TABLE, ['is_active' => 0], ['type' => ['sme', 'eti', 'enterprise']]);
        $DB->update(self::PROFILES_TABLE, ['name' => 'Installation simple', 'description' => 'Un seul site, pas de sous-structure'], ['type' => 'minimal']);
        $DB->update(self::PROFILES_TABLE, ['name' => 'Plusieurs entreprises clientes', 'description' => 'Vous gérez GLPI pour le compte d\'autres entreprises'], ['type' => 'msp']);
        if (!Lookup::loadFirst(new ConfigurationProfile(), ['type' => 'multi_site'])) {
            (new ConfigurationProfile())->add([
                'name' => 'Plusieurs sites ou services',
                'type' => 'multi_site',
                'description' => 'Une seule entreprise, plusieurs équipes ou sites',
                'sort_order' => 2,
                'is_active' => 1,
            ]);
        }

        // Sprint 14 bug fix: SlaBuilder-created rules were missing is_recursive=1, so GLPI's
        // RuleCollection only ever evaluated them for the rule's own entities_id (root, 0): never
        // for a ticket created in any sub-entity, which is the only kind of entity this plugin
        // ever actually assigns an SLA to. Confirmed by creating a real ticket in a sub-entity and
        // finding slas_id_tto/slas_id_ttr stayed 0. Fixes rules created by earlier sprints too;
        // new ones are already created correctly (see SlaBuilder::assignOne()).
        $DB->update('glpi_rules', ['is_recursive' => 1], ['sub_type' => 'RuleTicket', 'name' => ['LIKE', 'SLA standard%']]);

        // Sprint 16's "one category per ITIL type" (Incidents/Demandes/Problèmes/Changements) was
        // replaced in Sprint 17 by a real topical category tree: Ticket already has a native
        // `type` field for Incident/Demande, and Problem/Change are already their own GLPI object
        // types, so a category per type never added anything. ITILCategory has no is_active flag
        // to soft-disable with, so this just hides the 4 old root categories from ticket creation
        // (is_helpdeskvisible=0) instead of deleting real GLPI objects that could already have
        // tickets attached: restricted to root-level (itilcategories_id=0) exact-name matches to
        // avoid touching anything an admin created themselves with the same name.
        $DB->update(
            'glpi_itilcategories',
            ['is_helpdeskvisible' => 0],
            ['itilcategories_id' => 0, 'name' => ['Incidents', 'Demandes', 'Problèmes', 'Changements']]
        );

        // Renamed to a vendor-neutral name (user feedback: not every organization is on
        // Microsoft 365): restricted to this exact, distinctive name so nothing an admin created
        // independently gets touched. `add()`/`update()` on this category elsewhere always match
        // by current name, so an already-created row has to be renamed here too, not just in
        // CategoryBuilder::CATEGORIES, or the next wizard run would create a duplicate instead of
        // reusing it.
        $DB->update(
            'glpi_itilcategories',
            ['name' => 'Messagerie & Collaboration'],
            ['name' => 'Microsoft 365 / Workspace']
        );
        // The icon translation's value is only set once at creation (CategoryBuilder::buildNode()
        // never updates it on reuse): has to be fixed up here too, or it keeps showing the old
        // name text next to the (unchanged) icon.
        $renamedCategory = $DB->request(['FROM' => 'glpi_itilcategories', 'WHERE' => ['name' => 'Messagerie & Collaboration']])->current();
        if ($renamedCategory !== null) {
            $DB->update(
                'glpi_dropdowntranslations',
                ['value' => '🟧 Messagerie & Collaboration'],
                [
                    'itemtype' => 'ITILCategory',
                    'items_id' => $renamedCategory['id'],
                    'field' => 'name',
                    'value' => '🟧 Microsoft 365 / Workspace',
                ]
            );
            // GLPI auto-derives a second "completename" translation (breadcrumb path, e.g. "IT &
            // SI > Microsoft 365 / Workspace") from the "name" one whenever it's created: fixing
            // the "name" row above doesn't touch it, it has to be explicitly regenerated.
            DropdownTranslation::regenerateAllCompletenameTranslationsFor('ITILCategory', $renamedCategory['id']);
        }
        // Same vendor-neutral rename for the matching Service Catalog form (Sprint 23).
        $DB->update(
            'glpi_forms_forms',
            ['name' => "Demande d'accès à un espace collaboratif d'équipe"],
            ['name' => 'Demande d\'accès à un espace Teams / SharePoint']
        );

        // Service Catalog rubrics/forms created before ServiceCatalogBuilder set `illustration`
        // (Sprint 23's first version) are stuck with GLPI's generic default icon
        // (IllustrationManager::DEFAULT_ILLUSTRATION) forever, since it's only set at creation -
        // backfilled here, guarded to not overwrite anything an admin already customized by hand.
        $branchIllustrations = [
            '💻 IT & SI' => 'asset-desktop-1',
            '🏢 Bâtiment & Moyens Généraux' => 'building',
            '🚗 Flotte Automobile & Mobilité' => 'car',
            '👤 Ressources Humaines' => 'group',
            '🛒 Achats & Logistique' => 'order-supplies',
            '🔐 Sécurité & Protection des Personnes' => 'security',
            '🧹 Services Généraux & Vie au Travail' => 'inventory',
            '📄 Administratif, Juridique & Finance' => 'legal',
            '📢 Communication & Marketing' => 'presentation',
            '📋 Qualité, QHSE & Conformité' => 'diagnostic',
            '⚙️ Maintenance Industrielle & Technique' => 'factory',
        ];
        foreach ($branchIllustrations as $categoryName => $illustration) {
            $DB->update(
                'glpi_forms_categories',
                ['illustration' => $illustration],
                ['name' => $categoryName, 'forms_categories_id' => 0, 'illustration' => '']
            );
            $formCategory = $DB->request(['FROM' => 'glpi_forms_categories', 'WHERE' => ['name' => $categoryName, 'forms_categories_id' => 0]])->current();
            if ($formCategory !== null) {
                $DB->update(
                    'glpi_forms_forms',
                    ['illustration' => $illustration],
                    ['forms_categories_id' => $formCategory['id'], 'illustration' => '']
                );
            }
        }

        // Issue #579 : essais de connexion notés et blocages de la protection des connexions.
        if (!$this->installLoginGuardTables()) {
            return false;
        }

        // Issue #580 : journal des documents refusés par l'analyse antivirus.
        if (!$this->installAntivirusLogTable()) {
            return false;
        }

        // Issue #349 : parcours guidés de la base de connaissances.
        if (!$this->installGuidesTable()) {
            return false;
        }

        // Issue #473 : espaces de service en brouillon et trace de ce qu'ils ont créé.
        if (!$this->installSpacesTable()) {
            return false;
        }

        // Issue #337 : défis d'équipe et accords de partage des badges.
        if (!$this->installTeamTables()) {
            return false;
        }

        // Issue #466 : historique des audits (note de durcissement et statut de chaque contrôle).
        if (!$DB->tableExists(\GlpiPlugin\Configurationglpiauto\Audit\AuditHistory::TABLE)) {
            $charset   = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

            $query = "CREATE TABLE `" . \GlpiPlugin\Configurationglpiauto\Audit\AuditHistory::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `date_creation` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `source` varchar(20) NOT NULL DEFAULT 'page',
                `score` tinyint unsigned DEFAULT NULL,
                `statuses` text,
                `database_size` bigint unsigned DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `date_creation` (`date_creation`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", \GlpiPlugin\Configurationglpiauto\Audit\AuditHistory::TABLE, $DB->error()));

                return false;
            }
        } else {
            // #613 : taille de la base à chaque audit, pour en montrer l'évolution.
            $migration->addField(\GlpiPlugin\Configurationglpiauto\Audit\AuditHistory::TABLE, 'database_size', 'bigint unsigned DEFAULT NULL');
        }

        Profile::install($migration);

        $migration->executeMigration();

        if ($slaTiersSeed !== null) {
            $DB->update(self::CONFIGS_TABLE, ['sla_tiers' => json_encode($slaTiersSeed)], ['id' => 1]);
        }

        if ($generalSettingsSeed !== null) {
            $DB->update(self::CONFIGS_TABLE, [
                'general_ui_enabled' => $generalSettingsSeed,
                'notifications_enabled' => $generalSettingsSeed,
                'financial_info_enabled' => $generalSettingsSeed,
                'project_task_states_enabled' => $generalSettingsSeed,
                'satisfaction_survey_enabled' => $generalSettingsSeed,
                'committee_validation_enabled' => $generalSettingsSeed,
            ], ['id' => 1]);
        }

        // Retroactive fix for a real bug found live: CalendarBuilder never set entities_id/
        // is_recursive when creating a calendar, silently defaulting to root + *not* recursive -
        // every calendar this plugin ever created was invisible from any sub-entity's own admin
        // context, even though the entity's calendars_id still correctly pointed to it. Scoped by
        // name prefix (this plugin's own naming, "Horaires standard"/"Horaires - <name>") rather
        // than blindly touching every row in glpi_calendars, which could include calendars this
        // plugin never created (GLPI's own native "Default" among them).
        $DB->update('glpi_calendars', ['is_recursive' => 1], [
            'entities_id' => 0,
            'is_recursive' => 0,
            ['OR' => [
                'name' => 'Horaires standard',
                ['name' => ['LIKE', "Horaires \u{2014} %"]],
                ['name' => ['LIKE', 'Horaires - %']],
            ]],
        ]);

        // Tâches automatiques (issues #131, #285, #579), extraites dans registerCronTasks() pour être
        // réenregistrées quand une désinstallation est refusée faute de sauvegarde (#572).
        self::registerCronTasks();
        $this->seedAuditReportNotification();
        $this->seedLoginBlockedNotification();
        $this->seedAntivirusRefusedNotification();

        // grcmanager #362 : identifiants des gabarits et catégories d'arrivée et de départ déjà
        // créés par une version antérieure (lus par assetsign).
        \GlpiPlugin\Configurationglpiauto\StaffMovement::recordExisting();
        // grcmanager #372 : sous-catégorie « Sécurité SI » renommée, puis identifiants de la branche
        // déjà créée par une version antérieure (lus par grcmanager).
        \GlpiPlugin\Configurationglpiauto\SecurityCategories::renameLegacy();
        \GlpiPlugin\Configurationglpiauto\SecurityCategories::recordExisting();
        \GlpiPlugin\Configurationglpiauto\SecurityCategories::addMissing();
        // grcmanager #380 : couleur de la charte des notifications déjà appliquée par une version
        // antérieure (lue par grcmanager pour ses rappels).
        \GlpiPlugin\Configurationglpiauto\NotificationBrandingBuilder::recordExisting();

        return true;
    }

    /**
     * Tâches automatiques du plugin, enregistrées si absentes (CronTask::register() ne crée pas de
     * doublon : une tâche existante garde ses réglages). Appelée aussi quand la désinstallation est
     * refusée faute de sauvegarde (#572) : le cœur a retiré les tâches avant d'appeler la
     * désinstallation du plugin.
     */
    public static function registerCronTasks(): void
    {
        // Analyse continue (issue #131) : enregistre la tâche planifiée une seule fois (CronTask::
        // register() vérifie déjà les doublons via getFromDBbyName) : jamais active tant que
        // l'assistant ne l'active pas explicitement (voir GeneralSettingsBuilder::
        // enableAuditWatch()), même raisonnement que inventory_enabled : un comportement en tâche
        // de fond nouveau, pas juste un contenu généré.
        CronTask::register(AuditWatchCron::class, 'auditwatch', WEEK_TIMESTAMP, [
            'state' => CronTask::STATE_DISABLE,
            'mode'  => CronTask::MODE_INTERNAL,
        ]);

        // Rapport d'audit périodique (issue #285) : même principe, désactivé tant que
        // l'administrateur ne l'active pas (front/audit.php), plus sa notification modifiable.
        CronTask::register(AuditReportCron::class, AuditReportCron::TASK_NAME, WEEK_TIMESTAMP, [
            'state' => CronTask::STATE_DISABLE,
            'mode'  => CronTask::MODE_INTERNAL,
        ]);
        // Issue #579 : purge quotidienne des essais notés par la protection des connexions (tables du
        // plugin seulement, vides tant que la protection n'est pas activée).
        CronTask::register(LoginGuardCron::class, LoginGuardCron::TASK_NAME, DAY_TIMESTAMP, [
            'state' => CronTask::STATE_WAITING,
            'mode'  => CronTask::MODE_INTERNAL,
        ]);
        // Issue #337 : résultat des défis terminés. Ne fait rien tant que les défis sont désactivés.
        CronTask::register(ChallengeCron::class, ChallengeCron::TASK_NAME, DAY_TIMESTAMP, [
            'state' => CronTask::STATE_WAITING,
            'mode'  => CronTask::MODE_INTERNAL,
        ]);
    }

    public function uninstall(Migration $migration): bool
    {
        global $DB;

        // Undoes PaletteBuilder::apply()'s custom-theme write if it's still the active choice -
        // PaletteBuilder itself already reverts this the moment the wizard is re-run with the
        // custom palette unchecked, but nothing did so on a straight uninstall: GLPI's own
        // ThemeManager keeps listing/serving a theme file whose owning plugin no longer exists,
        // and every user with no personal palette preference stays stuck on it.
        $paletteConfig = \Config::getConfigurationValues('core', ['palette']);
        if (($paletteConfig['palette'] ?? '') === 'cga_custom') {
            \Config::setConfigurationValues('core', ['palette' => '']);
        }
        $themePath = GLPI_THEMES_DIR . '/cga_custom.scss';
        if (is_file($themePath)) {
            unlink($themePath); // nosemgrep: php.lang.security.unlink-use.unlink-use
        }

        // Analyse continue (issue #131) : retire la tâche planifiée que ce plugin enregistre
        // (CronTask::unregister() matche par préfixe d'itemtype, voir sa propre docblock) : avant
        // les DROP TABLE ci-dessous, même ordre que le reste de cette méthode (défaire d'abord ce
        // qui dépend de GLPI cœur, puis les tables propres au plugin).
        CronTask::unregister('configurationglpiauto');

        // Issue #285 : notification et modèle du rapport d'audit (purge en cascade de leurs
        // cibles/traductions via les classes GLPI).
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => Config::class]]) as $row) {
            (new Notification())->delete(['id' => $row['id']], true);
        }
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => Config::class]]) as $row) {
            (new NotificationTemplate())->delete(['id' => $row['id']], true);
        }

        // Lignes des tables du cœur rattachées aux objets du plugin (contrôle commun
        // parime/glpi-plugin-security) : historique, préférences d'affichage, notes, recherches
        // enregistrées, liens de documents (par la classe du cœur).
        $pluginItemtype = ['LIKE', 'GlpiPlugin\\\\Configurationglpiauto\\\\%'];
        (new \Document_Item())->deleteByCriteria(['itemtype' => $pluginItemtype], true);
        // Champ « type_carburant » du type d'actif Véhicule : sa liste est une classe de ce plugin, qui
        // n'existera plus. Le type d'actif et ses autres champs restent : ils portent les données de
        // l'administrateur.
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_assets_customfielddefinitions',
                'WHERE'  => ['itemtype' => $pluginItemtype],
            ]) as $row
        ) {
            (new \Glpi\Asset\CustomFieldDefinition())->delete(['id' => $row['id']], true);
        }
        foreach (['glpi_displaypreferences', 'glpi_notepads', 'glpi_savedsearches'] as $table) {
            $DB->delete($table, ['itemtype' => $pluginItemtype]);
        }
        $DB->delete('glpi_logs', ['OR' => [['itemtype' => $pluginItemtype], ['itemtype_link' => $pluginItemtype]]]);

        foreach (self::TABLES as $table) {
            $DB->doQuery("DROP TABLE IF EXISTS `" . $table . "`");
        }
        AntivirusSettings::uninstall();
        \GlpiPlugin\Configurationglpiauto\Workday\WorkdaySettings::uninstall();
        KnowledgeSettings::uninstall();
        \GlpiPlugin\Configurationglpiauto\Team\TeamSettings::uninstall();

        Profile::uninstall();
        \GlpiPlugin\Configurationglpiauto\StaffMovement::uninstall();
        \GlpiPlugin\Configurationglpiauto\SecurityCategories::uninstall();
        \GlpiPlugin\Configurationglpiauto\NotificationBrandingBuilder::uninstall();
        \GlpiPlugin\Configurationglpiauto\PluginVersion::uninstall('configurationglpiauto');

        return true;
    }

    /**
     * Issue #285 : notification « Rapport d'audit périodique » + modèle (FR par défaut, EN pour les
     * destinataires en anglais), destinataire par défaut l'administrateur GLPI. Idempotent : jamais
     * recréée si elle existe (l'administrateur a pu modifier modèle et destinataires).
     */
    private function seedAuditReportNotification(): void
    {
        global $DB;

        $exists = $DB->request([
            'FROM'  => 'glpi_notifications',
            'WHERE' => ['itemtype' => Config::class, 'event' => AuditReportCron::EVENT],
        ])->count() > 0;
        if ($exists) {
            return;
        }

        $templateId = (new NotificationTemplate())->add([
            'name'     => 'Configuration GLPI Auto - Rapport d\'audit périodique',
            'itemtype' => Config::class,
            'comment'  => 'Envoyé par la tâche automatique « auditreport » (issue #285).',
        ]);

        $translations = [
            '' => [
                'subject' => 'Rapport d\'audit : ##audit.critical## en échec, ##audit.warning## en alerte',
                'intro'   => 'Rapport d\'audit de configuration du ##audit.date##',
                'summary' => 'Contrôles exécutés : ##audit.total## - OK : ##audit.ok## - en alerte : ##audit.warning## - en échec : ##audit.critical##',
                'todo'    => 'Points à traiter',
                'reco'    => 'Recommandation',
                'refs'    => 'Mesures concernées (indicatif)',
                'link'    => 'Ouvrir l\'audit dans GLPI',
                'sep'     => ' : ',
            ],
            'en_GB' => [
                'subject' => 'Audit report: ##audit.critical## failing, ##audit.warning## warning',
                'intro'   => 'Configuration audit report of ##audit.date##',
                'summary' => 'Checks run: ##audit.total## - OK: ##audit.ok## - warning: ##audit.warning## - failing: ##audit.critical##',
                'todo'    => 'Items to address',
                'reco'    => 'Recommendation',
                'refs'    => 'Related controls (indicative)',
                'link'    => 'Open the audit in GLPI',
                'sep'     => ': ',
            ],
        ];
        foreach ($translations as $language => $t) {
            $DB->insert('glpi_notificationtemplatetranslations', [
                'notificationtemplates_id' => $templateId,
                'language'                 => $language,
                'subject'                  => $t['subject'],
                'content_text'             => $t['intro'] . "\n\n" . $t['summary'] . "\n##audit.evolution##\n\n"
                    . $t['todo'] . rtrim($t['sep']) . "\n##FOREACHproblems##- [##problem.severity##] ##problem.title## (##problem.domain##)\n"
                    . "  " . $t['reco'] . $t['sep'] . "##problem.recommendation##\n##IFproblem.references##  " . $t['refs'] . $t['sep'] . "##problem.references##\n##ENDIFproblem.references####ENDFOREACHproblems##\n"
                    . $t['link'] . $t['sep'] . "##audit.url##",
                'content_html'             => PluginTemplate::render('notifications/audit_report.html.twig', ['t' => $t]),
            ]);
        }

        $notificationId = (new Notification())->add([
            'name'         => 'Configuration GLPI Auto - Rapport d\'audit périodique',
            'entities_id'  => 0,
            'is_recursive' => 1,
            'itemtype'     => Config::class,
            'event'        => AuditReportCron::EVENT,
            'is_active'    => 1,
        ]);
        $DB->insert('glpi_notifications_notificationtemplates', [
            'notifications_id'         => $notificationId,
            'mode'                     => 'mailing',
            'notificationtemplates_id' => $templateId,
        ]);
        // Destinataires par défaut : l'administrateur GLPI et les adresses supplémentaires saisies
        // sur front/audit.php (cible vide tant qu'aucune adresse n'est saisie).
        foreach ([Notification::GLOBAL_ADMINISTRATOR, NotificationTargetConfig::EXTRA_ADDRESSES_TARGET] as $target) {
            $DB->insert('glpi_notificationtargets', [
                'items_id'         => $target,
                'type'             => Notification::USER_TYPE,
                'notifications_id' => $notificationId,
            ]);
        }
    }

    /**
     * Issue #579 : essais notés (échecs de connexion, demandes de réinitialisation du mot de passe)
     * et blocages en cours ou récents de la protection des connexions.
     */
    private function installLoginGuardTables(): bool
    {
        global $DB;

        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

        $tables = [
            LoginGuard::ATTEMPTS_TABLE => "CREATE TABLE `" . LoginGuard::ATTEMPTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `kind` varchar(16) NOT NULL DEFAULT 'login',
                `login` varchar(255) NOT NULL DEFAULT '',
                `ip` varchar(45) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `login` (`kind`, `login`, `date_creation`),
                KEY `ip` (`kind`, `ip`, `date_creation`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}",
            LoginGuard::BLOCKS_TABLE => "CREATE TABLE `" . LoginGuard::BLOCKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `scope` varchar(16) NOT NULL DEFAULT 'ip',
                `value` varchar(255) NOT NULL DEFAULT '',
                `failures` int NOT NULL DEFAULT 0,
                `strikes` int NOT NULL DEFAULT 0,
                `blocked_until` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `scope_value` (`scope`, `value`),
                KEY `blocked_until` (`blocked_until`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}",
        ];
        foreach ($tables as $table => $query) {
            if ($DB->tableExists($table)) {
                continue;
            }
            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", $table, $DB->error()));

                return false;
            }
        }

        return true;
    }

    /**
     * Issue #580 : documents refusés par l'analyse antivirus et analyses impossibles.
     */
    private function installAntivirusLogTable(): bool
    {
        global $DB;

        if ($DB->tableExists(AntivirusLog::TABLE)) {
            return true;
        }
        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

        $query = "CREATE TABLE `" . AntivirusLog::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `filename` varchar(255) NOT NULL DEFAULT '',
            `outcome` varchar(16) NOT NULL DEFAULT 'infected',
            `signature` varchar(255) NOT NULL DEFAULT '',
            `detail` varchar(255) NOT NULL DEFAULT '',
            `accepted` tinyint NOT NULL DEFAULT 0,
            `users_id` int {$keySign} NOT NULL DEFAULT 0,
            `itemtype` varchar(100) NOT NULL DEFAULT '',
            `items_id` int {$keySign} NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `date_creation` (`date_creation`),
            KEY `accepted` (`accepted`),
            KEY `users_id` (`users_id`),
            KEY `item` (`itemtype`, `items_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->doQuery($query)) {
            \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", AntivirusLog::TABLE, $DB->error()));

            return false;
        }

        return true;
    }

    /**
     * Issue #349 : parcours guidés (l'arbre des questions et réponses est dans `steps`, voir GuideTree).
     */
    private function installGuidesTable(): bool
    {
        global $DB;

        if ($DB->tableExists(Guide::TABLE)) {
            return true;
        }
        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

        $query = "CREATE TABLE `" . Guide::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `audience` varchar(16) NOT NULL DEFAULT 'central',
            `is_published` tinyint NOT NULL DEFAULT 0,
            `steps` longtext,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `is_published` (`is_published`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->doQuery($query)) {
            \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", Guide::TABLE, $DB->error()));

            return false;
        }

        return true;
    }

    /**
     * Issue #473 : espaces de service (brouillon, puis identifiants des objets publiés).
     */
    private function installSpacesTable(): bool
    {
        global $DB;

        if ($DB->tableExists(ServiceSpace::TABLE)) {
            return true;
        }
        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

        $query = "CREATE TABLE `" . ServiceSpace::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '',
            `service` varchar(32) NOT NULL DEFAULT '',
            `language` varchar(10) NOT NULL DEFAULT 'fr_FR',
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `status` varchar(16) NOT NULL DEFAULT 'draft',
            `content` longtext,
            `published` longtext,
            `users_id` int {$keySign} NOT NULL DEFAULT 0,
            `date_publication` timestamp NULL DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `users_id` (`users_id`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->doQuery($query)) {
            \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", ServiceSpace::TABLE, $DB->error()));

            return false;
        }

        return true;
    }

    /**
     * Issue #337 : défis d'équipe (résultat du groupe seulement) et personnes qui acceptent de montrer
     * leurs badges.
     */
    private function installTeamTables(): bool
    {
        global $DB;

        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $keySign   = DBConnection::getDefaultPrimaryKeySignOption();
        $tables = [
            Challenge::TABLE => "
                `name` varchar(255) NOT NULL DEFAULT '',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `indicator` varchar(32) NOT NULL DEFAULT '',
                `target` decimal(5,1) NOT NULL DEFAULT 0,
                `begin_date` date DEFAULT NULL,
                `end_date` date DEFAULT NULL,
                `min_tickets` int NOT NULL DEFAULT 20,
                `old_days` int NOT NULL DEFAULT 30,
                `result_total` int NOT NULL DEFAULT 0,
                `result_good` int NOT NULL DEFAULT 0,
                `result_value` decimal(5,1) DEFAULT NULL,
                `date_result` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `groups_id` (`groups_id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `end_date` (`end_date`),
                KEY `date_result` (`date_result`)",
            BadgeShare::TABLE => "
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `users_id` (`users_id`)",
        ];
        foreach ($tables as $table => $columns) {
            if ($DB->tableExists($table)) {
                continue;
            }
            $query = "CREATE TABLE `{$table}` (`id` int {$keySign} NOT NULL AUTO_INCREMENT,{$columns}
                ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
            if (!$DB->doQuery($query)) {
                \Toolbox::logInFile('sql-errors', sprintf("[configurationglpiauto] %s: %s\n", $table, $DB->error()));

                return false;
            }
        }

        return true;
    }

    /**
     * Issue #579 : notification « Compte à privilèges bloqué » + modèle (FR par défaut, EN),
     * destinataire par défaut l'administrateur GLPI. Elle ne part que si l'administrateur coche
     * l'option dans la protection des connexions. Idempotent, comme le rapport d'audit.
     */
    private function seedLoginBlockedNotification(): void
    {
        global $DB;

        $exists = $DB->request([
            'FROM'  => 'glpi_notifications',
            'WHERE' => ['itemtype' => Config::class, 'event' => LoginGuard::EVENT],
        ])->count() > 0;
        if ($exists) {
            return;
        }

        $templateId = (new NotificationTemplate())->add([
            'name'     => 'Configuration GLPI Auto - Compte à privilèges bloqué',
            'itemtype' => Config::class,
            'comment'  => 'Envoyé par la protection des connexions quand un compte à privilèges est bloqué (issue #579).',
        ]);

        $translations = [
            '' => [
                'subject' => 'Compte à privilèges bloqué : ##loginblock.account##',
                'intro'   => 'La protection des connexions a bloqué le compte à privilèges ##loginblock.account## après ##loginblock.failures## essais de mot de passe échoués.',
                'until'   => 'Blocage jusqu\'au ##loginblock.until##. Si ces essais ne viennent pas de son titulaire, changez son mot de passe et vérifiez sa double authentification.',
                'link'    => 'Ouvrir la protection des connexions',
            ],
            'en_GB' => [
                'subject' => 'Privileged account locked: ##loginblock.account##',
                'intro'   => 'Login protection locked the privileged account ##loginblock.account## after ##loginblock.failures## failed password attempts.',
                'until'   => 'Locked until ##loginblock.until##. If these attempts do not come from its owner, change its password and check its two-factor authentication.',
                'link'    => 'Open login protection',
            ],
        ];
        foreach ($translations as $language => $t) {
            $DB->insert('glpi_notificationtemplatetranslations', [
                'notificationtemplates_id' => $templateId,
                'language'                 => $language,
                'subject'                  => $t['subject'],
                'content_text'             => $t['intro'] . "\n\n" . $t['until'] . "\n\n" . $t['link'] . " : ##loginblock.url##",
                'content_html'             => PluginTemplate::render('notifications/login_blocked.html.twig', ['t' => $t]),
            ]);
        }

        $notificationId = (new Notification())->add([
            'name'         => 'Configuration GLPI Auto - Compte à privilèges bloqué',
            'entities_id'  => 0,
            'is_recursive' => 1,
            'itemtype'     => Config::class,
            'event'        => LoginGuard::EVENT,
            'is_active'    => 1,
        ]);
        $DB->insert('glpi_notifications_notificationtemplates', [
            'notifications_id'         => $notificationId,
            'mode'                     => 'mailing',
            'notificationtemplates_id' => $templateId,
        ]);
        $DB->insert('glpi_notificationtargets', [
            'items_id'         => Notification::GLOBAL_ADMINISTRATOR,
            'type'             => Notification::USER_TYPE,
            'notifications_id' => $notificationId,
        ]);
    }

    /**
     * Issue #580 : notification « Document refusé par l'antivirus » + modèle (FR par défaut, EN),
     * destinataire par défaut l'administrateur GLPI. Elle ne part que si l'administrateur coche
     * l'option dans l'onglet Antivirus. Idempotent.
     */
    private function seedAntivirusRefusedNotification(): void
    {
        global $DB;

        $exists = $DB->request([
            'FROM'  => 'glpi_notifications',
            'WHERE' => ['itemtype' => Config::class, 'event' => DocumentScanner::EVENT],
        ])->count() > 0;
        if ($exists) {
            return;
        }

        $templateId = (new NotificationTemplate())->add([
            'name'     => 'Configuration GLPI Auto - Document refusé par l\'antivirus',
            'itemtype' => Config::class,
            'comment'  => 'Envoyé par l\'analyse antivirus des documents quand un fichier est refusé (issue #580).',
        ]);

        $translations = [
            '' => [
                'subject' => 'Document refusé par l\'antivirus : ##antivirus.filename##',
                'intro'   => 'L\'analyse antivirus a refusé le fichier ##antivirus.filename## (##antivirus.result##).',
                'details' => 'Compte : ##antivirus.user##. Élément visé : ##antivirus.item##.',
                'advice'  => 'Le fichier n\'a pas été enregistré dans GLPI. Prévenez la personne concernée et vérifiez son poste.',
                'link'    => 'Ouvrir le journal antivirus',
            ],
            'en_GB' => [
                'subject' => 'Document refused by the antivirus: ##antivirus.filename##',
                'intro'   => 'The antivirus scan refused the file ##antivirus.filename## (##antivirus.result##).',
                'details' => 'Account: ##antivirus.user##. Target item: ##antivirus.item##.',
                'advice'  => 'The file was not stored in GLPI. Warn the person concerned and check their computer.',
                'link'    => 'Open the antivirus log',
            ],
        ];
        foreach ($translations as $language => $t) {
            $DB->insert('glpi_notificationtemplatetranslations', [
                'notificationtemplates_id' => $templateId,
                'language'                 => $language,
                'subject'                  => $t['subject'],
                'content_text'             => $t['intro'] . "\n\n" . $t['details'] . "\n\n" . $t['advice'] . "\n\n" . $t['link'] . " : ##antivirus.url##",
                'content_html'             => PluginTemplate::render('notifications/antivirus_refused.html.twig', ['t' => $t]),
            ]);
        }

        $notificationId = (new Notification())->add([
            'name'         => 'Configuration GLPI Auto - Document refusé par l\'antivirus',
            'entities_id'  => 0,
            'is_recursive' => 1,
            'itemtype'     => Config::class,
            'event'        => DocumentScanner::EVENT,
            'is_active'    => 1,
        ]);
        $DB->insert('glpi_notifications_notificationtemplates', [
            'notifications_id'         => $notificationId,
            'mode'                     => 'mailing',
            'notificationtemplates_id' => $templateId,
        ]);
        $DB->insert('glpi_notificationtargets', [
            'items_id'         => Notification::GLOBAL_ADMINISTRATOR,
            'type'             => Notification::USER_TYPE,
            'notifications_id' => $notificationId,
        ]);
    }

    private function insertDefaultProfiles(): void
    {
        $defaultProfiles = [
            ['name' => 'Installation simple', 'type' => 'minimal', 'sort_order' => 1, 'description' => 'Un seul site, pas de sous-structure'],
            ['name' => 'Plusieurs sites ou services', 'type' => 'multi_site', 'sort_order' => 2, 'description' => 'Une seule entreprise, plusieurs équipes ou sites'],
            ['name' => 'Plusieurs entreprises clientes', 'type' => 'msp', 'sort_order' => 3, 'description' => 'Vous gérez GLPI pour le compte d\'autres entreprises'],
            ['name' => 'Personnalisé', 'type' => 'custom', 'sort_order' => 4, 'description' => 'Je configure tout moi-même'],
        ];

        foreach ($defaultProfiles as $profileData) {
            (new ConfigurationProfile())->add($profileData + ['is_active' => 1]);
        }
    }
}
