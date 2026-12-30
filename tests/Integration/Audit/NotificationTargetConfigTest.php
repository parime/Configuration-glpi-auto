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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Audit;

use GlpiPlugin\Configurationglpiauto\Antivirus\DocumentScanner;
use GlpiPlugin\Configurationglpiauto\Antivirus\ScanResult;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReport;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\NotificationTargetConfig;
use GlpiPlugin\Configurationglpiauto\PluginTemplate;
use NotificationEventMailing;
use NotificationTemplate;
use PHPUnit\Framework\TestCase;

/**
 * Issue #285 : données et destinataires de la notification du rapport d'audit périodique, lus
 * directement sur la cible (sans envoyer de courriel). Aucune comparaison avec un texte traduit.
 */
final class NotificationTargetConfigTest extends TestCase
{
    private function target(): NotificationTargetConfig
    {
        $target = new NotificationTargetConfig(0, AuditReportCron::EVENT, Config::getConfig());
        $target->setEvent(NotificationEventMailing::class);

        return $target;
    }

    /**
     * @return list<string>
     */
    private static function checkKeys(): array
    {
        return array_map(
            static fn (string $class): string => (new $class())->getKey(),
            AuditService::getRegisteredChecks()
        );
    }

    public function testTheReportEventAndTheExtraAddressesTargetAreDeclared(): void
    {
        $target = $this->target();

        // Issue #579 : « Compte à privilèges bloqué » s'ajoute au rapport d'audit ; issue #580 :
        // « Document refusé par l'antivirus ».
        $this->assertSame([AuditReportCron::EVENT, LoginGuard::EVENT, DocumentScanner::EVENT], array_keys($target->getEvents()));
        $this->assertArrayHasKey(
            \Notification::USER_TYPE . '_' . NotificationTargetConfig::EXTRA_ADDRESSES_TARGET,
            $target->notification_targets
        );
    }

    public function testLoginBlockDataCarriesTheAccountAndALinkToTheProtection(): void
    {
        $target = $this->target();
        $target->addDataForTemplate(LoginGuard::EVENT, ['login_block' => [
            'scope'    => 'account',
            'value'    => 'cgafictif579.admin',
            'until'    => time() + 900,
            'failures' => 5,
        ]]);

        $this->assertSame('cgafictif579.admin', $target->data['##loginblock.account##']);
        $this->assertSame('5', $target->data['##loginblock.failures##']);
        $this->assertNotSame('', $target->data['##loginblock.until##']);
        $this->assertStringEndsWith('/front/config.php?tab=login', $target->data['##loginblock.url##']);
        $this->assertArrayNotHasKey('##audit.total##', $target->data, 'le rapport d\'audit n\'est pas recalculé');
    }

    public function testAntivirusDataCarriesTheFileTheSignatureAndALinkToTheLog(): void
    {
        $target = $this->target();
        $target->addDataForTemplate(DocumentScanner::EVENT, ['antivirus' => [
            'filename'  => 'cgafictif580-facture.pdf',
            'status'    => ScanResult::INFECTED,
            'signature' => 'Eicar-Test-Signature',
            'detail'    => '',
            'users_id'  => 0,
            'itemtype'  => '',
            'items_id'  => 0,
        ]]);

        $this->assertSame('cgafictif580-facture.pdf', $target->data['##antivirus.filename##']);
        $this->assertSame('Eicar-Test-Signature', $target->data['##antivirus.result##']);
        $this->assertNotSame('', $target->data['##antivirus.user##']);
        $this->assertSame('-', $target->data['##antivirus.item##']);
        $this->assertStringEndsWith('/front/antivirus.php', $target->data['##antivirus.url##']);
        $this->assertArrayNotHasKey('##audit.total##', $target->data, 'le rapport d\'audit n\'est pas recalculé');
    }

