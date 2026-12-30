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

use GlpiPlugin\Configurationglpiauto\Audit\Checks\AntivirusCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\ApiAccessCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\BlueprintDriftCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\CronHealthCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DatabaseRetentionCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DatabaseStateCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DefaultAdminEmailCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DefaultCredentialsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DictionaryRulesCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DuplicateDropdownsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\DuplicateSoftwareCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\EndOfLifeCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\EntitiesWithoutAddressCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\FailedLoginsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\GhostAssetsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\IncompleteAssetsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\InstanceExposureCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\MailCollectorCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\MissingRecommendedStatesCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NetworkConsistencyCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NoActiveCalendarCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NonProductionInstanceCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NoSlaConfiguredCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NoStatesConfiguredCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NoTicketCategoriesCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NotificationQueueCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NotificationsDisabledCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\PrivilegedAccountsReviewCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\PrivilegedAccountsWithout2faCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\SessionSecurityCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\SoftwareVersionsCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\UncategorizedSoftwareCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\UnusedConfigurationCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\WarrantyCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\WeakPasswordPolicyCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\WebExposureCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomChecks;
use LogicException;

/**
 * Registre + orchestrateur des vérifications d'audit (issue #112, "Mode Audit avancé") -
 * contrairement à `front/wizard.php` qui appelle chaque `*Builder` explicitement par son nom, ce
 * registre est générique : ajouter une future vérification ne demande qu'une nouvelle classe
 * implémentant `AuditCheckInterface` et une ligne dans `getRegisteredChecks()`, jamais de
 * changement à `front/audit.php`.
 */
final class AuditService
{
    /**
     * @return list<class-string<AuditCheckInterface>>
     */
    public static function getRegisteredChecks(): array
    {
        return [
            NotificationsDisabledCheck::class,
            EntitiesWithoutAddressCheck::class,
            DefaultAdminEmailCheck::class,
            NoStatesConfiguredCheck::class,
            MissingRecommendedStatesCheck::class,
            DuplicateDropdownsCheck::class,
            DuplicateSoftwareCheck::class,
            GhostAssetsCheck::class,
            WarrantyCheck::class,
            EndOfLifeCheck::class,
            IncompleteAssetsCheck::class,
            // Issue #344 : adresses en double, réseaux qui se chevauchent, VLAN sans réseau.
            NetworkConsistencyCheck::class,
            UncategorizedSoftwareCheck::class,
            NoActiveCalendarCheck::class,
            NoSlaConfiguredCheck::class,
            NoTicketCategoriesCheck::class,
            DefaultCredentialsCheck::class,
            WeakPasswordPolicyCheck::class,
            PrivilegedAccountsWithout2faCheck::class,
            PrivilegedAccountsReviewCheck::class,
            // Issue #470 : sessions actives et ré-authentification (GLPI 12, sans objet sous GLPI 11).
            SessionSecurityCheck::class,
            DictionaryRulesCheck::class,
            // Issue #429 : collecteur en erreur, sans règle, boucle de messages.
            MailCollectorCheck::class,
            // Issue #468 : écarts avec le dernier Blueprint appliqué.
            BlueprintDriftCheck::class,
            // Issue #582 : versions de GLPI et des plugins en retard (données locales du cœur).
            SoftwareVersionsCheck::class,
            // Issue #579 : essais de connexion échoués (journal des événements) et protection.
            FailedLoginsCheck::class,
            // Issue #581 : instance hors production qui agit encore à l'extérieur (sans objet en production).
            NonProductionInstanceCheck::class,
            // Issue #580 : analyse antivirus des documents déposés (activée, démon joignable, base à jour).
            AntivirusCheck::class,
            // Issue #606 : exposition de l'instance (réglages locaux, puis requêtes vers sa propre adresse).
            InstanceExposureCheck::class,
            WebExposureCheck::class,
            // Issue #612 : accès par API (clients, jetons des comptes d'administration, clients OAuth).
            ApiAccessCheck::class,
            // Issue #605 : actions automatiques et file des notifications.
            CronHealthCheck::class,
            NotificationQueueCheck::class,
            // Issues #607 et #613 : état de la base, conservation des journaux et taille.
            DatabaseStateCheck::class,
            DatabaseRetentionCheck::class,
            // Issue #616 : catégories, groupes, modèles, règles, profils, entités... qui ne servent plus.
            UnusedConfigurationCheck::class,
        ];
    }

    /**
     * Contrôles livrés, puis contrôles personnalisés actifs (issue #614).
     *
     * @return list<AuditCheckInterface>
     */
    public static function checks(): array
    {
        return array_merge(
            array_map(static fn (string $checkClass): AuditCheckInterface => new $checkClass(), self::getRegisteredChecks()),
            CustomChecks::checks()
        );
    }

    /**
     * @return list<AuditFinding>
     */
    public static function runAll(): array
    {
        $findings = [];

        foreach (self::checks() as $check) {
            foreach ($check->analyze() as $finding) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    /**
     * @throws LogicException Si `$checkKey` est inconnue ou que la vérification correspondante ne
     *         propose pas de correction (`canFix()` faux) : jamais une correction silencieusement
     *         ignorée, l'appelant doit savoir que rien ne s'est passé.
     */
    public static function fix(string $checkKey): void
    {
        foreach (self::checks() as $check) {
            if ($check->getKey() !== $checkKey) {
                continue;
            }

            if (!$check->canFix()) {
                throw new LogicException("Audit check '{$checkKey}' cannot be auto-fixed.");
            }

            $check->fix();

            return;
        }

        throw new LogicException("Unknown audit check key '{$checkKey}'.");
    }
}
