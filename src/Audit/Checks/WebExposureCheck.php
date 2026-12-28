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
 * Issue #606 : ce que le serveur web publie réellement (files/, config/, racine web, en-têtes), par des
 * requêtes vers la seule adresse de ce GLPI. Désactivable : le contrôle est alors sans objet.
 * Lecture seule, jamais corrigé automatiquement (voir InstanceExposure).
 */
final class WebExposureCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'web_exposure';
    }

    public function getDomain(): string
    {
        return __('Exposition de l\'instance', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        return InstanceExposure::findings($this->getKey(), $this->getDomain(), InstanceExposure::WEB_KEYS);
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
