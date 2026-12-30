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

/** Issue #575 : import des tickets de Freshdesk, lus par FreshdeskReader. */
final class FreshdeskImporter extends HelpDeskImporter
{
    protected const SESSION_KEY = 'plugin_configurationglpiauto_freshdesk_import';

    protected const LAST_KEY = 'plugin_configurationglpiauto_freshdesk_import_last';

    protected const FILE_PREFIX = 'freshdesk-import';

    public static function reader(): HelpDeskReader
    {
        return new FreshdeskReader();
    }
}
