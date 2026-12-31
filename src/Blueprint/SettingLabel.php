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

namespace GlpiPlugin\Configurationglpiauto\Blueprint;

/**
 * Nom d'un réglage tel que l'assistant ou la page de réglages l'écrit à côté de sa case ou de son champ,
 * pour les pages qui citent un réglage hors de son écran (restauration, export, déploiement).
 *
 * Les textes sont ceux des gabarits, donc déjà traduits. Un nouveau champ de `Config::getDefaults()` sans
 * libellé fait échouer SettingLabelTest ; à l'écran, il garde un nom lisible tiré de son nom technique.
 */
final class SettingLabel
{
    /** Réglages au libellé trop court hors de leur écran (« Ajouter des icônes ») => réglage dont ils dépendent. */
    private const PARENTS = [
        'calendar_lunch_begin' => 'calendar_lunch_break_enabled',
        'calendar_lunch_end' => 'calendar_lunch_break_enabled',
        'sla_escalation_threshold_percent' => 'sla_escalation_enabled',
        'escalation_includes_n0' => 'escalation_enabled',
        'support_tier_icons_enabled' => 'escalation_enabled',
        'category_icons_enabled' => 'category_enabled',
        'state_icons_enabled' => 'state_enabled',
        'ticket_template_icons_enabled' => 'ticket_template_enabled',
        'ldap_rights_profile' => 'ldap_rights_enabled',
        'webhook_teams_enabled' => 'webhook_templates_enabled',
        'webhook_mattermost_enabled' => 'webhook_templates_enabled',
        'webhook_siem_enabled' => 'webhook_templates_enabled',
        'task_template_icons_enabled' => 'task_templates_enabled',
        'solution_type_icons_enabled' => 'solution_library_enabled',
        'solution_template_icons_enabled' => 'solution_library_enabled',
        'followup_library_icons_enabled' => 'followup_library_enabled',
        'validation_template_icons_enabled' => 'validation_templates_enabled',
        'change_problem_template_icons_enabled' => 'change_problem_templates_enabled',
        'manufacturer_icons_enabled' => 'manufacturers_enabled',
        'document_management_icons_enabled' => 'document_management_enabled',
        'planning_events_icons_enabled' => 'planning_events_enabled',
        'project_taxonomy_icons_enabled' => 'project_taxonomy_enabled',
        'project_task_template_icons_enabled' => 'project_task_templates_enabled',
        'wait_reason_icons_enabled' => 'wait_reasons_enabled',
        'request_type_icons_enabled' => 'request_type_translations_enabled',
        'user_category_icons_enabled' => 'user_categories_enabled',
        'asset_type_icons_enabled' => 'asset_types_enabled',
        'software_license_type_icons_enabled' => 'software_license_types_enabled',
        'certificate_type_icons_enabled' => 'certificate_types_enabled',
        'assetsign_company_name' => 'assetsign_setup_enabled',
        'fire_safety_asset_icons_enabled' => 'fire_safety_assets_enabled',
        'physical_security_asset_icons_enabled' => 'physical_security_assets_enabled',
    ];

