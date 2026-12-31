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

namespace GlpiPlugin\Configurationglpiauto\HelpDesk;

use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;
use GlpiPlugin\Configurationglpiauto\Itop\ItopMapper;
use GlpiPlugin\Configurationglpiauto\Jira\JiraApiMapper;

/**
 * Issue #575 : lecture de Znuny (ou d'OTRS 6, dont il est issu) par le connecteur REST de son interface
 * générique. Le service web fourni (data/znuny/GLPI-Import.yml) ne déclare que deux opérations de
 * lecture, TicketSearch et TicketGet, en POST : l'identifiant et le mot de passe restent hors de l'adresse.
 *
 * Documentation officielle (paramètres et réponses décrits en tête de chaque opération) :
 * - https://github.com/znuny/Znuny/blob/rel-7_5_2/Kernel/GenericInterface/Operation/Ticket/TicketSearch.pm
 * - https://github.com/znuny/Znuny/blob/rel-7_5_2/Kernel/GenericInterface/Operation/Ticket/TicketGet.pm
 * - refus (`Error`, `ErrorCode`) : Kernel/GenericInterface/Operation/Common.pm
 * - exemple de service web : var/webservices/examples/GenericTicketConnectorREST.yml
 */
final class ZnunyReader extends HelpDeskReader
{
    /** Nom du service web : celui du fichier importé dans Znuny. */
    public const WEB_SERVICE = 'GLPI-Import';

    private const PATH = '/nph-genericinterface.pl/Webservice/' . self::WEB_SERVICE;
    private const TICKETS_PER_REQUEST = 20;

    /** Compte créé à l'installation, propriétaire par défaut des tickets que personne n'a pris. */
    private const DEFAULT_OWNER = 1;

    /** Type d'état (`StateType`), fixe, alors que le nom de l'état se renomme. */
    private const STATE_TYPES = [
        'new'              => TicketMapping::STATUS_NEW,
        'open'             => TicketMapping::STATUS_ASSIGNED,
        'pending reminder' => TicketMapping::STATUS_WAITING,
        'pending auto'     => TicketMapping::STATUS_WAITING,
        'closed'           => TicketMapping::STATUS_CLOSED,
        'merged'           => TicketMapping::STATUS_CLOSED,
        'removed'          => TicketMapping::STATUS_CLOSED,
    ];

    public function name(): string
    {
        return 'Znuny';
    }

    public function credentials(array $posted): ?array
    {
        $user = self::text($posted, 'user');
        $password = is_string($posted['password'] ?? null) ? $posted['password'] : '';

        return $user === '' || $password === '' ? null : ['headers' => [], 'body' => ['UserLogin' => $user, 'Password' => $password]];
    }

    protected function pagePattern(): string
    {
        return '#/[a-z-]+\.pl(/.*)?$#';
    }

    protected function firstPhase(): string
    {
        return 'search';
    }

    public function begin(array $dates): array
    {
        return ['alone' => 0] + parent::begin($dates);
    }

    public function step(array &$state, HelpDeskApi $api): void
    {
        match ($state['phase']) {
            'search'  => $this->search($state, $api),
            default   => $this->tickets($state, $api),
        };
    }

    /** @param array<string, mixed> $state */
    private function search(array &$state, HelpDeskApi $api): void
    {
        $dates = $state['dates'];
        $answer = $this->call($api, 'TicketSearch', array_filter([
            'TicketCreateTimeNewerDate'     => $dates['opened_from'] === '' ? '' : $dates['opened_from'] . ' 00:00:00',
            'TicketCreateTimeOlderDate'     => $dates['opened_to'] === '' ? '' : $dates['opened_to'] . ' 23:59:59',
            'TicketLastChangeTimeNewerDate' => $dates['updated_since'] === '' ? '' : $dates['updated_since'] . ' 00:00:00',
        ]) + [
            'SearchInArchive' => 'AllTickets',
            'SortBy'          => 'Age',
            'OrderBy'         => 'Up',
            'Limit'           => self::MAX_TICKETS + 1,
        ]);
        $ids = array_values(array_filter(array_map(intval(...), array_filter((array) ($answer['TicketID'] ?? []), is_scalar(...)))));
        $state['truncated'] = count($ids) > self::MAX_TICKETS;
        self::readConversations($state, array_slice($ids, 0, self::MAX_TICKETS));
        if ($ids === []) {
            $state['phase'] = 'done';
        }
    }

