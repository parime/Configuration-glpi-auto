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

use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusSettings;
use GlpiPlugin\Configurationglpiauto\Antivirus\ClamdClient;
use GlpiPlugin\Configurationglpiauto\Antivirus\DocumentScanner;
use GlpiPlugin\Configurationglpiauto\Antivirus\EngineStatus;
use GlpiPlugin\Configurationglpiauto\Antivirus\ScanResult;
use GlpiPlugin\Configurationglpiauto\Tests\Support\FakeClamd;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Support/FakeClamd.php';

/**
 * Issue #580 : analyse antivirus des documents, règles pures et protocole clamd (faux démon
 * tests/Support/fake-clamd.php ; aucun fichier dangereux, la chaîne de test EICAR est
 * assemblée à l'exécution).
 */
final class AntivirusTest extends TestCase
{
    public function testDisabledByDefaultAndAcceptsWhenEngineUnavailable(): void
    {
        $defaults = AntivirusSettings::defaults();
        $this->assertFalse($defaults['enabled']);
        $this->assertSame(AntivirusSettings::ON_ERROR_ACCEPT, $defaults['on_error']);
        $this->assertSame($defaults, AntivirusSettings::normalize([]));
    }

    public function testNormalizeBoundsAndSanitizes(): void
    {
        $settings = AntivirusSettings::normalize([
            'antivirus_enabled'  => '1',
            'antivirus_address'  => 'clamav.example.test:3310',
            'antivirus_timeout'  => '999',
            'antivirus_on_error' => 'refuse',
            'antivirus_notify'   => 1,
        ]);
        $this->assertTrue($settings['enabled']);
        $this->assertSame('tcp://clamav.example.test:3310', $settings['address']);
        $this->assertSame(AntivirusSettings::MAX_TIMEOUT, $settings['timeout']);
        $this->assertSame(AntivirusSettings::ON_ERROR_REFUSE, $settings['on_error']);
        $this->assertTrue($settings['notify']);

        $settings = AntivirusSettings::normalize(['antivirus_address' => 'http://evil.example.test/', 'antivirus_timeout' => '0', 'antivirus_on_error' => 'other']);
        $this->assertSame(AntivirusSettings::DEFAULT_ADDRESS, $settings['address']);
        $this->assertSame(AntivirusSettings::MIN_TIMEOUT, $settings['timeout']);
        $this->assertSame(AntivirusSettings::ON_ERROR_ACCEPT, $settings['on_error']);
    }

    public function testAddressForms(): void
    {
        $this->assertSame('tcp://127.0.0.1:3310', AntivirusSettings::normalizeAddress(' tcp://127.0.0.1:3310 '));
        $this->assertSame('tcp://[::1]:3310', AntivirusSettings::normalizeAddress('[::1]:3310'));
        $this->assertSame('unix:///run/clamav/clamd.ctl', AntivirusSettings::normalizeAddress('/run/clamav/clamd.ctl'));
        $this->assertSame('unix:///run/clamav/clamd.ctl', AntivirusSettings::normalizeAddress('unix:///run/clamav/clamd.ctl'));
        foreach (['', 'tcp://host', 'tcp://host:0', 'tcp://host:70000', 'udp://host:3310', 'file:///etc/passwd', 'php://memory', "tcp://ho\nst:3310", 'unix:///run/../etc/x', 'tcp://a b:1'] as $invalid) {
            $this->assertNull(AntivirusSettings::normalizeAddress($invalid), $invalid);
        }
    }

    public function testInfectedIsAlwaysRefusedAndErrorFollowsSetting(): void
    {
        $this->assertTrue(AntivirusSettings::accepts(ScanResult::clean(), AntivirusSettings::ON_ERROR_REFUSE));
        $this->assertFalse(AntivirusSettings::accepts(ScanResult::infected('Test.Signature'), AntivirusSettings::ON_ERROR_ACCEPT));
        $this->assertTrue(AntivirusSettings::accepts(ScanResult::error('timeout'), AntivirusSettings::ON_ERROR_ACCEPT));
        $this->assertFalse(AntivirusSettings::accepts(ScanResult::error('timeout'), AntivirusSettings::ON_ERROR_REFUSE));
    }

    public function testClamdReplies(): void
    {
        $this->assertTrue(ScanResult::fromReply("stream: OK\0")->isClean());
        $infected = ScanResult::fromReply("stream: Win.Test.Fake-1 FOUND\0");
        $this->assertTrue($infected->isInfected());
        $this->assertSame('Win.Test.Fake-1', $infected->signature);
        $error = ScanResult::fromReply("INSTREAM size limit exceeded. ERROR\0");
        $this->assertSame(ScanResult::ERROR, $error->status);
        $this->assertSame('INSTREAM size limit exceeded. ERROR', $error->detail);
        $this->assertSame(ScanResult::ERROR, ScanResult::fromReply('')->status);
    }

