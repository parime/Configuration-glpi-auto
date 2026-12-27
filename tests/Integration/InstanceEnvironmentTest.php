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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NonProductionInstanceCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\NotificationsDisabledCheck;
use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\InstanceEnvironment;
use MailCollector;
use PHPUnit\Framework\TestCase;

/**
 * Issue #581 : environnement de l'instance enregistré depuis l'onglet « Environnement », bandeau
 * déclaré auprès de GLPI hors production seulement, contrôle d'audit sur des données fictives.
 * Aucune assertion sur un libellé traduit (la CI tourne en anglais).
 */
final class InstanceEnvironmentTest extends TestCase
{
    private const FIELDS = [
        'instance_environment', 'instance_environment_label', 'instance_banner_text',
        'instance_banner_login', 'instance_production_url',
    ];

    /** @var array<string, mixed> */
    private array $before = [];

    /** @var array<string, mixed> */
    private array $core = [];

    private int $collectorId = 0;

    protected function setUp(): void
    {
        $config = Config::getConfig();
        foreach (self::FIELDS as $field) {
            $this->before[$field] = $config->fields[$field] ?? null;
        }
        $this->core = \Config::getConfigurationValues('core', ['use_notifications', 'notifications_mailing', 'url_base']);
    }

    protected function tearDown(): void
    {
        $config = Config::getConfig();
        $config->update(['id' => $config->getID()] + array_map(static fn ($v) => $v ?? '', $this->before));
        \Config::setConfigurationValues('core', $this->core);
        if ($this->collectorId > 0) {
            (new MailCollector())->delete(['id' => $this->collectorId], true);
        }
    }

    public function testProductionIsTheDefaultAndDeclaresNothing(): void
    {
        $this->assertSame(InstanceEnvironment::PRODUCTION, Config::getDefaults()['instance_environment']);

        $settings = InstanceEnvironment::settings(Config::getDefaults());
        $this->assertSame([], InstanceEnvironment::hooks($settings, 'x', 'y'));
    }

    public function testSavingFromTheTabCleansValuesAndRendersThePreview(): void
    {
        $tab = ConfigSettings::save([
            'save_environment'           => 1,
            'instance_environment'       => InstanceEnvironment::CUSTOM,
            'instance_environment_label' => '<b>Formation fictive</b>',
            'instance_banner_text'       => "Copie du {environnement} sur {adresse}\n<script>x</script>",
            'instance_banner_login'      => '1',
            'instance_production_url'    => 'javascript:alert(1)',
        ], []);

        $this->assertSame(ConfigSettings::TAB_ENVIRONMENT, $tab);
        $fields = Config::getConfig()->fields;
        $this->assertSame(InstanceEnvironment::CUSTOM, $fields['instance_environment']);
        $this->assertSame('Formation fictive', $fields['instance_environment_label']);
        $this->assertStringNotContainsString('<', (string) $fields['instance_banner_text']);
        $this->assertSame(1, (int) $fields['instance_banner_login']);
        $this->assertSame('', $fields['instance_production_url']);

        $view = ConfigSettings::view(ConfigSettings::TAB_ENVIRONMENT);
        $this->assertFalse($view['environment']['is_production']);
        $this->assertSame('Formation fictive', $view['environment']['name']);
        $this->assertStringContainsString('Formation fictive', $view['environment']['preview']);
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/config.html.twig', $view);
        $this->assertStringContainsString('name="save_environment"', $html);
        $this->assertStringContainsString('cga-env-banner--custom', $html);
        $this->assertStringContainsString('name="_glpi_csrf_token"', $html);

        // Valeur inconnue : retour à la production.
        ConfigSettings::save(['save_environment' => 1, 'instance_environment' => 'inconnu'], []);
        $this->assertSame(InstanceEnvironment::PRODUCTION, Config::getConfig()->fields['instance_environment']);
    }

    public function testBannerIsDeclaredOutsideProductionOnly(): void
    {
        $settings = InstanceEnvironment::settings(['instance_environment' => InstanceEnvironment::TESTING]);
        $hooks = InstanceEnvironment::hooks($settings, 'Recette fictive', 'Texte <fictif>');

        $this->assertSame([InstanceEnvironment::JS_FILE], $hooks[Hooks::ADD_JAVASCRIPT]);
        $meta = $hooks[Hooks::ADD_HEADER_TAG][0];
        $this->assertSame('meta', $meta['tag']);
        $this->assertSame(InstanceEnvironment::META_NAME, $meta['properties']['name']);
        $this->assertSame(InstanceEnvironment::TESTING, $meta['properties']['data-environment']);
        $this->assertSame('Texte <fictif>', $meta['properties']['content'], 'échappé par le gabarit d\'en-tête de GLPI');
        $this->assertArrayNotHasKey(Hooks::ADD_JAVASCRIPT_ANONYMOUS_PAGE, $hooks, 'page de connexion : seulement si demandé');

        $settings['login'] = true;
        $hooks = InstanceEnvironment::hooks($settings, 'Recette fictive', 'Texte');
        $this->assertSame([InstanceEnvironment::JS_FILE], $hooks[Hooks::ADD_JAVASCRIPT_ANONYMOUS_PAGE]);
        $this->assertSame([InstanceEnvironment::CSS_FILE], $hooks[Hooks::ADD_CSS_ANONYMOUS_PAGE]);
        $this->assertFileExists(__DIR__ . '/../../public/' . InstanceEnvironment::JS_FILE);
        $this->assertFileExists(__DIR__ . '/../../public/' . InstanceEnvironment::CSS_FILE);
    }

