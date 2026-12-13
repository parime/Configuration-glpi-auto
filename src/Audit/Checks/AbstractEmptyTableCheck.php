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
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;

/**
 * Constat « rien n'est configuré » : une table de référence de GLPI (calendriers, SLA, statuts,
 * catégories...) est vide. Jamais corrigé automatiquement : le contenu attendu est propre à
 * l'organisation, l'assistant de configuration le propose sans l'imposer.
 */
abstract class AbstractEmptyTableCheck implements AuditCheckInterface
{
    /** Table contrôlée : à redéfinir. */
    protected const TABLE = '';

    /** Constat émis quand la table est vide (voir finding()). */
    abstract protected function emptyTableFinding(): AuditFinding;

    public function analyze(): array
    {
        if (countElementsInTable(static::TABLE) > 0) {
            return [];
        }

        return [$this->emptyTableFinding()];
    }

    public function canFix(): bool
    {
        return false;
    }

    public function fix(): void
    {
        throw new \LogicException(static::class . ' cannot be auto-fixed.');
    }

    /** Constat non corrigible automatiquement, rattaché à la clé et au domaine du contrôle. */
    protected function finding(string $severity, string $title, string $description, string $recommendation): AuditFinding
    {
        return new AuditFinding(
            checkKey: $this->getKey(),
            domain: $this->getDomain(),
            severity: $severity,
            title: $title,
            description: $description,
            recommendation: $recommendation,
            fixable: false
        );
    }
}
