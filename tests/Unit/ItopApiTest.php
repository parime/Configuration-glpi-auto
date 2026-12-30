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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Compat\Http;
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;
use GlpiPlugin\Configurationglpiauto\Itop\ItopApiClient;
use GlpiPlugin\Configurationglpiauto\Itop\ItopMapper;
use GlpiPlugin\Configurationglpiauto\Itop\ItopQuery;
use PHPUnit\Framework\TestCase;

/**
 * Issue #617 : lecture d'iTop sans réseau (transport injecté). Réponses au format de la documentation de
 * Combodo (https://www.itophub.io/wiki/page?id=latest:advancedtopics:rest_json) ; messages d'erreur
 * relevés sur un iTop 3.2.2 de test. Données fictives.
 */
final class ItopApiTest extends TestCase
{
    /** @var list<array<string, mixed>> requêtes reçues par le faux iTop */
    private array $queries = [];

    /** @var list<array{url: string, fields: array<string, string>}> */
    private array $posts = [];

    /** @param array<string, mixed> $fields */
    private static function ticket(string $class, string $id, string $ref, array $fields = []): array
    {
        return ['code' => 0, 'message' => '', 'class' => $class, 'key' => $id, 'fields' => $fields + [
            'ref' => $ref, 'title' => 'Demande ' . $ref, 'description' => '<p>Texte</p>', 'status' => 'new', 'priority' => '3',
            'org_name' => 'Clinique des Tilleuls', 'caller_id' => '44', 'caller_id_friendlyname' => 'Camille Durand',
            'agent_id' => '0', 'agent_id_friendlyname' => '', 'team_name' => '', 'service_name' => '',
            'servicesubcategory_name' => '', 'start_date' => '2026-03-02 09:15:00', 'resolution_date' => '', 'close_date' => '',
            'solution' => '', 'public_log' => ['entries' => []], 'private_log' => ['entries' => []],
        ]];
    }

    /** @param list<array<string, mixed>> $objects */
    private static function answer(array $objects, ?int $found = null): string
    {
        $keyed = [];
        foreach ($objects as $object) {
            $keyed[$object['class'] . '::' . $object['key']] = $object;
        }

        return (string) json_encode(['objects' => $keyed ?: null, 'code' => 0, 'message' => 'Found: ' . ($found ?? count($objects))]);
    }

    private static function refusal(int $code, string $message): string
    {
        return (string) json_encode(['code' => $code, 'message' => $message]);
    }

    /** @param callable(array<string, mixed>): string $itop */
    private function client(callable $itop): ItopApiClient
    {
        return new ItopApiClient(
            'https://itop.exemple.invalid',
            (array) ItopApiClient::credentials('lecture', 'mot-' . 'factice', ''),
            function (string $url, array $fields, array $headers) use ($itop): string {
                $query = json_decode($fields['json_data'], true);
                $this->queries[] = $query;
                $this->posts[] = ['url' => $url, 'fields' => $fields];

                return $itop($query);
            }
        );
    }