    public function testVersionAndStaleness(): void
    {
        $version = EngineStatus::parseVersion("ClamAV 1.4.1/27500/Sat Dec  5 08:24:02 2026\0");
        $this->assertSame('1.4.1', $version['engine']);
        $this->assertSame(27500, $version['database']);
        $this->assertSame(gmmktime(8, 24, 2, 12, 5, 2026), $version['date']);
        $this->assertFalse(EngineStatus::isStale($version['date'], (int) $version['date'] + 86400));
        $this->assertTrue(EngineStatus::isStale($version['date'], (int) $version['date'] + 8 * 86400));
        $this->assertTrue(EngineStatus::isStale(null, time()));

        $bare = EngineStatus::parseVersion('ClamAV 1.4.1');
        $this->assertSame(['engine' => '1.4.1', 'database' => 0, 'date' => null], $bare);
    }

    public function testEicarIsTheStandardTestFile(): void
    {
        $this->assertSame(68, strlen(EngineStatus::eicar()));
        $this->assertSame('275a021bbfb6489e54d471899f7db9d1663fc695ec2fe2a2c4538aabf651fd0f', hash('sha256', EngineStatus::eicar()));
    }

    public function testPendingFileAndTarget(): void
    {
        $pending = DocumentScanner::pendingFile(['_filename' => ['63f0a1b2c3d4e5.12345678rapport.pdf'], '_prefix_filename' => ['63f0a1b2c3d4e5.12345678']], '/glpi/files/_tmp', '/glpi/files/_uploads');
        $this->assertSame(['path' => '/glpi/files/_tmp/63f0a1b2c3d4e5.12345678rapport.pdf', 'name' => 'rapport.pdf'], $pending);
        $this->assertSame(['path' => '/glpi/files/_uploads/fiche.odt', 'name' => 'fiche.odt'], DocumentScanner::pendingFile(['upload_file' => 'fiche.odt'], '/glpi/files/_tmp', '/glpi/files/_uploads'));
        $whole = DocumentScanner::pendingFile(['_filename' => ['x.pdf'], '_prefix_filename' => ['x.pdf']], '/t', '/u');
        $this->assertSame(['path' => '/t/x.pdf', 'name' => 'x.pdf'], $whole, 'nom affiché jamais vide');
        $this->assertNull(DocumentScanner::pendingFile(['link' => 'https://example.test/'], '/t', '/u'));
        $this->assertNull(DocumentScanner::pendingFile(['_filename' => ['../config_db.php']], '/t', '/u'));
        $this->assertNull(DocumentScanner::pendingFile(['upload_file' => 'a\\b'], '/t', '/u'));

        $this->assertSame(['itemtype' => 'Computer', 'items_id' => 4], DocumentScanner::target(['itemtype' => 'Computer', 'items_id' => '4']));
        $this->assertSame(['itemtype' => 'Ticket', 'items_id' => 12], DocumentScanner::target(['tickets_id' => 12]));
        $this->assertSame(['itemtype' => '', 'items_id' => 0], DocumentScanner::target([]));
    }

    public function testClientAgainstFakeDaemon(): void
    {
        $daemon = new FakeClamd();
        $client = new ClamdClient($daemon->address(), 5);

        $this->assertTrue($client->ping());
        $this->assertStringStartsWith('ClamAV 1.4.1/27500/', $client->version());
        $this->assertTrue($client->scanString('Compte rendu fictif de la réunion.')->isClean());
        $result = $client->scanString(EngineStatus::eicar());
        $this->assertTrue($result->isInfected());
        $this->assertSame('Eicar-Test-Signature', $result->signature);

        // Fichier sur disque, en plusieurs morceaux de INSTREAM.
        $file = tempnam(sys_get_temp_dir(), 'cga580');
        $this->assertIsString($file);
        file_put_contents($file, str_repeat('Données fictives. ', 10000));
        $this->assertTrue($client->scanFile($file)->isClean());
        unlink($file);
        $this->assertSame(ScanResult::ERROR, $client->scanFile('/nonexistent/fichier.pdf')->status);

        $probe = EngineStatus::probe(['address' => $daemon->address(), 'timeout' => 5], true);
        $this->assertTrue($probe['reachable']);
        $this->assertSame(27500, $probe['database']);
        $this->assertNotNull($probe['eicar']);
        $this->assertTrue($probe['eicar']->isInfected());
        $daemon->stop();
    }

    public function testUnavailableDaemonGivesAnErrorNotAnException(): void
    {
        $result = (new ClamdClient(FakeClamd::closedAddress(), 2))->scanString('contenu');
        $this->assertSame(ScanResult::ERROR, $result->status);
        $this->assertStringContainsString('connection failed', $result->detail);

        $this->assertSame(ScanResult::ERROR, (new ClamdClient('ftp://example.test', 2))->scanString('x')->status);

        $probe = EngineStatus::probe(['address' => FakeClamd::closedAddress(), 'timeout' => 2]);
        $this->assertFalse($probe['reachable']);
        $this->assertNotSame('', $probe['error']);
    }

    public function testTimeoutAndSizeLimit(): void
    {
        $silent = new FakeClamd('silent');
        $start = microtime(true);
        $result = (new ClamdClient($silent->address(), 1))->scanString('contenu');
        $this->assertSame(ScanResult::ERROR, $result->status);
        $this->assertSame('timeout', $result->detail);
        $this->assertLessThan(4, microtime(true) - $start);
        $silent->stop();

        $limited = new FakeClamd('limit');
        $result = (new ClamdClient($limited->address(), 5))->scanString(str_repeat('x', 5000));
        $this->assertSame(ScanResult::ERROR, $result->status);
        $limited->stop();
    }
}
