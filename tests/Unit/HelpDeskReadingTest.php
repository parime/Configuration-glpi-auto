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

use GlpiPlugin\Configurationglpiauto\Compat\Http;
use GlpiPlugin\Configurationglpiauto\HelpDesk\FreshdeskReader;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskApi;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskError;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskReader;
use GlpiPlugin\Configurationglpiauto\HelpDesk\HelpDeskReading;
use GlpiPlugin\Configurationglpiauto\HelpDesk\ZendeskReader;
use GlpiPlugin\Configurationglpiauto\HelpDesk\ZnunyReader;
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;
use GlpiPlugin\Configurationglpiauto\Tests\Support\FakeHelpDesk;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Support/FakeHelpDesk.php';

/** Issue #575 : lecture de Zendesk, Freshdesk et Znuny, sur de faux serveurs bâtis d'après leur documentation. */
final class HelpDeskReadingTest extends TestCase
{
    private const SECRET = 'cle-' . 'fictive';
    private const NO_DATES = ['opened_from' => '', 'opened_to' => '', 'updated_since' => ''];

    /** Heure simulée : les attentes ne ralentissent pas les tests. */
    private float $now = 1000.0;

    private string $timezone = '';

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    private function api(HelpDeskReader $reader, FakeHelpDesk $server, string $secret = self::SECRET): HelpDeskApi
    {
        $credentials = $reader->credentials(['token' => $secret, 'user' => $reader instanceof ZnunyReader ? 'lecture' : '', 'password' => $secret]);
        $this->assertNotNull($credentials);

        return new HelpDeskApi('https://outil.exemple.invalid', $credentials['headers'], $credentials['body'], $server);
    }