    public function testApplyAddsTheBannerToTheExistingPluginHooks(): void
    {
        global $PLUGIN_HOOKS;

        $saved = $PLUGIN_HOOKS;
        try {
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['configurationglpiauto'] = ['js/existant.js'];
            unset($PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['configurationglpiauto']);

            InstanceEnvironment::apply(InstanceEnvironment::settings([]));
            $this->assertArrayNotHasKey('configurationglpiauto', $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG] ?? []);

            InstanceEnvironment::apply(InstanceEnvironment::settings([
                'instance_environment' => InstanceEnvironment::DEVELOPMENT,
                'instance_banner_text' => '{environnement} fictif',
            ]));
            $this->assertSame(['js/existant.js', InstanceEnvironment::JS_FILE], $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['configurationglpiauto']);
            $meta = $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['configurationglpiauto'][0];
            $this->assertSame(InstanceEnvironment::DEVELOPMENT, $meta['properties']['data-environment']);
            $this->assertStringEndsWith(' fictif', $meta['properties']['content']);
        } finally {
            $PLUGIN_HOOKS = $saved;
        }
    }

    public function testRestoreKeepsTheEnvironmentOfTheInstance(): void
    {
        $config = Config::getConfig();
        $config->update(['id' => $config->getID(), 'instance_environment' => InstanceEnvironment::STAGING]);

        $exported = BlueprintSerializer::export(Config::getConfig()->fields, 'Profil fictif', '1.0.0');
        $this->assertArrayNotHasKey('instance_environment', $exported['config']);
        // Restauration complète (« Tout restaurer » écrit le résultat d'import()) : aucun champ de
        // l'environnement n'y figure, la ligne actuelle les garde.
        $fields = BlueprintSerializer::import($exported, Config::getDefaults());
        foreach (self::FIELDS as $field) {
            $this->assertArrayNotHasKey($field, $fields);
        }
        $this->assertSame([], array_intersect_key(BlueprintSerializer::diff(Config::getConfig()->fields, $fields), array_flip(self::FIELDS)));
    }

    public function testAuditReportsWhatStillActsOutsideOutsideProduction(): void
    {
        $check = new NonProductionInstanceCheck();
        $config = Config::getConfig();

        $config->update(['id' => $config->getID(), 'instance_environment' => InstanceEnvironment::PRODUCTION]);
        $this->assertSame([], $check->analyze());
        $this->assertContains($check->getKey(), AuditControlCatalog::notApplicable(Config::getConfig()->fields));

        \Config::setConfigurationValues('core', [
            'use_notifications'     => 1,
            'notifications_mailing' => 1,
            'url_base'              => 'https://glpi-fictif.example.org',
        ]);
        $this->collectorId = (int) (new MailCollector())->add([
            'name'      => 'boite-fictive-581@example.org',
            'host'      => '{imap.example.org:993/imap/ssl}INBOX',
            'login'     => 'boite-fictive-581@example.org',
            'is_active' => 1,
        ]);
        $config->update([
            'id'                      => $config->getID(),
            'instance_environment'    => InstanceEnvironment::TESTING,
            'instance_production_url' => 'https://GLPI-fictif.example.org/',
        ]);

        // Nouvel objet : PHPStan retiendrait sinon le résultat vide du premier appel.
        $findings = (new NonProductionInstanceCheck())->analyze();
        $severities = array_map(static fn (AuditFinding $f): string => $f->severity, $findings);
        $this->assertGreaterThanOrEqual(3, count($findings));
        $this->assertContains(AuditFinding::SEVERITY_CRITICAL, $severities);
        $this->assertContains(AuditFinding::SEVERITY_WARNING, $severities);
        $collectorFinding = array_values(array_filter(
            $findings,
            static fn (AuditFinding $f): bool => isset($f->links['boite-fictive-581@example.org'])
        ));
        $this->assertCount(1, $collectorFinding);
        $this->assertFalse($check->canFix());

        // Hors production, « notifications désactivées » est l'état voulu : jamais de constat.
        \Config::setConfigurationValues('core', ['use_notifications' => 0]);
        $this->assertSame([], (new NotificationsDisabledCheck())->analyze());
        $notApplicable = AuditControlCatalog::notApplicable(Config::getConfig()->fields);
        $this->assertContains('notifications_disabled', $notApplicable);
        $this->assertNotContains($check->getKey(), $notApplicable);
    }
}
