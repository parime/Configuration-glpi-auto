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

use GlpiPlugin\Configurationglpiauto\Blueprint\FieldGroupLabel;
use GlpiPlugin\Configurationglpiauto\Blueprint\SettingLabel;
use GlpiPlugin\Configurationglpiauto\Blueprint\SettingValue;
use GlpiPlugin\Configurationglpiauto\Config;
use PHPUnit\Framework\TestCase;

/** Chaque réglage a un nom lisible hors de son écran, le même que dans l'assistant ou les réglages. */
final class SettingLabelTest extends TestCase
{
    /** Réglages sans case ni champ nommé dans un gabarit (tableaux, groupes de champs) : libellé propre à la classe. */
    private const OWN_LABELS = [
        'calendar_begin', 'calendar_end', 'calendar_day_hours', 'calendar_days', 'category_branches', 'sla_tiers', 'ola_tiers',
        'state_names', 'mail_collectors', 'assetsign_trigger_fields', 'native_palette',
    ];

    public function testEverySettingHasALabelAndAGroup(): void
    {
        $fields = array_keys(Config::getDefaults());

        self::assertSame(
            [],
            array_values(array_filter($fields, static fn (string $field): bool => !SettingLabel::isKnown($field))),
            'Nouveau réglage : ajouter son libellé à SettingLabel::labels().'
        );
        self::assertSame(
            [],
            array_values(array_filter($fields, static fn (string $field): bool => !FieldGroupLabel::isKnown($field))),
            'Nouveau préfixe : ajouter son groupe à FieldGroupLabel::labels().'
        );
    }

    /** Une case à cocher s'affiche « Oui » ou « Non », jamais 1 ou 0. */
    public function testEveryCheckboxIsReadAsYesOrNo(): void
    {
        global $DB;

        $missing = [];
        foreach ($DB->listFields(Config::getTable()) as $field => $column) {
            if (str_starts_with((string) $column['Type'], 'tinyint') && array_key_exists($field, Config::getDefaults()) && !SettingValue::isBoolean($field)) {
                $missing[] = $field;
            }
        }

        self::assertSame([], $missing, 'Case à cocher à déclarer dans Config::BOOLEAN_FIELDS ou SettingValue::BOOLEAN_SETTINGS.');
    }

    /** Le libellé est repris mot pour mot d'un écran : le changer là-bas sans le changer ici se voit. */
    public function testLabelsAreThoseOfTheScreens(): void
    {
        $root = dirname(__DIR__, 3);
        $screens = (string) file_get_contents($root . '/src/WebhookTemplateBuilder.php');
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/templates', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $screens .= file_get_contents((string) $file);
        }
        preg_match_all(
            "/^\s+'(\w+)' => (__\('(?:[^'\\\\]|\\\\.)*', 'configurationglpiauto'\)),$/m",
            (string) file_get_contents($root . '/src/Blueprint/SettingLabel.php'),
            $labels,
            PREG_SET_ORDER
        );
        self::assertGreaterThan(150, count($labels));

        $unknown = [];
        foreach ($labels as [, $field, $call]) {
            if (!in_array($field, self::OWN_LABELS, true) && !str_contains($screens, $call)) {
                $unknown[] = $field;
            }
        }
        self::assertSame([], $unknown);
    }

    public function testAnUnknownSettingKeepsAReadableName(): void
    {
        self::assertFalse(SettingLabel::isKnown('zorglub_delay_days'));
        self::assertSame('Zorglub delay days', SettingLabel::for('zorglub_delay_days'));
        self::assertSame('Zorglub delay days', SettingLabel::full('zorglub_delay_days'));
    }

    public function testAShortLabelSaysWhatItRelatesTo(): void
    {
        self::assertSame(SettingLabel::for('state_enabled'), SettingLabel::context('state_icons_enabled'));
        self::assertStringContainsString('(' . SettingLabel::for('state_enabled') . ')', SettingLabel::full('state_icons_enabled'));
        self::assertSame('', SettingLabel::context('state_enabled'));

        // Deux réglages ne portent jamais le même texte complet : on ne saurait pas lequel est restauré.
        $full = array_map(SettingLabel::full(...), array_keys(Config::getDefaults()));
        self::assertSame([], array_keys(array_filter(array_count_values($full), static fn (int $count): bool => $count > 1)));
    }
}
