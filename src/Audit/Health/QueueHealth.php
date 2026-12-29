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

namespace GlpiPlugin\Configurationglpiauto\Audit\Health;

use CronTask;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Config;
use QueuedNotification;
use Session;

/**
 * Issue #605 : santé de la file des notifications. La file contient des adresses et des messages :
 * seuls des nombres et des dates sont lus, jamais un destinataire, un objet ou un corps.
 *
 * Références dans le cœur (GLPI 11 et 12) : QueuedNotification::getPendings() (file à envoyer),
 * NotificationEventMailing::handleFailedSend() (un envoi est abandonné après smtp_max_retries essais :
 * ligne mise à la corbeille sans date d'envoi) et cronQueuedNotificationClean() (purge de la
 * corbeille). Les notifications du navigateur (mode « ajax ») attendent d'être lues : hors file.
 *
 * @phpstan-import-type Row from HealthReport
 * @phpstan-type State array{pending: int, retrying: int, oldest: ?string, abandoned: int, retention: ?int}
 */
final class QueueHealth
{
    /** Envoi par e-mail actif dans GLPI ; sinon la file n'a pas à se vider. */
    public static function isActive(): bool
    {
        $values = \Config::getConfigurationValues('core', ['use_notifications', 'notifications_mailing']);

        return !empty($values['use_notifications']) && !empty($values['notifications_mailing']);
    }

    public static function maxPending(): int
    {
        return HealthRules::bounded(Config::getConfig()->fields['audit_queue_max_pending'] ?? null, HealthRules::DEFAULT_MAX_PENDING, HealthRules::MAX_PENDING);
    }

    public static function maxAge(): int
    {
        return HealthRules::bounded(Config::getConfig()->fields['audit_queue_max_age'] ?? null, HealthRules::DEFAULT_MAX_AGE, HealthRules::MAX_HOURS);
    }

    /** @return State */
    public static function collect(): array
    {
        global $DB;

        $table = QueuedNotification::getTable();
        $waiting = ['is_deleted' => 0, 'mode' => ['<>', 'ajax']];
        $retries = (int) (\Config::getConfigurationValues('core', ['smtp_max_retries'])['smtp_max_retries'] ?? 5);
        // Une notification différée volontairement (délai de l'entité) n'est pas encore en retard.
        $oldest = $DB->request([
            'SELECT' => ['MIN' => 'create_time AS oldest'],
            'FROM'   => $table,
            'WHERE'  => $waiting + ['OR' => ['send_time' => ['<=', date('Y-m-d H:i:s')], 'sent_try' => ['>', 0]]],
        ])->current();

        $clean = new CronTask();
        $retention = $clean->getFromDBbyName(QueuedNotification::class, 'queuednotificationclean')
            && (int) $clean->fields['state'] !== HealthRules::STATE_DISABLED
            ? (int) $clean->fields['param']
            : null;

        return [
            'pending'   => countElementsInTable($table, $waiting),
            'retrying'  => countElementsInTable($table, $waiting + ['sent_try' => ['>', 0]]),
            'oldest'    => ($oldest['oldest'] ?? null) === null ? null : (string) $oldest['oldest'],
            'abandoned' => countElementsInTable($table, [
                'is_deleted' => 1,
                'mode'       => ['<>', 'ajax'],
                'sent_time'  => null,
                'sent_try'   => ['>', $retries],
                'send_time'  => ['>=', date('Y-m-d H:i:s', time() - HealthRules::RECENT_DAYS * 86400)],
            ]),
            'retention' => $retention,
        ];
    }

    /** @return array<string, string> */
    private static function queueLink(): array
    {
        return Session::getLoginUserID() === false || QueuedNotification::canView()
            ? [__('File des notifications', 'configurationglpiauto') => QueuedNotification::getSearchURL()]
            : [];
    }