    /**
     * Lecture complète, chaque attente demandée étant respectée ; `$state` passe par du JSON comme entre
     * deux requêtes de GLPI.
     *
     * @param array<string, string> $dates
     * @return array{issues: list<array<string, mixed>>, errors: list<array{line: int, message: string, detail: string}>, statuses: array<string, int|string>}
     */
    private function readAll(HelpDeskReader $reader, FakeHelpDesk $server, array $dates = self::NO_DATES): array
    {
        $state = $reader->begin($dates);
        for ($call = 0; $call < 200 && $state['phase'] !== 'done'; $call++) {
            $progress = HelpDeskReading::advance($reader, $this->api($reader, $server), $state, function (): float {
                return $this->now += 0.01;
            });
            $this->assertNull($progress['error'], (string) $progress['error']?->getMessage());
            $state = json_decode((string) json_encode($progress['state']), true);
            $this->now += $progress['wait'];
        }
        $this->assertSame('done', $state['phase']);

        return $reader->finish($state);
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    /** @return array<string, array{0: HelpDeskReader}> */
    public static function readers(): array
    {
        return ['Zendesk' => [new ZendeskReader()], 'Freshdesk' => [new FreshdeskReader()], 'Znuny' => [new ZnunyReader()]];
    }

    #[DataProvider('readers')]
    public function testReadsTicketsWithTheirHistory(HelpDeskReader $reader): void
    {
        $server = new FakeHelpDesk(3, self::SECRET);
        $read = $this->readAll($reader, $server);
        $this->assertCount(3, $read['issues']);
        [$first, $second, $third] = $read['issues'];

        $this->assertSame('Imprimante en panne', $first['summary']);
        $this->assertSame('Bonjour 1', $first['description']);
        $this->assertSame(['Camille Martin', 'camille@example.test'], [$first['reporter'], $first['reporter_email']]);
        $this->assertSame('Clinique des Lilas', $first['project']);
        $this->assertStringContainsString('Support', $first['group']);
        $this->assertSame(TicketMapping::TYPE_INCIDENT, TicketMapping::defaultType($first['type']));
        // Heures UTC de l'outil ramenées à celles de GLPI.
        $this->assertStringEndsWith(' 11:00:00', (string) $first['created']);
        $this->assertNull($first['resolved']);
        $this->assertSame('2026-02-15 09:30:00', $second['resolved']);
        $this->assertContains(TicketMapping::STATUS_WAITING, $read['statuses']);

        $internal = array_values(array_filter($first['comments'], static fn (array $comment): bool => $comment['body'] === 'Note interne'));
        $this->assertCount(1, $internal);
        $this->assertTrue($internal[0]['private'], 'Une note interne ne devient jamais publique.');
        $this->assertArrayNotHasKey('author_id', $internal[0]);
        $this->assertNotContains('Bonjour 1', array_column($first['comments'], 'body'), 'Le premier message n\'est pas repris deux fois.');
        foreach ($server->requests as $request) {
            $this->assertStringNotContainsString(self::SECRET, $request);
        }
    }

    public function testZendeskPagesPeopleAndPrivateTickets(): void
    {
        $server = new FakeHelpDesk(3, self::SECRET);
        $server->headers = ['x-rate-limit' => '200', 'x-rate-limit-remaining' => '150'];
        $read = $this->readAll(new ZendeskReader(), $server);
        [$first, , $third] = $read['issues'];
        $this->assertSame(['Je regarde.', 'Note interne', 'Merci !'], array_column($first['comments'], 'body'));
        $this->assertSame(['Dominique Petit', 'Alix Moreau', 'Camille Martin'], array_column($first['comments'], 'author'));
        // Ticket d'un seul commentaire, interne : jamais dans la description, que le demandeur lit.
        $this->assertSame('', $third['description']);
        $this->assertSame([['Bonjour 3', true]], array_map(static fn (array $c): array => [$c['body'], $c['private']], $third['comments']));
        $this->assertSame(['vip'], $third['labels']);
        $this->assertSame([['line' => 0, 'message' => 'attachments_skipped', 'detail' => '2']], $read['errors']);
        $this->assertCount(5, $server->requests, 'Aucune requête pour la conversation déjà complète.');
        $this->assertSame(TicketMapping::STATUS_ASSIGNED, $read['statuses']['open']);
    }

    public function testZendeskRespectsTheExportLimitAndDates(): void
    {
        $server = new FakeHelpDesk(1200, self::SECRET);
        $start = $this->now;
        $read = $this->readAll(new ZendeskReader(), $server, ['opened_from' => '2026-02-01', 'opened_to' => '2026-02-02', 'updated_since' => '']);
        $exports = array_values(array_filter($server->requests, static fn (string $request): bool => str_contains($request, '/incremental/')));
        $this->assertCount(3, $exports);
        $this->assertStringContainsString('"start_time":"' . strtotime('2026-02-01 00:00:00') . '"', $exports[0]);
        $this->assertStringContainsString('"cursor"', $exports[1]);
        $this->assertGreaterThanOrEqual(13.0, $this->now - $start, 'Moins de 10 exports par minute.');
        $days = array_map(static fn (array $issue): string => substr($issue['created'], 0, 10), $read['issues']);
        $this->assertSame(['2026-02-01', '2026-02-02'], array_values(array_unique(self::sorted($days))));
    }

    public function testFreshdeskStatusesListsAndUnknownAuthors(): void
    {
        $server = new FakeHelpDesk(250, self::SECRET);
        $server->next = [];
        $read = $this->readAll(new FreshdeskReader(), $server);
        $this->assertCount(250, $read['issues']);
        $this->assertSame(['Waiting on Customer' => TicketMapping::STATUS_WAITING, 'Closed' => TicketMapping::STATUS_CLOSED, 'Open' => TicketMapping::STATUS_ASSIGNED], $read['statuses']);
        $this->assertSame('2026-02-18 09:30:00', $read['issues'][1]['closed']);
        $this->assertSame(['Dominique Petit', 'Dominique Petit', 'alix@example.test'], array_column($read['issues'][0]['comments'], 'author'));
        $this->assertSame([], $read['errors']);
        $this->assertStringContainsString('"updated_since":"1999-12-31T23:00:00Z"', $server->requests[4]);
    }

    public function testFreshdeskContinuesWithoutAForbiddenList(): void
    {
        $server = new FakeHelpDesk(2, self::SECRET);
        $server->next = [FakeHelpDesk::response(403, ['code' => 'access_denied'])];
        $read = $this->readAll(new FreshdeskReader(), $server);
        $this->assertSame([['line' => 0, 'message' => 'list_forbidden', 'detail' => '/api/v2/ticket_fields']], $read['errors']);
        $this->assertSame('6', $read['issues'][0]['status'], 'Statut ajouté par le compte, sans son nom.');
        $this->assertSame('Closed', $read['issues'][1]['status']);
    }

    public function testZnunyReadsInGroupsAndKeepsInternalFirstArticlePrivate(): void
    {
        $server = new FakeHelpDesk(45, self::SECRET);
        $read = $this->readAll(new ZnunyReader(), $server, ['opened_from' => '2026-01-01', 'opened_to' => '2026-12-31', 'updated_since' => '2026-01-02']);
        $this->assertCount(45, $read['issues']);
        $this->assertCount(4, $server->requests);
        $this->assertStringContainsString('"TicketCreateTimeNewerDate":"2026-01-01 00:00:00","TicketCreateTimeOlderDate":"2026-12-31 23:59:59"', $server->requests[0]);
        $this->assertStringStartsWith('POST /nph-genericinterface.pl/Webservice/GLPI-Import/TicketSearch', $server->requests[0]);
        [$first, $second, $third] = $read['issues'];
        $this->assertSame(['dominique', '', 'Support > Niveau 1', 'Impression > Couleur'], [$first['assignee'], $second['assignee'], $first['group'], $first['category']]);
        $this->assertSame(['', true, 'Ouvert en interne'], [$third['description'], $third['comments'][0]['private'], $third['comments'][0]['body']]);
        $this->assertSame(['camille', ''], [$third['reporter'], $third['reporter_email']]);
        $this->assertSame(TicketMapping::STATUS_CLOSED, $read['statuses']['closed successful']);

        $this->assertSame([], $this->readAll(new ZnunyReader(), new FakeHelpDesk(0, self::SECRET))['issues']);
    }

    public function testZnunySkipsOnlyTheTicketRemovedDuringTheReading(): void
    {
        $server = new FakeHelpDesk(45, self::SECRET);
        $server->removed = [22];
        $read = $this->readAll(new ZnunyReader(), $server);
        $this->assertCount(44, $read['issues']);
        $this->assertSame([['line' => 0, 'message' => 'ticket_removed', 'detail' => '22']], $read['errors']);
        $this->assertCount(24, $server->requests, 'Une recherche, trois groupes dont un refusé, puis vingt tickets un par un.');
    }

    public function testWaitsAsLongAsTheVendorAsks(): void
    {
        $reader = new ZendeskReader();
        $server = new FakeHelpDesk(3, self::SECRET);
        $server->next = [FakeHelpDesk::response(429, [], ['retry-after' => '34'])];
        $clock = fn (): float => $this->now;
        $progress = HelpDeskReading::advance($reader, $this->api($reader, $server), $reader->begin(self::NO_DATES), $clock);
        $this->assertSame([34, null, 1], [$progress['wait'], $progress['error'], count($server->requests)]);
        $this->now += 20;
        $progress = HelpDeskReading::advance($reader, $this->api($reader, $server), $progress['state'], $clock);
        $this->assertSame([14, 1], [$progress['wait'], count($server->requests)], 'Aucune requête avant la fin de l\'attente.');
        $this->now += 14;
        // Presque plus de requêtes permises : pause jusqu'à la remise à zéro annoncée.
        $server->headers = ['x-rate-limit' => '200', 'x-rate-limit-remaining' => '12', 'ratelimit-reset' => '41'];
        $progress = HelpDeskReading::advance($reader, $this->api($reader, $server), $progress['state'], $clock);
        $this->assertSame([41, 'comments', 2], [$progress['wait'], $progress['state']['phase'], count($server->requests)]);
    }

    public function testStopsAfterItsTimeBudget(): void
    {
        $reader = new FreshdeskReader();
        $server = new FakeHelpDesk(50, self::SECRET);
        $progress = HelpDeskReading::advance($reader, $this->api($reader, $server), $reader->begin(self::NO_DATES), fn (): float => $this->now += 1.5);
        $this->assertSame([0, null], [$progress['wait'], $progress['error']]);
        $this->assertNotSame('done', $progress['state']['phase']);
        $this->assertLessThan(7, count($server->requests));
    }

    public function testRetriesAnOutageThenReportsItAndCanResume(): void
    {
        $reader = new ZendeskReader();
        $server = new FakeHelpDesk(3, self::SECRET);
        $server->next = [FakeHelpDesk::response(502, []), FakeHelpDesk::response(500, []), FakeHelpDesk::response(503, [], ['retry-after' => '120'])];
        $state = $reader->begin(self::NO_DATES);
        $clock = fn (): float => $this->now;
        $waits = [];
        do {
            $progress = HelpDeskReading::advance($reader, $this->api($reader, $server), $state, $clock);
            $state = $progress['state'];
            $waits[] = $progress['wait'];
            $this->now += $progress['wait'];
        } while ($progress['error'] === null);
        $this->assertSame([10, 10, 0], $waits);
        $this->assertSame(['api_unreachable', 'HTTP 503'], [$progress['error']->getMessage(), $progress['error']->detail]);
        $this->assertSame(125, $state['per_page'], 'Pages plus petites après une requête trop longue.');
        $progress = HelpDeskReading::advance($reader, $this->api($reader, $server), $state, $clock);
        $this->assertSame('done', $progress['state']['phase']);
    }

    public function testDropsATicketDeletedDuringTheReading(): void
    {
        $reader = new ZendeskReader();
        $server = new FakeHelpDesk(3, self::SECRET);
        $state = $reader->begin(self::NO_DATES);
        $reader->step($state, $this->api($reader, $server));
        $server->next = [FakeHelpDesk::response(404, [])];
        $reader->step($state, $this->api($reader, $server));
        $this->assertSame([2, 3], array_keys($state['tickets']));
        $this->assertSame('ticket_removed', $state['notes'][0]['message']);
    }

    public function testLeavesTicketsWithoutConversationWhenTheVolumeIsReached(): void
    {
        $reader = new FreshdeskReader();
        $server = new FakeHelpDesk(3, self::SECRET);
        $state = $reader->begin(self::NO_DATES);
        while (count($state['queue']) !== 2) {
            $reader->step($state, $this->api($reader, $server));
        }
        $state['bytes'] = HelpDeskReader::MAX_BYTES;
        $reader->step($state, $this->api($reader, $server));
        $read = $reader->finish($state);
        $this->assertCount(1, $read['issues']);
        $this->assertSame('truncated', $read['errors'][0]['message']);
    }

    /** @return array<string, array{0: array{status: int, body: string, headers: array<string, string>}, 1: string}> */
    public static function refusals(): array
    {
        return [
            'identifiants' => [FakeHelpDesk::response(401, []), 'api_unauthorized'],
            'droits'       => [FakeHelpDesk::response(403, []), 'api_forbidden'],
            'adresse'      => [FakeHelpDesk::response(404, []), 'api_not_found'],
            'redirection'  => [FakeHelpDesk::response(302, [], ['location' => 'https://ailleurs.exemple.invalid']), 'api_not_found'],
            'demande'      => [FakeHelpDesk::response(422, []), 'api_refused'],
            'page web'     => [['status' => 200, 'body' => '<html></html>', 'headers' => []], 'api_unexpected'],
            'autre API'    => [FakeHelpDesk::response(200, ['autre' => 1]), 'api_unexpected'],
        ];
    }

    /** @param array{status: int, body: string, headers: array<string, string>} $response */
    #[DataProvider('refusals')]
    public function testRefusalsStopTheReading(array $response, string $code): void
    {
        foreach ([new ZendeskReader(), new ZnunyReader()] as $reader) {
            $server = new FakeHelpDesk(1, self::SECRET);
            $server->next = [$response];
            $state = $reader->begin(self::NO_DATES);
            if ($reader instanceof ZnunyReader) {
                $state = ['phase' => 'comments', 'queue' => [1], 'total' => 1] + $state;
            }
            $error = HelpDeskReading::advance($reader, $this->api($reader, $server), $state, fn (): float => $this->now)['error'];
            $this->assertInstanceOf(HelpDeskError::class, $error);
            $this->assertSame($code, $error->getMessage());
        }
    }

    public function testZnunyRefusalsComeWithStatus200(): void
    {
        $reader = new ZnunyReader();
        $error = HelpDeskReading::advance($reader, $this->api($reader, new FakeHelpDesk(1, self::SECRET), 'autre'), $reader->begin(self::NO_DATES))['error'];
        $this->assertSame(['api_unauthorized', 'TicketSearch.AuthFail'], [$error?->getMessage(), $error?->detail]);
    }

    public function testNetworkErrorsNeverShowTheSecret(): void
    {
        $failures = [
            'api_not_allowed'     => new \RuntimeException('Adresse refusée', Http::ERROR_URL_NOT_ALLOWED),
            'api_private_network' => new \RuntimeException('IP "10.0.0.1" is blocked for "https://10.0.0.1"'),
            'api_unreachable'     => new \RuntimeException('Connexion refusée ' . self::SECRET),
        ];
        foreach ($failures as $code => $failure) {
            $api = new HelpDeskApi('https://outil.exemple.invalid', [], [], static fn (): array => throw $failure);
            try {
                $api->get('/x');
                $this->fail('Une erreur était attendue.');
            } catch (HelpDeskError $e) {
                $this->assertSame($code, $e->getMessage());
                $this->assertStringNotContainsString(self::SECRET, $e->detail);
            }
        }
    }

    public function testCredentialsAndAddresses(): void
    {
        $zendesk = new ZendeskReader();
        $this->assertNull($zendesk->credentials(['user' => 'admin@example.test']));
        $this->assertSame('Bearer ' . self::SECRET, $zendesk->credentials(['token' => self::SECRET])['headers']['Authorization'] ?? '');
        $this->assertSame(
            'Basic ' . base64_encode('admin@example.test/token:' . self::SECRET),
            $zendesk->credentials(['user' => 'admin@example.test', 'token' => self::SECRET])['headers']['Authorization'] ?? ''
        );
        $this->assertNull((new FreshdeskReader())->credentials(['token' => ' ']));
        $this->assertNull((new ZnunyReader())->credentials(['user' => 'lecture', 'password' => '']));
        $this->assertSame('https://a.example.test', $zendesk->trimAddress('https://a.example.test/agent/dashboard'));
        $this->assertSame('https://b.example.test', (new FreshdeskReader())->trimAddress(' https://b.example.test/a/tickets/filters/all_tickets'));
        $this->assertSame('https://c.example.test/znuny', (new ZnunyReader())->trimAddress('https://c.example.test/znuny/index.pl'));
        $this->assertSame(['Zendesk', 'Freshdesk', 'Znuny'], array_map(static fn (array $row): string => $row[0]->name(), array_values(self::readers())));
    }
}
