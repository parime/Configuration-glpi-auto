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
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\InstanceExposure;

/**
 * Issue #606 : réglages de l'instance qui l'exposent (adresse en HTTP, cookie de session, mode
 * débogage, erreurs PHP affichées, fichiers oubliés dans la racine publique, code modifiable).
 * Lecture seule, jamais corrigé automatiquement (voir InstanceExposure).
 */
final class InstanceExposureCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'instance_exposure';
    }

    public function getDomain(): string
    {
        return __('Exposition de l\'instance', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        return InstanceExposure::findings($this->getKey(), $this->getDomain(), InstanceExposure::SETTINGS_KEYS);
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
