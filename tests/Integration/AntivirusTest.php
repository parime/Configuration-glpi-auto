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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use Config as CoreConfig;
use Document;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusLog;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusSettings;
use GlpiPlugin\Configurationglpiauto\Antivirus\DocumentScanner;
use GlpiPlugin\Configurationglpiauto\Antivirus\EngineStatus;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\AntivirusCheck;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\NotificationTargetConfig;
use GlpiPlugin\Configurationglpiauto\Tests\Support\FakeClamd;
use PHPUnit\Framework\TestCase;
use Ticket;

require_once dirname(__DIR__) . '/Support/FakeClamd.php';

/**
 * Issue #580 : analyse antivirus des documents sur une vraie instance, avec le faux démon clamd
 * (tests/Support/fake-clamd.php) et la chaîne de test EICAR assemblée à l'exécution. Les réglages
 * de l'instance sont restaurés ; seuls les documents, tickets et lignes de journal fictifs sont
 * supprimés.
 */
final class AntivirusTest extends TestCase
{
    private const PREFIX = 'cgafictif580';

    /** @var array<string, mixed> */
    private array $saved = [];

    private ?FakeClamd $daemon = null;

    protected function setUp(): void
    {
        $this->assertTrue(AntivirusLog::isInstalled(), 'table du journal antivirus');
        $this->saved = CoreConfig::getConfigurationValues(AntivirusSettings::CONTEXT, AntivirusSettings::KEYS);
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
    }

    protected function tearDown(): void
    {
        global $DB;

        $this->daemon?->stop();
        AntivirusSettings::uninstall();
        if ($this->saved !== []) {
            CoreConfig::setConfigurationValues(AntivirusSettings::CONTEXT, $this->saved);
        }
        foreach ((new Document())->find(['filename' => ['LIKE', self::PREFIX . '%']]) as $row) {
            (new Document())->delete(['id' => $row['id']], true);
        }
        foreach ((new Ticket())->find(['name' => ['LIKE', self::PREFIX . '%']]) as $row) {
            (new Ticket())->delete(['id' => $row['id']], true);
        }
        $DB->delete(AntivirusLog::TABLE, ['filename' => ['LIKE', self::PREFIX . '%']]);
        foreach (glob(GLPI_TMP_DIR . '/' . self::PREFIX . '*') ?: [] as $file) {
            unlink($file);
        }
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function configure(array $settings): void
    {
        AntivirusSettings::store($settings + [
            'antivirus_enabled'  => 1,
            'antivirus_timeout'  => 3,
            'antivirus_on_error' => AntivirusSettings::ON_ERROR_ACCEPT,
        ]);
    }

    private function startDaemon(): string
    {
        $this->daemon = new FakeClamd();

        return $this->daemon->address();
    }

    private function pending(string $name, string $content): string
    {
        file_put_contents(GLPI_TMP_DIR . '/' . $name, $content);

        return $name;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function logFor(string $name): array
    {
        global $DB;

        return iterator_to_array($DB->request(['FROM' => AntivirusLog::TABLE, 'WHERE' => ['filename' => $name]]), false);
    }

    private function hasErrorMessage(): bool
    {
        return !empty($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR]);
    }

    public function testDisabledByDefault(): void
    {
        AntivirusSettings::uninstall();
        $this->assertFalse(AntivirusSettings::get()['enabled']);

        $name = $this->pending(self::PREFIX . '-off.txt', 'Document fictif.');
        $id = (new Document())->add(['name' => self::PREFIX, '_filename' => [$name], 'entities_id' => 0]);

        $this->assertGreaterThan(0, $id, 'analyse désactivée : rien n\'est bloqué');
        $this->assertSame([], $this->logFor($name));
    }

    public function testCleanDocumentIsStored(): void
    {
        $this->configure(['antivirus_address' => $this->startDaemon()]);
        $name = $this->pending(self::PREFIX . '-sain.txt', 'Compte rendu fictif.');

        $this->assertGreaterThan(0, (new Document())->add(['name' => self::PREFIX, '_filename' => [$name], 'entities_id' => 0]));
        $this->assertSame([], $this->logFor($name));
        $this->assertFalse($this->hasErrorMessage());
    }

    public function testInfectedDocumentIsRefusedLoggedAndRemoved(): void
    {
        $this->configure(['antivirus_address' => $this->startDaemon(), 'antivirus_on_error' => AntivirusSettings::ON_ERROR_ACCEPT]);
        $name = $this->pending(self::PREFIX . '-eicar.txt', EngineStatus::eicar());
        $computer = new \Computer();
        $computerId = (int) $computer->add(['name' => self::PREFIX . '-poste', 'entities_id' => 0]);

        $result = (new Document())->add([
            'name'        => self::PREFIX,
            '_filename'   => [$name],
            'entities_id' => 0,
            'itemtype'    => \Computer::class,
            'items_id'    => $computerId,
        ]);
        $computer->delete(['id' => $computerId], true);

        $this->assertFalse($result);
        $this->assertFileDoesNotExist(GLPI_TMP_DIR . '/' . $name);
        $this->assertTrue($this->hasErrorMessage());
        $log = $this->logFor($name);
        $this->assertCount(1, $log);
        $this->assertSame(\GlpiPlugin\Configurationglpiauto\Antivirus\ScanResult::INFECTED, $log[0]['outcome']);
        $this->assertSame('Eicar-Test-Signature', $log[0]['signature']);
        $this->assertSame(0, (int) $log[0]['accepted']);
        $this->assertSame(\Computer::class, $log[0]['itemtype']);
        $this->assertSame($computerId, (int) $log[0]['items_id']);
        $this->assertGreaterThan(0, (int) $log[0]['users_id']);
    }

    public function testInfectedTicketAttachmentIsNotLinked(): void
    {
        $this->configure(['antivirus_address' => $this->startDaemon()]);
        $name = $this->pending(self::PREFIX . '-piece.txt', EngineStatus::eicar());

        $ticket = new Ticket();
        $ticketId = (int) $ticket->add([
            'name'        => self::PREFIX . ' ticket',
            'content'     => 'Demande fictive avec pièce jointe.',
            'entities_id' => 0,
            '_filename'   => [$name],
        ]);

        $this->assertGreaterThan(0, $ticketId, 'le ticket est créé, sans la pièce jointe');
        $this->assertSame(0, countElementsInTable('glpi_documents_items', ['itemtype' => Ticket::class, 'items_id' => $ticketId]));
        $log = $this->logFor($name);
        $this->assertCount(1, $log);
        $this->assertSame(Ticket::class, $log[0]['itemtype']);
        $this->assertSame($ticketId, (int) $log[0]['items_id']);
    }

    public function testUnavailableDaemonAcceptsByDefaultOrRefusesWhenAsked(): void
    {
        $this->configure(['antivirus_address' => FakeClamd::closedAddress(), 'antivirus_timeout' => 1]);
        $name = $this->pending(self::PREFIX . '-panne.txt', 'Document fictif.');
        $this->assertGreaterThan(0, (new Document())->add(['name' => self::PREFIX, '_filename' => [$name], 'entities_id' => 0]));
        $log = $this->logFor($name);
        $this->assertCount(1, $log);
        $this->assertSame(1, (int) $log[0]['accepted']);
        $this->assertSame(\GlpiPlugin\Configurationglpiauto\Antivirus\ScanResult::ERROR, $log[0]['outcome']);

        $this->configure(['antivirus_address' => FakeClamd::closedAddress(), 'antivirus_timeout' => 1, 'antivirus_on_error' => AntivirusSettings::ON_ERROR_REFUSE]);
        $name = $this->pending(self::PREFIX . '-panne2.txt', 'Document fictif.');
        $this->assertFalse((new Document())->add(['name' => self::PREFIX, '_filename' => [$name], 'entities_id' => 0]));
        $this->assertFileExists(GLPI_TMP_DIR . '/' . $name, 'fichier non analysé : laissé au nettoyage habituel de GLPI');
        $this->assertSame(0, (int) $this->logFor($name)[0]['accepted']);
        $this->assertTrue($this->hasErrorMessage());
    }

    public function testSettingsTab(): void
    {
        $address = $this->startDaemon();
        $tab = ConfigSettings::save([
            'save_antivirus'     => 1,
            'antivirus_enabled'  => 1,
            'antivirus_address'  => $address,
            'antivirus_timeout'  => 4,
            'antivirus_on_error' => AntivirusSettings::ON_ERROR_REFUSE,
            'antivirus_notify'   => 1,
        ], []);
        $this->assertSame(ConfigSettings::TAB_ANTIVIRUS, $tab);
        $settings = AntivirusSettings::get();
        $this->assertTrue($settings['enabled']);
        $this->assertSame($address, $settings['address']);
        $this->assertSame(4, $settings['timeout']);
        $this->assertSame(AntivirusSettings::ON_ERROR_REFUSE, $settings['on_error']);
        $this->assertTrue($settings['notify']);

        // Adresse invalide : rien n'est enregistré, message d'erreur.
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        ConfigSettings::save(['save_antivirus' => 1, 'antivirus_address' => 'http://example.test/'], []);
        $this->assertSame($address, AntivirusSettings::get()['address']);
        $this->assertTrue($this->hasErrorMessage());

        // Test de la connexion : détection du fichier EICAR, sans erreur.
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        $this->assertSame(ConfigSettings::TAB_ANTIVIRUS, ConfigSettings::save(['antivirus_test' => 1], []));
        $this->assertFalse($this->hasErrorMessage());
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO] ?? []);