    public function testReadsTicketsLogsAndPeopleWithReadOnlyRequests(): void
    {
        $log = static fn (string $date, string $userId, string $name, string $text): array
            => ['date' => $date, 'user_login' => $name, 'user_id' => $userId, 'message' => $text, 'message_html' => '<p>' . $text . '</p>'];
        $fetched = $this->client(static fn (array $query): string => match (true) {
            $query['class'] === 'UserRequest' => self::answer([self::ticket('UserRequest', '1', 'R-000001', [
                'description' => "<p>Bonjour,<br />Accès Qualité &amp; Achats.</p>\n<ul>\n<li>depuis lundi</li><li>erreur &quot;refusé&quot;</li></ul>",
                'priority' => '1', 'status' => 'resolved', 'agent_id' => '46', 'agent_id_friendlyname' => 'Alex Martin',
                'service_name' => 'Réseau', 'servicesubcategory_name' => 'Partages', 'team_name' => 'Support fictif',
                'resolution_date' => '2026-03-03 16:40:00', 'solution' => '<p>Droits rétablis.</p>', 'request_type' => 'incident',
                'public_log' => ['entries' => [$log('2026-03-02 10:00:00', '5', 'Alex Martin', 'Je regarde.'), $log('2026-03-02 12:00:00', '5', 'Alex Martin', 'Rétabli.')]],
                'private_log' => ['entries' => [$log('2026-03-02 11:00:00', '1', 'Sans adresse', 'Groupe <G_QUALITE> manquant'), ['date' => 'x', 'message' => '', 'message_html' => ''], 'illisible']],
            ])]),
            $query['class'] === 'Incident' => self::answer([self::ticket('Incident', '2', 'I-000002', ['close_date' => '2026-03-05 08:00:00'])]),
            str_contains($query['key'], 'JOIN User') => self::answer([['class' => 'Person', 'key' => '46', 'fields' => ['friendlyname' => 'Alex Martin', 'email' => 'alex@exemple.invalid']]]),
            default => self::answer([['class' => 'Person', 'key' => '44', 'fields' => ['friendlyname' => 'Camille Durand', 'email' => 'camille@exemple.invalid']]]),
        })->fetch([], false);

        $this->assertSame([], $fetched['errors']);
        $this->assertFalse($fetched['truncated']);
        [$request, $incident] = $fetched['issues'];
        $this->assertSame('R-000001', $request['key']);
        $this->assertSame("Bonjour,\nAccès Qualité & Achats.\n\n- depuis lundi\n- erreur \"refusé\"", $request['description']);
        $this->assertSame(['critical', 'incident', 'Réseau > Partages', 'Support fictif'], [$request['priority'], $request['type'], $request['category'], $request['group']]);
        $this->assertSame(['camille@exemple.invalid', 'alex@exemple.invalid'], [$request['reporter_email'], $request['assignee_email']]);
        $this->assertSame(['2026-03-02 09:15:00', '2026-03-03 16:40:00', 'Droits rétablis.'], [$request['created'], $request['resolved'], $request['solution']]);
        // Journaux public et privé dans l'ordre du temps, le privé marqué comme tel.
        $this->assertSame([false, true, false], array_column($request['comments'], 'private'));
        $this->assertSame('Groupe <G_QUALITE> manquant', $request['comments'][1]['body']);
        $this->assertSame(['alex@exemple.invalid', ''], [$request['comments'][0]['author_email'], $request['comments'][1]['author_email']]);
        $this->assertSame(['incident', 'medium', '2026-03-05 08:00:00', '2026-03-05 08:00:00'], [$incident['type'], $incident['priority'], $incident['resolved'], $incident['closed']]);

        foreach ($this->queries as $query) {
            $this->assertSame('core/get', $query['operation'], 'Lecture seule.');
        }
        foreach ($this->posts as $post) {
            $this->assertSame('https://itop.exemple.invalid/webservices/rest.php', $post['url'], 'Identifiants hors de l\'adresse.');
            $this->assertSame(['1.4', 'lecture'], [$post['fields']['version'], $post['fields']['auth_user']]);
        }
        $this->assertStringContainsString('p.id WHERE u.id IN (5,1)', $this->queries[3]['key']);
    }

    public function testReadsEveryPageOnceAndReportsWhatIsMissing(): void
    {
        $tickets = array_map(static fn (int $i): array => self::ticket('UserRequest', (string) $i, sprintf('R-%06d', $i), ['caller_id' => '0']), range(1, 150));
        $itop = static fn (int $found): callable => static fn (array $query): string => $query['class'] === 'UserRequest'
            ? self::answer(array_slice($tickets, 100 * ($query['page'] - 1), $query['limit']), $found)
            : self::refusal(100, "Error: class: 'Incident' is not a valid class'");

        $fetched = $this->client($itop(150))->fetch([], false);
        $this->assertCount(150, $fetched['issues']);
        $this->assertSame([], $fetched['errors'], 'La classe Incident n\'existe pas dans tous les iTop.');
        $this->assertCount(3, $this->queries, 'Aucun contact à lire.');

        $fetched = $this->client($itop(151))->fetch([], false);
        $this->assertSame(['api_incomplete'], array_column($fetched['errors'], 'message'));
    }

