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
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedConfiguration;

/**
 * Issue #616 : catégories, groupes, modèles, règles, profils, SLA, calendriers et entités qui ne servent plus.
 * Lecture seule : masquer un élément est une action à part, confirmée (HiddenConfiguration).
 */
final class UnusedConfigurationCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'unused_configuration';
    }

    public function getDomain(): string
    {
        return __('Configuration', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        return UnusedConfiguration::findings($this->getKey(), $this->getDomain());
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
