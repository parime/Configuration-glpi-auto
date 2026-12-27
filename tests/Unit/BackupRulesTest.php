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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Install\Backup;
use GlpiPlugin\Configurationglpiauto\Install\BackupException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Rules of the common "Backup" component (#37) that need no database: what belongs to the plugin,
 * which names are secrets, file names, plugin state after a restore, accepted table structures.
 */
final class BackupRulesTest extends TestCase
{
    /**
     * @param list<string> $tables
     * @param list<string> $contexts
     */
    private static function backup(array $tables = [], array $contexts = ['plugin:configurationglpiauto']): Backup
    {
        return new Backup('configurationglpiauto', '1.2.0', $tables, $contexts, ['plugin_configurationglpiauto'], '/backups', 'k');
    }

    public function testDeclarationsMustBelongToThePlugin(): void
    {
        $backup = self::backup(
            ['glpi_plugin_configurationglpiauto_items'],
            ['plugin:configurationglpiauto', 'plugin:configurationglpiauto:mail'],
        );
        $this->assertSame('/backups', $backup->directory);
        $this->assertSame('k', $backup->signingKey());
        $table = 'glpi_plugin_configurationglpiauto_items';
        $column = [$table . '.secrets'];
        $declared = new Backup('configurationglpiauto', '1.0', [$table], [], [], '/b', null, $column);
        $this->assertSame($column, $declared->notSecretColumns);

        foreach (
            [
                fn () => new Backup('Mon-plugin', '1.0.0', [], [], [], '/b'),
                fn () => self::backup(['glpi_users']),
                fn () => self::backup(['glpi_plugin_otherplugin_items']),
                fn () => self::backup([], ['core']),
                fn () => self::backup([], ['plugin:configurationglpiautox']),
                // Colonne déclarée sans secret : seulement dans une table déclarée du plugin.
                fn () => new Backup('configurationglpiauto', '1.0.0', [], [], [], '/b', null, ['glpi_users.password']),
            ] as $i => $build
        ) {
            try {
                $build();
                $this->fail("Declaration $i accepted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPathAcceptsOnlyAFileNameOfTheDirectory(): void
    {
        $name = 'manual-20260101-120000.jsonl.gz';
        $this->assertSame('/backups/' . $name, self::backup()->path($name));

        $this->expectException(BackupException::class);
        self::backup()->path('../config/glpicrypt.key');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function secretNames(): iterable
    {
        yield 'password' => ['password', true];
        yield 'smtp passwd' => ['smtp_passwd', true];
        yield 'api key' => ['api_key', true];
        yield 'apikey' => ['ApiKey', true];
        yield 'token' => ['access_token', true];
        yield 'secret' => ['client_secret', true];
        yield 'private key' => ['private_key', true];
        yield 'credentials' => ['credentials', true];
        yield 'name' => ['name', false];
        yield 'label' => ['example_label', false];
        yield 'version check' => ['version_check', false];
    }

    #[DataProvider('secretNames')]
    public function testSecretNames(string $name, bool $secret): void
    {
        $this->assertSame($secret, Backup::isSecretName($name));
    }

    public function testFileNames(): void
    {
        $time = (int) mktime(13, 14, 15, 2, 3, 2026);

        $this->assertSame(
            'pre-update-1.2.0-beta.jsonl.gz',
            Backup::fileName(Backup::REASON_PRE_UPDATE, '1.2.0-BETA', $time),
        );
        $this->assertSame('pre-update-1.2.0-x.jsonl.gz', Backup::fileName(Backup::REASON_PRE_UPDATE, '1.2.0/x', $time));
        $this->assertSame(
            'uninstall-20260203-131415.jsonl.gz',
            Backup::fileName(Backup::REASON_UNINSTALL, '1.2.0', $time),
        );
        $this->assertSame('manual-20260203-131415.jsonl.gz', Backup::fileName(Backup::REASON_MANUAL, '1.2.0', $time));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function states(): iterable
    {
        yield 'same version' => [['reason' => 'manual', 'version' => '1.2.0'], Backup::STATE_KEEP];
        yield 'older data' => [['reason' => 'uninstall', 'version' => '1.1.9'], Backup::STATE_UPDATE];
        yield 'newer data' => [['reason' => 'uninstall', 'version' => '1.3.0'], Backup::STATE_REFUSE];
        yield 'before migration' => [['reason' => 'pre-update', 'version' => '1.2.0'], Backup::STATE_UPDATE];
        yield 'before a newer migration' => [['reason' => 'pre-update', 'version' => '1.3.0'], Backup::STATE_UPDATE];
    }

    /** @param array<string, string> $header */
    #[DataProvider('states')]
    public function testStateAfterRestore(array $header, string $expected): void
    {
        $this->assertSame($expected, Backup::stateAfterRestore($header, '1.2.0'));
    }

    public function testOnlyTheExpectedTableCanBeCreated(): void
    {
        $table = 'glpi_plugin_configurationglpiauto_items';

        $this->assertTrue(Backup::isCreateTableStatement("CREATE TABLE `$table` (\n  `id` int unsigned)", $table));
        $this->assertFalse(Backup::isCreateTableStatement('CREATE TABLE `glpi_users` (`id` int)', $table));
        $this->assertFalse(Backup::isCreateTableStatement("DROP TABLE `$table`", $table));
        $this->assertFalse(Backup::isCreateTableStatement("CREATE TABLE `{$table}_x` (`id` int)", $table));
        $this->assertFalse(Backup::isCreateTableStatement(" CREATE TABLE `$table` (`id` int)", $table));
    }
}