        $view = ConfigSettings::view(ConfigSettings::TAB_ANTIVIRUS);
        $this->assertTrue($view['antivirus']['installed']);
        $this->assertTrue($view['antivirus']['settings']['enabled']);
        $this->assertArrayHasKey(ConfigSettings::TAB_ANTIVIRUS, ConfigSettings::tabs());
        $this->assertTrue(ConfigSettings::isSettingsPost(['save_antivirus' => 1]));
    }

    public function testAuditCheck(): void
    {
        $this->assertContains(AntivirusCheck::class, AuditService::getRegisteredChecks());
        $check = new AntivirusCheck();

        AntivirusSettings::uninstall();
        $findings = $check->analyze();
        $this->assertCount(1, $findings);
        $this->assertSame(AuditFinding::SEVERITY_INFO, $findings[0]->severity);

        $this->configure(['antivirus_address' => FakeClamd::closedAddress(), 'antivirus_timeout' => 1]);
        $findings = $check->analyze();
        $this->assertSame(AuditFinding::SEVERITY_CRITICAL, $findings[0]->severity);

        // Démon joignable ; la base du faux démon date du 26/12/2026 : à jour ou non selon la date
        // du jour, jamais critique.
        $this->configure(['antivirus_address' => $this->startDaemon()]);
        foreach ($check->analyze() as $finding) {
            $this->assertNotSame(AuditFinding::SEVERITY_CRITICAL, $finding->severity);
        }
    }

    public function testNotificationEventAndTemplate(): void
    {
        $this->assertArrayHasKey(DocumentScanner::EVENT, (new NotificationTargetConfig())->getEvents());
        $this->assertSame(1, countElementsInTable('glpi_notifications', [
            'itemtype' => \GlpiPlugin\Configurationglpiauto\Config::class,
            'event'    => DocumentScanner::EVENT,
        ]));
    }
}
