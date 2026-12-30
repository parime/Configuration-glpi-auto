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

namespace GlpiPlugin\Configurationglpiauto\Itop;

/**
 * Issue #617 : lecture d'iTop impossible. Le message est un code court (« api_unauthorized »...),
 * traduit à l'écran ; `detail` est le message rendu par iTop, sans les identifiants envoyés.
 */
final class ItopApiError extends \RuntimeException
{
    public function __construct(string $code, public readonly string $detail = '')
    {
        parent::__construct($code);
    }
}
