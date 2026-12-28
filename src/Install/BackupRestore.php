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

use Config;
use GLPIKey;
use Plugin;
use Profile;
use ProfileRight;

/**
 * Restauration d'une sauvegarde du composant « Sauvegarde » (#37), lancée en console seulement.
 *
 * plan() est la simulation : fichier vérifié (signature, plugin, tables déclarées, structure qui
 * ne crée que la table attendue) et ce qui serait remplacé, sans rien écrire. restore() refait la
 * même vérification, sauvegarde l'état actuel (« pre-restore »), puis remet les tables, les
 * réglages (par Config du cœur) et les droits (par ProfileRight). Données plus anciennes que le
 * code : le plugin repasse « à mettre à jour » et GLPI rejoue la migration. La version des données
 * enregistrée par le composant devient celle de la sauvegarde.
 */
final class BackupRestore
{
    private const UNEXPECTED_TABLE = 'Unexpected table "%s" in the backup.';

    public function __construct(private readonly Backup $backup)
    {
    }

    /**
     * Simulation : vérifie le fichier et décrit ce que la restauration remplacerait, sans rien écrire.
     *
     * @return array{
     *     header: array<string, mixed>,
     *     state: string,
     *     tables: array<string, array{backup: int, current: int}>,
     *     config: int,
     *     rights: int,
     * }
     */
    public function plan(string $name): array
    {
        global $DB;

        $path = $this->backup->path($name);
        $header = BackupFile::verify($path, $this->backup->signingKey());
        if (($header['plugin'] ?? null) !== $this->backup->pluginKey) {
            throw new BackupException('This backup belongs to another plugin.');
        }

        $tables = [];
        foreach ($this->backup->tables as $table) {
            $current = $DB->tableExists($table, false) ? countElementsInTable($table) : 0;
            $tables[$table] = ['backup' => 0, 'current' => $current];
        }
        $counts = ['config' => 0, 'right' => 0];
        foreach (BackupFile::records($path) as $record) {
            $type = $record['type'] ?? null;
            $table = (string) ($record['table'] ?? '');
            if ($type === 'table' || $type === 'row') {
                if (!isset($tables[$table])) {
                    throw new BackupException(sprintf(self::UNEXPECTED_TABLE, $table));
                }
                if ($type === 'row') {
                    $tables[$table]['backup']++;
                } elseif (!Backup::isCreateTableStatement((string) ($record['create'] ?? ''), $table)) {
                    throw new BackupException(sprintf(self::UNEXPECTED_TABLE, $table));
                }
            } elseif (isset($counts[$type])) {
                $counts[$type]++;
            } else {
                throw new BackupException('Unknown record in the backup file.');
            }
        }

        return [
            'header' => $header,
            'state'  => Backup::stateAfterRestore($header, $this->backup->version),
            'tables' => $tables,
            'config' => $counts['config'],
            'rights' => $counts['right'],
        ];
    }

    /**
     * Refus des données écrites par une version plus récente que le code installé.
     *
     * @param array<string, mixed> $plan résultat de plan()
     */
    public function checkVersion(array $plan): void
    {
        if (($plan['state'] ?? null) === Backup::STATE_REFUSE) {
            throw new BackupException(sprintf(
                'This backup was made by version %s, newer than the installed code (%s).',
                (string) ($plan['header']['version'] ?? ''),
                $this->backup->version,
            ));
        }
    }

