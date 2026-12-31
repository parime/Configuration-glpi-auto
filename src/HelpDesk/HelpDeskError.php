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

declare(strict_types=1);

namespace GlpiPlugin\Configurationglpiauto\HelpDesk;

/**
 * Issue #575 : lecture d'un outil d'assistance impossible. Le message est un code court
 * (« api_unauthorized »...), traduit à l'écran ; `detail` ne contient jamais les identifiants envoyés.
 * `retryAfter` : secondes à attendre avant de recommencer, null si recommencer ne sert à rien.
 */
final class HelpDeskError extends \RuntimeException
{
    public function __construct(string $code, public readonly string $detail = '', public readonly ?int $retryAfter = null)
    {
        parent::__construct($code);
    }
}