    public static function for(string $field): string
    {
        return self::labels()[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    public static function isKnown(string $field): bool
    {
        return array_key_exists($field, self::labels());
    }

    /** Ce à quoi le réglage se rapporte, quand son libellé ne le dit pas ; vide sinon. */
    public static function context(string $field): string
    {
        return isset(self::PARENTS[$field]) ? self::for(self::PARENTS[$field]) : match ($field) {
            'audit_exposure_exceptions' => __('Exposition de l\'instance', 'configurationglpiauto'),
            'audit_health_exceptions'   => __('Actions automatiques et notifications', 'configurationglpiauto'),
            'audit_database_exceptions' => __('Base de données et conservation des journaux', 'configurationglpiauto'),
            'audit_unused_months',
            'audit_unused_exceptions'   => __('Configuration inutilisée', 'configurationglpiauto'),
            'audit_report_only_on_change',
            'audit_report_emails'       => __('Rapport périodique par e-mail', 'configurationglpiauto'),
            default                     => '',
        };
    }

    /** Libellé et contexte sur une ligne, pour une liste. */
    public static function full(string $field): string
    {
        $context = self::context($field);

        return self::for($field) . ($context === '' ? '' : ' (' . $context . ')');
    }

    /**
     * Une méthode plutôt qu'une constante : chaque texte reste un argument littéral de `__()`, sans quoi
     * l'extraction des traductions ne le verrait pas.
     *
     * @return array<string, string>
     */
    private static function labels(): array
    {
        return [
            'entity_mode' => __('Structure des entités', 'configurationglpiauto'),
            'entity_tree' => __('Arborescence', 'configurationglpiauto'),
            'configurationprofiles_id' => __('Profil', 'configurationglpiauto'),
            'calendar_enabled' => __('Créer un calendrier d\'horaires d\'ouverture', 'configurationglpiauto'),
            'calendar_name' => __('Nom du calendrier', 'configurationglpiauto'),
            'calendar_days' => __('Jours ouvrés', 'configurationglpiauto'),
            'calendar_begin' => __('Début de journée', 'configurationglpiauto'),
            'calendar_end' => __('Fin de journée', 'configurationglpiauto'),
            'calendar_day_hours' => __('Horaires propres à certains jours', 'configurationglpiauto'),
            'calendar_lunch_break_enabled' => __('Coupure déjeuner', 'configurationglpiauto'),
            'calendar_lunch_begin' => __('Début pause', 'configurationglpiauto'),
            'calendar_lunch_end' => __('Fin pause', 'configurationglpiauto'),
            'branding_enabled' => __('Personnaliser la couleur principale', 'configurationglpiauto'),
            'branding_primary_color' => __('Couleur principale', 'configurationglpiauto'),
            'custom_palette_enabled' => __('Créer une palette GLPI personnalisée avec cette couleur (sélectionnable par tous, appliquée par défaut)', 'configurationglpiauto'),
            'native_palette' => __('Palette GLPI par défaut', 'configurationglpiauto'),
            'branding_per_client_enabled' => __('Couleur différente par client/site (au lieu d\'une seule couleur partagée)', 'configurationglpiauto'),
            'sla_enabled' => __('Créer des SLA standards', 'configurationglpiauto'),
            'sla_tiers' => __('Délais des SLA par priorité', 'configurationglpiauto'),
            'sla_astreinte' => __('Astreinte (couverture 24h/24, 7j/7 : le délai continue de courir en dehors des horaires ouvrés)', 'configurationglpiauto'),
            'sla_escalation_enabled' => __('Escalade automatique avant échéance', 'configurationglpiauto'),
            'sla_escalation_threshold_percent' => __('Déclenchement à', 'configurationglpiauto'),
            'escalation_enabled' => __('Activer l\'escalade entre niveaux de support (N1 → N2 → N3)', 'configurationglpiauto'),
            'escalation_includes_n0' => __('Inclure le niveau N0 (portail libre-service) dans le récapitulatif', 'configurationglpiauto'),
            'escalation_auto_n1_n2' => __('Escalade automatique N1 → N2 (au seuil ci-dessus)', 'configurationglpiauto'),
            'escalation_auto_n2_n3' => __('Escalade automatique N2 → N3 (à l\'échéance du SLA)', 'configurationglpiauto'),
            'support_tier_icons_enabled' => __('Ajouter des icônes (repérage rapide dans les listes d\'affectation)', 'configurationglpiauto'),
            'ola_enabled' => __('Ajouter des engagements internes (OLA)', 'configurationglpiauto'),
            'ola_tiers' => __('Délais des OLA par priorité', 'configurationglpiauto'),
            'category_enabled' => __('Créer les catégories de tickets', 'configurationglpiauto'),
            'category_branches' => __('Branches de catégories à créer', 'configurationglpiauto'),
            'category_icons_enabled' => __('Ajouter des icônes (visibles dans la liste, le nom lui-même reste sans icône)', 'configurationglpiauto'),
            'state_enabled' => __('Créer les statuts d\'éléments standards', 'configurationglpiauto'),
            'state_icons_enabled' => __('Ajouter des icônes (visibles dans la liste, le nom lui-même reste sans icône)', 'configurationglpiauto'),
            'state_names' => __('Statuts à créer', 'configurationglpiauto'),
            'general_ui_enabled' => __('Interface & ergonomie', 'configurationglpiauto'),
            'notifications_enabled' => __('Notifications', 'configurationglpiauto'),
            'financial_info_enabled' => __('Informations financières', 'configurationglpiauto'),
            'project_task_states_enabled' => __('Statuts des tâches de projet', 'configurationglpiauto'),
            'satisfaction_survey_enabled' => __('Enquête de satisfaction', 'configurationglpiauto'),
            'committee_validation_enabled' => __('Validation comité', 'configurationglpiauto'),
            'dashboard_enabled' => __('Tableau de bord ITIL', 'configurationglpiauto'),
            'audit_watch_enabled' => __('Analyse continue de la configuration', 'configurationglpiauto'),
            'audit_report_only_on_change' => __('N\'envoyer que s\'il y a un changement ou une anomalie', 'configurationglpiauto'),
            'audit_report_emails' => __('Adresses supplémentaires (facultatif)', 'configurationglpiauto'),
            'inventory_enabled' => __('Activer l\'inventaire natif de GLPI (agents FusionInventory/GLPI Agent)', 'configurationglpiauto'),
            'twofa_enforcement_enabled' => __('Double authentification : l\'imposer aux profils à privilèges', 'configurationglpiauto'),
            'ticket_template_enabled' => __('Créer deux modèles de tickets et les assigner aux profils', 'configurationglpiauto'),
            'ticket_template_icons_enabled' => __('Ajouter des icônes sur les modèles', 'configurationglpiauto'),
            'helpdesk_form_hide_fields' => __('Masquer Urgence, Observateurs et Lieu sur les formulaires natifs « Signaler un incident » / « Faire une demande »', 'configurationglpiauto'),
            'service_catalog_enabled' => __('Créer le catalogue de services', 'configurationglpiauto'),
            'abroad_mission_form_enabled' => __('Créer le service "Demande de droit d\'accès / mission à l\'étranger" (branche Ressources Humaines)', 'configurationglpiauto'),
            'wait_reasons_enabled' => __('Créer les raisons d\'attente standards', 'configurationglpiauto'),
            'ldap_rights_enabled' => __('Générer une règle de droits par site', 'configurationglpiauto'),
            'ldap_rights_group_template' => __('Gabarit de nom de groupe AD/LDAP', 'configurationglpiauto'),
            'ldap_rights_profile' => __('Profil attribué', 'configurationglpiauto'),
            'ldap_function_rights' => __('Règles par fonction/département (optionnel)', 'configurationglpiauto'),
            'mail_collectors_enabled' => __('Configurer la réception des tickets par e-mail', 'configurationglpiauto'),
            'mail_collectors' => __('Boîtes e-mail à relever', 'configurationglpiauto'),
            'mail_reject_auto_replies' => __('Refuser les réponses automatiques, les messages d\'absence et les erreurs de distribution', 'configurationglpiauto'),
            'mail_reject_x_auto_response_suppress' => __('Refuser aussi les messages portant l\'en-tête X-Auto-Response-Suppress', 'configurationglpiauto'),
            'mail_allowed_domains' => __('N\'accepter que les expéditeurs de ces domaines (optionnel)', 'configurationglpiauto'),
            'webhook_templates_enabled' => __('Préparer des webhooks d\'alerte (Teams, Mattermost, SIEM), créés désactivés', 'configurationglpiauto'),
            'webhook_teams_enabled' => __('Microsoft Teams (application Workflows)', 'configurationglpiauto'),
            'webhook_mattermost_enabled' => __('Mattermost (webhook entrant)', 'configurationglpiauto'),
            'webhook_siem_enabled' => __('SIEM ou collecteur de journaux (JSON signé de GLPI)', 'configurationglpiauto'),
            'task_categories_enabled' => __('Créer les catégories de tâches', 'configurationglpiauto'),
            'task_templates_enabled' => __('Créer les gabarits de tâche (checklists réutilisables)', 'configurationglpiauto'),
            'task_template_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'solution_library_enabled' => __('Créer les types et gabarits de solution', 'configurationglpiauto'),
            'solution_type_icons_enabled' => __('Ajouter des icônes sur les types de solution', 'configurationglpiauto'),
            'solution_template_icons_enabled' => __('Ajouter des icônes sur les gabarits de solution', 'configurationglpiauto'),
            'followup_library_enabled' => __('Créer les gabarits de suivis', 'configurationglpiauto'),
            'followup_library_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'validation_templates_enabled' => __('Créer les gabarits de validation', 'configurationglpiauto'),
            'validation_template_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'change_problem_templates_enabled' => __('Créer un modèle de changement et de problème par défaut', 'configurationglpiauto'),
            'change_problem_template_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'locations_enabled' => __('Associer une adresse à des entités de l\'arborescence', 'configurationglpiauto'),
            'manufacturers_enabled' => __('Créer une liste de fabricants courants', 'configurationglpiauto'),
            'manufacturer_icons_enabled' => __('Ajouter des icônes (par catégorie de fabricant)', 'configurationglpiauto'),
            'manufacturer_dictionary_enabled' => __('Créer un dictionnaire pour normaliser les variantes de nom (ex. Hewlett-Packard, HP Inc. → HP)', 'configurationglpiauto'),
            'dropdown_unicity_enabled' => __('Interdire les fabricants et éditeurs, logiciels, modèles, types et systèmes d\'exploitation en double', 'configurationglpiauto'),
            'version_check' => __('Vérifier les nouvelles versions sur GitHub', 'configurationglpiauto'),
            'software_dictionary_enabled' => __('Créer un dictionnaire des logiciels courants (une seule fiche par logiciel)', 'configurationglpiauto'),
            'os_dictionary_enabled' => __('Créer un dictionnaire des systèmes d\'exploitation et des architectures', 'configurationglpiauto'),
            'virtual_printers_ignored' => __('Ne pas importer les imprimantes virtuelles des postes', 'configurationglpiauto'),
            'software_categories_enabled' => __('Classer automatiquement les logiciels courants (navigateurs, bureautique, sécurité...)', 'configurationglpiauto'),
            'entity_inventory_rules_enabled' => __('Rattacher les machines inventoriées à leur entité (plage d\'adresses IP ou tag de l\'agent)', 'configurationglpiauto'),
            'audit_ghost_days' => __('Matériel qui ne remonte plus à l\'inventaire depuis (jours)', 'configurationglpiauto'),
            'audit_warranty_days' => __('Garanties qui expirent dans (jours)', 'configurationglpiauto'),
            'audit_eol_enabled' => __('Activer le contrôle de fin de support', 'configurationglpiauto'),
            'audit_eol_offline' => __('Mode hors ligne : ne jamais contacter endoflife.date, importer les fichiers à la main', 'configurationglpiauto'),
            'audit_eol_days' => __('Signaler une fin de support dans les (jours)', 'configurationglpiauto'),
            'audit_eol_mapping' => __('Correspondances : une ligne par nom de système ou de modèle, tel qu\'il apparaît dans GLPI', 'configurationglpiauto'),
            'audit_versions_gap' => __('GLPI ou un plugin en retard d\'au moins (versions publiées), constat critique', 'configurationglpiauto'),
            'audit_exposure_http' => __('Vérifier depuis ce serveur que files/ et config/ ne sont pas accessibles par le web', 'configurationglpiauto'),
            'audit_exposure_exceptions' => __('Exceptions justifiées', 'configurationglpiauto'),
            'audit_api_days' => __('Signaler un accès par API inutilisé depuis (jours)', 'configurationglpiauto'),
            'audit_cron_late_factor' => __('Action en retard au-delà de (fois sa fréquence)', 'configurationglpiauto'),
            'audit_cron_stuck_hours' => __('Action bloquée « en cours » depuis plus de (heures)', 'configurationglpiauto'),
            'audit_cron_essential' => __('Actions jugées indispensables', 'configurationglpiauto'),
            'audit_queue_max_pending' => __('Notifications en attente, au plus', 'configurationglpiauto'),
            'audit_queue_max_age' => __('Notification en attente depuis plus de (heures)', 'configurationglpiauto'),
            'audit_health_exceptions' => __('Exceptions justifiées', 'configurationglpiauto'),
            'audit_db_autoincrement' => __('Identifiants utilisés, au plus (%)', 'configurationglpiauto'),
            'audit_db_big_table' => __('Table de journaux trop grosse à partir de (Mio)', 'configurationglpiauto'),
            'audit_retention_min' => __('Traces de sécurité : garder au moins (mois)', 'configurationglpiauto'),
            'audit_retention_min_other' => __('Autres traces : garder au moins (mois)', 'configurationglpiauto'),
            'audit_retention_max' => __('Toutes les traces : garder au plus (mois)', 'configurationglpiauto'),
            'audit_database_exceptions' => __('Exceptions justifiées', 'configurationglpiauto'),
            'audit_unused_months' => __('Période regardée (mois)', 'configurationglpiauto'),
            'audit_unused_exceptions' => __('Exceptions justifiées', 'configurationglpiauto'),
            'audit_custom_checks' => __('Contrôles personnalisés', 'configurationglpiauto'),
            'referentials' => __('Référentiels importés', 'configurationglpiauto'),
            'instance_environment' => __('Cette instance est', 'configurationglpiauto'),
            'instance_environment_label' => __('Libellé libre (choix « Autre »)', 'configurationglpiauto'),
            'instance_banner_text' => __('Texte du bandeau', 'configurationglpiauto'),
            'instance_banner_login' => __('Afficher aussi le bandeau sur la page de connexion', 'configurationglpiauto'),
            'instance_production_url' => __('Adresse de la production', 'configurationglpiauto'),
            'loginguard_enabled' => __('Activer la protection des connexions', 'configurationglpiauto'),
            'loginguard_threshold' => __('Bloquer après (essais échoués)', 'configurationglpiauto'),
            'loginguard_window' => __('Essais comptés sur (minutes)', 'configurationglpiauto'),
            'loginguard_duration' => __('Durée du premier blocage (minutes)', 'configurationglpiauto'),
            'loginguard_password_reset' => __('Même règle pour les demandes de réinitialisation du mot de passe', 'configurationglpiauto'),
            'loginguard_notify' => __('Prévenir l\'administrateur GLPI par e-mail quand un compte à privilèges est bloqué', 'configurationglpiauto'),
            'loginguard_trusted' => __('Adresses et réseaux de confiance', 'configurationglpiauto'),
            'loginguard_proxies' => __('Proxys inverses devant GLPI', 'configurationglpiauto'),
            'loginguard_excluded' => __('Comptes jamais bloqués (compte de secours)', 'configurationglpiauto'),
            'kb_categories_enabled' => __('Créer les catégories de la base de connaissances', 'configurationglpiauto'),
            'kb_faq_enabled' => __('Ajouter des articles de FAQ pour les utilisateurs finaux', 'configurationglpiauto'),
            'document_management_enabled' => __('Créer les rubriques de documents et les niveaux de criticité', 'configurationglpiauto'),
            'document_management_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'planning_events_enabled' => __('Créer les catégories et gabarits d\'évènements de planning', 'configurationglpiauto'),
            'planning_events_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'project_taxonomy_enabled' => __('Créer les types de projet et de tâche de projet', 'configurationglpiauto'),
            'project_taxonomy_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'project_task_templates_enabled' => __('Créer les gabarits de tâches de projets', 'configurationglpiauto'),
            'project_task_template_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'entity_logos_enabled' => __('Ajouter un logo par entité', 'configurationglpiauto'),
            'wait_reason_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'notification_branding_enabled' => __('Habiller les e-mails de notification (Nouveau ticket, Mise à jour, Résolution, Suivi)', 'configurationglpiauto'),
            'location_geocoding_enabled' => __('Assistant d\'adresse (suggestions de rue pendant la saisie, ville/région/pays pré-remplis)', 'configurationglpiauto'),
            'location_geocoding_endpoint' => __('Service de géocodage (avancé)', 'configurationglpiauto'),
            'project_templates_enabled' => __('Créer des modèles de projet pré-structurés (tâches déjà liées)', 'configurationglpiauto'),
            'request_type_translations_enabled' => __('Traduire les sources de demande natives de GLPI', 'configurationglpiauto'),
            'request_type_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'entity_native_address_enabled' => __('Compléter aussi la fiche adresse native de chaque entité (GLPI > Entités > Adresse)', 'configurationglpiauto'),
            'user_categories_enabled' => __('Créer des catégories d\'utilisateur courantes', 'configurationglpiauto'),
            'user_category_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'field_unicity_enabled' => __('Interdire les numéros de série en double', 'configurationglpiauto'),
            'rss_feeds_enabled' => __('Ajouter des flux RSS utiles (sécurité CERT-FR, notes de version GLPI)', 'configurationglpiauto'),
            'line_operators_enabled' => __('Créer les opérateurs téléphoniques français courants', 'configurationglpiauto'),
            'asset_types_enabled' => __('Créer les types courants de matériel (ordinateurs, écrans, réseau, racks, câbles, disques durs...)', 'configurationglpiauto'),
            'asset_type_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'software_license_types_enabled' => __('Créer les types de licence logicielle courants (OEM, volume, abonnement, open source...)', 'configurationglpiauto'),
            'software_license_type_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'certificate_types_enabled' => __('Créer les types de certificat courants (SSL/TLS, signature de code, S/MIME...)', 'configurationglpiauto'),
            'certificate_type_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'recurring_ticket_library_enabled' => __('Créer des modèles de tickets pour les tâches récurrentes courantes (revue utilisateurs, maintenance, mises à jour)', 'configurationglpiauto'),
            'country_holidays_enabled' => __('Fermetures automatiques selon le pays (jours fériés)', 'configurationglpiauto'),
            'satisfaction_plugin_survey_enabled' => __('Plugin "More satisfaction" détecté : créer une enquête de satisfaction toute faite', 'configurationglpiauto'),
            'vip_group_enabled' => __('Plugin "VIP" détecté : créer le groupe "VIP" et l\'activer', 'configurationglpiauto'),
            'tag_library_enabled' => __('Plugin "Tag" détecté : créer une bibliothèque de tags courants', 'configurationglpiauto'),
            'assetsign_triggers_enabled' => __('Plugin assetsign détecté : relier ses déclencheurs de fiches à ces statuts', 'configurationglpiauto'),
            'assetsign_trigger_fields' => __('Déclencheurs assetsign à relier', 'configurationglpiauto'),
            'grcmanager_ciso_group_enabled' => __('Plugin GRC Manager détecté : créer le groupe "RSSI" et le déclarer dans GRC Manager', 'configurationglpiauto'),
            'grcmanager_periodic_reviews_enabled' => __('Activer les revues périodiques du SMSI de GRC Manager', 'configurationglpiauto'),
            'grcmanager_risk_catalog_enabled' => __('Amorcer le registre des risques de GRC Manager avec les risques types d\'infrastructure', 'configurationglpiauto'),
            'grcmanager_ai_risks_enabled' => __('Ajouter aussi les risques types des systèmes d\'IA (ISO/IEC 27090)', 'configurationglpiauto'),
            'assetsign_setup_enabled' => __('Plugin assetsign détecté : renseigner l\'entreprise et le lien de la charte informatique', 'configurationglpiauto'),
            'assetsign_company_name' => __('Entreprise', 'configurationglpiauto'),
            'assetsign_charter_url' => __('Lien de la charte informatique', 'configurationglpiauto'),
            'validation_supervisor_routing_enabled' => __('Validation automatique par le supérieur hiérarchique du demandeur (« N+1 »)', 'configurationglpiauto'),
            'change_management_enabled' => __('Gestion des changements : groupe CAB, approbation des changements normaux et changements standard pré-approuvés', 'configurationglpiauto'),
            'fire_safety_assets_enabled' => __('Créer un type d\'actif "Sécurité incendie & premiers secours" (extincteurs, RIA, désenfumage, DAE...)', 'configurationglpiauto'),
            'fire_safety_asset_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
            'physical_security_assets_enabled' => __('Créer un type d\'actif "Sécurité physique" (caméras, alarme intrusion, contrôle d\'accès...)', 'configurationglpiauto'),
            'physical_security_asset_icons_enabled' => __('Ajouter des icônes', 'configurationglpiauto'),
        ];
    }
}