    /**
     * Issue #615 : le modèle livré n'affiche la ligne des mesures que pour les constats qui en ont.
     */
    public function testTheDeliveredTemplateShowsMeasuresOnlyWhenThereAreSome(): void
    {
        $labels = array_fill_keys(['title', 'intro', 'summary', 'todo', 'reco', 'link', 'sep'], 'x') + ['refs' => 'cga615-mesures'];
        $html   = PluginTemplate::render('notifications/audit_report.html.twig', ['t' => $labels]);
        $row    = [
            '##problem.severity##' => 's', '##problem.domain##' => 'd', '##problem.title##' => 'cga615-avec',
            '##problem.recommendation##' => 'r', '##problem.references##' => 'cga615-numeros',
        ];
        $without = ['##problem.title##' => 'cga615-sans', '##problem.references##' => ''] + $row;

        $body = NotificationTemplate::process($html, ['problems' => [$row, $without]]);

        $this->assertStringContainsString('cga615-avec', $body);
        $this->assertStringContainsString('cga615-sans', $body);
        $this->assertSame(1, substr_count($body, 'cga615-mesures'));
        $this->assertSame(1, substr_count($body, 'cga615-numeros'));
        $this->assertStringNotContainsString('##problem.', $body);
        $this->assertStringNotContainsString('##IF', $body);
        $this->assertStringNotContainsString('##ENDIF', $body);
    }

    public function testReportDataCarriesTheCountsTheProblemsAndTheEvolution(): void
    {
        $keys = self::checkKeys();
        $expected = AuditReport::build($keys, AuditService::runAll());

        $first = $this->target();
        $first->addDataForTemplate(AuditReportCron::EVENT, ['check_keys' => $keys]);
        $data = $first->data;
        $this->assertSame((string) count($keys), $data['##audit.total##']);
        $this->assertSame(
            count($keys),
            (int) $data['##audit.ok##'] + (int) $data['##audit.warning##'] + (int) $data['##audit.critical##'] + (int) $data['##audit.unverifiable##'],
            'chaque contrôle compté une fois'
        );
        $this->assertSame((string) $expected['counts']['critical'], $data['##audit.critical##']);
        $this->assertStringEndsWith('/plugins/configurationglpiauto/front/audit.php', $data['##audit.url##']);
        $this->assertNotSame('', $data['##audit.action##']);
        /** @var list<array<string, string>> $problems */
        $problems = $data['problems'];
        $this->assertCount(count($expected['problems']), $problems);
        foreach ($problems as $problem) {
            $this->assertSame(
                ['##problem.severity##', '##problem.domain##', '##problem.title##', '##problem.recommendation##', '##problem.references##'],
                array_keys($problem)
            );
        }
        // Libellés des balises de langue remplis pour le modèle (##lang.audit.total##...).
        foreach (['audit.total', 'audit.evolution', 'problem.title'] as $tag) {
            $this->assertNotSame('', (string) ($data['##lang.' . $tag . '##'] ?? ''), $tag);
        }

        $evolution = static function (array $options) use ($keys): string {
            $target = new NotificationTargetConfig(0, AuditReportCron::EVENT, Config::getConfig());
            $target->addDataForTemplate(AuditReportCron::EVENT, ['check_keys' => $keys] + $options);

            return (string) $target->data['##audit.evolution##'];
        };
        $unchanged = $evolution([
            'evolution'     => ['first_report' => false, 'worsened' => [], 'improved' => []],
            'previous_date' => '2026-11-30 08:00:00',
        ]);
        $changed = $evolution([
            'evolution'     => ['first_report' => false, 'worsened' => ['a'], 'improved' => ['b', 'c']],
            'previous_date' => '2026-11-30 08:00:00',
        ]);
        $this->assertCount(
            3,
            array_unique([$data['##audit.evolution##'], $unchanged, $changed]),
            'premier rapport, rien de changé, évolution : trois messages distincts'
        );
        $this->assertStringContainsString('1', $changed);
        $this->assertStringContainsString('2', $changed);
    }

    public function testExtraAddressesComeFromTheSettingsOnly(): void
    {
        $config = Config::getConfig();
        $saved = (string) ($config->fields['audit_report_emails'] ?? '');
        try {
            $config->update([
                'id'                  => $config->getID(),
                'audit_report_emails' => 'rssi@example.test; pas-une-adresse, prestataire@example.test',
            ]);

            $other = $this->target();
            $other->addSpecificTargets(['items_id' => 42, 'type' => \Notification::USER_TYPE], []);
            $this->assertSame([], $other->getTargets(), 'autre cible : rien');

            $target = $this->target();
            $target->addSpecificTargets([
                'items_id' => NotificationTargetConfig::EXTRA_ADDRESSES_TARGET,
                'type'     => \Notification::USER_TYPE,
            ], []);
            $this->assertEqualsCanonicalizing(
                ['rssi@example.test', 'prestataire@example.test'],
                array_keys($target->getTargets())
            );
        } finally {
            $config->update(['id' => $config->getID(), 'audit_report_emails' => $saved]);
        }
    }
}
