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
use GlpiPlugin\Configurationglpiauto\Knowledge\Guide;

/*
 * Parent of \GlpiPlugin\Configurationglpiauto\Knowledge\Guide: same reason and same shape as
 * ConfigurationProfileBase (core property untyped on GLPI 11, typed on GLPI 12). Right: the native
 * knowledge base one.
 */
if (GlpiVersion::isAtLeast12()) {
    abstract class GuideBase extends CommonDBTM
    {
        public static string $rightname = Guide::RIGHTNAME;
    }
} else {
    abstract class GuideBase extends CommonDBTM
    {
        public static $rightname = Guide::RIGHTNAME;
    }
}
