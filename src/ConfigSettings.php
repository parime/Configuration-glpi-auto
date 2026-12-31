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

use CronTask;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusPage;
use GlpiPlugin\Configurationglpiauto\Audit\Api\ApiAccess;
use GlpiPlugin\Configurationglpiauto\Audit\Api\ApiAccessRules;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\EndOfLifeCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomChecks;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseReport;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeCache;
use GlpiPlugin\Configurationglpiauto\Audit\EndOfLife\EndOfLifeMapping;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\InstanceExposure;
use GlpiPlugin\Configurationglpiauto\Audit\Health\CronHealth;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Audit\Health\QueueHealth;
use GlpiPlugin\Configurationglpiauto\Audit\SoftwareVersions;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedConfiguration;
use GlpiPlugin\Configurationglpiauto\Install\BackupPage;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgeSettings;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy;
use GlpiPlugin\Configurationglpiauto\LoginGuard\Networks;
use GlpiPlugin\Configurationglpiauto\Team\ChallengeForm;
use GlpiPlugin\Configurationglpiauto\Workday\WorkdaySettings;
use Notification;
use Session;

/**
 * Issue #495 : réglages du plugin, affichés par sa page de configuration (Configuration > Plugins >
 * Configuration GLPI Auto, front/config.php), en onglets. Auparavant sur la page d'audit, qui ne
 * garde que l'usage (constats, corrections, téléchargement des dates, envoi du rapport).
 *
 * Mêmes droits qu'avant le déplacement : lecture du droit du plugin et du droit natif 'config' pour
 * consulter, UPDATE des deux pour enregistrer (l'audit lit toute l'instance).
 */
final class ConfigSettings
{
    /** Clés des onglets de la page de configuration (paramètre « tab » de son adresse). */
    public const TAB_GENERAL = 'general';
    public const TAB_AUDIT = 'controls';
    public const TAB_EOL = 'eol';
    public const TAB_LOGIN = 'login';
    public const TAB_ENVIRONMENT = 'environment';
    public const TAB_ANTIVIRUS = 'antivirus';
    public const TAB_BACKUP = 'backup';
    public const TAB_WORKDAY = 'workday';
    public const TAB_KNOWLEDGE = 'knowledge';
    public const TAB_TEAM = 'team';

    /**
     * Barre d'onglets : sept au plus (charte, section 9). Les sauvegardes et l'environnement sont sous
     * l'onglet « Général » (subTabs()).
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function tabs(): array
    {
        return [
            self::TAB_GENERAL => [__('Général', 'configurationglpiauto'), 'ti ti-settings'],
            self::TAB_AUDIT   => [__('Audit', 'configurationglpiauto'), 'ti ti-shield-check'],
            self::TAB_EOL     => [__('Fin de support', 'configurationglpiauto'), 'ti ti-calendar-off'],
            self::TAB_LOGIN   => [__('Connexions', 'configurationglpiauto'), 'ti ti-lock-access'],
            self::TAB_ANTIVIRUS => [__('Antivirus', 'configurationglpiauto'), 'ti ti-virus-search'],
            // Issue #348 : onglet « Ma journée » de l'accueil de GLPI.
            self::TAB_WORKDAY => [__('Ma journée', 'configurationglpiauto'), 'ti ti-sun-high'],
            // Issue #349 : carte de la base de connaissances et parcours guidés.
            self::TAB_KNOWLEDGE => [__('Connaissances', 'configurationglpiauto'), 'ti ti-sitemap'],
        ];
    }

    /**
     * Onglets qui réunissent plusieurs pages, chacune gardant son adresse (?tab=...).
     *
     * @return array<string, array<string, array{0: string, 1: string}>>
     */
    public static function subTabs(): array
    {
        return [
            self::TAB_GENERAL => [
                self::TAB_GENERAL => [__('Version et liens', 'configurationglpiauto'), 'ti ti-settings'],
                self::TAB_ENVIRONMENT => [__('Environnement', 'configurationglpiauto'), 'ti ti-flag'],
                // Issue #572 : sauvegarde des données du plugin (lecture seule, restauration en console).
                self::TAB_BACKUP  => [__('Sauvegardes', 'configurationglpiauto'), 'ti ti-database-export'],
            ],
            self::TAB_WORKDAY => [
                self::TAB_WORKDAY => [__('Onglet de l\'accueil', 'configurationglpiauto'), 'ti ti-sun-high'],
                // Issue #337 : défis d'équipe et badges personnels, affichés dans « Ma journée ».
                self::TAB_TEAM    => [__('Défis et badges', 'configurationglpiauto'), 'ti ti-target-arrow'],
            ],
        ];
    }

