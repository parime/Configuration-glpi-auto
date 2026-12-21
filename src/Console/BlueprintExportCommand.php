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

use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Config;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #469 : exporte la configuration actuelle en Blueprint JSON, même format que l'export de la
 * page « Profils et Blueprints » (BlueprintSerializer), pour la versionner.
 *
 * php bin/console plugins:configurationglpiauto:blueprint:export --output=blueprint.json
 */
final class BlueprintExportCommand extends AbstractCgaCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName(self::PREFIX . 'blueprint:export');
        $this->setDescription(__('Exporter la configuration actuelle en Blueprint JSON', 'configurationglpiauto'));
        $this->addOption('output', 'o', InputOption::VALUE_REQUIRED, __('Fichier à écrire (sortie standard par défaut)', 'configurationglpiauto'));
        $this->addOption('name', null, InputOption::VALUE_REQUIRED, __('Nom du Blueprint', 'configurationglpiauto'), 'blueprint');
        $this->addOption('fields', null, InputOption::VALUE_REQUIRED, __('Champs à exporter, séparés par des virgules (tous par défaut)', 'configurationglpiauto'));
        $this->addOption('force', 'f', InputOption::VALUE_NONE, __('Remplacer le fichier s\'il existe déjà', 'configurationglpiauto'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->pluginIsActive($output)) {
            return Command::FAILURE;
        }

        try {
            $fields = CliReport::fields($input->getOption('fields'), Config::getDefaults());
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        }

        $blueprint = BlueprintSerializer::export(
            Config::getConfig()->fields,
            (string) $input->getOption('name'),
            PLUGIN_CONFIGURATIONGLPIAUTO_VERSION
        );
        if ($fields !== null) {
            $blueprint = BlueprintSerializer::filterConfig($blueprint, $fields);
        }
        $json = json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

        $file = $input->getOption('output');
        if ($file === null || $file === '' || $file === '-') {
            $output->write($json, false, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }
        $file = (string) $file;
        if (file_exists($file) && !$input->getOption('force')) {
            $output->writeln('<error>' . sprintf(__('Le fichier %s existe déjà : ajoutez --force pour le remplacer.', 'configurationglpiauto'), $file) . '</error>');

            return Command::FAILURE;
        }
        if (@file_put_contents($file, $json) === false) {
            $output->writeln('<error>' . sprintf(__('Impossible d\'écrire le fichier %s.', 'configurationglpiauto'), $file) . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('<info>' . sprintf(__('Blueprint exporté dans %1$s (%2$d champs).', 'configurationglpiauto'), $file, count($blueprint['config'])) . '</info>');

        return Command::SUCCESS;
    }
}
