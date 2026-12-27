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
 * Issue #580 : résultat d'une analyse par clamd (sain, infecté, ou analyse impossible).
 */
final class ScanResult
{
    public const CLEAN = 'clean';
    public const INFECTED = 'infected';
    public const ERROR = 'error';

    private function __construct(
        public readonly string $status,
        public readonly string $signature = '',
        public readonly string $detail = ''
    ) {
    }

    public static function clean(): self
    {
        return new self(self::CLEAN);
    }

    public static function infected(string $signature): self
    {
        return new self(self::INFECTED, $signature);
    }

    public static function error(string $detail): self
    {
        return new self(self::ERROR, '', $detail);
    }

    /**
     * Lit la réponse de clamd à INSTREAM : « stream: OK », « stream: <signature> FOUND » ou
     * « <message> ERROR » (voir la page de manuel clamd(8), section COMMANDS).
     */
    public static function fromReply(string $reply): self
    {
        $reply = trim($reply, "\0\r\n\t ");
        if ($reply === '') {
            return self::error('empty reply');
        }
        if (preg_match('/^(?:[^:]*: )?OK$/', $reply) === 1) {
            return self::clean();
        }
        if (preg_match('/^(?:[^:]*: )?(.+) FOUND$/', $reply, $match) === 1) {
            return self::infected(trim($match[1]));
        }

        return self::error(mb_substr($reply, 0, 250));
    }

    public function isClean(): bool
    {
        return $this->status === self::CLEAN;
    }

    public function isInfected(): bool
    {
        return $this->status === self::INFECTED;
    }
}