    /** Onglet de la barre sous lequel se trouve cette page. */
    private static function barTab(string $tab): string
    {
        foreach (self::subTabs() as $parent => $pages) {
            if (array_key_exists($tab, $pages)) {
                return $parent;
            }
        }

        return $tab;
    }

    public static function url(string $tab = self::TAB_GENERAL): string
    {
        return FrontUrl::get('config.php') . '?tab=' . rawurlencode(self::tab($tab));
    }

    /** Onglet demandé, ou l'onglet Général s'il n'existe pas. */
    public static function tab(string $tab): string
    {
        return array_key_exists(self::barTab($tab), self::tabs()) ? $tab : self::TAB_GENERAL;
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(Config::$rightname, READ) && (bool) Session::haveRight('config', READ);
    }

    public static function canEdit(): bool
    {
        return (bool) Session::haveRight(Config::$rightname, UPDATE) && (bool) Session::haveRight('config', UPDATE);
    }

    /**
     * Vrai si le formulaire posté contient un réglage traité par handle().
     *
     * @param array<string, mixed> $post
     */
    public static function isSettingsPost(array $post): bool
    {
        return isset($post['save_park']) || isset($post['save_report'])
            || isset($post['save_eol']) || isset($post['suggest_eol']) || isset($post['import_eol'])
            || isset($post['save_drift']) || isset($post['save_exposure']) || isset($post['save_api_access']) || isset($post['save_health']) || isset($post['save_database']) || isset($post['save_unused']) || isset($post['save_custom_check']) || isset($post['delete_custom_check']) || isset($post['save_version_check'])
            || isset($post['save_loginguard']) || isset($post['loginguard_unblock'])
            || isset($post['loginguard_unblock_all']) || isset($post['loginguard_purge'])
            || isset($post['save_environment'])
            || AntivirusPage::isPost($post)
            || WorkdaySettings::isPost($post)
            || KnowledgeSettings::isPost($post)
            || ChallengeForm::isPost($post);
    }

    /**
     * Enregistre un bloc de réglages (droits vérifiés ici) et renvoie l'onglet où revenir.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    public static function handle(array $post, array $files): string
    {
        Session::checkRight(Config::$rightname, UPDATE);
        Session::checkRight('config', UPDATE);

        return self::save($post, $files);
    }

    /** Blocs de l'onglet Audit : bouton d'enregistrement => bloc où revenir (ancre). */
    private const AUDIT_BLOCKS = [
        'save_custom_check'   => 'cga-custom-checks',
        'delete_custom_check' => 'cga-custom-checks',
        'save_park'           => 'cga-park-settings',
        'save_exposure'       => 'cga-exposure-settings',
        'save_api_access'     => 'cga-api-settings',
        'save_health'         => 'cga-health-settings',
        'save_database'       => 'cga-database-settings',
        'save_unused'         => 'cga-unused-settings',
        'save_drift'          => 'cga-drift-settings',
        'save_report'         => 'cga-report-settings',
    ];

    /**
     * Fin d'adresse du bloc qui vient d'être enregistré (« #bloc »), pour y revenir ; vide ailleurs.
     *
     * @param array<string, mixed> $post
     */
    public static function anchor(array $post): string
    {
        $blocks = array_intersect_key(self::AUDIT_BLOCKS, $post);

        return $blocks === [] ? '' : '#' . reset($blocks);
    }

    /**
     * Suite d'adresse qui rouvre l'élément en cours de modification quand son enregistrement vient d'être
     * refusé, pour que la saisie y revienne ; vide ailleurs.
     *
     * @param array<string, mixed> $post
     */
    public static function editedQuery(array $post): string
    {
        if (empty($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR])) {
            return '';
        }
        $challenge = (int) ($post['challenge_id'] ?? 0);
        if (isset($post['save_challenge']) && $challenge > 0) {
            return '&challenge=' . $challenge;
        }
        $check = $post['custom_check']['id'] ?? '';