    /**
     * Restaure une sauvegarde après l'avoir vérifiée ; renvoie la simulation et le nom de la
     * sauvegarde de l'état remplacé.
     *
     * @return array{plan: array<string, mixed>, safety: string|null}
     */
    public function restore(string $name): array
    {
        global $DB;

        $plan = $this->plan($name);
        $this->checkVersion($plan);
        $plugin = new Plugin();
        if (
            !$plugin->getFromDBbyDir($this->backup->pluginKey)
            || in_array((int) $plugin->fields['state'], [Plugin::ANEW, Plugin::NOTINSTALLED], true)
        ) {
            throw new BackupException('Install the plugin before restoring its data.');
        }
        $safety = $this->backup->hasData() ? $this->backup->create(Backup::REASON_PRE_RESTORE) : null;

        $restored = [];
        $config = [];
        foreach (BackupFile::records($this->backup->path($name)) as $record) {
            $table = (string) ($record['table'] ?? '');
            switch ($record['type']) {
                case 'table':
                    $this->recreateTable($table, (string) $record['create']);
                    $restored[$table] = array_flip(array_keys($DB->listFields($table, false)));
                    break;
                case 'row':
                    $values = array_map(BackupFile::decodeValue(...), (array) $record['values']);
                    $DB->insert($table, array_intersect_key($values, $restored[$table] ?? []));
                    break;
                case 'config':
                    $config[(string) $record['context']][(string) $record['name']] = $record['value'];
                    break;
                default:
                    $this->restoreRight($record);
            }
        }
        // Tables déclarées absentes de la sauvegarde (ajoutées par une version plus récente) :
        // retirées, la migration les recrée.
        foreach (array_diff($this->backup->tables, array_keys($restored)) as $table) {
            $DB->dropTable($table, true);
        }
        $this->restoreConfig($config);
        // Version des données restaurées, pour la prochaine copie d'avant migration ; inconnue
        // (ancienne copie d'avant migration) : retirée plutôt que laissée fausse.
        $dataVersion = Backup::versions($plan['header'])['version'];
        if ($dataVersion === '') {
            $this->backup->forgetDataVersion();
        } else {
            $this->backup->recordDataVersion($dataVersion);
        }

        if ($plan['state'] === Backup::STATE_UPDATE) {
            $plugin->update(['id' => $plugin->getID(), 'state' => Plugin::NOTUPDATED]);
        }

        return ['plan' => $plan, 'safety' => $safety];
    }

    /**
     * Réglages remis par la classe Config du cœur (historique tenu) : une valeur chiffrée est
     * déchiffrée en mémoire seulement, Config::setConfigurationValues() la chiffre à nouveau.
     *
     * @param array<string, array<string, mixed>> $config
     */
    private function restoreConfig(array $config): void
    {
        $glpikey = new GLPIKey();
        foreach ($this->backup->configContexts as $context) {
            $values = [];
            foreach ($config[$context] ?? [] as $name => $value) {
                $value = (string) BackupFile::decodeValue($value);
                $values[$name] = $glpikey->isConfigSecured($context, $name)
                    ? (string) $glpikey->decrypt($value)
                    : $value;
            }
            $obsolete = array_diff(array_keys(Config::getConfigurationValues($context)), array_keys($values));
            if ($obsolete !== []) {
                Config::deleteConfigurationValues($context, array_values($obsolete));
            }
            if ($values !== []) {
                Config::setConfigurationValues($context, $values);
            }
        }
    }

    /**
     * Droit d'un profil remis par la classe du cœur, pour un droit du plugin et un profil existant.
     *
     * @param array<string, mixed> $record
     */
    private function restoreRight(array $record): void
    {
        $profileId = (int) ($record['profiles_id'] ?? 0);
        $name = (string) ($record['name'] ?? '');
        if (
            in_array($name, $this->backup->rights, true)
            && countElementsInTable(Profile::getTable(), ['id' => $profileId]) > 0
        ) {
            ProfileRight::updateProfileRights($profileId, [$name => (int) ($record['rights'] ?? 0)]);
        }
    }

    /** Table supprimée puis recréée depuis la structure sauvegardée (vérifiée par plan()). */
    private function recreateTable(string $table, string $create): void
    {
        global $DB;

        if (!in_array($table, $this->backup->tables, true) || !Backup::isCreateTableStatement($create, $table)) {
            throw new BackupException(sprintf(self::UNEXPECTED_TABLE, $table));
        }
        $DB->dropTable($table, true);
        if ($DB->doQuery($create) === false) {
            throw new BackupException(sprintf('Unable to recreate table "%s".', $table));
        }
        $DB->clearSchemaCache();
    }
}
