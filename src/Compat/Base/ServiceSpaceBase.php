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

namespace GlpiPlugin\Configurationglpiauto\Compat\Base;

use CommonDBTM;
use GlpiPlugin\Configurationglpiauto\Compat\GlpiVersion;
use GlpiPlugin\Configurationglpiauto\Space\ServiceSpace;

/*
 * Parent of \GlpiPlugin\Configurationglpiauto\Space\ServiceSpace: same reason and same shape as
 * ConfigurationProfileBase (core property untyped on GLPI 11, typed on GLPI 12).
 */
if (GlpiVersion::isAtLeast12()) {
    abstract class ServiceSpaceBase extends CommonDBTM
    {
        public static string $rightname = ServiceSpace::RIGHTNAME;
    }
} else {
    abstract class ServiceSpaceBase extends CommonDBTM
    {
        public static $rightname = ServiceSpace::RIGHTNAME;
    }
}
