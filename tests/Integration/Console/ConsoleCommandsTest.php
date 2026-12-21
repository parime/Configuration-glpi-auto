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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Console;

use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\Console\AbstractCgaCommand;
use GlpiPlugin\Configurationglpiauto\Console\AuditCommand;
use GlpiPlugin\Configurationglpiauto\Console\BlueprintApplyCommand;
use GlpiPlugin\Configurationglpiauto\Console\BlueprintExportCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Issue #469 : commandes console, exécutées dans un vrai GLPI (classes de commande du coeur).
 * Seul le test d'écriture modifie la configuration, sur un seul champ, remis à sa valeur dans
 * tearDown() ; les entrées d'historique créées sont purgées. Aucun libellé traduit comparé : les
 * assertions portent sur les codes de sortie, le JSON produit et la base.
 */
final class ConsoleCommandsTest extends TestCase
{
    private const FIELD = 'calendar_end';

    private string $file = '';

    private ?string $originalValue = null;

    private int $lastHistoryId = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'cga469');
        unlink($this->file);
        $rows = (new ConfigHistory())->find([], ['id DESC'], 1);
        $this->lastHistoryId = $rows === [] ? 0 : (int) reset($rows)['id'];
    }

    protected function tearDown(): void
    {
        if ($this->originalValue !== null) {
            $config = Config::getConfig();
            $config->update(['id' => $config->getID(), self::FIELD => $this->originalValue]);
        }
        foreach ((new ConfigHistory())->find(['id' => ['>', $this->lastHistoryId]]) as $row) {
            (new ConfigHistory())->delete(['id' => $row['id']], true);
        }
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    private function runCommand(Command $command, array $input): CommandTester
    {
        $tester = new CommandTester($command);
        $tester->execute($input);

        return $tester;
    }

    /** @return array<string, mixed> */
    private function exportedBlueprint(): array
    {
        $tester = $this->runCommand(new BlueprintExportCommand(), ['--output' => $this->file]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $decoded = json_decode((string) file_get_contents($this->file), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function otherEnd(string $current): string
    {
        return $current === '19:00' ? '17:00' : '19:00';
    }

    public function testCommandsUseThePluginNamespaceRequiredByGlpi(): void
    {
        foreach ([new BlueprintExportCommand(), new BlueprintApplyCommand(), new AuditCommand()] as $command) {
            $this->assertMatchesRegularExpression('/^plugins:configurationglpiauto(:[^:]+)+$/', (string) $command->getName());
            $this->assertStringStartsWith(AbstractCgaCommand::PREFIX, (string) $command->getName());
        }
    }

    public function testExportWritesTheCurrentConfigurationAndRefusesToOverwrite(): void
    {
        $decoded = $this->exportedBlueprint();

        $this->assertSame(1, $decoded['format_version']);
        $this->assertSame(Config::getConfig()->fields[self::FIELD], $decoded['config'][self::FIELD]);
        $this->assertArrayNotHasKey('id', $decoded['config']);

        $this->assertSame(Command::FAILURE, $this->runCommand(new BlueprintExportCommand(), ['--output' => $this->file])->getStatusCode());
        $this->assertSame(Command::SUCCESS, $this->runCommand(new BlueprintExportCommand(), ['--output' => $this->file, '--force' => true])->getStatusCode());
    }

    public function testExportOfSelectedFieldsOnly(): void
    {
        $tester = $this->runCommand(new BlueprintExportCommand(), ['--fields' => self::FIELD]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $decoded = json_decode($tester->getDisplay(), true);
        $this->assertSame([self::FIELD], array_keys($decoded['config']));

        $this->assertSame(Command::INVALID, $this->runCommand(new BlueprintExportCommand(), ['--fields' => 'not_a_field'])->getStatusCode());
    }

    public function testApplySimulatesByDefaultAndWritesOnlyWithTheWriteOption(): void
    {
        $decoded = $this->exportedBlueprint();
        $current = (string) $decoded['config'][self::FIELD];
        $decoded['config'][self::FIELD] = $this->otherEnd($current);
        file_put_contents($this->file, json_encode($decoded));
        $input = ['file' => $this->file, '--fields' => self::FIELD, '--format' => 'json'];

        // Simulation : l'écart est listé, rien n'est écrit, aucune sauvegarde créée.
        $tester = $this->runCommand(new BlueprintApplyCommand(), $input);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $report = json_decode($tester->getDisplay(), true);
        $this->assertSame('dry-run', $report['mode']);
        $this->assertFalse($report['written']);
        $this->assertSame([self::FIELD], array_column($report['changes'], 'field'));
        $this->assertSame($current, (string) Config::getConfig()->fields[self::FIELD]);
        $this->assertSame([], (new ConfigHistory())->find(['id' => ['>', $this->lastHistoryId]]));

        // Écriture explicite : configuration modifiée, état précédent sauvegardé dans l'historique.
        $this->originalValue = $current;
        $tester = $this->runCommand(new BlueprintApplyCommand(), $input + ['--write' => true]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $report = json_decode($tester->getDisplay(), true);
        $this->assertSame('write', $report['mode']);
        $this->assertTrue($report['written']);
        $this->assertSame($this->otherEnd($current), (string) Config::getConfig()->fields[self::FIELD]);
        $this->assertCount(1, (new ConfigHistory())->find(['id' => ['>', $this->lastHistoryId]]));

        // Plus d'écart ensuite.
        $report = json_decode($this->runCommand(new BlueprintApplyCommand(), $input)->getDisplay(), true);
        $this->assertSame([], $report['changes']);
    }

    public function testApplyRejectsAFileThatIsNotABlueprint(): void
    {
        file_put_contents($this->file, json_encode(['config' => []]));
        $this->assertSame(Command::INVALID, $this->runCommand(new BlueprintApplyCommand(), ['file' => $this->file])->getStatusCode());

        file_put_contents($this->file, 'not json');
        $this->assertSame(Command::FAILURE, $this->runCommand(new BlueprintApplyCommand(), ['file' => $this->file])->getStatusCode());

        $this->assertSame(Command::FAILURE, $this->runCommand(new BlueprintApplyCommand(), ['file' => $this->file . '.missing'])->getStatusCode());
    }

    public function testAuditReportsEveryFindingAsJsonWithoutChangingAnything(): void
    {
        $before = Config::getConfig()->fields;
        $tester = $this->runCommand(new AuditCommand(), ['--format' => 'json']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $report = json_decode($tester->getDisplay(), true);
        $this->assertIsArray($report);
        $expected = array_map(static fn ($finding) => $finding->checkKey, AuditService::runAll());
        $this->assertSame($expected, array_column($report['findings'], 'check'));
        $this->assertSame(count($expected), array_sum($report['counts']));
        $this->assertSame($before, Config::getConfig()->fields);
    }

    public function testAuditFailOnSetsTheExitCode(): void
    {
        $findings = AuditService::runAll();
        $tester = $this->runCommand(new AuditCommand(), ['--format' => 'json', '--fail-on' => 'info']);
        $this->assertSame($findings === [] ? 0 : 1, $tester->getStatusCode());

        $this->assertSame(Command::INVALID, $this->runCommand(new AuditCommand(), ['--fail-on' => 'fatal'])->getStatusCode());
    }
}