    public function testStopsAtTheTicketLimit(): void
    {
        $fetched = $this->client(static fn (array $query): string => self::answer(array_map(
            static fn (int $i): array => self::ticket($query['class'], (string) $i, 'R-' . $i, ['caller_id' => '0']),
            range(100 * $query['page'], 100 * $query['page'] + 99)
        ), 9000))->fetch([], false);

        $this->assertTrue($fetched['truncated']);
        $this->assertCount(ItopApiClient::MAX_TICKETS, $fetched['issues']);
        $this->assertNotContains('Incident', array_column($this->queries, 'class'));
    }

    public function testUnknownFieldIsSkippedAndUnreadableContactsAreReported(): void
    {
        $fetched = $this->client(static fn (array $query): string => match (true) {
            $query['class'] === 'Person' => self::refusal(1, 'The current user does not have enough permissions for reading data of class Person'),
            str_contains($query['output_fields'], ',solution') => self::refusal(100, "Error: output_fields: invalid attribute code 'solution'"),
            $query['class'] === 'UserRequest' => self::answer([self::ticket('UserRequest', '1', 'R-1'), self::ticket('UserRequest', '2', ''), self::ticket('UserRequest', '3', 'R-1')]),
            default => self::answer([]),
        })->fetch([], false);

        $this->assertCount(1, $fetched['issues'], 'Référence vide ou répétée écartée.');
        $this->assertSame('', $fetched['issues'][0]['reporter_email']);
        $this->assertSame(
            ['api_unknown_field', 'api_unknown_field', 'contacts_unreadable', 'missing_key_or_summary'],
            array_column($fetched['errors'], 'message')
        );
        $this->assertSame('UserRequest.solution', $fetched['errors'][0]['detail']);
    }

    public function testRefusalsAreReadableAndNeverShowTheCredentials(): void
    {
        $first = fn (callable $itop): array => $this->client($itop)->fetch([], false)['errors'][0];
        $throws = static fn (string $message, int $code = 0): callable => static fn (): string => throw new \RuntimeException($message, $code);

        $this->assertSame('api_unauthorized', $first(static fn (): string => self::refusal(1, 'Error: Invalid login'))['message']);
        $this->assertSame('api_version', $first(static fn (): string => self::refusal(10, "Error: There is no service available for version '1.4'"))['message']);
        $refused = $first(static fn (): string => self::refusal(100, 'Error: lecture / mot-' . 'factice'));
        $this->assertSame('api_refused', $refused['message']);
        $this->assertSame('UserRequest : Error: *** / ***', $refused['detail']);
        $this->assertSame('api_unknown_class', $first(static fn (): string => self::refusal(100, "class: 'X' is not a valid class'"))['message']);
        $this->assertSame('api_unexpected', $first(static fn (): string => '<html>Accueil</html>')['message']);
        $this->assertSame('api_unauthorized', $first($throws('HTTP 401'))['message']);
        $this->assertSame('api_not_found', $first($throws('HTTP 302'))['message']);
        $this->assertSame('api_private_network', $first($throws('IP "10.0.0.1" is blocked for "https://itop"'))['message']);
        $this->assertSame('api_unreachable', $first($throws('cURL error 7'))['message']);
        $this->assertSame('api_not_allowed', $first($throws('Adresse refusée', Http::ERROR_URL_NOT_ALLOWED))['message']);
    }

