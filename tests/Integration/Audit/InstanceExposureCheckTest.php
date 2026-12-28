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

use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\InstanceExposureCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\WebExposureCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\InstanceExposure;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use Glpi\Application\View\TemplateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Issue #606 : exposition de l'instance dans un vrai GLPI. L'adresse de l'application est remplacée
 * le temps du test par une adresse locale fermée : aucun appel ne sort du serveur.
 */
final class InstanceExposureCheckTest extends TestCase
{
    /** Port fermé : la connexion est refusée tout de suite. */
    private const CLOSED = 'http://127.0.0.1:9';

    private string $urlBase = '';

    /** @var array<string, mixed> */
    private array $settings = [];

    protected function setUp(): void
    {
        $this->urlBase = (string) (\Config::getConfigurationValues('core', ['url_base'])['url_base'] ?? '');
        $this->settings = array_intersect_key(Config::getConfig()->fields, ['audit_exposure_http' => 1, 'audit_exposure_exceptions' => 1]);
        $this->configure(1, []);
        \Config::setConfigurationValues('core', ['url_base' => self::CLOSED]);
        InstanceExposure::reset();
    }

    protected function tearDown(): void
    {
        \Config::setConfigurationValues('core', ['url_base' => $this->urlBase]);
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'audit_exposure_exceptions' => (string) ($this->settings['audit_exposure_exceptions'] ?? '')] + $this->settings);
        InstanceExposure::reset();
    }

    /**
     * @param array<string, string> $exceptions
     */
    private function configure(int $http, array $exceptions): void
    {
        ConfigSettings::save(['save_exposure' => 1, 'audit_exposure_http' => $http, 'audit_exposure_exceptions' => $exceptions], []);
    }

    public function testUnreachableAddressIsUnverifiableNeverCompliant(): void
    {
        $before = glob(GLPI_TMP_DIR . '/cga-exposure-*');
        $findings = (new WebExposureCheck())->analyze();

        $this->assertCount(1, $findings);
        $this->assertTrue($findings[0]->unverifiable);
        $this->assertFalse($findings[0]->fixable);
        $this->assertSame($before, glob(GLPI_TMP_DIR . '/cga-exposure-*'));

        $evaluation = AuditControlCatalog::evaluate();
        $this->assertSame('unverifiable', $evaluation['statuses']['web_exposure']);
        $this->assertContains(AuditControlCatalog::label('web_exposure'), $evaluation['unverifiable']);
    }

    public function testDisabledWebProbeIsNotApplicable(): void
    {
        $this->configure(0, []);

        $this->assertNull(InstanceExposure::collect()['web']);
        $this->assertSame([], (new WebExposureCheck())->analyze());
        $this->assertSame('na', AuditControlCatalog::evaluate()['statuses']['web_exposure']);
    }

    public function testCommandLineSettingsAreNotTakenForThoseOfTheWebServer(): void
    {
        $rows = array_column(InstanceExposure::view()['rows'], 'status', 'key');

        $this->assertSame('unverifiable', $rows['display_errors']);
        $this->assertSame('unverifiable', $rows['cookies']);
        $this->assertSame('unverifiable', $rows['code_writable']);
    }

    public function testExceptionTurnsAWarningIntoInformationWithItsReason(): void
    {
        \Config::setConfigurationValues('core', ['url_base' => 'http://glpi.invalid']);
        $this->configure(0, []);
        $before = $this->httpsSeverity();

        $this->configure(0, ['https' => 'CGA 606 fictitious reason', 'files' => 'ignored']);

        $this->assertSame([AuditFinding::SEVERITY_WARNING, false], $before);
        $this->assertSame([AuditFinding::SEVERITY_INFO, true], $this->httpsSeverity());
        $this->assertSame('{"https":"CGA 606 fictitious reason"}', Config::getConfig()->fields['audit_exposure_exceptions']);
    }

    /**
     * @return array{string, bool} gravité du constat « adresse en HTTP », justification affichée
     */
    private function httpsSeverity(): array
    {
        foreach ((new InstanceExposureCheck())->analyze() as $finding) {
            if (str_contains($finding->description, 'http://glpi.invalid')) {
                return [$finding->severity, str_contains($finding->description, 'CGA 606 fictitious reason')];
            }
        }
        $this->fail('No finding about the HTTP address.');
    }

    public function testMisconfiguredServerGivesCriticalFindings(): void
    {
        $state = [
            'url'          => 'https://glpi.example.test',
            'ini'          => ['secure' => false, 'httponly' => true, 'samesite' => 'Lax', 'display_errors' => true, 'code_writable' => true],
            'environment'  => 'development',
            'debug_users'  => ['cga606' => '/front/user.form.php?id=0'],
            'public_names' => ['index.php', 'dump.sql'],
            'web'          => ['web_root' => 'critical', 'files' => 'critical', 'config' => 'critical', 'reasons' => [], 'headers' => ['x-powered-by' => ['PHP/8.5.0']]],
        ];
        $statuses = array_column(InstanceExposure::rows($state, ['leftovers' => 'reason']), 'status', 'key');

        $this->assertSame([
            'https' => 'ok', 'cookies' => 'warning', 'debug' => 'warning', 'display_errors' => 'warning',
            'leftovers' => 'info', 'code_writable' => 'info', 'web_root' => 'critical', 'files' => 'critical',
            'config' => 'critical', 'headers' => 'warning', 'php_version' => 'info',
        ], $statuses);
    }

    public function testBothControlsAreRegisteredAndNeverFixable(): void
    {
        foreach ([InstanceExposureCheck::class, WebExposureCheck::class] as $class) {
            $this->assertContains($class, AuditService::getRegisteredChecks());
            $this->assertFalse((new $class())->canFix());
        }
        $this->expectException(\LogicException::class);
        (new WebExposureCheck())->fix();
    }

    public function testSectionShowsEveryControlAndEscapesValues(): void
    {
        $view = InstanceExposure::view();
        $view['rows'][0]['value'] = '<script>cga606</script>';
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_exposure.html.twig', ['exposure' => $view]);

        foreach ([...InstanceExposure::SETTINGS_KEYS, ...InstanceExposure::WEB_KEYS] as $key) {
            $this->assertStringContainsString('data-control="' . $key . '"', $html);
        }
        $this->assertStringNotContainsString('<script>cga606', $html);
    }
}
