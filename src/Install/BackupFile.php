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

/**
 * Fichier de sauvegarde du composant commun « Sauvegarde » (#37), sans dépendance à GLPI.
 *
 * Format : JSON Lines compressé (gzip), un enregistrement par ligne, écrit et relu au fil de l'eau
 * (aucune table chargée en mémoire). Première ligne « header », dernière ligne « end » avec le
 * nombre d'enregistrements et un HMAC-SHA256 de toutes les lignes précédentes, calculé avec la clé
 * de chiffrement de l'instance (GLPIKey). Un fichier tronqué, modifié ou venu d'une autre instance
 * est refusé avant toute écriture en base.
 *
 * Écriture dans un fichier temporaire renommé à la fin : un fichier présent est toujours complet.
 * Droits 0600, dossier 0700 : seul le compte du serveur web le lit.
 */
final class BackupFile
{
    public const FORMAT = 1;

    /** Nom de fichier accepté : pas de chemin, pas de « .. », extension imposée. */
    private const NAME_PATTERN = '/^[a-z0-9][a-z0-9.\-]*\.jsonl\.gz$/';

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    private int $records = 0;

    /**
     * @param resource $handle
     */
    private function __construct(
        private $handle,
        private readonly \HashContext $hmac,
        private readonly string $path,
        private readonly string $tmp,
    ) {
    }

    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1 && !str_contains($name, '..');
    }

    /**
     * Ouvre un nouveau fichier et écrit l'en-tête. Le fichier final n'existe qu'après close().
     *
     * @param array<string, mixed> $header
     */
    public static function create(string $directory, string $name, string $key, array $header): self
    {
        if (!self::isValidName($name)) {
            throw new BackupException(sprintf('Invalid backup file name "%s".', $name));
        }
        if ($key === '') {
            throw new BackupException('No signing key: the GLPI encryption key cannot be read.');
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new BackupException(sprintf('Unable to create the backup directory "%s".', $directory));
        }
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        if (file_exists($path)) {
            throw new BackupException(sprintf('The backup file "%s" already exists.', $name));
        }
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $handle = @gzopen($tmp, 'wb6');
        if ($handle === false) {
            throw new BackupException(sprintf('Unable to write in the backup directory "%s".', $directory));
        }
        @chmod($tmp, 0600);

        $file = new self($handle, hash_init('sha256', HASH_HMAC, $key), $path, $tmp);
        $file->write(['type' => 'header', 'format' => self::FORMAT] + $header);

        return $file;
    }

    /**
     * @param array<string, mixed> $record
     */
    public function write(array $record): void
    {
        $line = json_encode($record, self::JSON_FLAGS) . "\n";
        if (@gzwrite($this->handle, $line) !== strlen($line)) {
            $this->abort();
            throw new BackupException('Unable to write the backup file (disk full?).');
        }
        hash_update($this->hmac, $line);
        $this->records++;
    }

    /** Termine le fichier : ligne « end » signée, puis renommage atomique. */
    public function close(): string
    {
        $end = json_encode([
            'type'    => 'end',
            'records' => $this->records,
            'hmac'    => hash_final($this->hmac),
        ], self::JSON_FLAGS) . "\n";
        $written = @gzwrite($this->handle, $end) === strlen($end);
        if (!@gzclose($this->handle) || !$written || !@rename($this->tmp, $this->path)) {
            // Fichier temporaire créé par create() (dossier des sauvegardes, nom aléatoire), jamais
            // un chemin reçu de l'utilisateur.
            @unlink($this->tmp); // nosemgrep: php.lang.security.unlink-use.unlink-use
            throw new BackupException('Unable to finish the backup file (disk full?).');
        }

        return $this->path;
    }

    public function abort(): void
    {
        @gzclose($this->handle);
        // Fichier temporaire créé par create() (nom aléatoire), jamais un chemin reçu de l'utilisateur.
        @unlink($this->tmp); // nosemgrep: php.lang.security.unlink-use.unlink-use
    }

    /**
     * Valeur d'une colonne : texte UTF-8 tel quel, binaire en base64 (JSON n'accepte que l'UTF-8).
     */
    public static function encodeValue(mixed $value): mixed
    {
        if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            return ['b64' => base64_encode($value)];
        }

        return $value;
    }

    public static function decodeValue(mixed $value): mixed
    {
        if (is_array($value)) {
            $decoded = isset($value['b64']) && is_string($value['b64']) ? base64_decode($value['b64'], true) : false;
            if ($decoded === false) {
                throw new BackupException('Invalid binary value in the backup file.');
            }

            return $decoded;
        }

        return $value;
    }

    /**
     * Vérifie tout le fichier (format, signature, nombre d'enregistrements) et renvoie son en-tête.
     * À appeler avant records() : rien n'est écrit en base depuis un fichier non vérifié.
     *
     * @return array<string, mixed>
     */
    public static function verify(string $path, string $key): array
    {
        if ($key === '') {
            throw new BackupException('No signing key: the GLPI encryption key cannot be read.');
        }
        $hmac = hash_init('sha256', HASH_HMAC, $key);
        $header = null;
        $count = 0;
        foreach (self::lines($path) as $line) {
            $record = self::decodeLine($line);
            if (($record['type'] ?? null) === 'end') {
                if (
                    $header === null
                    || ($record['records'] ?? null) !== $count
                    || !is_string($record['hmac'] ?? null)
                    || !hash_equals(hash_final($hmac), $record['hmac'])
                ) {
                    throw new BackupException('The backup file signature does not match: file modified, '
                        . 'truncated or made by another GLPI instance (other encryption key).');
                }

                return $header;
            }
            if ($count === 0) {
                if (($record['type'] ?? null) !== 'header' || ($record['format'] ?? null) !== self::FORMAT) {
                    throw new BackupException('Unknown backup file format.');
                }
                $header = $record;
            }
            hash_update($hmac, $line);
            $count++;
        }

        throw new BackupException('Incomplete backup file (no end record).');
    }

    /**
     * Enregistrements du fichier, en-tête et fin exclus. Le fichier doit avoir été vérifié.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public static function records(string $path): \Generator
    {
        foreach (self::lines($path) as $line) {
            $record = self::decodeLine($line);
            if (!in_array($record['type'] ?? null, ['header', 'end'], true)) {
                yield $record;
            }
        }
    }

    /**
     * En-tête seul (liste des sauvegardes), sans vérifier la signature.
     *
     * @return array<string, mixed>|null
     */
    public static function readHeader(string $path): ?array
    {
        try {
            foreach (self::lines($path) as $line) {
                $record = self::decodeLine($line);

                return ($record['type'] ?? null) === 'header' ? $record : null;
            }
        } catch (BackupException) {
            return null;
        }

        return null;
    }

    /**
     * @return \Generator<int, string>
     */
    private static function lines(string $path): \Generator
    {
        $handle = is_file($path) ? @gzopen($path, 'rb') : false;
        if ($handle === false) {
            throw new BackupException(sprintf('Unable to read the backup file "%s".', basename($path)));
        }
        try {
            while (($line = gzgets($handle)) !== false) {
                if ($line !== '') {
                    yield $line;
                }
            }
        } finally {
            gzclose($handle);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeLine(string $line): array
    {
        try {
            $record = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BackupException('Unreadable line in the backup file.');
        }
        if (!is_array($record)) {
            throw new BackupException('Unreadable line in the backup file.');
        }

        return $record;
    }
}
