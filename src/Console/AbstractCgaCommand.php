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

namespace GlpiPlugin\Configurationglpiauto\Console;

use Glpi\Console\AbstractCommand;
use Plugin;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Base des commandes console du plugin (issue #469). Classe de GLPI 11 et 12
 * (`Glpi\Console\AbstractCommand` : connexion à la base vérifiée avant l'exécution). Ses
 * propriétés ne sont pas redéclarées : leur type diffère entre GLPI 11 et GLPI 12.
 */
abstract class AbstractCgaCommand extends AbstractCommand
{
    public const PREFIX = 'plugins:configurationglpiauto:';

    /**
     * Le chargeur de GLPI enregistre aussi les commandes d'un plugin désactivé : refus explicite.
     */
    protected function pluginIsActive(OutputInterface $output): bool
    {
        if (Plugin::isPluginActive('configurationglpiauto')) {
            return true;
        }
        $output->writeln('<error>' . __('Le plugin Configuration GLPI Auto n\'est pas activé.', 'configurationglpiauto') . '</error>');

        return false;
    }
}
