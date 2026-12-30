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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Framework\AuditReferences;
use GlpiPlugin\Configurationglpiauto\Audit\Framework\FrameworkLabels;
use GlpiPlugin\Configurationglpiauto\Audit\Framework\ReferenceReport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #615 : audit vu par mesure d'un référentiel, filtre et exports.
 */
final class ReferenceReportTest extends TestCase
{
    private const STATUSES = [
        'weak_password_policy' => 'warning', 'default_credentials_still_active' => 'critical', 'antivirus' => 'ok',
        'web_exposure' => 'na', 'blueprint_drift' => 'unverifiable', 'no_sla_configured' => 'warning',
    ];

    private function finding(string $key, string $title): AuditFinding
    {
        return new AuditFinding($key, 'Domaine', AuditFinding::SEVERITY_WARNING, $title, 'Description à ne pas exporter', 'Conseil');
    }

    /** @return array{score: ?int, statuses: array<string, string>, findings: list<AuditFinding>} */
    private function evaluation(): array
    {
        return ['score' => 40, 'statuses' => self::STATUSES, 'findings' => [
            $this->finding('weak_password_policy', '=1+1'),
            $this->finding('default_credentials_still_active', 'Compte par défaut'),
            $this->finding('default_credentials_still_active', 'Autre compte'),
            $this->finding('no_sla_configured', 'Aucun SLA'),
        ]];
    }

    public function testOnlyRegisteredChecksAreMappedAndEveryMeasureHasALabel(): void
    {
        $keys = array_map(static fn (string $class): string => (new $class())->getKey(), AuditService::getRegisteredChecks());
        $this->assertSame([], array_diff(array_keys(AuditReferences::map()), $keys));
        foreach (AuditReferences::map() as $references) {
            foreach ($references as $framework => $numbers) {
                foreach ($numbers as $number) {
                    $this->assertNotSame('', FrameworkLabels::measure($framework, $number), $framework . ' ' . $number);
                }
            }
        }
        $this->assertSame('', FrameworkLabels::measure('iso', '5.1'));
        $this->assertSame(array_keys(AuditReferences::SOURCES), array_keys(FrameworkLabels::frameworks()));
    }

    public function testAMeasureTakesTheWorstStateOfItsChecks(): void
    {
        $evaluation = $this->evaluation();
        $measures = array_column(ReferenceReport::measures($evaluation['statuses'], $evaluation['findings']), null, 'short');
        $this->assertSame('critical', $measures['ISO A.5.17']['status']);
        $this->assertSame(3, $measures['ISO A.5.17']['open']);
        $this->assertCount(2, $measures['ISO A.5.17']['checks']);
        $this->assertSame('unverifiable', $measures['ISO A.8.9']['status'], 'non vérifiable l\'emporte sur sans objet');
        $this->assertSame('ok', $measures['CIS 10.1']['status']);
        $this->assertSame('na', $measures['CIS 16.7']['status']);
        $this->assertSame(['ISO A.5.17', 'ISO A.8.7', 'ISO A.8.9'], array_slice(array_keys($measures), 0, 3));

        $anssi = ReferenceReport::measures($evaluation['statuses'], $evaluation['findings'], 'anssi');
        $this->assertSame(['10', '12'], array_column($anssi, 'number'));
    }

    /** Un contrôle réussi peut signaler un constat d'information : « Aucun constat » serait faux. */
    public function testAnInformationFindingIsNotShownAsNothingFound(): void
    {
        $evaluation = ['score' => 100, 'statuses' => ['antivirus' => 'ok', 'no_sla_configured' => 'ok'], 'findings' => [
            $this->finding('antivirus', 'cga615-info'), $this->finding('no_sla_configured', 'cga615-info'),
        ]];
        $this->assertSame(['info'], array_values(array_unique(array_column(ReferenceReport::measures($evaluation['statuses'], $evaluation['findings']), 'status'))));
        $this->assertSame(['info', 'info'], array_column(json_decode(ReferenceReport::json($evaluation), true)['checks'], 'status'));
        $this->assertStringNotContainsString(ReferenceReport::statusLabels()['ok'], ReferenceReport::csv($evaluation));
    }

    public function testTheFilterKeepsTheFindingsOfOneFramework(): void
    {
        $findings = $this->evaluation()['findings'];
        $this->assertCount(4, ReferenceReport::filter($findings, ''));
        $this->assertCount(3, ReferenceReport::filter($findings, 'cis'));
        $this->assertSame('iso', ReferenceReport::framework('iso'));
        foreach (['ISO', '<script>', ['iso'], null] as $value) {
            $this->assertSame('', ReferenceReport::framework($value));
        }
    }

    public function testExportsCarryTheNumbersAndTitlesOnly(): void
    {
        $csv = ReferenceReport::csv($this->evaluation());
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('ANSSI 12', $csv);
        $this->assertStringContainsString("'=1+1", $csv, 'une formule est neutralisée');
        $this->assertStringContainsString('Aucun SLA', $csv, 'un contrôle sans correspondance reste dans le fichier');
        $this->assertStringNotContainsString('Description', $csv);
        $this->assertStringNotContainsString('Aucun SLA', ReferenceReport::csv($this->evaluation(), 'iso'));

        $json = json_decode(ReferenceReport::json($this->evaluation()), true);
        $this->assertSame(40, $json['score']);
        $this->assertCount(count(self::STATUSES), $json['checks']);
        $this->assertSame(['iso' => ['5.17'], 'cis' => ['4.7'], 'anssi' => ['12']], $json['checks'][1]['references']);
        $this->assertSame(['Compte par défaut', 'Autre compte'], $json['checks'][1]['findings']);
        $this->assertSame(['weak_password_policy', 'default_credentials_still_active'], $json['measures'][0]['checks']);
        $this->assertStringNotContainsString('Description', (string) json_encode($json));
        $this->assertCount(2, json_decode(ReferenceReport::json($this->evaluation(), 'anssi'), true)['checks']);
    }

    public function testTheScreenShowsTheMeasuresAndTheExports(): void
    {
        $evaluation = $this->evaluation();
        $render = static fn (string $framework, array $statuses): string => TemplateRenderer::getInstance()->render(
            '@configurationglpiauto/audit/_references.html.twig',
            ['references' => ReferenceReport::view($statuses, $evaluation['findings'], $framework, '/audit.php')]
        );
        $html = $render('', $evaluation['statuses']);
        $this->assertStringContainsString('data-measure="ISO A.5.17" data-status="critical"', $html);
        $this->assertStringContainsString('/audit.php?export=csv', $html);
        foreach (AuditReferences::SOURCES as $source) {
            $this->assertStringContainsString(htmlescape($source), $html);
        }
        $filtered = $render('cis', $evaluation['statuses']);
        $this->assertStringNotContainsString('data-measure="ISO', $filtered);
        $this->assertStringContainsString('framework=cis&amp;export=json', $filtered);
        $this->assertStringNotContainsString('data-testid="reference-measures"', $render('anssi', ['no_sla_configured' => 'ok']));
    }
}