    public function testReadsConfigurationItemsOnlyWhenAsked(): void
    {
        $ci = static fn (string $class, array $fields): string => self::answer([['class' => $class, 'key' => '7', 'fields' => $fields]]);
        $device = ['name' => 'PC-01', 'organization_name' => 'Atelier', 'status' => 'production', 'serialnumber' => 'SN-1', 'asset_number' => 'INV-1',
            'brand_name' => 'Marque', 'model_name' => 'M1', 'location_name' => 'Lyon', 'purchase_date' => '2025-02-03', 'end_of_warranty' => '2028-02-03', 'description' => 'Accueil', 'type' => 'laptop'];
        $itop = static fn (array $query): string => match ($query['class']) {
            'PC'       => $ci('PC', $device),
            'Server'   => $ci('Server', ['name' => 'SRV', 'purchase_date' => '2025-02-03', 'end_of_warranty' => '2024-01-01'] + array_diff_key($device, ['type' => 1])),
            'Software' => $ci('Software', ['name' => 'Suite', 'vendor' => 'Éditeur', 'version' => '4.2']),
            default    => self::answer([]),
        };
        $this->assertSame([], $this->client($itop)->fetch([], false)['assets']);
        $fetched = $this->client($itop)->fetch([], true);

        [$server, $pc] = $fetched['assets'];
        $this->assertSame(['Server', ''], [$server['cells']['category'], $server['cells']['warranty']]);
        $this->assertSame('Atelier', $pc['organization']);
        $this->assertSame(['Laptop', '36', "Accueil\niTop : PC::7 (production)"], [$pc['cells']['category'], $pc['cells']['warranty'], $pc['cells']['comment']]);
        $this->assertSame([['name' => 'Suite', 'vendor' => 'Éditeur', 'version' => '4.2']], $fetched['software']);

        $truncated = $this->client(static fn (array $query): string => match ($query['class']) {
            'PC'     => self::refusal(100, "class: 'PC' is not a valid class'"),
            'Server' => self::answer(array_map(static fn (int $i): array => ['class' => 'Server', 'key' => (string) $i, 'fields' => $device], range(100 * $query['page'], 100 * $query['page'] + 99)), 5000),
            default  => self::answer([]),
        })->fetch([], true);
        $this->assertCount(ItopApiClient::MAX_ASSETS, $truncated['assets']);
        $this->assertSame(['api_assets_truncated', 'api_unknown_class'], array_column($truncated['errors'], 'message'));
    }

    public function testQueriesOnlyContainCheckedDatesAndNumbers(): void
    {
        $dates = ItopQuery::dates(['opened_from' => '2026-01-01', 'opened_to' => ' 2026-06-30 ', 'updated_since' => '']);
        $this->assertNotNull($dates);
        $this->assertSame(
            "SELECT Incident WHERE start_date >= '2026-01-01 00:00:00' AND start_date <= '2026-06-30 23:59:59'",
            ItopQuery::tickets('Incident', $dates)
        );
        $this->assertSame('SELECT Incident', ItopQuery::tickets('Incident', []));
        foreach (['2026-02-31', "2026-01-01' OR 1=1", '01/02/2026'] as $wrong) {
            $this->assertNull(ItopQuery::dates(['updated_since' => $wrong]));
        }
        $this->assertSame('SELECT Person WHERE id IN (1,2)', ItopQuery::persons([1, 2]));
    }

    public function testCredentialsAndProposedStatuses(): void
    {
        $this->assertSame(['auth_token' => 'jeton'], ItopApiClient::credentials('a', 'b', 'jeton'));
        $this->assertNull(ItopApiClient::credentials('a', '', ''));
        $this->assertSame(TicketMapping::STATUS_WAITING, ItopMapper::defaultStatus('waiting_for_approval'));
        $this->assertSame(TicketMapping::STATUS_NOT_RETAINED, ItopMapper::defaultStatus('rejected'));
        $this->assertSame(TicketMapping::STATUS_CLOSED, ItopMapper::defaultStatus('closed'));
        $this->assertSame(TicketMapping::defaultStatus('Archivé'), ItopMapper::defaultStatus('Archivé'));
        $this->assertSame('texte simple', ItopMapper::htmlToText(' texte simple '));
    }
}
