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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Audit\FailedLogins;
use GlpiPlugin\Configurationglpiauto\Audit\MoLookup;
use PHPUnit\Framework\TestCase;

/**
 * Issue #579 : lecture des messages d'échec du journal, dans plusieurs langues, et classement
 * (comptes fictifs, adresses de documentation).
 */
final class FailedLoginsTest extends TestCase
{
    /** Formes du message du cœur (anglais et traductions de GLPI 12). */
    private const TEMPLATES = [
        'Failed login for %1$s from IP %2$s',
        'Connexion échouée de %1$s depuis l\'IP %2$s',
        'Fehlgeschlagene Anmeldung für %1$s von IP %2$s',
        // Ordre inversé, comme certaines langues.
        'IP %2$s: failed login for %1$s',
    ];

    public function testMessagesAreReadInEveryLanguage(): void
    {
        $patterns = FailedLogins::patterns(self::TEMPLATES);

        $this->assertSame(['login' => 'jean.dupont', 'ip' => '192.0.2.10'], FailedLogins::parse('Failed login for Jean.Dupont from IP 192.0.2.10', $patterns));
        $this->assertSame(['login' => 'jean.dupont', 'ip' => '192.0.2.10'], FailedLogins::parse('Connexion échouée de jean.dupont depuis l\'IP 192.0.2.10', $patterns));
        $this->assertSame(['login' => 'admin', 'ip' => '2001:db8::1'], FailedLogins::parse('Fehlgeschlagene Anmeldung für admin von IP 2001:db8::1', $patterns));
        $this->assertSame(['login' => 'admin', 'ip' => '198.51.100.4'], FailedLogins::parse('IP 198.51.100.4: failed login for admin', $patterns));
        // GLPI 11 note l'en-tête X-Forwarded-For tel quel : première adresse retenue.
        $this->assertSame(['login' => 'admin', 'ip' => '203.0.113.5'], FailedLogins::parse('Failed login for admin from IP 203.0.113.5, 192.0.2.1', $patterns));
        // Un identifiant qui contient « from IP » reste entier.
        $this->assertSame(['login' => 'a from ip b', 'ip' => '192.0.2.1'], FailedLogins::parse('Failed login for a from IP b from IP 192.0.2.1', $patterns));
        // Connexions réussies et autres messages : ignorés.
        $this->assertNull(FailedLogins::parse('glpi log in from IP 192.0.2.10', $patterns));
        $this->assertNull(FailedLogins::parse('Login for glpi denied by authorization rules from IP 192.0.2.10', $patterns));
    }

    public function testTemplatesWithoutBothMarkersAreIgnored(): void
    {
        $this->assertSame([], FailedLogins::patterns(['Sans marqueur', 'Seulement %1$s']));
    }

    public function testAnalysisFlagsTargetedAccountsActiveAddressesAndDistributedAttacks(): void
    {
        $failures = [];
        // Attaque répartie sur « admin » : 12 essais depuis 6 adresses.
        for ($i = 0; $i < 12; $i++) {
            $failures[] = ['login' => 'admin', 'ip' => '203.0.113.' . ($i % 6 + 1)];
        }
        // Une adresse qui essaie 25 comptes différents.
        for ($i = 0; $i < 25; $i++) {
            $failures[] = ['login' => 'compte' . $i, 'ip' => '198.51.100.9'];
        }
        // Quelques erreurs de frappe ordinaires.
        $failures[] = ['login' => 'marie.martin', 'ip' => '192.0.2.20'];
        $failures[] = ['login' => 'marie.martin', 'ip' => '192.0.2.20'];

        $analysis = FailedLogins::analyze($failures);

        $this->assertSame(39, $analysis['total']);
        $this->assertSame([['login' => 'admin', 'count' => 12, 'ips' => 6]], $analysis['accounts']);
        $this->assertSame([['login' => 'admin', 'count' => 12, 'ips' => 6]], $analysis['distributed']);
        $this->assertSame([['ip' => '198.51.100.9', 'count' => 25, 'logins' => 25]], $analysis['ips']);
    }

    public function testNoFailureGivesAnEmptyAnalysis(): void
    {
        $this->assertSame(['total' => 0, 'accounts' => [], 'ips' => [], 'distributed' => []], FailedLogins::analyze([]));
    }

    public function testTranslationIsReadFromAMoFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cga579');
        $this->assertNotFalse($file);
        file_put_contents($file, $this->mo([
            ''                                 => "Content-Type: text/plain; charset=UTF-8\n",
            'Another string'                   => 'Une autre chaîne',
            'Failed login for %1$s from IP %2$s' => 'Connexion échouée de %1$s depuis l\'IP %2$s',
            'Zzz'                              => 'Fin',
        ]));

        try {
            $this->assertSame(
                ['Failed login for %1$s from IP %2$s' => 'Connexion échouée de %1$s depuis l\'IP %2$s'],
                MoLookup::find($file, ['Failed login for %1$s from IP %2$s', 'Absente'])
            );
        } finally {
            unlink($file);
        }
        $this->assertSame([], MoLookup::find($file, ['Failed login for %1$s from IP %2$s']));
    }

    public function testAFileThatIsNotAMoFileGivesNothing(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cga579');
        $this->assertNotFalse($file);
        file_put_contents($file, str_repeat('x', 64));

        try {
            $this->assertSame([], MoLookup::find($file, ['Failed login for %1$s from IP %2$s']));
        } finally {
            unlink($file);
        }
    }

    /**
     * Fichier .mo minimal (petit-boutiste, chaînes triées comme msgfmt).
     *
     * @param array<string, string> $messages
     */
    private function mo(array $messages): string
    {
        ksort($messages, SORT_STRING);
        $count = count($messages);
        $originalsOffset = 28;
        $translationsOffset = $originalsOffset + $count * 8;
        $dataOffset = $translationsOffset + $count * 8;
        $originals = '';
        $translations = '';
        $data = '';
        $pointers = [];
        foreach (array_keys($messages) as $id) {
            $pointers['o'][] = [strlen((string) $id), $dataOffset + strlen($data)];
            $data .= $id . "\0";
        }
        foreach ($messages as $value) {
            $pointers['t'][] = [strlen($value), $dataOffset + strlen($data)];
            $data .= $value . "\0";
        }
        foreach ($pointers['o'] as [$length, $offset]) {
            $originals .= pack('VV', $length, $offset);
        }
        foreach ($pointers['t'] as [$length, $offset]) {
            $translations .= pack('VV', $length, $offset);
        }

        return pack('VVVVVVV', 0x950412de, 0, $count, $originalsOffset, $translationsOffset, 0, 0) . $originals . $translations . $data;
    }
}
