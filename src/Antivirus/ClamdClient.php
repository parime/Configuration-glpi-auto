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

namespace GlpiPlugin\Configurationglpiauto\Antivirus;

/**
 * Issue #580 : client du démon clamd de ClamAV, par socket TCP ou Unix, avec les commandes
 * documentées dans la page de manuel clamd(8) : PING, VERSION et INSTREAM (le fichier est envoyé par
 * morceaux, chacun précédé de sa longueur sur 4 octets dans l'ordre réseau, puis un morceau de
 * longueur nulle). Les commandes sont préfixées par « z » (terminées par un octet nul), forme
 * recommandée par la documentation.
 *
 * Chaque opération a un délai maximal : connexion, envoi et attente de la réponse comprises. Rien
 * n'est envoyé ailleurs qu'à l'adresse réglée, en général le serveur GLPI lui-même.
 */
final class ClamdClient
{
    /** Taille des morceaux envoyés par INSTREAM. */
    public const CHUNK = 65536;

    public function __construct(
        private readonly string $address,
        private readonly int $timeout
    ) {
    }

    /**
     * @throws ClamdException
     */
    public function ping(): bool
    {
        return $this->command('PING') === 'PONG';
    }

    /**
     * Réponse brute à VERSION, par exemple « ClamAV 1.4.1/27500/Sat Dec 26 08:24:02 2026 ».
     *
     * @throws ClamdException
     */
    public function version(): string
    {
        return $this->command('VERSION');
    }

    /**
     * Analyse un fichier. Une erreur (démon injoignable, délai dépassé, fichier illisible, taille
     * maximale de clamd dépassée) donne un résultat « analyse impossible », jamais une exception.
     */
    public function scanFile(string $path): ScanResult
    {
        $handle = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;
        if ($handle === false) {
            return ScanResult::error('file not readable');
        }
        try {
            return $this->scanStream($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Analyse un contenu en mémoire (test de la connexion avec le fichier de test EICAR).
     */
    public function scanString(string $content): ScanResult
    {
        $handle = fopen('php://memory', 'w+b');
        if ($handle === false) {
            return ScanResult::error('memory stream unavailable');
        }
        fwrite($handle, $content);
        rewind($handle);
        try {
            return $this->scanStream($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $input
     */
    public function scanStream($input): ScanResult
    {
        $deadline = microtime(true) + $this->timeout;
        try {
            $socket = $this->connect();
        } catch (ClamdException $e) {
            return ScanResult::error($e->getMessage());
        }
        try {
            $this->write($socket, "zINSTREAM\0", $deadline);
            while (!feof($input)) {
                $chunk = fread($input, self::CHUNK);
                if ($chunk === false) {
                    return ScanResult::error('file read error');
                }
                if ($chunk === '') {
                    continue;
                }
                $this->write($socket, pack('N', strlen($chunk)) . $chunk, $deadline);
            }
            $this->write($socket, pack('N', 0), $deadline);

            return ScanResult::fromReply($this->read($socket, $deadline));
        } catch (ClamdException $e) {
            return ScanResult::error($e->getMessage());
        } finally {
            fclose($socket);
        }
    }

    /**
     * @throws ClamdException
     */
    private function command(string $command): string
    {
        $deadline = microtime(true) + $this->timeout;
        $socket = $this->connect();
        try {
            $this->write($socket, 'z' . $command . "\0", $deadline);

            return trim($this->read($socket, $deadline), "\0\r\n\t ");
        } finally {
            fclose($socket);
        }
    }

    /**
     * @return resource
     * @throws ClamdException
     */
    private function connect()
    {
        $address = AntivirusSettings::normalizeAddress($this->address);
        if ($address === null) {
            throw new ClamdException('invalid address');
        }
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($address, $errno, $errstr, max(1, $this->timeout));
        if ($socket === false) {
            throw new ClamdException(trim(sprintf('connection failed: %s (%d)', $errstr, $errno)));
        }
        stream_set_timeout($socket, max(1, $this->timeout));

        return $socket;
    }

    /**
     * @param resource $socket
     * @throws ClamdException
     */
    private function write($socket, string $data, float $deadline): void
    {
        $length = strlen($data);
        $sent = 0;
        while ($sent < $length) {
            $this->checkDeadline($deadline);
            $written = @fwrite($socket, substr($data, $sent));
            if ($written === false || $written === 0) {
                // clamd ferme la connexion quand StreamMaxLength est dépassée : sa réponse
                // (« INSTREAM size limit exceeded. ERROR ») est lue si elle est arrivée.
                $reply = @fread($socket, 1024);
                throw new ClamdException(is_string($reply) && trim($reply, "\0\r\n ") !== '' ? trim($reply, "\0\r\n ") : 'connection closed while sending');
            }
            $sent += $written;
        }
    }

    /**
     * Lit la réponse jusqu'à l'octet nul final (commandes « z »).
     *
     * @param resource $socket
     * @throws ClamdException
     */
    private function read($socket, float $deadline): string
    {
        $reply = '';
        while (!str_contains($reply, "\0")) {
            $this->checkDeadline($deadline);
            $part = fread($socket, 4096);
            if ($part === false || $part === '') {
                if (stream_get_meta_data($socket)['timed_out'] ?? false) {
                    throw new ClamdException('timeout');
                }
                if (feof($socket)) {
                    break;
                }
                continue;
            }
            $reply .= $part;
        }
        if ($reply === '') {
            throw new ClamdException('empty reply');
        }

        return $reply;
    }

    /**
     * @throws ClamdException
     */
    private function checkDeadline(float $deadline): void
    {
        if (microtime(true) > $deadline) {
            throw new ClamdException('timeout');
        }
    }
}
