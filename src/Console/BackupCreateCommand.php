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

use GlpiPlugin\Configurationglpiauto\Install\Backup;
use GlpiPlugin\Configurationglpiauto\Install\BackupException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Sauvegarde à la demande : php bin/console plugins:configurationglpiauto:backup:create */
final class BackupCreateCommand extends AbstractBackupCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName('plugins:configurationglpiauto:backup:create');
        $this->setDescription(__('Sauvegarder les données du plugin', 'configurationglpiauto'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $name = $this->backup()->create(Backup::REASON_MANUAL);
        } catch (BackupException $e) {
            $this->error(__('Échec de la sauvegarde : %s', 'configurationglpiauto'), $e);

            return Command::FAILURE;
        }
        $output->writeln('<info>' . sprintf(
            __('Sauvegarde écrite : %s', 'configurationglpiauto'),
            self::escape($this->backup()->directory . '/' . $name),
        ) . '</info>');

        return Command::SUCCESS;
    }
}
