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
use InvalidArgumentException;
use Plugin;
use ProfileRight;

/**
 * Composant commun « Sauvegarde » (#37) : les données du plugin sont exportées avant la
 * désinstallation et avant chaque migration, et se restaurent en console (BackupRestore).
 *
 * Contenu d'une sauvegarde : les tables déclarées dans TABLES (structure et lignes), les réglages
 * des contextes CONFIG_CONTEXTS de la table de configuration du cœur et les droits RIGHTS de chaque
 * profil. Fichiers sous GLPI_PLUGIN_DOC_DIR/<clé>/backups (files/_plugins, hors de la racine web),
 * jamais servis par une page : seule la console du serveur les lit.
 *
 * Secrets : les champs et réglages chiffrés par la clé GLPI (hooks secured_fields et
 * secured_configs) sont copiés tels quels, donc chiffrés. Une colonne ou un réglage dont le nom
 * évoque un secret (mot de passe, jeton, clé d'API...) sans être déclaré chiffré n'est pas copié :
 * aucun secret en clair dans un fichier de sauvegarde. Exception : les colonnes déclarées dans
 * NOT_SECRET_COLUMNS, dont le nom évoque un secret sans en contenir (nom d'un secret, nombre de
 * jetons, date de dernière utilisation d'un jeton...), sont copiées.
 *
 * Version des données : l'en-tête d'une sauvegarde porte la version des données qu'elle contient.
 * Le cœur inscrit la nouvelle version dans glpi_plugins dès que les fichiers changent, avant la
 * migration : le composant garde donc lui-même la version des données (réglage data_version du
 * contexte « plugin:<clé>:backup », écrit à la fin de l'installation et après une restauration).
 * La copie d'avant migration porte cette version et, à part, la version cible (« target »).
 *
 * Seul le cœur est utilisé : $DB->request(), Config, ProfileRight, Plugin, GLPIKey. Le seul SQL
 * brut est la lecture de la structure des tables (readTableSchema(), admise par le contrôle
 * marketplace comme code d'installation).
 *
 * Repris du modèle parime/glpi-plugin-template (#37, version des données #46), comme
 * parime/glpi-docker-inventory#193 ; même adaptation que ce dernier : NOT_SECRET_COLUMNS (colonne
 * dont le nom évoque un secret sans en contenir, sinon perdue).
 */
final class Backup
{
    /** Tables du plugin, structure et données : celles de l'installateur (Installer::TABLES). */
    public const TABLES = Installer::TABLES;

    /**
     * Contexte de configuration du cœur propre au plugin : réglages de l'antivirus, de l'onglet « Ma
     * journée », de la carte de la base de connaissances, des défis et badges, des arrivées et départs, des catégories de sécurité et couleur de la charte des notifications.
     */
    public const CONFIG_CONTEXTS = ['plugin:configurationglpiauto'];

    /**
     * Droits du plugin, par profil (Profile::RIGHT_PROFILE et Profile::RIGHT_CONFIG). Écrits en
     * clair : Profile hérite du cœur, que les tests unitaires (sans GLPI) ne chargent pas ;
     * BackupTest vérifie qu'ils correspondent.
     */
    public const RIGHTS = [
        'plugin_configurationglpiauto_profile',
        'plugin_configurationglpiauto_config',
    ];

    /**
     * Colonnes « table.colonne » dont le nom évoque un secret sans en contenir : case « proposer la
     * réinitialisation du mot de passe » de la protection des connexions (0 ou 1). Sans cette liste,
     * la règle des noms de secrets la retirerait de la sauvegarde.
     */
    public const NOT_SECRET_COLUMNS = [
        'glpi_plugin_configurationglpiauto_configs.loginguard_password_reset',
    ];

    /** Réglage du cœur où le composant garde la version des données (hors CONFIG_CONTEXTS). */
    public const DATA_VERSION_NAME = 'data_version';

