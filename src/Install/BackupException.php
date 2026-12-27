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

namespace GlpiPlugin\Configurationglpiauto\Install;

/**
 * Échec du composant « Sauvegarde » (#37) : sauvegarde impossible à écrire, fichier refusé ou
 * restauration impossible. Le message est technique (anglais) ; l'interface l'ajoute à une phrase
 * traduite.
 */
final class BackupException extends \RuntimeException
{
}
