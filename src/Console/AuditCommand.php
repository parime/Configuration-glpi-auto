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

use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Framework\AuditReferences;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #469 : lance l'audit (mêmes vérifications que la page « Audit »), en lecture seule : aucune
 * correction n'est appliquée. --fail-on rend un code de sortie non nul pour une intégration continue.
 *
 * php bin/console plugins:configurationglpiauto:audit --format=json --fail-on=critical
 */
final class AuditCommand extends AbstractCgaCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName(self::PREFIX . 'audit');
        $this->setDescription(__('Lancer l\'audit de configuration (lecture seule)', 'configurationglpiauto'));
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, __('Format de sortie : text ou json', 'configurationglpiauto'), CliReport::FORMAT_TEXT);
        $this->addOption('fail-on', null, InputOption::VALUE_REQUIRED, __('Code de sortie 1 dès un constat de cette gravité : none, info, warning ou critical', 'configurationglpiauto'), CliReport::FAIL_ON_NONE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->pluginIsActive($output)) {
            return Command::FAILURE;
        }

        try {
            $format = CliReport::format($input->getOption('format'));
            // Gravité validée avant l'audit, pas après plusieurs secondes d'analyse.
            CliReport::auditExitCode([], (string) $input->getOption('fail-on'));
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        }

        $findings = AuditService::runAll();
        $exitCode = CliReport::auditExitCode($findings, (string) $input->getOption('fail-on'));

        if ($format === CliReport::FORMAT_JSON) {
            $output->write(json_encode([
                'counts'   => CliReport::countBySeverity($findings),
                'findings' => CliReport::findings($findings),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", false, OutputInterface::OUTPUT_RAW);

            return $exitCode;
        }

        if ($findings === []) {
            $output->writeln('<info>' . __('Aucun constat : la configuration respecte toutes les vérifications.', 'configurationglpiauto') . '</info>');

            return $exitCode;
        }
        $table = new Table($output);
        $table->setHeaders([__('Gravité', 'configurationglpiauto'), __('Domaine', 'configurationglpiauto'), __('Constat', 'configurationglpiauto'), __('Vérification', 'configurationglpiauto'), __('Mesures', 'configurationglpiauto')]);
        foreach (CliReport::findings($findings) as $row) {
            $table->addRow([$row['severity'], $row['domain'], $row['title'], $row['check'], implode(', ', AuditReferences::shorts($row['references']))]);
        }
        $table->render();
        $counts = CliReport::countBySeverity($findings);
        $output->writeln(sprintf(
            __('%1$d constat(s) : %2$d critique(s), %3$d avertissement(s), %4$d information(s).', 'configurationglpiauto'),
            count($findings),
            $counts['critical'],
            $counts['warning'],
            $counts['info']
        ));

        return $exitCode;
    }
}
