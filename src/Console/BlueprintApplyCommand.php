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
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #469 : applique un Blueprint JSON à la configuration du plugin. Simulation par défaut :
 * seuls les écarts sont affichés. Avec --write, même chemin que « Restaurer » dans la page du
 * plugin : sauvegarde automatique dans l'historique, puis mise à jour de la configuration. Le
 * déploiement dans GLPI reste une étape distincte, relue dans la page « Déployer ».
 *
 * php bin/console plugins:configurationglpiauto:blueprint:apply blueprint.json [--write]
 */
final class BlueprintApplyCommand extends AbstractCgaCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName(self::PREFIX . 'blueprint:apply');
        $this->setDescription(__('Appliquer un Blueprint JSON à la configuration (simulation par défaut)', 'configurationglpiauto'));
        $this->addArgument('file', InputArgument::REQUIRED, __('Fichier Blueprint (.json)', 'configurationglpiauto'));
        $this->addOption('write', null, InputOption::VALUE_NONE, __('Écrire réellement la configuration (sans cette option : simulation)', 'configurationglpiauto'));
        $this->addOption('fields', null, InputOption::VALUE_REQUIRED, __('Champs à appliquer, séparés par des virgules (tous par défaut)', 'configurationglpiauto'));
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, __('Format de sortie : text ou json', 'configurationglpiauto'), CliReport::FORMAT_TEXT);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->pluginIsActive($output)) {
            return Command::FAILURE;
        }

        $file = (string) $input->getArgument('file');
        $content = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
        if ($content === false) {
            $output->writeln('<error>' . sprintf(__('Impossible de lire le fichier %s.', 'configurationglpiauto'), $file) . '</error>');

            return Command::FAILURE;
        }
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            $output->writeln('<error>' . __('Ce fichier n\'est pas un JSON valide.', 'configurationglpiauto') . '</error>');

            return Command::FAILURE;
        }

        try {
            $format = CliReport::format($input->getOption('format'));
            $defaults = Config::getDefaults();
            $only = CliReport::fields($input->getOption('fields'), $defaults);
            $fields = BlueprintSerializer::import($decoded, $defaults, $only);
            if ($only !== null) {
                // import() remet les autres champs à leur valeur par défaut : seuls les champs
                // demandés sont comparés et écrits, le reste de la configuration est conservé.
                $fields = array_intersect_key($fields, array_flip($only));
            }
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        }

        $config = Config::getConfig();
        $rows = CliReport::diffRows(BlueprintSerializer::diff($config->fields, $fields));
        $write = (bool) $input->getOption('write');
        $written = false;
        if ($write && $rows !== []) {
            // Comme la restauration depuis la page du plugin : l'état précédent reste restaurable.
            ConfigHistory::captureAutomatic($config);
            $written = $config->update($fields + ['id' => $config->getID()]);
            if (!$written) {
                $output->writeln('<error>' . __('La configuration n\'a pas pu être mise à jour.', 'configurationglpiauto') . '</error>');

                return Command::FAILURE;
            }
        }

        if ($format === CliReport::FORMAT_JSON) {
            $output->write(json_encode([
                'mode'    => $write ? 'write' : 'dry-run',
                'written' => $written,
                'changes' => $rows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", false, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        if ($rows === []) {
            $output->writeln('<info>' . __('Aucun écart : la configuration correspond déjà au Blueprint.', 'configurationglpiauto') . '</info>');

            return Command::SUCCESS;
        }
        $table = new Table($output);
        $table->setHeaders([__('Champ', 'configurationglpiauto'), __('Valeur actuelle', 'configurationglpiauto'), __('Valeur du Blueprint', 'configurationglpiauto')]);
        foreach ($rows as $row) {
            $table->addRow([$row['field'], $row['current'], $row['blueprint']]);
        }
        $table->render();

        if ($written) {
            $output->writeln('<info>' . sprintf(__('%d champ(s) mis à jour. L\'état précédent est sauvegardé dans l\'historique ; déployez ensuite depuis la page « Déployer » du plugin.', 'configurationglpiauto'), count($rows)) . '</info>');
        } else {
            $output->writeln('<comment>' . sprintf(__('Simulation : %d champ(s) seraient modifiés. Relancez avec --write pour appliquer.', 'configurationglpiauto'), count($rows)) . '</comment>');
        }

        return Command::SUCCESS;
    }
}
