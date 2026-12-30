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

namespace GlpiPlugin\Configurationglpiauto\Audit\Custom;

use GlpiPlugin\Configurationglpiauto\Audit\AuditCheckInterface;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use LogicException;

/**
 * Issue #614 : un contrôle personnalisé, vu par l'audit comme un contrôle livré avec le plugin.
 * Lecture seule, jamais corrigé automatiquement.
 *
 * @phpstan-import-type Definition from CustomCheckRules
 */
final class CustomCheck implements AuditCheckInterface
{
    /** @param Definition $definition */
    public function __construct(private readonly array $definition)
    {
    }

    public function getKey(): string
    {
        return CustomCheckRules::KEY_PREFIX . $this->definition['id'];
    }

    public function getDomain(): string
    {
        return __('Contrôles personnalisés', 'configurationglpiauto');
    }

    /**
     * Le titre et la recommandation partent dans les e-mails et les fichiers : ils ne contiennent
     * jamais de nombre. Le nombre trouvé n'est que dans la description, affichée à la personne qui a
     * lancé l'audit avec ses propres droits.
     */
    public function analyze(): array
    {
        $outcome = CustomChecks::outcome($this->definition);
        if ($outcome['state'] === CustomCheckRules::STATE_OK) {
            return [];
        }
        $unverifiable = $outcome['state'] === CustomCheckRules::STATE_UNVERIFIABLE;

        return [new AuditFinding(
            checkKey: $this->getKey(),
            domain: $this->getDomain(),
            severity: $unverifiable ? AuditFinding::SEVERITY_INFO : $this->definition['severity'],
            title: $this->definition['name'],
            description: trim($this->definition['description'] . ' ' . CustomChecks::observed($this->definition, $outcome)),
            recommendation: $unverifiable
                ? CustomChecks::reasonAdvice($outcome['reason'])
                : ($this->definition['recommendation'] ?: __('Corrigez les éléments concernés, ou ajustez ce contrôle dans les réglages du plugin.', 'configurationglpiauto')),
            unverifiable: $unverifiable
        )];
    }

    public function canFix(): bool
    {
        return false;
    }

    public function fix(): void
    {
        throw new LogicException('Custom audit checks are read-only.');
    }
}
