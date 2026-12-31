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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use Calendar;
use GlpiPlugin\Configurationglpiauto\CalendarBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use PHPUnit\Framework\TestCase;

/** Nom du calendrier proposé par l'assistant : dans la langue de l'utilisateur, sans perdre l'existant. */
final class CalendarNameTest extends TestCase
{
    private string $language = '';
    /** @var array<int, string> calendriers déjà présents, renommés le temps du test */
    private array $renamed = [];

    protected function setUp(): void
    {
        global $DB;

        $this->language = (string) ($_SESSION['glpilanguage'] ?? '');
        foreach ($DB->request(['FROM' => 'glpi_calendars', 'WHERE' => ['name' => CalendarBuilder::DEFAULT_NAMES]]) as $row) {
            $this->renamed[(int) $row['id']] = (string) $row['name'];
            $DB->update('glpi_calendars', ['name' => 'PHPUnit ' . $row['id']], ['id' => $row['id']]);
        }
        self::speak('fr_FR');
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->delete('glpi_calendars', ['name' => CalendarBuilder::DEFAULT_NAMES]);
        foreach ($this->renamed as $id => $name) {
            $DB->update('glpi_calendars', ['name' => $name], ['id' => $id]);
        }
        self::speak($this->language);
    }

    public function testTheDefaultNamesAreThoseOfTheTranslations(): void
    {
        $names = [];
        foreach (glob(dirname(__DIR__, 2) . '/locales/*.po') ?: [] as $file) {
            self::assertSame(1, preg_match('/^msgid "Horaires standard"\nmsgstr "(.+)"$/m', (string) file_get_contents($file), $match), $file);
            $names[] = $match[1];
        }
        self::assertEqualsCanonicalizing(array_values(array_unique($names)), CalendarBuilder::DEFAULT_NAMES);
    }

    public function testAnUntouchedDefaultFollowsTheLanguageOfTheUser(): void
    {
        self::assertSame('Horaires standard', CalendarBuilder::displayedName(self::config('Standard hours')));
        self::assertSame('Horaires standard', CalendarBuilder::displayedName(self::config('')));
        self::speak('de_DE');
        self::assertSame('Standardzeiten', CalendarBuilder::displayedName(self::config('Standard hours')));
    }

    public function testAChosenNameIsKept(): void
    {
        self::assertSame('Horaires du siège', CalendarBuilder::displayedName(self::config('Horaires du siège')));
    }

    public function testAnExistingCalendarIsFoundAgainAndNotRenamed(): void
    {
        $id = (int) (new Calendar())->add(['name' => 'Standard hours', 'entities_id' => 0, 'is_recursive' => 1]);

        // Configuration enregistrée dans une autre langue, ou réinitialisée : même calendrier.
        foreach (['Standard hours', 'Horaires standard', ''] as $stored) {
            $name = CalendarBuilder::displayedName(self::config($stored));
            self::assertSame('Standard hours', $name);
            self::assertSame($id, (new CalendarBuilder())->build(self::config($name)));
        }
        self::assertSame(1, countElementsInTable('glpi_calendars', ['name' => CalendarBuilder::DEFAULT_NAMES]));
    }

    private static function config(string $name): Config
    {
        $config = new Config();
        $config->fields = ['calendar_name' => $name, 'calendar_enabled' => 1, 'calendar_days' => '[1]'] + Config::getDefaults();

        return $config;
    }

    private static function speak(string $language): void
    {
        $_SESSION['glpilanguage'] = $language;
        \Session::loadLanguage($language);
    }
}
