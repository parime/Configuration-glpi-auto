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

declare(strict_types=1);

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Blueprint;

use CommonITILObject;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Blueprint\SettingLabel;
use GlpiPlugin\Configurationglpiauto\Blueprint\SettingValue;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\StateBuilder;
use PHPUnit\Framework\TestCase;

/** Valeurs de la page de restauration : lisibles, sans mot de passe, quelle que soit leur forme. */
final class SettingValueTest extends TestCase
{
    public function testSimpleValuesAreReadable(): void
    {
        self::assertSame(Dropdown::getYesNo(1), SettingValue::view('sla_enabled', '1')['text']);
        self::assertSame(Dropdown::getYesNo(0), SettingValue::view('sla_enabled', 0)['text']);
        self::assertSame(Dropdown::getYesNo(0), SettingValue::view('loginguard_enabled', null)['text']);
        self::assertSame(Config::getModes()[Config::MODE_MONO], SettingValue::view('entity_mode', Config::MODE_MONO)['text']);
        self::assertSame('75 %', SettingValue::view('sla_escalation_threshold_percent', 75)['text']);
        self::assertSame(SettingValue::KIND_COLOR, SettingValue::view('branding_primary_color', '#206bc4')['kind']);
        self::assertSame(SettingValue::KIND_TEXT, SettingValue::view('branding_primary_color', 'red;x:y')['kind']);
        self::assertSame(SettingValue::KIND_EMPTY, SettingValue::view('mail_allowed_domains', '')['kind']);
        self::assertSame(['a.example', 'b.example'], SettingValue::view('mail_allowed_domains', 'a.example, b.example')['items']);
        self::assertSame(['10.0.0.1', '10.0.0.2'], SettingValue::view('loginguard_trusted', "10.0.0.1\n10.0.0.2")['items']);
        // Clé inconnue (Blueprint d'une autre version) : la valeur reste affichée.
        self::assertSame('inconnu', SettingValue::view('entity_mode', 'inconnu')['text']);
    }

    public function testListsAndTablesReplaceJson(): void
    {
        $tiers = SettingValue::view('sla_tiers', json_encode(Config::getDefaultSlaTiers()));
        self::assertSame(SettingValue::KIND_TABLE, $tiers['kind']);
        self::assertCount(count(Config::PRIORITY_LEVELS), $tiers['rows']);
        self::assertSame([CommonITILObject::getPriorityName(Config::PRIORITY_LEVELS[0])], array_slice($tiers['rows'][0], 0, 1));

        $days = \Toolbox::getDaysOfWeekArray();
        self::assertSame([$days[1], $days[5], $days[0]], SettingValue::view('calendar_days', [0, 5, 1])['items']);
        self::assertSame([$days[5] . ' : 09:00 - 12:00'], SettingValue::view('calendar_day_hours', ['5' => ['begin' => '09:00', 'end' => '12:00']])['items']);
        self::assertSame(SettingValue::KIND_EMPTY, SettingValue::view('calendar_day_hours', '{}')['kind']);
        self::assertSame(StateBuilder::getStateNames(), SettingValue::view('state_names', json_encode(StateBuilder::getStateNames()))['items']);
        self::assertSame([['GG_Support', 'Technician']], SettingValue::view('ldap_function_rights', [['group' => 'GG_Support', 'profile' => 'Technician']])['rows']);

        $branches = SettingValue::view('category_branches', Config::getDefaults()['category_branches'])['items'];
        self::assertCount(count(Config::CATEGORY_BRANCH_KEYS), $branches);
        self::assertSame([], array_intersect($branches, Config::CATEGORY_BRANCH_KEYS));
        self::assertCount(1, SettingValue::view('assetsign_trigger_fields', '["handover_states"]')['items']);
        self::assertNotContains('handover_states', SettingValue::view('assetsign_trigger_fields', '["handover_states"]')['items']);
        self::assertStringEndsWith(' : essai', SettingValue::view('audit_health_exceptions', '{"cron_mode":"essai"}')['items'][0]);
        self::assertNotEmpty(SettingValue::view('audit_cron_essential', null)['items']);
        self::assertCount(1, SettingValue::view('referentials', '[]')['items']);
    }

    public function testTheEntityTreeShowsPathsAndOwnSettings(): void
    {
        $items = SettingValue::view('entity_tree', [[
            'name'     => 'Client A',
            'children' => [['name' => 'Agence', 'children' => []]],
            'settings' => [
                'calendar'   => ['enabled' => true, 'days' => [1], 'begin' => '08:00', 'end' => '17:00', 'lunchBreakEnabled' => true, 'lunchBegin' => '12:00', 'lunchEnd' => '13:00'],
                'sla'        => ['enabled' => true, 'astreinte' => true, 'tiers' => [6 => ['tto_hours' => 1, 'ttr_hours' => 4]], 'ola_enabled' => false],
                'escalation' => ['enabled' => true, 'auto_n1_n2' => true],
            ],
        ]])['items'];

        self::assertSame('Client A', $items[0]);
        self::assertStringContainsString('08:00 - 17:00', $items[1]);
        self::assertStringContainsString('12:00 - 13:00', $items[1]);
        self::assertStringContainsString('1 h / 4 h', $items[2]);
        self::assertStringEndsWith(Dropdown::getYesNo(0), $items[3]);
        self::assertStringContainsString('N1 → N2', $items[4]);
        self::assertSame('Client A > Agence', $items[5]);
    }

