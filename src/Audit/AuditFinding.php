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

namespace GlpiPlugin\Configurationglpiauto\Audit;

/**
 * One constat produit par une vérification d'audit (issue #112, "Mode Audit avancé") : objet
 * valeur immuable, jamais construit à partir d'une supposition : chaque champ reflète un état
 * réellement observé en base (voir les classes de `Audit\Checks\`), jamais une valeur devinée à la
 * place de l'administrateur.
 */
final class AuditFinding
{
    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    public function __construct(
        public readonly string $checkKey,
        public readonly string $domain,
        public readonly string $severity,
        public readonly string $title,
        public readonly string $description,
        public readonly string $recommendation,
        public readonly bool $fixable = false,
        // Issue #306 : libellé du bouton de correction quand « Corriger » serait trompeur (ex.
        // « Créer les tickets » : la correction ouvre des tickets, elle ne modifie rien).
        public readonly ?string $fixLabel = null,
        // Issue #323 : liens vers les éléments concernés (libellé => URL), affichés sous le constat.
        /** @var array<string, string> */
        public readonly array $links = [],
        // Issue #606 : le contrôle n'a pas pu conclure (délai, adresse injoignable) : ni conforme,
        // ni en échec, et hors de la note.
        public readonly bool $unverifiable = false
    ) {
    }
}
