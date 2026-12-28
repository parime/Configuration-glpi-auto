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

use Glpi\Console\AbstractCommand;
use GlpiPlugin\Configurationglpiauto\Install\Backup;
use GlpiPlugin\Configurationglpiauto\Install\BackupException;
use GlpiPlugin\Configurationglpiauto\Install\BackupRestore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputOption;

/**
 * Base des commandes console du composant « Sauvegarde » (#37) : plugins:configurationglpiauto:backup:*.
 * La console est réservée à l'exploitant du serveur ; aucune page web ne lit ni ne sert les
 * fichiers de sauvegarde.
 */
abstract class AbstractBackupCommand extends AbstractCommand
{
    public function __construct(private readonly ?Backup $backup = null)
    {
        parent::__construct();
    }

    protected function backup(): Backup
    {
        return $this->backup ?? Backup::forPlugin();
    }

    /** Option « --apply » : sans elle, une restauration n'est qu'une simulation. */
    protected function addApplyOption(): void
    {
        $help = __('Écrire la restauration (sans cette option : simulation seulement)', 'configurationglpiauto');
        $this->addOption('apply', null, InputOption::VALUE_NONE, $help);
    }

    /**
     * Simulation puis, avec --apply, restauration ; message d'erreur traduit en cas de refus.
     */
    protected function restore(string $name, bool $apply): int
    {
        $restore = new BackupRestore($this->backup());
        try {
            $plan = $restore->plan($name);
            $this->describe($name, $plan);
            $restore->checkVersion($plan);
            if (!$apply) {
                $this->comment(__(
                    'Simulation seulement, rien n\'a été écrit. Relancez avec --apply pour restaurer.',
                    'configurationglpiauto'
                ));

                return Command::SUCCESS;
            }
            $result = $restore->restore($name);
        } catch (BackupException $e) {
            $this->error(__('Restauration refusée : %s', 'configurationglpiauto'), $e);

            return Command::FAILURE;
        }
        if ($result['safety'] !== null) {
            $this->output->writeln(sprintf(
                __('Données remplacées par la restauration sauvegardées d\'abord dans %s.', 'configurationglpiauto'),
                self::escape($result['safety']),
            ));
        }
        $this->output->writeln('<info>' . __('Restauration terminée.', 'configurationglpiauto') . '</info>');

        return Command::SUCCESS;
    }

    protected function error(string $format, \Throwable $e): void
    {
        $this->output->writeln('<error>' . sprintf($format, self::escape($e->getMessage())) . '</error>');
    }

    protected function comment(string $text): void
    {
        $this->output->writeln('<comment>' . $text . '</comment>');
    }

    protected static function escape(string $text): string
    {
        return OutputFormatter::escape($text);
    }

    /**
     * @param array<string, mixed> $plan
     */
    private function describe(string $name, array $plan): void
    {
        $header = $plan['header'];
        $versions = Backup::versions($header);
        $this->output->writeln(sprintf(
            __('Sauvegarde %1$s : version %2$s, faite le %3$s (%4$s).', 'configurationglpiauto'),
            self::escape($name),
            self::escape($versions['version'] !== '' ? $versions['version'] : __('Unknown')),
            self::escape((string) ($header['created'] ?? '')),
            self::escape((string) ($header['reason'] ?? '')),
        ));
        if ($versions['target'] !== '') {
            $this->output->writeln(sprintf(
                __('Copie des données prise avant la mise à jour vers la version %s.', 'configurationglpiauto'),
                self::escape($versions['target']),
            ));
        }
        foreach ($plan['tables'] as $table => $count) {
            $this->output->writeln(sprintf(
                __(
                    'Table %1$s : %2$d ligne(s) de la sauvegarde remplacent les %3$d ligne(s) actuelle(s).',
                    'configurationglpiauto'
                ),
                self::escape($table),
                $count['backup'],
                $count['current'],
            ));
        }
        $this->output->writeln(sprintf(
            __('Réglages : %1$d valeur(s). Droits : %2$d droit(s) de profil.', 'configurationglpiauto'),
            $plan['config'],
            $plan['rights'],
        ));
        if ($plan['state'] === Backup::STATE_UPDATE) {
            $this->comment(__(
                'Données plus anciennes : le plugin passe « à mettre à jour », sa mise à jour rejoue la migration.',
                'configurationglpiauto'
            ));
        }
    }
}