    public function testCustomChecksAreDescribedWithoutNamingAHiddenSearch(): void
    {
        $check = ['id' => '0a1b2c3d', 'name' => 'Règle', 'source' => 'search', 'search' => ['id' => 0, 'name' => 'Recherche reservee', 'itemtype' => 'Computer'], 'operator' => 'max', 'threshold' => 0, 'enabled' => 1];
        $config = ['id' => '0a1b2c3e', 'name' => 'Longueur', 'source' => 'config', 'config' => 'password_min_length', 'operator' => 'min', 'threshold' => 12, 'enabled' => 0];
        $shown = SettingValue::compare('audit_custom_checks', ['current' => [], 'snapshot' => [$check, $config]]);

        self::assertCount(2, $shown['snapshot']['items']);
        self::assertStringContainsString('12', $shown['snapshot']['items'][1]);
        self::assertStringNotContainsString('Recherche reservee', (string) json_encode($shown, JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString('password_min_length', $shown['snapshot']['items'][1]);
    }

    /** Un Blueprint importé peut contenir un mot de passe ou une clé : ni la valeur lue ni la forme brute ne le montrent. */
    public function testPasswordsAndKeysAreNeverShown(): void
    {
        $hidden = 'valeur-' . 'fictive';
        $values = [
            'mail_collectors'             => [['address' => 'support@example.org', 'server' => 'imap.example.org', 'passwd' => $hidden]],
            'location_geocoding_endpoint' => 'https://compte:' . $hidden . '@geo.example.org/search?format=json&api_key=' . $hidden,
            'assetsign_charter_url'       => 'https://example.org/charte?token=' . $hidden,
            'entity_tree'                 => [['name' => 'Site', 'children' => [], 'api_token' => $hidden]],
            'zorglub_password'            => $hidden,
            'zorglub_options'             => ['mode' => 'essai', 'client_secret' => $hidden, 'niveau' => ['key' => $hidden]],
        ];
        foreach ($values as $field => $value) {
            foreach ([$value, is_array($value) ? json_encode($value) : $value] as $form) {
                $shown = SettingValue::compare($field, ['current' => $form, 'snapshot' => $form]);
                self::assertStringNotContainsString($hidden, (string) json_encode($shown), $field);
                self::assertStringNotContainsString($hidden, self::render($shown), $field);
            }
        }
        $url = SettingValue::view('location_geocoding_endpoint', $values['location_geocoding_endpoint'])['text'];
        self::assertStringContainsString('geo.example.org/search?format=json', $url);
        self::assertStringContainsString('support@example.org', SettingValue::view('mail_collectors', $values['mail_collectors'])['items'][0]);
        // Seul le mot de passe diffère : la page le dit au lieu de montrer deux valeurs identiques sans explication.
        $other = [['passwd' => 'autre'] + $values['mail_collectors'][0]];
        self::assertTrue(SettingValue::compare('mail_collectors', ['current' => $values['mail_collectors'], 'snapshot' => $other])['same']);
    }

    /** Forme inattendue (fichier écrit à la main) : la page s'affiche. */
    public function testUnexpectedShapesDoNotBreakThePage(): void
    {
        $shapes = [null, '', 'texte', '[', 12, true, [], [1, 'a'], ['a' => ['b' => ['c' => 1]]], [[['x']]], [['name' => ['x'], 'settings' => 'y', 'children' => 'z']]];
        foreach (array_keys(Config::getDefaults()) as $field) {
            foreach ($shapes as $shape) {
                $shown = SettingValue::compare($field, ['current' => $shape, 'snapshot' => $shape]);
                self::assertTrue($shown['same'], $field);
            }
        }
        self::assertStringContainsString('zorglub_mode', self::render(SettingValue::compare('zorglub_mode', ['current' => ['a' => 1], 'snapshot' => 'b'])));
    }

    public function testThePageShowsTheLabelAndFoldsTheTechnicalName(): void
    {
        $defaults = Config::getDefaults();
        $current = ['sla_enabled' => 0, 'state_icons_enabled' => 0] + $defaults;
        $settings = [];
        foreach (BlueprintSerializer::diff($current, $defaults) as $field => $values) {
            $settings[] = SettingValue::compare($field, $values);
        }
        self::assertCount(2, $settings);

        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/history_restore.html.twig', [
            'item'             => new \GlpiPlugin\Configurationglpiauto\ConfigHistory(),
            'itemtype'         => \GlpiPlugin\Configurationglpiauto\ConfigHistory::class,
            'groups'           => ['Groupe' => $settings],
            'auto_corrections' => [SettingValue::compare('entity_tree', ['current' => [['name' => '<b>x</b>']], 'snapshot' => []])],
            'csrf_token'       => '',
            'deploy_url'       => '/deploy',
            'can_deploy'       => true,
        ]);
        self::assertStringContainsString(htmlescape(SettingLabel::for('sla_enabled')), $html);
        self::assertStringContainsString('name="fields[]" value="sla_enabled"', $html);
        self::assertStringContainsString('<code>sla_enabled</code>', (string) preg_replace('/^.*?<details/s', '<details', $html));
        self::assertStringNotContainsString('<b>x</b>', $html);
    }

    /** @param array<string, mixed> $setting */
    private static function render(array $setting): string
    {
        return TemplateRenderer::getInstance()->render('@configurationglpiauto/_setting_compare.html.twig', [
            'setting' => $setting, 'current_label' => 'A', 'snapshot_label' => 'B',
        ]);
    }
}
