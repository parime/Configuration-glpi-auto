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
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseReport;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseRetention;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;

/**
 * Issue #613 : durées de purge des journaux, purges automatiques, taille des tables et de la base.
 * Lecture seule : aucune migration ni purge n'est lancée, la marche à suivre est affichée.
 */
final class DatabaseRetentionCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'database_retention';
    }

    public function getDomain(): string
    {
        return __('Base de données', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        return HealthReport::findings(DatabaseRetention::rows(), $this->getKey(), $this->getDomain(), DatabaseReport::settingsUrl());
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
