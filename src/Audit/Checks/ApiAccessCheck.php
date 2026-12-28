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

use GlpiPlugin\Configurationglpiauto\Audit\Api\ApiAccess;
use GlpiPlugin\Configurationglpiauto\Audit\AuditCheckInterface;

/**
 * Issue #612 : accès par API (clients sans restriction, jetons des comptes d'administration, clients
 * OAuth). Lecture seule. La désactivation d'un client jamais utilisé se fait client par client, après
 * confirmation, dans la section de la page d'audit (ApiAccess::disableUnusedClient()).
 */
final class ApiAccessCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'api_access';
    }

    public function getDomain(): string
    {
        return __('Accès par API', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        return ApiAccess::findings($this->getKey(), $this->getDomain());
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
