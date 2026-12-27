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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit\Fixtures;

use GlpiPlugin\Configurationglpiauto\Antivirus\EngineStatus;

/**
 * Issue #580 : lance le faux démon clamd (fake-clamd.php) dans un processus PHP séparé.
 */
final class FakeClamd
{
    /** @var resource */
    private $process;

    /** @var array<int, resource> */
    private array $pipes;

    public readonly int $port;

    public function __construct(string $mode = 'normal')
    {
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fake-clamd.php', $mode],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['FAKE_CLAMD_EICAR' => base64_encode(EngineStatus::eicar())] + getenv()
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('fake clamd not started');
        }
        $this->process = $process;
        $this->pipes = $pipes;
        $port = (int) trim((string) fgets($pipes[1]));
        if ($port <= 0) {
            throw new \RuntimeException('fake clamd: ' . stream_get_contents($pipes[2]));
        }
        $this->port = $port;
    }

    public function address(): string
    {
        return 'tcp://127.0.0.1:' . $this->port;
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }

    public function __destruct()
    {
        $this->stop();
    }

    /**
     * Adresse sur laquelle rien n'écoute (port libéré juste après avoir été réservé).
     */
    public static function closedAddress(): string
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        if ($server === false) {
            return 'tcp://127.0.0.1:1';
        }
        $name = (string) stream_socket_get_name($server, false);
        fclose($server);

        return 'tcp://' . $name;
    }
}
