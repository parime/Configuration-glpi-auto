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

namespace GlpiPlugin\Configurationglpiauto\Console;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Restauration d'une sauvegarde, simulation sans --apply :
 * php bin/console plugins:configurationglpiauto:backup:restore <fichier> [--apply]
 */
final class BackupRestoreCommand extends AbstractBackupCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName('plugins:configurationglpiauto:backup:restore');
        $this->setDescription(
            __('Restaurer une sauvegarde des données du plugin (simulation sans --apply)', 'configurationglpiauto'),
        );
        $help = __('Nom du fichier de sauvegarde, tel qu\'affiché par la commande de liste', 'configurationglpiauto');
        $this->addArgument('file', InputArgument::REQUIRED, $help);
        $this->addApplyOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return $this->restore((string) $input->getArgument('file'), (bool) $input->getOption('apply'));
    }
}
