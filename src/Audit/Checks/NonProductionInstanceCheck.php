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

namespace GlpiPlugin\Configurationglpiauto\Audit\Checks;

use Config;
use CronTask;
use GlpiPlugin\Configurationglpiauto\Audit\AuditCheckInterface;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\InstanceEnvironment;
use MailCollector;

/**
 * Issue #581 : ce qui, sur une instance hors production (souvent une copie de la production), agit
 * encore à l'extérieur :
 * - notifications par courriel actives (de vrais messages partent vers de vrais utilisateurs) ;
 * - collecteurs de courriels actifs (ils relèvent, et souvent suppriment, les messages de la boîte
 *   de la production) ;
 * - actions automatiques actives qui envoient vers l'extérieur ;
 * - adresse de l'application identique à celle déclarée pour la production (les liens des messages
 *   ouvrent la production).
 *
 * Sans objet en production (voir AuditControlCatalog::notApplicable()). Lecture seule, aucune
 * correction automatique : chaque cas peut être voulu (serveur de messagerie de test, par exemple).
 */
final class NonProductionInstanceCheck implements AuditCheckInterface
{
    /**
     * Actions automatiques qui écrivent à l'extérieur : [classe, nom] dans glpi_crontasks.
     */
    private const OUTGOING_TASKS = [
        ['QueuedNotification', 'queuednotification'],
        ['MailCollector', 'mailgate'],
        ['Glpi\\Webhook\\QueuedWebhook', 'queuedwebhook'],
        ['QueuedWebhook', 'queuedwebhook'],
        ['Telemetry', 'telemetry'],
        [AuditReportCron::class, AuditReportCron::TASK_NAME],
    ];

    public function getKey(): string
    {
        return 'non_production_instance';
    }

    public function getDomain(): string
    {
        return __('Environnement de l\'instance', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        $settings = InstanceEnvironment::current();
        if (InstanceEnvironment::isProduction($settings)) {
            return [];
        }

        $name = InstanceEnvironment::displayName($settings, InstanceEnvironment::labels());
        $findings = [];

        if ($this->mailNotificationsEnabled()) {
            $findings[] = new AuditFinding(
                checkKey: $this->getKey(),
                domain: $this->getDomain(),
                severity: AuditFinding::SEVERITY_WARNING,
                title: sprintf(__('Instance « %s » : les notifications par courriel sont actives', 'configurationglpiauto'), $name),
                description: __('Sur une copie de la production, de vrais messages peuvent partir vers de vrais utilisateurs (nouveau ticket, réponse, rappel).', 'configurationglpiauto'),
                recommendation: __('Désactivez les notifications par courriel dans Configuration > Notifications, ou dirigez l\'envoi vers une boîte de test.', 'configurationglpiauto'),
                links: [__('Notifications', 'configurationglpiauto') => \Notification::getSearchURL()]
            );
        }

        $collectors = (new MailCollector())->find(['is_active' => 1], ['name ASC']);
        if ($collectors !== []) {
            $links = [];
            foreach ($collectors as $row) {
                $links[(string) $row['name']] = MailCollector::getFormURLWithID((int) $row['id']);
            }
            $findings[] = new AuditFinding(
                checkKey: $this->getKey(),
                domain: $this->getDomain(),
                severity: AuditFinding::SEVERITY_CRITICAL,
                title: sprintf(__('Instance « %1$s » : %2$d collecteur(s) de courriels actif(s)', 'configurationglpiauto'), $name, count($collectors)),
                description: __('Un collecteur relève la boîte de messagerie, et supprime souvent les messages relevés : sur une copie de la production, il prend les demandes destinées à la production.', 'configurationglpiauto'),
                recommendation: __('Désactivez ces collecteurs, ou faites-les pointer vers une boîte de test.', 'configurationglpiauto'),
                links: $links
            );
        }

        $tasks = $this->activeOutgoingTasks();
        if ($tasks !== []) {
            $findings[] = new AuditFinding(
                checkKey: $this->getKey(),
                domain: $this->getDomain(),
                severity: AuditFinding::SEVERITY_WARNING,
                title: sprintf(__('Instance « %1$s » : %2$d action(s) automatique(s) qui envoient vers l\'extérieur', 'configurationglpiauto'), $name, count($tasks)),
                description: sprintf(
                    __('Actions automatiques actives : %s. Elles envoient des courriels, des webhooks ou des statistiques depuis cette instance.', 'configurationglpiauto'),
                    implode(', ', array_keys($tasks))
                ),
                recommendation: __('Désactivez celles qui ne servent pas aux essais dans Configuration > Actions automatiques.', 'configurationglpiauto'),
                links: $tasks
            );
        }

        if ($settings['production_url'] !== '' && $settings['production_url'] === InstanceEnvironment::normalizeUrl($this->applicationUrl())) {
            $findings[] = new AuditFinding(
                checkKey: $this->getKey(),
                domain: $this->getDomain(),
                severity: AuditFinding::SEVERITY_CRITICAL,
                title: sprintf(__('Instance « %s » : l\'adresse de l\'application est celle de la production', 'configurationglpiauto'), $name),
                description: sprintf(
                    __('L\'adresse de l\'application (%s) est celle déclarée pour la production : les liens des messages et des documents ouvrent la production.', 'configurationglpiauto'),
                    $settings['production_url']
                ),
                recommendation: __('Corrigez l\'adresse de l\'application dans Configuration > Générale, ou l\'adresse de production dans l\'onglet Environnement de la page du plugin.', 'configurationglpiauto'),
                links: [__('Environnement de l\'instance', 'configurationglpiauto') => ConfigSettings::url(ConfigSettings::TAB_ENVIRONMENT)]
            );
        }

        return $findings;
    }

    public function canFix(): bool
    {
        return false;
    }

    public function fix(): void
    {
    }

    private function mailNotificationsEnabled(): bool
    {
        $values = Config::getConfigurationValues('core', ['use_notifications', 'notifications_mailing']);

        return (string) ($values['use_notifications'] ?? '0') === '1'
            && (string) ($values['notifications_mailing'] ?? '0') === '1';
    }

    private function applicationUrl(): string
    {
        $values = Config::getConfigurationValues('core', ['url_base']);

        return (string) ($values['url_base'] ?? '');
    }

    /**
     * @return array<string, string> nom de l'action automatique => adresse de sa fiche.
     */
    private function activeOutgoingTasks(): array
    {
        $or = [];
        foreach (self::OUTGOING_TASKS as [$itemtype, $name]) {
            $or[] = ['itemtype' => $itemtype, 'name' => $name];
        }
        $tasks = [];
        foreach ((new CronTask())->find(['OR' => $or, 'NOT' => ['state' => CronTask::STATE_DISABLE]], ['name ASC']) as $row) {
            $tasks[(string) $row['name']] = CronTask::getFormURLWithID((int) $row['id']);
        }

        return $tasks;
    }
}