    /**
     * Une ligne par contrôle, dans l'ordre d'affichage.
     *
     * @return list<Row>
     */
    public static function rows(): array
    {
        if (!self::isActive()) {
            $off = ['value' => __('Notifications par e-mail désactivées', 'configurationglpiauto')];

            return array_map(
                static fn (string $key): array => HealthReport::row($key, HealthRules::STATUS_NOT_APPLICABLE, $off),
                HealthRules::QUEUE_KEYS
            );
        }

        $state = self::collect();
        $advice = __('Vérifiez l\'action automatique « queuednotification » et l\'envoi d\'un courriel de test dans Configuration > Notifications.', 'configurationglpiauto');

        $max = self::maxPending();
        $pending = sprintf(__('%1$d en attente, dont %2$d en nouvel essai', 'configurationglpiauto'), $state['pending'], $state['retrying']);
        $pendingRow = match (true) {
            $max === 0 => HealthReport::row('queue_pending', HealthRules::STATUS_NOT_APPLICABLE, ['value' => $pending]),
            $state['pending'] > $max => HealthReport::row('queue_pending', ExposureRules::STATUS_WARNING, [
                'value'       => $pending,
                'title'       => sprintf(__('La file des notifications s\'accumule : %d en attente', 'configurationglpiauto'), $state['pending']),
                'description' => sprintf(__('Seuil réglé : %d. %s.', 'configurationglpiauto'), $max, $pending),
                'advice'      => $advice,
                'links'       => self::queueLink(),
            ]),
            default => HealthReport::row('queue_pending', ExposureRules::STATUS_OK, ['value' => $pending]),
        };

        $age = self::maxAge();
        $since = $state['oldest'] === null ? '' : sprintf(__('La plus ancienne date du %s', 'configurationglpiauto'), \Html::convDateTime($state['oldest']));
        $oldestRow = match (true) {
            $age === 0 => HealthReport::row('queue_oldest', HealthRules::STATUS_NOT_APPLICABLE, ['value' => $since]),
            $state['oldest'] !== null && time() - (int) strtotime($state['oldest']) > $age * 3600 => HealthReport::row('queue_oldest', ExposureRules::STATUS_WARNING, [
                'value'       => $since,
                'title'       => sprintf(__('Des notifications attendent depuis plus de %d h', 'configurationglpiauto'), $age),
                'description' => $since . '.',
                'advice'      => $advice,
                'links'       => self::queueLink(),
            ]),
            default => HealthReport::row('queue_oldest', ExposureRules::STATUS_OK, ['value' => $since]),
        };

        $abandonedRow = match (HealthRules::abandonedStatus($state['abandoned'], $state['retention'])) {
            ExposureRules::STATUS_WARNING => HealthReport::row('queue_abandoned', ExposureRules::STATUS_WARNING, [
                'value'       => sprintf(__('%1$d sur les %2$d derniers jours', 'configurationglpiauto'), $state['abandoned'], HealthRules::RECENT_DAYS),
                'title'       => sprintf(_n('%1$d notification abandonnée sur les %2$d derniers jours', '%1$d notifications abandonnées sur les %2$d derniers jours', $state['abandoned'], 'configurationglpiauto'), $state['abandoned'], HealthRules::RECENT_DAYS),
                'description' => __('GLPI a renoncé à les envoyer après tous ses essais : leurs destinataires n\'ont rien reçu.', 'configurationglpiauto'),
                'advice'      => __('Cherchez la cause dans le journal « mail-error » du serveur et vérifiez les réglages d\'envoi dans Configuration > Notifications.', 'configurationglpiauto'),
                'links'       => self::queueLink(),
            ]),
            ExposureRules::STATUS_UNVERIFIABLE => HealthReport::row('queue_abandoned', ExposureRules::STATUS_UNVERIFIABLE, [
                'description' => sprintf(__('GLPI purge la file après %d jours : les envois abandonnés plus anciens ne sont plus comptés.', 'configurationglpiauto'), (int) $state['retention']),
                'advice'      => sprintf(__('Sur la fiche de l\'action automatique « queuednotificationclean », gardez les courriels au moins %d jours.', 'configurationglpiauto'), HealthRules::RECENT_DAYS),
            ]),
            default => HealthReport::row('queue_abandoned', ExposureRules::STATUS_OK),
        };

        return [$pendingRow, $oldestRow, $abandonedRow];
    }
}