    public const REASON_UNINSTALL   = 'uninstall';
    public const REASON_PRE_UPDATE  = 'pre-update';
    public const REASON_MANUAL      = 'manual';
    public const REASON_PRE_RESTORE = 'pre-restore';

    /** Décision après restauration : données de la version du code, plus anciennes, ou plus récentes. */
    public const STATE_KEEP   = 'keep';
    public const STATE_UPDATE = 'update';
    public const STATE_REFUSE = 'refuse';

    /** Nom de colonne ou de réglage qui évoque un secret. */
    private const SECRET_NAME = '/(pass(word|wd)?|secret|token|api_?key|private_?key|credential)/i';

    private const PAGE_SIZE = 500;

    public readonly string $directory;

    /**
     * @param list<string> $tables
     * @param list<string> $configContexts
     * @param list<string> $rights
     * @param list<string> $notSecretColumns colonnes « table.colonne » copiées malgré leur nom
     */
    public function __construct(
        public readonly string $pluginKey,
        public readonly string $version,
        public readonly array $tables,
        public readonly array $configContexts,
        public readonly array $rights,
        ?string $directory = null,
        private readonly ?string $signingKey = null,
        public readonly array $notSecretColumns = [],
    ) {
        if (preg_match('/^[a-z0-9]+$/', $pluginKey) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid plugin key "%s".', $pluginKey));
        }
        foreach ($tables as $table) {
            if (preg_match('/^glpi_plugin_' . $pluginKey . '_[a-z0-9_]+$/', $table) !== 1) {
                throw new InvalidArgumentException(sprintf('Table "%s" does not belong to the plugin.', $table));
            }
        }
        foreach ($notSecretColumns as $column) {
            if (!in_array(strstr($column, '.', true), $tables, true)) {
                throw new InvalidArgumentException(sprintf('Column "%s" does not belong to the plugin.', $column));
            }
        }
        foreach ($configContexts as $context) {
            if ($context === self::dataVersionContext($pluginKey)) {
                throw new InvalidArgumentException(sprintf('Context "%s" is reserved for the backup.', $context));
            }
            if ($context !== 'plugin:' . $pluginKey && !str_starts_with($context, 'plugin:' . $pluginKey . ':')) {
                throw new InvalidArgumentException(sprintf('Context "%s" does not belong to the plugin.', $context));
            }
        }
        $this->directory = $directory ?? GLPI_PLUGIN_DOC_DIR . '/' . $pluginKey . '/backups';
    }

    /** Sauvegarde du plugin telle que déclarée par les constantes ci-dessus. */
    public static function forPlugin(): self
    {
        return new self(
            'configurationglpiauto',
            (string) Plugin::getPluginFilesVersion('configurationglpiauto'),
            self::TABLES,
            self::CONFIG_CONTEXTS,
            self::RIGHTS,
            null,
            null,
            self::NOT_SECRET_COLUMNS,
        );
    }

    /** Contexte du réglage data_version : « plugin:<clé>:backup ». */
    public static function dataVersionContext(string $pluginKey): string
    {
        return 'plugin:' . $pluginKey . ':backup';
    }

    /**
     * Colonne copiée dans la sauvegarde : toute colonne, sauf un nom de secret qui n'est ni chiffré
     * par la clé GLPI ni déclaré sans secret.
     *
     * @param array<mixed> $kept champs « table.colonne » chiffrés (GLPIKey::getFields()) ou déclarés
     *                           dans NOT_SECRET_COLUMNS
     */
    public static function isExportedColumn(string $table, string $column, array $kept): bool
    {
        return !self::isSecretName($column) || in_array($table . '.' . $column, $kept, true);
    }

    /**
     * En-tête d'un fichier : « version » est celle des données ; une copie d'avant migration porte
     * en plus la version cible (« target »). Version des données inconnue (installation antérieure
     * à cet enregistrement) : chaîne vide.
     *
     * @return array<string, string>
     */
    public static function header(
        string $pluginKey,
        string $reason,
        string $codeVersion,
        ?string $dataVersion,
        string $created,
    ): array {
        $header = [
            'plugin'  => $pluginKey,
            'version' => $dataVersion ?? $codeVersion,
            'reason'  => $reason,
            'created' => $created,
        ];
        if ($reason === self::REASON_PRE_UPDATE) {
            $header['target'] = $codeVersion;
        }

        return $header;
    }

