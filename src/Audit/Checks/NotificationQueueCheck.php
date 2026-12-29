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

use GlpiPlugin\Configurationglpiauto\Audit\AuditCheckInterface;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\QueueHealth;

/**
 * Issue #605 : volume en attente, plus ancien message, envois abandonnés.
 * Lecture seule ; aucune correction en bloc (la réactivation d'une action indispensable se demande
 * action par action dans la section de la page d'audit).
 */
final class NotificationQueueCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'notification_queue';
    }

    public function getDomain(): string
    {
        return __('File des notifications', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        return HealthReport::findings(QueueHealth::rows(), $this->getKey(), $this->getDomain());
    }

    public function canFix(): bool
    {
        return false;
    }

    public function fix(): void
    {
        throw new \LogicException(self::class . ' cannot be auto-fixed.');
    }
}
