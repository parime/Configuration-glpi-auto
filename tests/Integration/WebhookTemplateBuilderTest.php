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

use Glpi\ContentTemplates\TemplateManager;
use Glpi\Search\CriteriaFilter;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\WebhookTemplateBuilder;
use PHPUnit\Framework\TestCase;
use Ticket;
use Webhook;

/**
 * Issue #471 : modèles de webhooks natifs créés désactivés, avec une adresse d'exemple jamais
 * résolue, un filtre natif sur les tickets, et sans jamais toucher à un webhook existant du même
 * nom. Aucune assertion sur un libellé traduit : les noms attendus viennent de getTemplates().
 */
final class WebhookTemplateBuilderTest extends TestCase
{
    private function buildConfig(bool $enabled, bool $teams = true, bool $mattermost = true, bool $siem = true): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'webhook_templates_enabled'  => $enabled ? 1 : 0,
            'webhook_teams_enabled'      => $teams ? 1 : 0,
            'webhook_mattermost_enabled' => $mattermost ? 1 : 0,
            'webhook_siem_enabled'       => $siem ? 1 : 0,
        ]);

        return $config;
    }

    /** @return list<string> */
    private function allNames(): array
    {
        return array_column(WebhookTemplateBuilder::getTemplates($this->buildConfig(true)), 'name');
    }

    private function purgeTemplates(): void
    {
        foreach ($this->allNames() as $name) {
            $webhook = new Webhook();
            while ($webhook->getFromDBByCrit(['name' => $name])) {
                $webhook->deleteFilter();
                $webhook->delete(['id' => $webhook->getID()], true);
                $webhook = new Webhook();
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->purgeTemplates();
    }

    protected function tearDown(): void
    {
        $this->purgeTemplates();
        parent::tearDown();
    }

    public function testNothingIsCreatedWhenDisabled(): void
    {
        $this->assertSame(0, (new WebhookTemplateBuilder())->build($this->buildConfig(false)));
        foreach ($this->allNames() as $name) {
            $this->assertFalse((new Webhook())->getFromDBByCrit(['name' => $name]));
        }
    }

    public function testTemplatesAreCreatedInactiveWithPlaceholderUrlAndFilter(): void
    {
        $config = $this->buildConfig(true, true, false, true);
        $templates = WebhookTemplateBuilder::getTemplates($config);
        $this->assertCount(4, $templates);

        $this->assertSame(4, (new WebhookTemplateBuilder())->build($config));

        foreach ($templates as $template) {
            $webhook = new Webhook();
            $this->assertTrue($webhook->getFromDBByCrit(['name' => $template['name']]), $template['name']);
            $this->assertSame(0, (int) $webhook->fields['is_active'], 'créé désactivé');
            $this->assertSame(WebhookTemplateBuilder::PLACEHOLDER_URL, $webhook->fields['url']);
            $this->assertStringEndsWith('.invalid', (string) parse_url($webhook->fields['url'], PHP_URL_HOST));
            $this->assertSame(Ticket::class, $webhook->fields['itemtype']);
            $this->assertSame($template['scenario'] === WebhookTemplateBuilder::SCENARIO_CRITICAL ? 'new' : 'update', $webhook->fields['event']);
            // Clé de signature générée et chiffrée par GLPI, jamais saisie par le plugin.
            $this->assertNotSame('', (string) $webhook->fields['secret']);
            $this->assertSame($template['target'] === WebhookTemplateBuilder::TARGET_SIEM ? 1 : 0, (int) $webhook->fields['use_default_payload']);

            $filter = CriteriaFilter::getForItem($webhook);
            $this->assertNotNull($filter, 'filtre natif enregistré');
            $this->assertSame($template['criteria'], $filter->fields['search_criteria']);
        }
        // Mattermost non coché : rien pour lui.
        foreach ($this->allNames() as $name) {
            if (!in_array($name, array_column($templates, 'name'), true)) {
                $this->assertFalse((new Webhook())->getFromDBByCrit(['name' => $name]));
            }
        }
    }

    public function testAnExistingWebhookOfTheSameNameIsNeverChanged(): void
    {
        $config = $this->buildConfig(true, false, true, false);
        $builder = new WebhookTemplateBuilder();
        $this->assertSame(2, $builder->build($config));

        $name = WebhookTemplateBuilder::getTemplates($config)[0]['name'];
        $webhook = new Webhook();
        $this->assertTrue($webhook->getFromDBByCrit(['name' => $name]));
        $this->assertTrue($webhook->update([
            'id'        => $webhook->getID(),
            'url'       => 'https://chat.exemple.invalid/hooks/reglage-admin',
            'is_active' => 1,
        ]));

        $this->assertSame(2, $builder->build($config));

        global $DB;
        $this->assertSame(1, $DB->request(['FROM' => Webhook::getTable(), 'WHERE' => ['name' => $name]])->count());
        $reloaded = new Webhook();
        $this->assertTrue($reloaded->getFromDBByCrit(['name' => $name]));
        $this->assertSame('https://chat.exemple.invalid/hooks/reglage-admin', $reloaded->fields['url']);
        $this->assertSame(1, (int) $reloaded->fields['is_active']);
    }

    /**
     * Les gabarits Teams et Mattermost, rendus par le moteur de GLPI avec des données de l'API,
     * donnent un JSON valide au format attendu par le destinataire.
     */
    public function testPayloadsRenderToValidJson(): void
    {
        $data = [
            'event' => 'new',
            'item'  => [
                'id'       => 4242,
                'name'     => "L'imprimante du 2e étage ne répond plus",
                'priority' => 6,
                'status'   => ['id' => 1, 'name' => 'Nouveau'],
                'entity'   => ['id' => 0, 'name' => 'Racine', 'completename' => 'Racine > Siège'],
            ],
        ];
        foreach ([WebhookTemplateBuilder::TARGET_TEAMS, WebhookTemplateBuilder::TARGET_MATTERMOST] as $target) {
            foreach ([WebhookTemplateBuilder::SCENARIO_CRITICAL, WebhookTemplateBuilder::SCENARIO_LATE] as $scenario) {
                $payload = WebhookTemplateBuilder::payload($target, $scenario);
                $this->assertIsString($payload);
                $rendered = TemplateManager::render($payload, $data, false);
                $json = json_decode($rendered, true);
                $this->assertIsArray($json, $target . ' ' . $scenario . ' : ' . $rendered);
                $text = $target === WebhookTemplateBuilder::TARGET_MATTERMOST
                    ? $json['text']
                    : $json['attachments'][0]['content']['body'][0]['text'];
                $this->assertStringContainsString('4242', $text);
                $this->assertStringContainsString("L'imprimante du 2e étage ne répond plus", $text, 'sans échappement HTML');
                $this->assertStringNotContainsString('{{', $rendered);
                $this->assertStringContainsString('Racine > Siège', $rendered);
                $this->assertStringContainsString('/front/ticket.form.php?id=4242', $rendered);
                if ($target === WebhookTemplateBuilder::TARGET_TEAMS) {
                    $this->assertSame('message', $json['type']);
                    $this->assertSame('application/vnd.microsoft.card.adaptive', $json['attachments'][0]['contentType']);
                }
            }
        }
        $this->assertNull(WebhookTemplateBuilder::payload(WebhookTemplateBuilder::TARGET_SIEM, WebhookTemplateBuilder::SCENARIO_CRITICAL));
    }
}