    /**
     * Versions d'un en-tête pour l'affichage : « version » des données (vide si inconnue) et
     * « target », version cible d'une copie d'avant migration (vide sinon). Un fichier écrit avant
     * l'enregistrement de la version des données n'a pas de « target » : sa « version » de copie
     * d'avant migration était la version cible.
     *
     * @param array<string, mixed> $header
     * @return array{version: string, target: string}
     */
    public static function versions(array $header): array
    {
        $version = (string) ($header['version'] ?? '');
        if (($header['reason'] ?? null) !== self::REASON_PRE_UPDATE) {
            return ['version' => $version, 'target' => ''];
        }
        if (!array_key_exists('target', $header)) {
            return ['version' => '', 'target' => $version];
        }

        return ['version' => $version, 'target' => (string) $header['target']];
    }

    public static function isSecretName(string $name): bool
    {
        return preg_match(self::SECRET_NAME, $name) === 1;
    }

    /**
     * Nom du fichier : « pre-update-<version cible> » (une seule copie par version cible, jamais
     * écrasée), sinon « <raison>-<date>-<heure> ».
     */
    public static function fileName(string $reason, string $version, int $time): string
    {
        $suffix = $reason === self::REASON_PRE_UPDATE
            ? strtolower((string) preg_replace('/[^0-9A-Za-z.\-]/', '-', $version))
            : date('Ymd-His', $time);

        return $reason . '-' . $suffix . '.jsonl.gz';
    }

    /**
     * Que faire de l'état du plugin après restauration de données de la version de l'en-tête :
     * même version que le code, rien ; plus ancienne, le plugin repasse « à mettre à jour » pour
     * rejouer la migration ; plus récente, refus. Copie d'avant migration dont la version des
     * données est inconnue (fichier ancien, ou installation antérieure à cet enregistrement) :
     * « à mettre à jour ».
     *
     * @param array<string, mixed> $header
     */
    public static function stateAfterRestore(array $header, string $codeVersion): string
    {
        $version = self::versions($header)['version'];
        if ($version === '' && ($header['reason'] ?? null) === self::REASON_PRE_UPDATE) {
            return self::STATE_UPDATE;
        }
        $comparison = version_compare($version, $codeVersion);

        return match (true) {
            $comparison > 0 => self::STATE_REFUSE,
            $comparison < 0 => self::STATE_UPDATE,
            default         => self::STATE_KEEP,
        };
    }

    /** Une structure de table lue dans un fichier n'est rejouée que si elle crée cette table. */
    public static function isCreateTableStatement(string $sql, string $table): bool
    {
        return preg_match('/^CREATE TABLE `' . preg_quote($table, '/') . '` \(/', $sql) === 1;
    }

    /** Chemin d'une sauvegarde du dossier, d'après son seul nom (aucun chemin accepté). */
    public function path(string $name): string
    {
        if (!BackupFile::isValidName($name)) {
            throw new BackupException(sprintf('Invalid backup file name "%s".', $name));
        }

        return $this->directory . '/' . $name;
    }

    /** Clé de signature des fichiers : la clé de chiffrement de l'instance. */
    public function signingKey(): string
    {
        return $this->signingKey ?? (string) (new GLPIKey())->get();
    }

    /** Version des données enregistrée par le composant, chaîne vide si inconnue. */
    public function dataVersion(): string
    {
        $values = Config::getConfigurationValues(self::dataVersionContext($this->pluginKey), [self::DATA_VERSION_NAME]);

        return (string) ($values[self::DATA_VERSION_NAME] ?? '');
    }

