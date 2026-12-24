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

use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #579 : issue de secours de la protection des connexions, sans passer par l'interface (si
 * plus aucun administrateur ne peut se connecter). Sans option, affiche l'état et les blocages.
 *
 * php bin/console plugins:configurationglpiauto:loginguard --unblock-all --disable
 */
final class LoginGuardCommand extends AbstractCgaCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName(self::PREFIX . 'loginguard');
        $this->setDescription(__('Protection des connexions : état, déblocage et désactivation de secours', 'configurationglpiauto'));
        $this->addOption('unblock-all', null, InputOption::VALUE_NONE, __('Lever tous les blocages et effacer les essais notés', 'configurationglpiauto'));
        $this->addOption('unblock', null, InputOption::VALUE_REQUIRED, __('Lever le blocage d\'un compte ou d\'une adresse IP', 'configurationglpiauto'));
        $this->addOption('disable', null, InputOption::VALUE_NONE, __('Désactiver la protection des connexions', 'configurationglpiauto'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->pluginIsActive($output)) {
            return Command::FAILURE;
        }
        if (!LoginGuard::isInstalled()) {
            $output->writeln('<error>' . __('Les tables de la protection sont absentes : mettez le plugin à jour.', 'configurationglpiauto') . '</error>');

            return Command::FAILURE;
        }

        if ($input->getOption('unblock-all')) {
            $output->writeln('<info>' . sprintf(__('%d blocage(s) levé(s), essais notés effacés.', 'configurationglpiauto'), LoginGuard::unblockAll()) . '</info>');
        }
        $value = $input->getOption('unblock');
        if (is_string($value) && trim($value) !== '') {
            $value = LoginGuardPolicy::normalizeLogin($value);
            $done = 0;
            foreach (LoginGuard::activeBlocks(time()) as $block) {
                if ($block['value'] === $value && LoginGuard::unblock($block['id'])) {
                    $done++;
                }
            }
            $output->writeln($done > 0
                ? '<info>' . sprintf(__('Blocage de %s levé.', 'configurationglpiauto'), $value) . '</info>'
                : '<comment>' . sprintf(__('Aucun blocage en cours pour %s.', 'configurationglpiauto'), $value) . '</comment>');
        }
        if ($input->getOption('disable')) {
            $config = Config::getConfig();
            $config->update(['id' => $config->getID(), 'loginguard_enabled' => 0]);
            $output->writeln('<info>' . __('Protection des connexions désactivée.', 'configurationglpiauto') . '</info>');
        }

        $settings = LoginGuard::settings();
        $state = match (true) {
            LoginGuardPolicy::killSwitch() => __('coupée sur le serveur', 'configurationglpiauto'),
            $settings['enabled']           => __('activée', 'configurationglpiauto'),
            default                        => __('désactivée', 'configurationglpiauto'),
        };
        $output->writeln(sprintf(__('Protection des connexions : %s', 'configurationglpiauto'), $state));

        $blocks = LoginGuard::activeBlocks(time());
        if ($blocks === []) {
            $output->writeln(__('Aucun blocage en cours.', 'configurationglpiauto'));

            return Command::SUCCESS;
        }
        $table = new Table($output);
        $table->setHeaders([__('Type', 'configurationglpiauto'), __('Compte ou adresse', 'configurationglpiauto'), __('Essais échoués', 'configurationglpiauto'), __('Bloqué jusqu\'au', 'configurationglpiauto')]);
        foreach ($blocks as $block) {
            $table->addRow([$block['scope'], $block['value'], $block['failures'], date('Y-m-d H:i', $block['until'])]);
        }
        $table->render();

        return Command::SUCCESS;
    }
}
