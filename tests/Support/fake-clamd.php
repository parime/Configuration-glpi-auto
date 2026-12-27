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

/*
 * Issue #580 : faux démon clamd pour les tests (aucun vrai antivirus en CI). Écoute sur 127.0.0.1,
 * port choisi par le système, écrit ce port sur la sortie standard puis répond comme clamd(8) aux
 * commandes zPING, zVERSION et zINSTREAM. Le contenu analysé est « infecté » s'il est égal à la
 * chaîne de test EICAR (assemblée à l'exécution par le test et par EngineStatus::eicar(), jamais
 * stockée d'un seul tenant) passée en base64 dans la variable d'environnement FAKE_CLAMD_EICAR.
 *
 * Mode « silent » (premier argument) : accepte les connexions sans jamais répondre (délai dépassé).
 * Mode « limit » : répond « INSTREAM size limit exceeded. ERROR » au-delà de 1 024 octets.
 * Mode « nodb » : démon sans base de signatures (VERSION sans base, tout contenu déclaré sain).
 * S'arrête seul après 60 secondes.
 */

$mode = $argv[1] ?? 'normal';
$eicar = base64_decode((string) getenv('FAKE_CLAMD_EICAR'), true);
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "$errstr ($errno)\n");
    exit(1);
}
$name = (string) stream_socket_get_name($server, false);
fwrite(STDOUT, substr($name, (int) strrpos($name, ':') + 1) . "\n");
fflush(STDOUT);

$readExact = static function ($client, int $length): ?string {
    $data = '';
    while (strlen($data) < $length) {
        $part = fread($client, $length - strlen($data));
        if ($part === false || $part === '') {
            return null;
        }
        $data .= $part;
    }

    return $data;
};

$end = time() + 60;
while (time() < $end) {
    $client = @stream_socket_accept($server, 1);
    if ($client === false) {
        continue;
    }
    if ($mode === 'silent') {
        sleep(5);
        fclose($client);
        continue;
    }
    $command = '';
    while (!str_contains($command, "\0")) {
        $char = fread($client, 1);
        if ($char === false || $char === '') {
            break;
        }
        $command .= $char;
    }
    $command = rtrim($command, "\0");
    if ($command === 'zPING') {
        fwrite($client, "PONG\0");
    } elseif ($command === 'zVERSION') {
        fwrite($client, $mode === 'nodb' ? "ClamAV 1.4.1\0" : "ClamAV 1.4.1/27500/Sat Dec 26 08:24:02 2026\0");
    } elseif ($command === 'zINSTREAM') {
        $content = '';
        $reply = null;
        while (true) {
            $header = $readExact($client, 4);
            if ($header === null) {
                break;
            }
            $length = unpack('N', $header)[1];
            if ($length === 0) {
                break;
            }
            $chunk = $readExact($client, $length);
            if ($chunk === null) {
                break;
            }
            $content .= $chunk;
            if ($mode === 'limit' && strlen($content) > 1024) {
                $reply = "INSTREAM size limit exceeded. ERROR\0";
                break;
            }
        }
        $reply ??= ($mode !== 'nodb' && $eicar !== false && $eicar !== '' && $content === $eicar) ? "stream: Eicar-Test-Signature FOUND\0" : "stream: OK\0";
        fwrite($client, $reply);
    } else {
        fwrite($client, "UNKNOWN COMMAND\0");
    }
    fclose($client);
}