    /**
     * Enregistre la version des données : celle du code à la fin de l'installation, celle de la
     * sauvegarde après une restauration.
     */
    public function recordDataVersion(?string $version = null): void
    {
        Config::setConfigurationValues(
            self::dataVersionContext($this->pluginKey),
            [self::DATA_VERSION_NAME => $version ?? $this->version],
        );
    }

    /** Désinstallation : retire la version des données enregistrée. */
    public function forgetDataVersion(): void
    {
        Config::deleteConfigurationValues(self::dataVersionContext($this->pluginKey), [self::DATA_VERSION_NAME]);
    }

    /** Le plugin a-t-il des données à sauvegarder (sinon : première installation) ? */
    public function hasData(): bool
    {
        global $DB;

        foreach ($this->tables as $table) {
            if ($DB->tableExists($table, false) && countElementsInTable($table) > 0) {
                return true;
            }
        }

        return $this->configContexts !== []
            && countElementsInTable('glpi_configs', ['context' => $this->configContexts]) > 0;
    }

    /**
     * Copie avant migration, à appeler au début de l'installation. Rien sans données (première
     * installation). Une copie déjà faite pour cette version n'est jamais remplacée : après une
     * migration en échec, elle garde l'état d'avant la première tentative. L'en-tête porte la
     * version des données ($dataVersion, sinon celle enregistrée par le composant) et la version
     * cible.
     */
    public function beforeMigration(?string $dataVersion = null): ?string
    {
        if (!$this->hasData()) {
            return null;
        }
        $name = self::fileName(self::REASON_PRE_UPDATE, $this->version, time());
        if (is_file($this->directory . '/' . $name)) {
            return $name;
        }

        return $this->create(self::REASON_PRE_UPDATE, $dataVersion ?? $this->dataVersion());
    }

    /**
     * Écrit une sauvegarde complète ; BackupException si elle n'a pas pu être écrite en entier.
     * $dataVersion : version des données, celle du code par défaut.
     */
    public function create(string $reason, ?string $dataVersion = null): string
    {
        $name = self::fileName($reason, $this->version, time());
        $file = BackupFile::create(
            $this->directory,
            $name,
            $this->signingKey(),
            self::header($this->pluginKey, $reason, $this->version, $dataVersion, date('c')),
        );
        try {
            $this->writeTables($file);
            $this->writeConfig($file);
            $this->writeRights($file);
        } catch (\Throwable $e) {
            $file->abort();
            throw $e instanceof BackupException ? $e : new BackupException($e->getMessage(), 0, $e);
        }
        $file->close();

        return $name;
    }

    /**
     * Sauvegardes présentes, la plus récente d'abord.
     *
     * « version » : version des données (vide si inconnue) ; « target » : version cible d'une copie
     * d'avant migration (vide sinon).
     *
     * @return list<array{name: string, reason: string, version: string, target: string, created: string, size: int}>
     */
    public function list(): array
    {
        $list = [];
        foreach (glob($this->directory . '/*.jsonl.gz') ?: [] as $path) {
            $header = BackupFile::readHeader($path);
            if ($header === null || ($header['plugin'] ?? null) !== $this->pluginKey) {
                continue;
            }
            $versions = self::versions($header);
            $list[] = [
                'name'    => basename($path),
                'reason'  => (string) ($header['reason'] ?? ''),
                'version' => $versions['version'],
                'target'  => $versions['target'],
                'created' => (string) ($header['created'] ?? ''),
                'size'    => (int) filesize($path),
            ];
        }
        usort($list, static fn (array $a, array $b): int => strcmp($b['created'], $a['created']));

        return $list;
    }

    /** Dernière copie d'avant migration (retour arrière). */
    public function latestPreUpdate(): ?string
    {
        foreach ($this->list() as $backup) {
            if ($backup['reason'] === self::REASON_PRE_UPDATE) {
                return $backup['name'];
            }
        }

        return null;
    }

