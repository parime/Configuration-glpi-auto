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

namespace GlpiPlugin\Configurationglpiauto\Audit\Exposure;

/**
 * Issue #606 : contexte des requêtes de l'audit vers la propre adresse de ce GLPI. GLPI 12 refuse
 * par défaut les appels vers un réseau privé : si l'adresse de GLPI est interne, l'administrateur
 * ajoute cette classe à la constante GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS
 * (config/local_define.php), sans ouvrir les réseaux privés aux autres appels de GLPI.
 */
class ExposureConnection extends \CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Exposition de l\'instance', 'configurationglpiauto');
    }
}
