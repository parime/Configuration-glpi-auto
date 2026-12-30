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

use Entity;
use GlpiPlugin\Configurationglpiauto\Compat\Http;
use GlpiPlugin\Configurationglpiauto\HelpDesk\FreshdeskImporter;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskError;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskImporter;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskMessages;
use GlpiPlugin\Configurationglpiauto\HelpDesk\ZendeskImporter;
use GlpiPlugin\Configurationglpiauto\HelpDesk\ZnunyImporter;
use GlpiPlugin\Configurationglpiauto\Import\TicketImportPage;
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;
use GlpiPlugin\Configurationglpiauto\Tests\Support\FakeHelpDesk;
use ITILFollowup;
use ITILSolution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use QueuedNotification;
use Ticket;

require_once dirname(__DIR__) . '/Support/FakeHelpDesk.php';

/** Issue #575 : import des tickets de Zendesk, Freshdesk et Znuny. Données fictives, retirées à la fin. */
final class HelpDeskImporterTest extends TestCase
{
    private const SECRET = 'cle-' . 'fictive';

    private string $address;

    protected function setUp(): void
    {
        $this->address = 'https://phpunit' . random_int(10000, 99999) . '.exemple.invalid';
        \Session::changeActiveEntities(0, true);
    }

    protected function tearDown(): void
    {
        global $DB;

        foreach (HelpDeskImporter::TOOLS as $class) {
            $class::forgetPending();
            $class::forgetLast();
            $source = (new $class($this->address))->source();
            foreach ($DB->request(['FROM' => HelpDeskImporter::TABLE, 'WHERE' => ['source' => $source]]) as $row) {
                (new Ticket())->delete(['id' => $row['tickets_id']], true);
            }
            $DB->delete(HelpDeskImporter::TABLE, ['source' => $source]);
        }
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => Entity::getTable(), 'WHERE' => ['name' => 'Clinique des Lilas']]) as $row) {
            (new Entity())->delete(['id' => $row['id']], true);
        }
        \Session::changeActiveEntities(0, true);
    }

    /** @return array<string, mixed> */
    private function form(): array
    {
        return ['base_url' => $this->address, 'user' => 'lecture', 'password' => self::SECRET, 'token' => self::SECRET, 'entities_id' => '0'];
    }

    /** @return array<string, array{0: class-string<HelpDeskImporter>}> */
    public static function tools(): array
    {
        return array_map(static fn (string $class): array => [$class], HelpDeskImporter::TOOLS);
    }

    /** @param class-string<HelpDeskImporter> $class */
    #[DataProvider('tools')]
    public function testReadsThenImportsWithoutDuplicatesNorNotifications(string $class): void
    {
        global $CFG_GLPI;

        $form = $this->form();
        if ($class === ZendeskImporter::class) {
            $form['user'] = 'admin@example.test';
        }
        $this->assertNull($class::beginReading($form));
        $this->assertNotNull($class::reading());
        $result = $class::continueReading($form, new FakeHelpDesk(2, self::SECRET));
        $this->assertSame([true, null, false, 100], [$result['done'], $result['error'], $result['empty'], HelpDeskMessages::answer('Outil', $result)['percent']]);
        $this->assertNull($class::reading());
        $this->assertTrue($class::continueReading($form)['done'], 'Lecture finie : aucun autre appel.');
        $this->assertStringNotContainsString(self::SECRET, (string) file_get_contents((string) $class::pending()['file']));
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($_SESSION));

        $parsed = $class::loadPending();
        $this->assertNotNull($parsed);
        $issues = $parsed['issues'];
        $importer = new $class();
        $this->assertSame((new $class($this->address))->source(), $importer->source());
        $preview = $importer->preview($issues, 0);
        $statuses = $class::statusMap(array_keys($preview['summary']['statuses']), []);
        $this->assertContains(TicketMapping::STATUS_CLOSED, $class === ZendeskImporter::class ? [TicketMapping::STATUS_CLOSED] : $statuses);

        $organizations = $class::organizations($issues, [], 0);
        $this->assertSame(['Clinique des Lilas'], array_keys($organizations));
        $this->assertCount(1, TicketImportPage::organizationRows($organizations, true));
        $entities = $class::entityMap($organizations, [], [TicketMapping::projectKey('Clinique des Lilas') => '1'], 0)['map'];

        $notifications = $CFG_GLPI['use_notifications'] ?? 0;
        $CFG_GLPI['use_notifications'] = 1;
        $queued = countElementsInTable(QueuedNotification::getTable());
        $this->assertSame(2, $importer->import($issues, $statuses, [], 0, false, $entities)['created']);
        $this->assertSame($queued, countElementsInTable(QueuedNotification::getTable()), 'Aucune notification.');
        $CFG_GLPI['use_notifications'] = $notifications;

        $ticketsId = $importer->findTicket($issues[0]['key']);
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($ticketsId));
        $this->assertSame($issues[0]['created'], $ticket->fields['date']);
        $this->assertNotSame(0, (int) $ticket->fields['entities_id']);
        $followups = (new ITILFollowup())->find(['itemtype' => Ticket::class, 'items_id' => $ticketsId]);
        $this->assertCount(count($issues[0]['comments']), $followups);
        $private = array_filter($followups, static fn (array $followup): bool => (int) $followup['is_private'] === 1);
        $this->assertCount(1, $private);
        $this->assertStringContainsString('Note interne', reset($private)['content']);
        $solved = new Ticket();
        $solvedId = $importer->findTicket($issues[1]['key']);
        $this->assertTrue($solved->getFromDB($solvedId));
        $this->assertSame($issues[1]['resolved'], $solved->fields['solvedate']);
        $this->assertSame(0, countElementsInTable(ITILSolution::getTable(), ['itemtype' => Ticket::class, 'items_id' => $solvedId]), 'Aucune solution inventée.');

        $again = (new $class($this->address))->import($issues, $statuses, [], 0, false, $entities);
        $this->assertSame([0, 2], [$again['created'], $again['updated']]);
        $this->assertCount(count($followups), (new ITILFollowup())->find(['itemtype' => Ticket::class, 'items_id' => $ticketsId]));
    }

    /** GLPI a un compte interne nommé « Support » : une réponse signée ainsi ne lui est pas attribuée. */
    public function testASenderNamedSupportIsNotTheInternalAccount(): void
    {
        $importer = new ZnunyImporter($this->address);
        $comment = ['date' => '2026-02-10 10:00:00', 'author' => 'Support', 'author_email' => 'support@example.test', 'body' => 'Bonjour', 'private' => false];
        $importer->import([[
            'key' => '1', 'summary' => 'Demande', 'description' => 'Texte', 'type' => '', 'status' => 'open', 'priority' => '', 'project' => '',
            'category' => '', 'group' => '', 'reporter' => '', 'reporter_email' => '', 'assignee' => '', 'assignee_email' => '',
            'created' => '2026-02-10 09:00:00', 'resolved' => null, 'solution' => '', 'labels' => [], 'comments' => [$comment],
        ]], ['open' => TicketMapping::STATUS_ASSIGNED], [], 0);
        $followups = array_values((new ITILFollowup())->find(['itemtype' => Ticket::class, 'items_id' => $importer->findTicket('1')]));
        $this->assertCount(1, $followups);
        $this->assertSame(0, (int) $followups[0]['users_id']);
        $this->assertStringContainsString('Support', $followups[0]['content']);
    }

    public function testAReadingResumesAfterAPauseAndAnError(): void
    {
        $form = $this->form();
        $this->assertNull(FreshdeskImporter::beginReading($form));
        $server = new FakeHelpDesk(2, self::SECRET);
        $server->next = [FakeHelpDesk::response(429, [], ['retry-after' => '2'])];
        $result = FreshdeskImporter::continueReading($form, $server);
        $this->assertSame([false, 2, null], [$result['done'], $result['wait'], $result['error']]);
        $this->assertNotSame('', HelpDeskMessages::answer('Freshdesk', $result)['message']);
        sleep(2);

        $wrong = FreshdeskImporter::continueReading(['token' => 'autre'] + $form, $server);
        $this->assertSame('api_unauthorized', $wrong['error']?->getMessage());
        $this->assertNotSame('', HelpDeskMessages::answer('Freshdesk', $wrong)['error']);
        $this->assertSame('form_incomplete', FreshdeskImporter::continueReading(['token' => ''] + $form, $server)['error']?->getMessage());

        // Le même import ouvert dans un second onglet attend au lieu de lire en double.
        $handle = fopen((string) FreshdeskImporter::pending()['file'], 'r+');
        $this->assertIsResource($handle);
        flock($handle, LOCK_EX);
        $this->assertSame(5, FreshdeskImporter::continueReading($form, $server)['wait']);
        fclose($handle);

        $this->assertTrue(FreshdeskImporter::continueReading($form, $server)['done']);
        $this->assertCount(2, FreshdeskImporter::loadPending()['issues'] ?? []);
    }

    public function testRefusesAnIncompleteForm(): void
    {
        $form = $this->form();
        $refused = [
            'form_incomplete' => [
                ['base_url' => 'http://' . substr($this->address, 8)], ['base_url' => ''], ['password' => ''], ['entities_id' => '99999999'], ['base_url' => ['x']],
            ],
            'form_date' => [['opened_from' => '32/01/2026']],
        ];
        foreach ($refused as $code => $changes) {
            foreach ($changes as $change) {
                $this->assertSame($code, ZnunyImporter::beginReading($change + $form));
            }
        }
        $this->assertNull(ZnunyImporter::beginReading(['base_url' => 'http://' . substr($this->address, 8), 'allow_http' => '1'] + $form));
        ZnunyImporter::forgetPending();
        $this->assertSame('reading_lost', ZnunyImporter::continueReading($form)['error']?->getMessage());
    }

    public function testNothingFoundIsNotAnError(): void
    {
        $form = $this->form();
        ZnunyImporter::beginReading($form);
        $result = ZnunyImporter::continueReading($form, new FakeHelpDesk(0, self::SECRET));
        $this->assertSame([true, true, null], [$result['done'], $result['empty'], $result['error']]);
    }

    public function testEveryErrorHasItsMessage(): void
    {
        $codes = [
            'form_incomplete', 'form_date', 'reading_lost', 'api_unauthorized', 'api_forbidden', 'api_not_found', 'api_refused', 'api_unexpected',
            'api_unreachable', 'api_not_allowed', 'api_private_network', 'missing_key_or_summary', 'ticket_removed', 'list_forbidden', 'truncated', 'attachments_skipped',
        ];
        $texts = array_map(static fn (string $code): string => HelpDeskMessages::describe('Outil', $code), $codes);
        $this->assertSame($codes, array_keys(array_flip($codes)));
        $this->assertCount(count($codes), array_unique($texts));
        $this->assertSame([], array_intersect($codes, $texts));
        $this->assertStringEndsWith(' (HTTP 418)', HelpDeskMessages::describe('Outil', 'api_refused', 'HTTP 418'));
        $progress = HelpDeskMessages::progress(['total' => 8, 'queue' => [1, 2], 'tickets' => []]);
        $this->assertSame(75, $progress['percent']);
        $this->assertNull(HelpDeskMessages::progress(['total' => 0, 'queue' => [], 'tickets' => [1, 2]])['percent']);
    }

    public function testAddressRefusedByGlpiIsReportedBeforeAnyCall(): void
    {
        // @phpstan-ignore function.alreadyNarrowedType (toujours vrai en GLPI 11, faux en GLPI 12)
        if (!method_exists(\Toolbox::class, 'isUrlSafe')) {
            $this->markTestSkipped('GLPI 12 : liste GLPI_SERVERSIDE_URL_ALLOWLIST retirée du cœur.');
        }
        try {
            Http::readApi('ftp://allowlist.example.test/x', [], ['a' => 'b'], 5);
            $this->fail('Une adresse hors liste doit être refusée.');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(HelpDeskError::class, $e);
            $this->assertSame(Http::ERROR_URL_NOT_ALLOWED, $e->getCode());
        }
    }
}