    private function writeTables(BackupFile $file): void
    {
        global $DB;

        $secured = (new GLPIKey())->getFields();
        foreach ($this->tables as $table) {
            if (!$DB->tableExists($table, false)) {
                continue;
            }
            $columns = array_flip($this->exportedColumns($table, array_merge($secured, $this->notSecretColumns)));
            $file->write(['type' => 'table', 'table' => $table, 'create' => $this->readTableSchema($table)]);
            foreach ($this->rows($table, isset($columns['id'])) as $row) {
                $values = array_map(BackupFile::encodeValue(...), array_intersect_key($row, $columns));
                $file->write(['type' => 'row', 'table' => $table, 'values' => $values]);
            }
        }
    }

    private function writeConfig(BackupFile $file): void
    {
        global $DB;

        if ($this->configContexts === []) {
            return;
        }
        $glpikey = new GLPIKey();
        $criteria = ['FROM' => 'glpi_configs', 'WHERE' => ['context' => $this->configContexts], 'ORDER' => 'id'];
        foreach ($DB->request($criteria) as $row) {
            $context = (string) $row['context'];
            $name = (string) $row['name'];
            if (self::isSecretName($name) && !$glpikey->isConfigSecured($context, $name)) {
                continue;
            }
            $file->write([
                'type'    => 'config',
                'context' => $context,
                'name'    => $name,
                'value'   => BackupFile::encodeValue($row['value']),
            ]);
        }
    }

    private function writeRights(BackupFile $file): void
    {
        global $DB;

        if ($this->rights === []) {
            return;
        }
        $criteria = ['FROM' => ProfileRight::getTable(), 'WHERE' => ['name' => $this->rights], 'ORDER' => 'id'];
        foreach ($DB->request($criteria) as $row) {
            $file->write([
                'type'        => 'right',
                'profiles_id' => (int) $row['profiles_id'],
                'name'        => (string) $row['name'],
                'rights'      => (int) $row['rights'],
            ]);
        }
    }

    /**
     * Colonnes copiées : toutes, sauf un nom de secret ni chiffré par la clé GLPI ni déclaré dans
     * NOT_SECRET_COLUMNS (isExportedColumn()).
     *
     * @param array<mixed> $kept champs « table.colonne » chiffrés ou déclarés sans secret
     * @return list<string>
     */
    private function exportedColumns(string $table, array $kept): array
    {
        global $DB;

        return array_values(array_filter(
            array_map('strval', array_keys($DB->listFields($table, false))),
            static fn (string $column): bool => self::isExportedColumn($table, $column, $kept),
        ));
    }

    /**
     * Lignes d'une table, par pages sur la clé « id » quand elle existe.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function rows(string $table, bool $byId): \Generator
    {
        global $DB;

        if (!$byId) {
            yield from $DB->request(['FROM' => $table]);

            return;
        }
        $last = null;
        do {
            $count = 0;
            $criteria = ['FROM' => $table, 'ORDER' => 'id', 'LIMIT' => self::PAGE_SIZE];
            if ($last !== null) {
                $criteria['WHERE'] = ['id' => ['>', $last]];
            }
            foreach ($DB->request($criteria) as $row) {
                $count++;
                $last = $row['id'];
                yield $row;
            }
        } while ($count === self::PAGE_SIZE);
    }

    /** Structure de la table telle que la base la décrit. */
    private function readTableSchema(string $table): string
    {
        global $DB;

        $result = $DB->doQuery('SHOW CREATE TABLE ' . $DB->quoteName($table));
        $row = $result instanceof \mysqli_result ? $result->fetch_assoc() : null;
        if (!is_array($row) || !is_string($row['Create Table'] ?? null)) {
            throw new BackupException(sprintf('Unable to read the structure of table "%s".', $table));
        }

        // Largeur d'affichage des entiers (« int(10) unsigned » chez MariaDB) retirée : sans effet sur
        // les données, elle fait signaler à tort une clé signée par les contrôles de requêtes du cœur.
        return (string) preg_replace('/\b((?:tiny|small|medium|big)?int)\(\d+\)/i', '$1', $row['Create Table']);
    }
}
