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
use GlpiPlugin\Configurationglpiauto\Jira\JiraApiMapper;

/**
 * Issue #575 : lecture de Zendesk Support, en lecture seule (requêtes GET). Documentation officielle :
 * - authentification : https://developer.zendesk.com/api-reference/introduction/security-and-auth/
 * - tickets, export incrémental par curseur (10 requêtes par minute, administrateurs) :
 *   https://developer.zendesk.com/api-reference/ticketing/ticket-management/incremental_exports/
 * - champs d'un ticket : https://developer.zendesk.com/api-reference/ticketing/tickets/tickets/
 * - objets joints (`include`) : https://developer.zendesk.com/documentation/ticketing/using-the-zendesk-api/side_loading/
 * - commentaires : https://developer.zendesk.com/api-reference/ticketing/tickets/ticket_comments/
 * - date de résolution : https://developer.zendesk.com/api-reference/ticketing/tickets/ticket_metrics/
 * - personnes : https://developer.zendesk.com/api-reference/ticketing/users/users/#show-many-users
 *
 * `metric_sets` : la documentation décrit une liste à part ; le connecteur public de Singer lit aussi
 * `metric_set` dans chaque ticket (https://github.com/singer-io/tap-zendesk, streams/tickets.py).
 * Les deux formes sont acceptées ; sans elles, la date de dernière mise à jour sert de date de résolution.
 */
final class ZendeskReader extends HelpDeskReader
{
    private const PAGE_SIZE = 500;
    private const MIN_PAGE_SIZE = 50;

    /** 10 requêtes par minute au plus sur les exports incrémentaux. */
    private const EXPORT_INTERVAL = 6.5;

    /** 2000-01-01 : avant tout ticket Zendesk. */
    private const FIRST_DAY = 946684800;

    private const USERS_PER_REQUEST = 100;

    private const STATUSES = [
        'new'     => TicketMapping::STATUS_NEW,
        'open'    => TicketMapping::STATUS_ASSIGNED,
        'pending' => TicketMapping::STATUS_WAITING,
        'hold'    => TicketMapping::STATUS_WAITING,
        'solved'  => TicketMapping::STATUS_SOLVED,
        'closed'  => TicketMapping::STATUS_CLOSED,
    ];

    public function name(): string
    {
        return 'Zendesk';
    }

    /** Jeton d'accès OAuth seul, ou adresse e-mail et jeton d'API. */
    public function credentials(array $posted): ?array
    {
        $token = self::text($posted, 'token');
        $user = self::text($posted, 'user');
        if ($token === '') {
            return null;
        }

        return [
            'headers' => ['Authorization' => $user === '' ? 'Bearer ' . $token : 'Basic ' . base64_encode($user . '/token:' . $token)],
            'body'    => [],
        ];
    }

    protected function pagePattern(): string
    {
        return '#/(agent|admin|hc|api)(/.*)?$#';
    }

    protected function firstPhase(): string
    {
        return 'tickets';
    }

    public function begin(array $dates): array
    {
        return ['statuses' => self::STATUSES, 'per_page' => self::PAGE_SIZE] + parent::begin($dates);
    }

    /** Documentation des exports : réduire `per_page` quand une requête est trop longue. */
    public function slowDown(array &$state): void
    {
        $state['per_page'] = max(self::MIN_PAGE_SIZE, intdiv((int) $state['per_page'], 2));
    }

    public function step(array &$state, HelpDeskApi $api): void
    {
        match ($state['phase']) {
            'tickets'  => $this->tickets($state, $api),
            'comments' => self::readNextConversation(
                $state,
                static function (int $id) use (&$state, $api): array {
                    return self::comments($state, $id, $api);
                },
                static function (array &$issue): void {
                    self::useFirstMessage($issue);
                }
            ),
            default    => $this->authors($state, $api),
        };
    }

    /** @param array<string, mixed> $state */
    private function tickets(array &$state, HelpDeskApi $api): void
    {
        // Un ticket ouvert depuis une date a forcément changé depuis cette date.
        $since = max($state['dates']['updated_since'], $state['dates']['opened_from']);
        $answer = $api->get('/api/v2/incremental/tickets/cursor.json', [
            'include'         => 'users,groups,organizations,metric_sets,comment_count',
            'exclude_deleted' => 'true',
            'per_page'        => $state['per_page'],
        ] + ($state['cursor'] !== '' ? ['cursor' => $state['cursor']] : [
            'start_time' => $since === '' ? self::FIRST_DAY : (int) strtotime($since . ' 00:00:00'),
        ]));
        if (!is_array($answer['tickets'] ?? null)) {
            throw new HelpDeskError('api_unexpected');
        }
        $state['people'] = self::people($answer['users'] ?? null) + $state['people'];
        $state['groups'] = self::names($answer['groups'] ?? null) + $state['groups'];
        $state['organizations'] = self::names($answer['organizations'] ?? null) + $state['organizations'];
        $solved = [];
        foreach (self::rows($answer['metric_sets'] ?? null) as $metrics) {
            $solved[(int) self::text($metrics, 'ticket_id')] = self::text($metrics, 'solved_at');
        }
        $room = true;
        foreach (self::rows($answer['tickets']) as $ticket) {
            $id = (int) self::text($ticket, 'id');
            $solvedAt = $solved[$id] ?? (is_array($ticket['metric_set'] ?? null) ? self::text($ticket['metric_set'], 'solved_at') : '');
            // `updated_at` antérieur à la date demandée : mise à jour du système, sans changement réel.
            $old = $state['dates']['updated_since'] !== '' && (string) JiraApiMapper::parseDate(self::text($ticket, 'updated_at')) < $state['dates']['updated_since'];
            if (self::text($ticket, 'status') !== 'deleted' && !$old) {
                $room = $room && self::keep($state, $id, self::issue($ticket, $solvedAt));
            }
        }
        $cursor = self::text($answer, 'after_cursor');
        $last = ($answer['end_of_stream'] ?? true) === true || $cursor === '' || $cursor === $state['cursor'];
        $state['page']++;
        if (!$last && $room && $state['page'] > self::MAX_PAGES) {
            $state['truncated'] = true;
            $last = true;
        }
        $state['cursor'] = $cursor;
        if (!$last && $room) {
            $state['pause'] = self::EXPORT_INTERVAL;
        } else {
            $this->startConversations($state);
        }
    }

