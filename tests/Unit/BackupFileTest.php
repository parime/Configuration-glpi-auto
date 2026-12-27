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

use GlpiPlugin\Configurationglpiauto\Install\BackupException;
use GlpiPlugin\Configurationglpiauto\Install\BackupFile;
use PHPUnit\Framework\TestCase;

/**
 * Backup file of the common "Backup" component (#37): signed JSON Lines, written atomically,
 * refused when modified, truncated or signed with another key. No GLPI needed.
 */
final class BackupFileTest extends TestCase
{
    private const KEY = 'unit-test-signing-key';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/configurationglpiauto-backupfile-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    private function sample(string $name = 'manual-20260101-120000.jsonl.gz'): string
    {
        $file = BackupFile::create($this->dir, $name, self::KEY, ['plugin' => 'configurationglpiauto', 'version' => '1.0.0']);
        $file->write([
            'type'   => 'row',
            'table'  => 'glpi_plugin_configurationglpiauto_items',
            'values' => ['id' => 1, 'name' => 'Ada'],
        ]);
        $file->write([
            'type'    => 'config',
            'context' => 'plugin:configurationglpiauto',
            'name'    => 'label',
            'value'   => "deux\nlignes",
        ]);

        return $file->close();
    }

    /** @return list<string> */
    private static function lines(string $path): array
    {
        return explode("\n", rtrim((string) gzdecode((string) file_get_contents($path)), "\n"));
    }

    /** @param list<string> $lines */
    private static function rewrite(string $path, array $lines): void
    {
        file_put_contents($path, gzencode(implode("\n", $lines) . "\n"));
    }

    public function testRoundTripKeepsHeaderAndRecords(): void
    {
        $path = $this->sample();

        $header = BackupFile::verify($path, self::KEY);
        $records = iterator_to_array(BackupFile::records($path), false);

        $this->assertSame('configurationglpiauto', $header['plugin']);
        $this->assertSame(BackupFile::FORMAT, $header['format']);
        $this->assertCount(2, $records);
        $this->assertSame(['id' => 1, 'name' => 'Ada'], $records[0]['values']);
        $this->assertSame("deux\nlignes", $records[1]['value']);
        $this->assertSame($header, BackupFile::readHeader($path));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        $this->assertSame([basename($path)], array_map('basename', glob($this->dir . '/*') ?: []));
    }

    public function testModifiedLineIsRefused(): void
    {
        $path = $this->sample();
        $lines = self::lines($path);
        $lines[1] = str_replace('Ada', 'Eve', $lines[1]);
        self::rewrite($path, $lines);

        $this->expectException(BackupException::class);
        BackupFile::verify($path, self::KEY);
    }

    public function testOtherKeyIsRefused(): void
    {
        $path = $this->sample();

        $this->expectException(BackupException::class);
        BackupFile::verify($path, 'another-instance-key');
    }

    public function testTruncatedFileIsRefused(): void
    {
        $path = $this->sample();
        $lines = self::lines($path);
        array_pop($lines);
        self::rewrite($path, $lines);

        $this->expectException(BackupException::class);
        BackupFile::verify($path, self::KEY);
    }

    public function testRemovedRecordIsRefused(): void
    {
        $path = $this->sample();
        $lines = self::lines($path);
        unset($lines[2]);
        self::rewrite($path, array_values($lines));

        $this->expectException(BackupException::class);
        BackupFile::verify($path, self::KEY);
    }

    public function testUnknownFormatIsRefused(): void
    {
        $path = $this->sample();
        $lines = self::lines($path);
        $lines[0] = '{"type":"header","format":99}';
        self::rewrite($path, $lines);

        $this->expectException(BackupException::class);
        BackupFile::verify($path, self::KEY);
    }

    public function testUnreadableContentIsRefused(): void
    {
        $path = $this->sample();
        self::rewrite($path, ['not json']);

        $this->assertNull(BackupFile::readHeader($path));
        $this->expectException(BackupException::class);
        BackupFile::verify($path, self::KEY);
    }

    public function testMissingFileAndEmptyKeyAreRefused(): void
    {
        $this->assertNull(BackupFile::readHeader($this->dir . '/missing.jsonl.gz'));

        try {
            BackupFile::verify($this->sample(), '');
            $this->fail('Empty key accepted');
        } catch (BackupException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(BackupException::class);
        BackupFile::create($this->dir, 'manual-x.jsonl.gz', '', []);
    }

    public function testExistingFileIsNeverOverwritten(): void
    {
        $path = $this->sample('pre-update-1.0.0.jsonl.gz');
        $before = (string) file_get_contents($path);

        try {
            $this->sample('pre-update-1.0.0.jsonl.gz');
            $this->fail('Existing backup overwritten');
        } catch (BackupException) {
            $this->assertSame($before, file_get_contents($path));
        }
    }

    public function testAbortLeavesNoFile(): void
    {
        $file = BackupFile::create($this->dir, 'manual-abort.jsonl.gz', self::KEY, []);
        $file->write(['type' => 'config', 'name' => 'x', 'value' => '1']);
        $file->abort();

        $this->assertSame([], glob($this->dir . '/*') ?: []);
    }

    public function testUnwritableDirectoryIsReported(): void
    {
        $this->expectException(BackupException::class);
        BackupFile::create('/proc/configurationglpiauto-not-writable/backups', 'manual-x.jsonl.gz', self::KEY, []);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function names(): iterable
    {
        yield 'pre-update' => ['pre-update-1.2.0.jsonl.gz', true];
        yield 'dated' => ['uninstall-20260101-120000.jsonl.gz', true];
        yield 'path' => ['../../etc/passwd.jsonl.gz', false];
        yield 'dots' => ['a..b.jsonl.gz', false];
        yield 'absolute' => ['/tmp/x.jsonl.gz', false];
        yield 'extension' => ['manual.php', false];
        yield 'upper case' => ['Manual.jsonl.gz', false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('names')]
    public function testFileNames(string $name, bool $valid): void
    {
        $this->assertSame($valid, BackupFile::isValidName($name));
        if (!$valid) {
            $this->expectException(BackupException::class);
            BackupFile::create($this->dir, $name, self::KEY, []);
        }
    }

    public function testBinaryValuesSurviveTheRoundTrip(): void
    {
        $binary = "\xff\xfe\x00binary";

        $encoded = BackupFile::encodeValue($binary);

        $this->assertSame(['b64' => base64_encode($binary)], $encoded);
        $this->assertSame($binary, BackupFile::decodeValue($encoded));
        $this->assertSame('texte é', BackupFile::encodeValue('texte é'));
        $this->assertNull(BackupFile::decodeValue(null));
        $this->assertSame(12, BackupFile::decodeValue(12));
        $this->expectException(BackupException::class);
        BackupFile::decodeValue(['b64' => '***']);
    }
}