    /**
     * Tickets avec leur conversation, plusieurs par requête. Un seul ticket devenu illisible (supprimé ou
     * déplacé pendant la lecture) fait refuser toute la requête : ses voisins sont alors lus un par un.
     *
     * @param array<string, mixed> $state
     */
    private function tickets(array &$state, HelpDeskApi $api): void
    {
        $size = $state['alone'] > 0 ? 1 : self::TICKETS_PER_REQUEST;
        $ids = array_slice($state['queue'], 0, $size);
        try {
            $answer = $this->call($api, 'TicketGet', ['TicketID' => $ids, 'AllArticles' => 1, 'Extended' => 1]);
        } catch (HelpDeskError $e) {
            if ($e->detail !== 'TicketGet.AccessDenied') {
                throw $e;
            }
            if (count($ids) > 1) {
                $state['alone'] = count($ids);

                return;
            }
            $state['notes'][] = self::note('ticket_removed', (string) $ids[0]);
            $answer = ['Ticket' => []];
        }
        $state['alone'] = max(0, $state['alone'] - 1);
        if (!is_array($answer['Ticket'] ?? null)) {
            throw new HelpDeskError('api_unexpected');
        }
        $room = true;
        foreach (self::rows($answer['Ticket']) as $ticket) {
            $room = $room && self::keep($state, (int) self::text($ticket, 'TicketID'), self::issue($state, $ticket));
        }
        $state['queue'] = $room ? array_slice($state['queue'], $size) : [];
        if ($state['queue'] === []) {
            $state['phase'] = 'done';
        }
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<array-key, mixed>
     */
    private function call(HelpDeskApi $api, string $operation, array $parameters): array
    {
        $answer = $api->post(self::PATH . '/' . $operation, $parameters);
        if (is_array($answer['Error'] ?? null)) {
            // Un refus est rendu avec le code HTTP 200.
            $code = self::text($answer['Error'], 'ErrorCode');
            throw new HelpDeskError(match (true) {
                str_ends_with($code, '.AuthFail')     => 'api_unauthorized',
                str_ends_with($code, '.AccessDenied') => 'api_forbidden',
                default                               => 'api_refused',
            }, $code);
        }

        return $answer;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<array-key, mixed> $ticket
     * @return array<string, mixed>
     */
    private static function issue(array &$state, array $ticket): array
    {
        $get = static fn (string $field): string => self::text($ticket, $field);
        $status = $get('State');
        $state['statuses'][$status] = self::STATE_TYPES[$get('StateType')] ?? TicketMapping::defaultStatus($status);
        $isDone = $state['statuses'][$status] === TicketMapping::STATUS_CLOSED;
        $articles = self::articles($ticket['Article'] ?? null);
        $reporter = self::reporter($get('CustomerUserID'), $articles);
        $issue = [
            'key'            => $get('TicketNumber'),
            'summary'        => mb_substr($get('Title'), 0, 255),
            'description'    => '',
            'type'           => str_replace('::', ' > ', $get('Type')),
            'status'         => $status,
            'priority'       => $get('Priority'),
            'created'        => self::date($get('Created')),
            // `Closed` : première clôture, rendue avec `Extended`.
            'resolved'       => $isDone ? self::date($get('Closed')) ?? self::date($get('Changed')) : null,
            'project'        => $get('CustomerID'),
            'category'       => str_replace('::', ' > ', $get('Service')),
            'group'          => str_replace('::', ' > ', $get('Queue')),
            'reporter'       => $reporter['name'],
            'reporter_email' => $reporter['email'],
            'assignee'       => (int) $get('OwnerID') === self::DEFAULT_OWNER ? '' : $get('Owner'),
            'comments'       => array_map(static function (array $article): array {
                unset($article['customer']);

                return $article;
            }, $articles),
        ];
        $issue['description'] = (string) ($issue['comments'][0]['body'] ?? '');
        self::useFirstMessage($issue);
        foreach ($issue['comments'] as $comment) {
            $state['bytes'] += strlen($comment['body']);
        }

        return $issue;
    }

    /**
     * Messages d'un ticket. Sans l'indication `IsVisibleForCustomer`, un message est gardé privé.
     *
     * @return list<array<string, mixed>>
     */
    private static function articles(mixed $rows): array
    {
        $articles = [];
        foreach (self::rows($rows) as $row) {
            $body = self::text($row, 'Body');
            if (str_starts_with(strtolower(self::text($row, 'MimeType')), 'text/html')) {
                $body = ItopMapper::htmlToText($body);
            }
            if ($body === '') {
                continue;
            }
            $from = self::sender(self::text($row, 'From'));
            $private = self::text($row, 'IsVisibleForCustomer') !== '1';
            $articles[] = ['date' => self::date(self::text($row, 'CreateTime')), 'customer' => self::text($row, 'SenderType') === 'customer']
                + self::comment('', 0, $body, $private, $from['name'], $from['email']);
        }

        return $articles;
    }

    /**
     * Demandeur : `CustomerUserID` est un identifiant de connexion ; le premier message d'un client donne
     * son nom et son adresse.
     *
     * @param list<array<string, mixed>> $articles
     * @return array{name: string, email: string}
     */
    private static function reporter(string $login, array $articles): array
    {
        foreach ($articles as $article) {
            if ($article['customer'] && $article['author'] !== '') {
                return ['name' => $article['author'], 'email' => $article['author_email']];
            }
        }

        return ['name' => $login, 'email' => filter_var($login, FILTER_VALIDATE_EMAIL) === false ? '' : $login];
    }

    /**
     * Expéditeur, sous la forme « "Nom" <adresse> » d'un e-mail.
     *
     * @return array{name: string, email: string}
     */
    private static function sender(string $from): array
    {
        if (preg_match('/^(.*)<([^<>]+@[^<>]+)>\s*$/u', $from, $match) === 1) {
            $name = trim($match[1], " \t\"'");

            return ['name' => $name !== '' ? $name : $match[2], 'email' => $match[2]];
        }

        return ['name' => $from, 'email' => filter_var($from, FILTER_VALIDATE_EMAIL) === false ? '' : $from];
    }

    /** Date sans fuseau : Znuny garde ses dates en UTC (réglage `OTRSTimeZone` par défaut). */
    private static function date(string $value): ?string
    {
        return $value === '' ? null : JiraApiMapper::parseDate($value . ' UTC');
    }
}
