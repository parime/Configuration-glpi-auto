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
 * Issue #575 : lecture de Freshdesk par son API v2, en lecture seule (requêtes GET). Documentation
 * officielle, https://developers.freshdesk.com/api/ :
 * - clé d'API en authentification de base, mot de passe quelconque : #authentication
 * - pagination (`page`, `per_page` jusqu'à 100, en-tête `Link`) : #pagination
 * - tickets (`updated_since`, `include`, 300 pages au plus), statuts et priorités : #list_all_tickets
 * - conversations : #list_all_ticket_notes ; libellés des statuts : #list_all_ticket_fields
 * - agents : #list_all_agents ; groupes : #list_all_groups ; sociétés : #list_all_companies
 *
 * Les tickets archivés (clos et sans activité depuis 120 jours) ne figurent pas dans la liste des tickets
 * et l'API ne les donne qu'un par un, par leur numéro (#archive_tickets) : ils ne sont pas repris.
 */
final class FreshdeskReader extends HelpDeskReader
{
    private const PAGE_SIZE = 100;

    /** Valeurs fixes documentées ; un compte peut ajouter des statuts, dont le nom vient de `ticket_fields`. */
    private const STATUS_NAMES = [2 => 'Open', 3 => 'Pending', 4 => 'Resolved', 5 => 'Closed'];
    private const STATUSES = [
        2 => TicketMapping::STATUS_ASSIGNED,
        3 => TicketMapping::STATUS_WAITING,
        4 => TicketMapping::STATUS_SOLVED,
        5 => TicketMapping::STATUS_CLOSED,
    ];
    private const PRIORITIES = [1 => 'Low', 2 => 'Medium', 3 => 'High', 4 => 'Urgent'];

    /** Listes lues avant les tickets : étape => [adresse, étape suivante]. */
    private const LISTS = [
        'fields'    => ['/api/v2/ticket_fields', 'groups'],
        'groups'    => ['/api/v2/groups', 'agents'],
        'agents'    => ['/api/v2/agents', 'companies'],
        'companies' => ['/api/v2/companies', 'tickets'],
    ];

    public function name(): string
    {
        return 'Freshdesk';
    }

    public function credentials(array $posted): ?array
    {
        $key = self::text($posted, 'token');

        return $key === '' ? null : ['headers' => ['Authorization' => 'Basic ' . base64_encode($key . ':X')], 'body' => []];
    }

    protected function pagePattern(): string
    {
        return '#/(a|support|helpdesk|api)(/.*)?$#';
    }

    protected function firstPhase(): string
    {
        return 'fields';
    }

    public function begin(array $dates): array
    {
        return ['status_names' => self::STATUS_NAMES] + parent::begin($dates);
    }

    public function step(array &$state, HelpDeskApi $api): void
    {
        match ($state['phase']) {
            'tickets'  => $this->tickets($state, $api),
            'comments' => self::readNextConversation(
                $state,
                static function (int $id) use (&$state, $api): array {
                    return self::conversations($state, $id, $api);
                },
                static function (): void {
                }
            ),
            'people'   => $state['phase'] = 'done',
            default    => $this->referenceList($state, $api),
        };
    }

    /**
     * Page d'une des listes qui donnent un nom aux identifiants des tickets. Une liste interdite à cette
     * clé d'API est signalée, sans arrêter la lecture.
     *
     * @param array<string, mixed> $state
     */
    private function referenceList(array &$state, HelpDeskApi $api): void
    {
        $list = $state['phase'];
        [$path, $next] = self::LISTS[$list];
        $more = false;
        try {
            // `ticket_fields` n'est pas paginée.
            $rows = $api->get($path, $list === 'fields' ? [] : ['per_page' => self::PAGE_SIZE, 'page' => $state['page']]);
            $more = $list !== 'fields' && $api->hasNextPage();
            match ($list) {
                'fields'    => $this->statusNames($state, $rows),
                'groups'    => $state['groups'] += self::names($rows),
                'companies' => $state['organizations'] += self::names($rows),
                default     => $state['people'] += self::agents($rows),
            };
        } catch (HelpDeskError $e) {
            if ($e->getMessage() !== 'api_forbidden') {
                throw $e;
            }
            $state['notes'][] = self::note('list_forbidden', $path);
        }
        $state['page']++;
        if (!$more || $state['page'] > self::MAX_PAGES) {
            $state['phase'] = $next;
            $state['page'] = 1;
        }
    }

    /**
     * Libellés des statuts vus par les agents : choix du champ `status`, numéro => [libellé, libellé client].
     *
     * @param array<string, mixed> $state
     * @param array<array-key, mixed> $fields
     */
    private function statusNames(array &$state, array $fields): void
    {
        foreach (self::rows($fields) as $field) {
            if (self::text($field, 'name') !== 'status' || !is_array($field['choices'] ?? null)) {
                continue;
            }
            foreach ($field['choices'] as $value => $labels) {
                $label = is_array($labels) ? self::text($labels, '0') : '';
                if ($label !== '') {
                    $state['status_names'][(int) $value] = $label;
                }
            }
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return array<int, array{name: string, email: string}>
     */
    private static function agents(array $rows): array
    {
        return self::people(array_map(
            static fn (array $agent): array => ['id' => $agent['id'] ?? 0] + (is_array($agent['contact'] ?? null) ? $agent['contact'] : []),
            self::rows($rows)
        ));
    }

    /** @param array<string, mixed> $state */
    private function tickets(array &$state, HelpDeskApi $api): void
    {
        // Sans `updated_since`, Freshdesk ne rend que les tickets créés depuis 30 jours.
        $since = max($state['dates']['updated_since'], $state['dates']['opened_from'], '2000-01-01');
        $rows = $api->get('/api/v2/tickets', [
            'updated_since' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($since . ' 00:00:00')),
            'order_by'      => 'updated_at',
            'order_type'    => 'asc',
            'include'       => 'requester,description,stats',
            'per_page'      => self::PAGE_SIZE,
            'page'          => $state['page'],
        ]);
        if (!array_is_list($rows)) {
            throw new HelpDeskError('api_unexpected');
        }
        $more = $api->hasNextPage();
        $room = true;
        foreach (self::rows($rows) as $ticket) {
            if (is_array($ticket['requester'] ?? null)) {
                $state['people'] += self::people([$ticket['requester']]);
            }
            $state['attachments'] += count(self::rows($ticket['attachments'] ?? null));
            $room = $room && self::keep($state, (int) self::text($ticket, 'id'), self::issue($state, $ticket));
        }
        $state['page']++;
        if ($more && $room && $state['page'] > self::MAX_PAGES) {
            $state['truncated'] = true;
            $more = false;
        }
        if (!$more || !$room) {
            self::readConversations($state, array_keys($state['tickets']));
        }
    }

    /**
     * @param array<string, mixed> $state
     * @param array<array-key, mixed> $ticket
     * @return array<string, mixed>
     */
    private static function issue(array &$state, array $ticket): array
    {
        $get = static fn (string $field): string => self::text($ticket, $field);
        $stats = is_array($ticket['stats'] ?? null) ? $ticket['stats'] : [];
        $number = (int) $get('status');
        $status = $state['status_names'][$number] ?? (string) $number;
        $state['statuses'][$status] = self::STATUSES[$number] ?? TicketMapping::defaultStatus($status);
        $isDone = in_array($state['statuses'][$status], [TicketMapping::STATUS_SOLVED, TicketMapping::STATUS_CLOSED], true);
        $closed = JiraApiMapper::parseDate(self::text($stats, 'closed_at'));
        $resolved = JiraApiMapper::parseDate(self::text($stats, 'resolved_at')) ?? $closed ?? JiraApiMapper::parseDate($get('updated_at'));

        return [
            'key'             => $get('id'),
            'summary'         => mb_substr($get('subject'), 0, 255),
            'description'     => $get('description_text'),
            'type'            => $get('type'),
            'status'          => $status,
            'priority'        => self::PRIORITIES[(int) $get('priority')] ?? '',
            'created'         => JiraApiMapper::parseDate($get('created_at')),
            'resolved'        => $isDone ? $resolved : null,
            'closed'          => $isDone ? $closed : null,
            'labels'          => array_values(array_filter(is_array($ticket['tags'] ?? null) ? $ticket['tags'] : [], is_string(...))),
            'reporter_id'     => (int) $get('requester_id'),
            'assignee_id'     => (int) $get('responder_id'),
            'group_id'        => (int) $get('group_id'),
            'organization_id' => (int) $get('company_id'),
        ];
    }

    /**
     * @param array<string, mixed> $state
     * @return array{comments: list<array<string, mixed>>, more: bool}
     */
    private static function conversations(array &$state, int $id, HelpDeskApi $api): array
    {
        $rows = $api->get('/api/v2/tickets/' . $id . '/conversations', ['per_page' => self::PAGE_SIZE, 'page' => $state['page']]);
        if (!array_is_list($rows)) {
            throw new HelpDeskError('api_unexpected');
        }
        $comments = [];
        foreach (self::rows($rows) as $row) {
            $state['attachments'] += count(self::rows($row['attachments'] ?? null));
            if (self::text($row, 'body_text') !== '') {
                // Sans l'indication `private`, la conversation est gardée privée. `from_email` nomme l'auteur
                // qui n'est ni un agent ni le demandeur.
                $email = self::text($row, 'from_email');
                $private = ($row['private'] ?? true) !== false;
                $comments[] = self::comment(self::text($row, 'created_at'), (int) self::text($row, 'user_id'), self::text($row, 'body_text'), $private, $email, $email);
            }
        }
        $state['page']++;

        return ['comments' => $comments, 'more' => $api->hasNextPage() && $state['page'] <= self::MAX_PAGES];
    }
}