    /**
     * Un ticket d'un seul commentaire (`comment_count`) est déjà complet : sa description est ce commentaire.
     *
     * @param array<string, mixed> $state
     */
    private function startConversations(array &$state): void
    {
        $ids = [];
        foreach ($state['tickets'] as $id => $issue) {
            if ($issue['comment_count'] !== 1) {
                $ids[] = $id;
            } elseif (!$issue['is_public'] && $issue['description'] !== '') {
                $issue['comments'][] = ['date' => $issue['created']] + self::comment('', $issue['submitter_id'], $issue['description'], true);
                $issue['description'] = '';
            }
            unset($issue['comment_count'], $issue['is_public'], $issue['submitter_id']);
            $state['tickets'][$id] = $issue;
        }
        self::readConversations($state, $ids);
    }

    /**
     * @param array<array-key, mixed> $ticket
     * @return array<string, mixed>
     */
    private static function issue(array $ticket, string $solvedAt): array
    {
        $get = static fn (string $field): string => self::text($ticket, $field);
        $description = $get('description');
        // Un ticket reçu par e-mail ou par l'API peut ne pas avoir de sujet.
        $subject = $get('subject') !== '' ? $get('subject') : mb_strimwidth((string) preg_replace('/\s+/', ' ', $description), 0, 80, '...');
        $isDone = in_array($get('status'), ['solved', 'closed'], true);

        return [
            'key'             => $get('id'),
            'summary'         => mb_substr($subject, 0, 255),
            'description'     => $description,
            'type'            => $get('type'),
            'status'          => $get('status'),
            'priority'        => $get('priority'),
            'created'         => JiraApiMapper::parseDate($get('created_at')),
            'resolved'        => $isDone ? JiraApiMapper::parseDate($solvedAt !== '' ? $solvedAt : $get('updated_at')) : null,
            'labels'          => array_values(array_filter(is_array($ticket['tags'] ?? null) ? $ticket['tags'] : [], is_string(...))),
            'reporter_id'     => (int) $get('requester_id'),
            'assignee_id'     => (int) $get('assignee_id'),
            'group_id'        => (int) $get('group_id'),
            'organization_id' => (int) $get('organization_id'),
            'submitter_id'    => (int) $get('submitter_id'),
            'is_public'       => ($ticket['is_public'] ?? false) === true,
            'comment_count'   => is_numeric($ticket['comment_count'] ?? null) ? (int) $ticket['comment_count'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $state
     * @return array{comments: list<array<string, mixed>>, more: bool}
     */
    private static function comments(array &$state, int $id, HelpDeskApi $api): array
    {
        $answer = $api->get(
            '/api/v2/tickets/' . $id . '/comments.json',
            ['include' => 'users', 'page[size]' => 100] + ($state['cursor'] !== '' ? ['page[after]' => $state['cursor']] : [])
        );
        if (!is_array($answer['comments'] ?? null)) {
            throw new HelpDeskError('api_unexpected');
        }
        $state['people'] = self::people($answer['users'] ?? null) + $state['people'];
        $comments = [];
        foreach (self::rows($answer['comments']) as $comment) {
            $state['attachments'] += count(self::rows($comment['attachments'] ?? null));
            if (self::text($comment, 'body') !== '') {
                // Sans l'indication `public`, le commentaire est gardé privé.
                $private = ($comment['public'] ?? false) !== true;
                $comments[] = self::comment(self::text($comment, 'created_at'), (int) self::text($comment, 'author_id'), self::text($comment, 'body'), $private);
            }
        }
        $meta = is_array($answer['meta'] ?? null) ? $answer['meta'] : [];
        $cursor = self::text($meta, 'after_cursor');
        $more = ($meta['has_more'] ?? false) === true && $cursor !== '' && $cursor !== $state['cursor'];
        $state['cursor'] = $cursor;

        return ['comments' => $comments, 'more' => $more];
    }

    /**
     * Auteurs de commentaires encore inconnus, 100 par requête.
     *
     * @param array<string, mixed> $state
     */
    private function authors(array &$state, HelpDeskApi $api): void
    {
        $missing = [];
        foreach ($state['tickets'] as $issue) {
            foreach ($issue['comments'] as $comment) {
                if ($comment['author_id'] > 0 && !isset($state['people'][$comment['author_id']])) {
                    $missing[$comment['author_id']] = true;
                }
            }
        }
        $ids = array_slice(array_keys($missing), 0, self::USERS_PER_REQUEST);
        if ($ids !== []) {
            $answer = $api->get('/api/v2/users/show_many.json', ['ids' => implode(',', $ids)]);
            // Une personne absente de la réponse n'est pas redemandée.
            $state['people'] += self::people($answer['users'] ?? null) + array_fill_keys($ids, ['name' => '', 'email' => '']);
        }
        if (count($missing) <= self::USERS_PER_REQUEST) {
            $state['phase'] = 'done';
        }
    }
}