        return isset($post['save_custom_check']) && is_string($check) && $check !== ''
            ? '&custom_check=' . rawurlencode($check)
            : '';
    }

    /**
     * Enregistrement d'un bloc de réglages, droits déjà vérifiés par handle() (appelée directement
     * par les tests, sans session web).
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    public static function save(array $post, array $files): string
    {
        $config = Config::getConfig();

        // Issue #498 : vérification des nouvelles versions sur GitHub (encadré « Version du plugin »),
        // à désactiver sur un serveur sans accès à Internet.
        if (isset($post['save_version_check'])) {
            $config->update([
                'id'            => $config->getID(),
                'version_check' => empty($post['version_check']) ? 0 : 1,
            ]);
            Session::addMessageAfterRedirect(
                __('Vérification des nouvelles versions enregistrée.', 'configurationglpiauto')
            );

            return self::TAB_GENERAL;
        }

        // Issue #581 : environnement de l'instance et bandeau.
        if (isset($post['save_environment'])) {
            self::saveEnvironment($config, $post);

            return self::TAB_ENVIRONMENT;
        }

        // Issue #579 : protection des connexions (réglages, déblocage, purge).
        if (isset($post['save_loginguard']) || isset($post['loginguard_unblock']) || isset($post['loginguard_unblock_all']) || isset($post['loginguard_purge'])) {
            self::saveLoginGuard($config, $post);

            return self::TAB_LOGIN;
        }

        // Issue #580 : analyse antivirus des documents (réglages, test de la connexion).
        if (AntivirusPage::isPost($post)) {
            AntivirusPage::save($post);

            return self::TAB_ANTIVIRUS;
        }

        // Issue #348 : onglet « Ma journée » de l'accueil.
        if (WorkdaySettings::isPost($post)) {
            WorkdaySettings::save($post);

            return self::TAB_WORKDAY;
        }

        // Issue #349 : carte de la base de connaissances et parcours guidés.
        if (KnowledgeSettings::isPost($post)) {
            KnowledgeSettings::save($post);

            return self::TAB_KNOWLEDGE;
        }

        // Issue #337 : défis d'équipe et badges personnels.
        if (ChallengeForm::isPost($post)) {
            ChallengeForm::handle($post);

            return self::TAB_TEAM;
        }

        // Issue #306 : délais des contrôles du parc (jours, 0 = contrôle désactivé).
        if (isset($post['save_park'])) {
            $config->update([
                'id'                  => $config->getID(),
                'audit_ghost_days'    => max(0, min(3650, (int) ($post['audit_ghost_days'] ?? 30))),
                'audit_warranty_days' => max(0, min(3650, (int) ($post['audit_warranty_days'] ?? 30))),
                'audit_versions_gap'  => SoftwareVersions::threshold($post['audit_versions_gap'] ?? 3),
            ]);
            Session::addMessageAfterRedirect(__('Contrôles du parc enregistrés.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issue #606 : requêtes vers l'adresse de GLPI et exceptions justifiées.
        if (isset($post['save_exposure'])) {
            $config->update([
                'id'                        => $config->getID(),
                'audit_exposure_http'       => empty($post['audit_exposure_http']) ? 0 : 1,
                'audit_exposure_exceptions' => $post['audit_exposure_exceptions'] ?? [],
            ]);
            InstanceExposure::reset();
            Session::addMessageAfterRedirect(__('Contrôle de l\'exposition enregistré.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issue #612 : délai sans utilisation du contrôle « Accès par API ».
        if (isset($post['save_api_access'])) {
            $config->update([
                'id'             => $config->getID(),
                'audit_api_days' => ApiAccessRules::days($post['audit_api_days'] ?? null),
            ]);
            Session::addMessageAfterRedirect(__('Contrôle des accès par API enregistré.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issue #605 : seuils, actions indispensables et exceptions de la santé de GLPI.
        if (isset($post['save_health'])) {
            $input = ['id' => $config->getID()];
            foreach (['audit_cron_late_factor', 'audit_cron_stuck_hours', 'audit_queue_max_pending', 'audit_queue_max_age'] as $field) {
                $input[$field] = $post[$field] ?? '';
            }
            $input['audit_health_exceptions'] = $post['audit_health_exceptions'] ?? [];
            if (isset($post['audit_cron_essential'])) {
                $input['audit_cron_essential'] = $post['audit_cron_essential'];
            }
            $config->update($input);
            Session::addMessageAfterRedirect(__('Contrôle de la santé de GLPI enregistré.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issues #607 et #613 : seuils, durées conseillées et exceptions de la base de données.
        if (isset($post['save_database'])) {
            $input = ['id' => $config->getID(), 'audit_database_exceptions' => $post['audit_database_exceptions'] ?? []];
            foreach (array_keys(DatabaseReport::SETTINGS) as $field) {
                $input[$field] = $post[$field] ?? '';
            }
            $config->update($input);
            Session::addMessageAfterRedirect(__('Contrôle de la base de données enregistré.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issue #616 : période regardée et exceptions de la configuration inutilisée.
        if (isset($post['save_unused'])) {
            $config->update([
                'id'                                  => $config->getID(),
                UnusedConfiguration::FIELD_MONTHS     => $post[UnusedConfiguration::FIELD_MONTHS] ?? '',
                UnusedConfiguration::FIELD_EXCEPTIONS => $post[UnusedConfiguration::FIELD_EXCEPTIONS] ?? [],
            ]);
            UnusedConfiguration::reset();
            Session::addMessageAfterRedirect(__('Contrôle de la configuration inutilisée enregistré.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issue #614 : contrôles personnalisés de l'audit.
        if (isset($post['save_custom_check'])) {
            $done = CustomChecks::save($post);
            Session::addMessageAfterRedirect(
                $done
                    ? __('Contrôle personnalisé enregistré.', 'configurationglpiauto')
                    : __('Contrôle personnalisé refusé : indiquez un nom, un seuil et une source que vous pouvez lire.', 'configurationglpiauto'),
                false,
                $done ? INFO : ERROR
            );

            return self::TAB_AUDIT;
        }
        if (isset($post['delete_custom_check'])) {
            $done = CustomChecks::delete((string) $post['delete_custom_check']);
            Session::addMessageAfterRedirect(
                $done ? __('Contrôle personnalisé supprimé.', 'configurationglpiauto') : __('Ce contrôle personnalisé n\'existe plus.', 'configurationglpiauto'),
                false,
                $done ? INFO : WARNING
            );

            return self::TAB_AUDIT;
        }

        // Issue #468 : familles comparées au dernier Blueprint appliqué.
        if (isset($post['save_drift'])) {
            $objects = $post['audit_drift_objects'] ?? [];
            $config->update([
                'id'                  => $config->getID(),
                'audit_drift_objects' => is_array($objects) ? $objects : [],
            ]);
            Session::addMessageAfterRedirect(__('Éléments surveillés enregistrés.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issue #285 : rapport d'audit périodique. La fréquence est celle de la tâche planifiée
        // GLPI elle-même, pour rester cohérente avec Configuration > Actions automatiques.
        if (isset($post['save_report'])) {
            $config->update([
                'id'                          => $config->getID(),
                'audit_report_only_on_change' => !empty($post['audit_report_only_on_change']) ? 1 : 0,
                'audit_report_emails'         => (string) ($post['audit_report_emails'] ?? ''),
            ]);
            $task = new CronTask();
            if ($task->getFromDBbyName(AuditReportCron::class, AuditReportCron::TASK_NAME)) {
                $frequencies = ['week' => WEEK_TIMESTAMP, 'month' => MONTH_TIMESTAMP];
                $frequency = (string) ($post['audit_report_frequency'] ?? 'off');
                $task->update([
                    'id'        => $task->getID(),
                    'state'     => isset($frequencies[$frequency]) ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
                    'frequency' => $frequencies[$frequency] ?? $task->fields['frequency'],
                ]);
            }
            Session::addMessageAfterRedirect(__('Réglages du rapport d\'audit enregistrés.', 'configurationglpiauto'));

            return self::TAB_AUDIT;
        }

        // Issue #467 : fin de support (endoflife.date). Rien n'est téléchargé d'ici : le
        // téléchargement des dates est une action de la page d'audit.
        if (isset($post['save_eol'])) {
            $config->update([
                'id'                => $config->getID(),
                'audit_eol_enabled' => !empty($post['audit_eol_enabled']) ? 1 : 0,
                'audit_eol_offline' => !empty($post['audit_eol_offline']) ? 1 : 0,
                'audit_eol_days'    => (int) ($post['audit_eol_days'] ?? 180),
                'audit_eol_mapping' => (string) ($post['audit_eol_mapping'] ?? ''),
            ]);
            Session::addMessageAfterRedirect(__('Réglages de fin de support enregistrés.', 'configurationglpiauto'));
        } elseif (isset($post['suggest_eol'])) {
            $config->update([
                'id'                => $config->getID(),
                'audit_eol_mapping' => EndOfLifeMapping::withSuggestions(EndOfLifeCheck::mappingText(), EndOfLifeCheck::osNames()),
            ]);
            Session::addMessageAfterRedirect(__('Correspondances proposées ajoutées : vérifiez-les avant de télécharger les dates.', 'configurationglpiauto'));
        } elseif (isset($post['import_eol'])) {
            if (!EndOfLifeCheck::enabled()) {
                Session::addMessageAfterRedirect(__('Activez d\'abord le contrôle de fin de support.', 'configurationglpiauto'), false, ERROR);

                return self::TAB_EOL;
            }
            $product = strtolower(trim((string) ($post['eol_product'] ?? '')));
            $file = $files['eol_file'] ?? null;
            $json = is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && (int) ($file['size'] ?? 0) <= 2 * 1024 * 1024
                ? (string) file_get_contents((string) $file['tmp_name'])
                : '';
            try {
                $count = EndOfLifeCache::import($product, $json);
                Session::addMessageAfterRedirect(sprintf(__('%1$d cycle(s) importé(s) pour %2$s.', 'configurationglpiauto'), $count, $product));
            } catch (\RuntimeException) {
                Session::addMessageAfterRedirect(__('Fichier refusé : choisissez le fichier JSON d\'un produit endoflife.date (2 Mo au plus) et indiquez son identifiant, par exemple « windows ».', 'configurationglpiauto'), false, ERROR);
            }
        }

        return self::TAB_EOL;
    }

    /**
     * Issue #579 : enregistre la protection des connexions, ou lève un blocage, ou purge.
     * L'activation est refusée tant qu'aucun compte à privilèges actif n'est exclu du blocage : la
     * protection ne doit jamais pouvoir bloquer tous les administrateurs.
     *
     * @param array<string, mixed> $post
     */
    private static function saveLoginGuard(Config $config, array $post): void
    {
        if (isset($post['loginguard_unblock'])) {
            $done = LoginGuard::unblock((int) $post['loginguard_unblock']);
            Session::addMessageAfterRedirect(
                $done ? __('Blocage levé.', 'configurationglpiauto') : __('Ce blocage n\'existe plus.', 'configurationglpiauto'),
                false,
                $done ? INFO : WARNING
            );

            return;
        }
        if (isset($post['loginguard_unblock_all'])) {
            $count = LoginGuard::unblockAll();
            Session::addMessageAfterRedirect(sprintf(__('%d blocage(s) levé(s), essais notés effacés.', 'configurationglpiauto'), $count));

            return;
        }
        if (isset($post['loginguard_purge'])) {
            $count = LoginGuard::purge(1, time());
            Session::addMessageAfterRedirect(sprintf(__('%d ancien(s) essai(s) ou blocage(s) terminé(s) supprimé(s).', 'configurationglpiauto'), $count));

            return;
        }

        $input = [
            'id'                        => $config->getID(),
            'loginguard_enabled'        => empty($post['loginguard_enabled']) ? 0 : 1,
            'loginguard_threshold'      => $post['loginguard_threshold'] ?? LoginGuardPolicy::DEFAULT_THRESHOLD,
            'loginguard_window'         => $post['loginguard_window'] ?? LoginGuardPolicy::DEFAULT_WINDOW,
            'loginguard_duration'       => $post['loginguard_duration'] ?? LoginGuardPolicy::DEFAULT_DURATION,
            'loginguard_password_reset' => empty($post['loginguard_password_reset']) ? 0 : 1,
            'loginguard_notify'         => empty($post['loginguard_notify']) ? 0 : 1,
            'loginguard_trusted'        => (string) ($post['loginguard_trusted'] ?? ''),
            'loginguard_proxies'        => (string) ($post['loginguard_proxies'] ?? ''),
            'loginguard_excluded'       => (string) ($post['loginguard_excluded'] ?? ''),
        ];
        $rescue = LoginGuardPolicy::rescueAccounts(
            LoginGuardPolicy::parseLogins($input['loginguard_excluded']),
            LoginGuard::privilegedLogins()
        );
        if ($input['loginguard_enabled'] === 1 && $rescue === []) {
            $input['loginguard_enabled'] = 0;
            $config->update($input);
            Session::addMessageAfterRedirect(
                __('Réglages enregistrés, mais la protection reste désactivée : ajoutez d\'abord aux comptes exclus du blocage au moins un compte d\'administration actif (compte de secours).', 'configurationglpiauto'),
                false,
                ERROR
            );

            return;
        }
        $config->update($input);
        Session::addMessageAfterRedirect($input['loginguard_enabled'] === 1
            ? __('Protection des connexions activée.', 'configurationglpiauto')
            : __('Réglages de la protection des connexions enregistrés (protection désactivée).', 'configurationglpiauto'));
    }

    /**
     * Issue #581 : enregistre l'environnement de l'instance. Les valeurs sont nettoyées par
     * Config::prepareInput() (environnement connu, textes sans balise, adresse http(s) valide).
     *
     * @param array<string, mixed> $post
     */
    private static function saveEnvironment(Config $config, array $post): void
    {
        $config->update([
            'id'                         => $config->getID(),
            'instance_environment'       => (string) ($post['instance_environment'] ?? InstanceEnvironment::PRODUCTION),
            'instance_environment_label' => (string) ($post['instance_environment_label'] ?? ''),
            'instance_banner_text'       => (string) ($post['instance_banner_text'] ?? ''),
            'instance_banner_login'      => empty($post['instance_banner_login']) ? 0 : 1,
            'instance_production_url'    => (string) ($post['instance_production_url'] ?? ''),
        ]);
        $settings = InstanceEnvironment::settings(Config::getConfig()->fields);
        if (trim((string) ($post['instance_production_url'] ?? '')) !== '' && $settings['production_url'] === '') {
            Session::addMessageAfterRedirect(
                __('Adresse de production ignorée : saisissez une adresse complète commençant par http:// ou https://.', 'configurationglpiauto'),
                false,
                WARNING
            );
        }
        Session::addMessageAfterRedirect(InstanceEnvironment::isProduction($settings)
            ? __('Environnement enregistré : production, aucun bandeau n\'est affiché.', 'configurationglpiauto')
            : sprintf(
                __('Environnement enregistré : %s. Le bandeau s\'affiche à la prochaine page ouverte.', 'configurationglpiauto'),
                InstanceEnvironment::displayName($settings, InstanceEnvironment::labels())
            ));
    }

    /**
     * Données de l'onglet « Environnement ».
     *
     * @return array<string, mixed>
     */
    private static function environmentView(Config $config): array
    {
        global $CFG_GLPI;

        $settings = InstanceEnvironment::settings($config->fields);
        $labels = InstanceEnvironment::labels();
        $applicationUrl = (string) ($CFG_GLPI['url_base'] ?? '');

        return [
            'environment'     => $settings['environment'],
            'choices'         => $labels,
            'label'           => $settings['label'],
            'text'            => $settings['text'],
            'login'           => $settings['login'],
            'production_url'  => $settings['production_url'],
            'is_production'   => InstanceEnvironment::isProduction($settings),
            'name'            => InstanceEnvironment::displayName($settings, $labels),
            'preview'         => InstanceEnvironment::renderText($settings),
            'default_text'    => InstanceEnvironment::defaultText(),
            'application_url' => $applicationUrl,
            'same_url'        => $settings['production_url'] !== ''
                && $settings['production_url'] === InstanceEnvironment::normalizeUrl($applicationUrl),
            'label_max'       => InstanceEnvironment::LABEL_MAX,
            'text_max'        => InstanceEnvironment::TEXT_MAX,
            'general_url'     => \Config::getFormURL(),
        ];
    }

    /**
     * Données de l'onglet « Connexions ».
     *
     * @return array<string, mixed>
     */
    private static function loginGuardView(Config $config): array
    {
        $settings = LoginGuardPolicy::settings($config->fields);
        $installed = LoginGuard::isInstalled();
        $now = time();
        $privileged = LoginGuard::privilegedLogins();
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $forwarded = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? (string) $_SERVER['HTTP_X_FORWARDED_FOR'] : null;
        $blocks = [];
        foreach ($installed ? LoginGuard::activeBlocks($now) : [] as $block) {
            $blocks[] = $block + [
                'until_label' => (string) \Html::convDateTime(date('Y-m-d H:i:s', $block['until'])),
                'user_url'    => $block['users_id'] > 0 ? \User::getFormURLWithID($block['users_id']) : null,
            ];
        }

        return [
            'installed'      => $installed,
            'enabled'        => $settings['enabled'],
            'kill_switch'    => LoginGuardPolicy::killSwitch(),
            'kill_constant'  => LoginGuardPolicy::KILL_SWITCH,
            'threshold'      => $settings['threshold'],
            'window'         => $settings['window'],
            'duration'       => $settings['duration'],
            'max_minutes'    => LoginGuardPolicy::MAX_BLOCK_MINUTES,
            'password_reset' => $settings['password_reset'],
            'notify'         => $settings['notify'],
            'trusted'        => implode("\n", $settings['trusted']),
            'proxies'        => implode("\n", $settings['proxies']),
            'excluded'       => implode("\n", $settings['excluded']),
            'rescue'         => LoginGuardPolicy::rescueAccounts($settings['excluded'], $privileged),
            'privileged'     => array_slice($privileged, 0, 20),
            'client_ip'      => Networks::clientAddress($remote, $forwarded, $settings['proxies']),
            'remote_addr'    => $remote,
            'forwarded'      => $forwarded,
            'blocks'         => $blocks,
            'counters'       => $installed ? LoginGuard::counters($now) : ['attempts_day' => 0, 'attempts_total' => 0],
            'purge_days'     => LoginGuard::PURGE_DAYS,
            'command'        => 'php bin/console ' . Console\AbstractCgaCommand::PREFIX . 'loginguard --unblock-all --disable',
        ];
    }

    /**
     * Valeurs affichées par templates/config.html.twig.
     *
     * @return array<string, mixed>
     */
    public static function view(string $tab): array
    {
        global $CFG_GLPI;

        $config = Config::getConfig();
        $task = new CronTask();
        $frequency = 'off';
        if ($task->getFromDBbyName(AuditReportCron::class, AuditReportCron::TASK_NAME) && (int) $task->fields['state'] !== CronTask::STATE_DISABLE) {
            $frequency = (int) $task->fields['frequency'] >= MONTH_TIMESTAMP ? 'month' : 'week';
        }
        $notifications = (new Notification())->find(['itemtype' => Config::class, 'event' => AuditReportCron::EVENT], [], 1);
        $notificationId = (int) (array_key_first($notifications) ?? 0);

        $barTab = self::barTab($tab);
        $tabs = [];
        foreach (self::tabs() as $key => [$label, $icon]) {
            $tabs[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'url' => self::url($key), 'active' => $key === $barTab];
        }
        $subTabs = [];
        foreach (self::subTabs()[$barTab] ?? [] as $key => [$label, $icon]) {
            $subTabs[] = ['label' => $label, 'icon' => $icon, 'url' => self::url($key), 'active' => $key === $tab];
        }
        // Issue #498 : composant commun « Version du plugin » (parime/glpi-plugin-template#12), lu
        // seulement pour l'onglet Général qui l'affiche (cache de 12 h, délai de 3 s).
        $versionCheck = !empty($config->fields['version_check']);
        $version = $tab === self::TAB_GENERAL
            ? (new PluginVersion(
                'configurationglpiauto',
                'parime/Configuration-glpi-auto',
                PLUGIN_CONFIGURATIONGLPIAUTO_VERSION
            ))->status($versionCheck)
            : null;

        return [
            'tab'      => $tab,
            'tabs'     => $tabs,
            'sub_tabs' => $subTabs,
            'sub_tabs_label' => self::tabs()[$barTab][0],
            'action'   => FrontUrl::get('config.php'),
            'can_edit' => self::canEdit(),
            'version'  => $version,
            'version_check' => $versionCheck,
            'links'    => [
                // Liste des profils GLPI (onglet « Configuration GLPI Auto » de chaque profil).
                'rights'        => \Toolbox::getItemTypeSearchURL(\Profile::class),
                'notifications' => Notification::getSearchURL(),
                'crontasks'     => CronTask::getSearchURL(),
            ],
            'park'     => [
                'ghost_days'    => (int) ($config->fields['audit_ghost_days'] ?? 30),
                'warranty_days' => (int) ($config->fields['audit_warranty_days'] ?? 30),
                'versions_gap'  => SoftwareVersions::threshold($config->fields['audit_versions_gap'] ?? 3),
            ],
            // Issue #606 : exposition de l'instance.
            'exposure' => [
                'http'       => !empty($config->fields['audit_exposure_http']),
                'url'        => InstanceEnvironment::normalizeUrl($CFG_GLPI['url_base'] ?? ''),
                'labels'     => InstanceExposure::exceptionLabels(),
                'exceptions' => ExposureRules::exceptions($config->fields['audit_exposure_exceptions'] ?? ''),
                'reason_max' => ExposureRules::REASON_MAX,
            ],
            // Issue #612 : accès par API.
            'api_access' => ['days' => ApiAccess::days(), 'max' => ApiAccessRules::MAX_DAYS],
            // Issues #607 et #613 : base de données et conservation des journaux.
            'database' => DatabaseReport::settingsView(),
            'unused' => UnusedConfiguration::settingsView(),
            // Issue #614 : contrôles personnalisés (onglet Audit seulement).
            'custom_checks' => $tab === self::TAB_AUDIT
                ? CustomChecks::settingsView(is_string($_GET['custom_check'] ?? null) ? $_GET['custom_check'] : '')
                : null,
            // Issue #605 : santé des actions automatiques et des notifications (onglet Audit seulement).
            'health'   => $tab === self::TAB_AUDIT ? [
                'late_factor' => CronHealth::lateFactor(),
                'stuck_hours' => CronHealth::stuckHours(),
                'max_pending' => QueueHealth::maxPending(),
                'max_age'     => QueueHealth::maxAge(),
                'choices'     => CronHealth::choices(),
                'essential'   => HealthRules::essential($config->fields['audit_cron_essential'] ?? null),
                'labels'      => HealthReport::labels(),
                'exceptions'  => HealthReport::exceptions(),
                'limits'      => [
                    'late_factor' => HealthRules::MAX_LATE_FACTOR,
                    'hours'       => HealthRules::MAX_HOURS,
                    'pending'     => HealthRules::MAX_PENDING,
                    'reason'      => HealthRules::REASON_MAX,
                ],
            ] : null,
            'drift'    => [
                'labels'  => \GlpiPlugin\Configurationglpiauto\Audit\BlueprintDrift::objectLabels(),
                'watched' => $config->getDriftObjects(),
            ],
            'report'   => [
                'frequency'        => $frequency,
                'only_on_change'   => !empty($config->fields['audit_report_only_on_change']),
                'emails'           => implode("\n", $config->getAuditReportEmails()),
                'notification_url' => $notificationId > 0 ? Notification::getFormURLWithID($notificationId) : null,
                'notifications_on' => !empty($CFG_GLPI['use_notifications']) && !empty($CFG_GLPI['notifications_mailing']),
            ],
            'login'    => $tab === self::TAB_LOGIN ? self::loginGuardView($config) : null,
            'environment' => $tab === self::TAB_ENVIRONMENT ? self::environmentView($config) : null,
            'antivirus' => $tab === self::TAB_ANTIVIRUS ? AntivirusPage::view() : null,
            'backup'   => $tab === self::TAB_BACKUP ? BackupPage::view() : null,
            'workday'  => $tab === self::TAB_WORKDAY ? WorkdaySettings::view() : null,
            'knowledge' => $tab === self::TAB_KNOWLEDGE ? KnowledgeSettings::view() : null,
            'team'     => $tab === self::TAB_TEAM ? ChallengeForm::view($_GET['challenge'] ?? null) : null,
            'eol'      => [
                'enabled' => !empty($config->fields['audit_eol_enabled']),
                'offline' => !empty($config->fields['audit_eol_offline']),
                'days'    => (int) ($config->fields['audit_eol_days'] ?? 180),
                'mapping' => (string) ($config->fields['audit_eol_mapping'] ?? ''),
            ],
        ];
    }
}
