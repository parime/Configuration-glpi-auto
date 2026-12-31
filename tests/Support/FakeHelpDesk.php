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

namespace GlpiPlugin\Configurationglpiauto\Tests\Support;

/**
 * Issue #575 : faux Zendesk, faux Freshdesk et faux Znuny, bâtis seulement sur leur documentation
 * officielle (liens dans ZendeskReader, FreshdeskReader, ZnunyReader et HelpDeskApi). Données fictives.
 * Sert de transport à HelpDeskApi : aucun appel réseau dans les tests.
 */
final class FakeHelpDesk
{
    /** @var list<string> requêtes reçues : méthode, chemin et paramètres (jamais les identifiants) */
    public array $requests = [];

    /** @var list<array{status: int, body: string, headers: array<string, string>}> réponses à rendre d'abord */
    public array $next = [];

    /** @var array<string, string> en-têtes ajoutés aux réponses normales */
    public array $headers = [];

    /** @var list<int> tickets de Znuny supprimés après la recherche */
    public array $removed = [];

    /** @param int $tickets nombre de tickets de chaque outil */
    public function __construct(private readonly int $tickets = 3, private readonly string $secret = 'cle-fictive')
    {
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>|null $json
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    public function __invoke(string $url, array $headers, ?array $json): array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->requests[] = ($json === null ? 'GET ' : 'POST ') . $path . ' '
            . json_encode($json === null ? $query : array_diff_key($json, ['UserLogin' => 1, 'Password' => 1]));
        if ($this->next !== []) {
            return array_shift($this->next);
        }
        if ($json !== null) {
            return $this->znuny($path, $json);
        }
        $authorization = $headers['Authorization'] ?? '';
        $known = ['Bearer ' . $this->secret, 'Basic ' . base64_encode('admin@example.test/token:' . $this->secret), 'Basic ' . base64_encode($this->secret . ':X')];
        if (!in_array($authorization, $known, true)) {
            return self::response(401, []);
        }

        return str_contains($path, '.json') ? $this->zendesk($path, $query) : $this->freshdesk($path, $query);
    }

    /**
     * @param array<array-key, mixed> $body
     * @param array<string, string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    public static function response(int $status, array $body, array $headers = []): array
    {
        return ['status' => $status, 'body' => (string) json_encode($body), 'headers' => $headers];
    }

    /**
     * @param array<array-key, mixed> $query
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function zendesk(string $path, array $query): array
    {
        $users = [
            ['id' => 11, 'name' => 'Camille Martin', 'email' => 'camille@example.test'],
            ['id' => 12, 'name' => 'Dominique Petit', 'email' => 'dominique@example.test'],
        ];
        if ($path === '/api/v2/incremental/tickets/cursor.json') {
            $offset = isset($query['cursor']) ? (int) base64_decode((string) $query['cursor'], true) : 0;
            $size = (int) $query['per_page'];
            $tickets = [];
            $metrics = [];
            for ($id = $offset + 1; $id <= min($this->tickets, $offset + $size); $id++) {
                $solved = $id % 3 === 2;
                $tickets[] = [
                    'id' => $id, 'subject' => $id === 1 ? 'Imprimante en panne' : 'Demande ' . $id, 'description' => 'Bonjour ' . $id,
                    'type' => $id === 1 ? 'incident' : 'question', 'status' => ['pending', 'open', 'solved'][$id % 3], 'priority' => 'high',
                    'created_at' => '2026-02-0' . (1 + $id % 9) . 'T10:00:00Z', 'updated_at' => '2026-02-20T10:00:00Z', 'requester_id' => 11,
                    'submitter_id' => 12, 'assignee_id' => 12, 'group_id' => 5, 'organization_id' => 7, 'tags' => ['vip'],
                    'is_public' => $id !== 3, 'comment_count' => $id === 1 ? 4 : ($id === 2 ? 2 : 1),
                ];
                if ($solved) {
                    $metrics[] = ['id' => 900 + $id, 'ticket_id' => $id, 'solved_at' => '2026-02-15T08:30:00Z'];
                }
            }
            $end = $offset + $size >= $this->tickets;

            return self::response(200, [
                'tickets' => $tickets, 'users' => $users, 'groups' => [['id' => 5, 'name' => 'Support']], 'metric_sets' => $metrics,
                'organizations' => [['id' => 7, 'name' => 'Clinique des Lilas']], 'after_cursor' => base64_encode((string) ($offset + $size)),
                'before_cursor' => null, 'end_of_stream' => $end,
            ], $this->headers);
        }
        if ($path === '/api/v2/users/show_many.json') {
            return self::response(200, ['users' => [['id' => 13, 'name' => 'Alix Moreau', 'email' => null]]], $this->headers);
        }
        if (preg_match('#^/api/v2/tickets/(\d+)/comments\.json$#', $path, $match) !== 1 || (int) $match[1] > $this->tickets) {
            return self::response(404, ['error' => 'RecordNotFound', 'description' => 'Not found']);
        }
        $id = (int) $match[1];
        $comment = static fn (int $n, int $author, string $body, bool $public, array $attachments = []): array => [
            'id' => 100 * $id + $n, 'type' => 'Comment', 'author_id' => $author, 'body' => $body, 'public' => $public,
            'created_at' => sprintf('2026-02-10T10:0%d:00Z', $n), 'attachments' => $attachments,
        ];
        // Une seconde page pour le premier ticket, qui a aussi une note interne et une pièce jointe.
        $second = isset($query['page']['after']);
        $comments = $second
            ? [$comment(3, 13, 'Note interne', false), $comment(4, 11, 'Merci !', true)]
            : [$comment(1, 11, 'Bonjour ' . $id, true), $comment(2, 12, 'Je regarde.', true, [['id' => 1, 'file_name' => 'plan.pdf', 'size' => 10]])];
        $more = $id === 1 && !$second;

        return self::response(200, [
            'comments' => $comments, 'users' => $users, 'meta' => ['has_more' => $more, 'after_cursor' => $more ? 'suite' : null],
        ], $this->headers);
    }

    /**
     * @param array<array-key, mixed> $query
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function freshdesk(string $path, array $query): array
    {
        $page = (int) ($query['page'] ?? 1);
        $size = (int) ($query['per_page'] ?? 30);
        $rows = match ($path) {
            '/api/v2/ticket_fields' => [['id' => 5, 'name' => 'status', 'type' => 'default_status', 'choices' => [
                '2' => ['Open', 'Being Processed'], '3' => ['Pending', 'Awaiting your Reply'], '4' => ['Resolved', 'This ticket has been Resolved'],
                '5' => ['Closed', 'This ticket has been Closed'], '6' => ['Waiting on Customer', 'Awaiting your Reply'],
            ]]],
            '/api/v2/groups'    => [['id' => 5, 'name' => 'Support']],
            '/api/v2/agents'    => [['id' => 12, 'available' => true, 'contact' => ['name' => 'Dominique Petit', 'email' => 'dominique@example.test']]],
            '/api/v2/companies' => [['id' => 7, 'name' => 'Clinique des Lilas', 'domains' => []]],
            default             => [],
        };
        if ($path === '/api/v2/tickets') {
            for ($id = ($page - 1) * $size + 1; $id <= min($this->tickets, $page * $size); $id++) {
                $done = $id % 3 === 2;
                $rows[] = [
                    'id' => $id, 'subject' => $id === 1 ? 'Imprimante en panne' : 'Demande ' . $id, 'type' => $id === 1 ? 'Incident' : 'Question',
                    'status' => [2, 6, 5][$id % 3], 'priority' => 1 + $id % 4, 'requester_id' => 11, 'responder_id' => 12, 'group_id' => 5,
                    'company_id' => 7, 'created_at' => '2026-02-0' . (1 + $id % 9) . 'T10:00:00Z', 'updated_at' => '2026-02-20T10:00:00Z', 'tags' => ['vip'],
                    'description' => '<div>Bonjour ' . $id . '</div>', 'description_text' => 'Bonjour ' . $id,
                    'requester' => ['id' => 11, 'name' => 'Camille Martin', 'email' => 'camille@example.test', 'mobile' => null, 'phone' => null],
                    'stats' => ['resolved_at' => $done ? '2026-02-15T08:30:00Z' : null, 'closed_at' => $done ? '2026-02-18T08:30:00Z' : null, 'first_responded_at' => null],
                ];
            }
        } elseif (preg_match('#^/api/v2/tickets/(\d+)/conversations$#', $path, $match) === 1) {
            $row = static fn (int $n, int $user, string $body, bool $private, string $from): array => [
                'id' => $n, 'body_text' => $body, 'body' => '<div>' . $body . '</div>', 'incoming' => false, 'private' => $private, 'user_id' => $user,
                'source' => 2, 'created_at' => sprintf('2026-02-10T10:0%d:00Z', $n), 'from_email' => $from, 'attachments' => [],
            ];
            $rows = (int) $match[1] === 1
                ? [$row(1, 12, 'Je regarde.', false, 'support@example.test'), $row(2, 12, 'Note interne', true, ''), $row(3, 14, 'Moi aussi', false, 'alix@example.test')]
                : [];
        } elseif ($rows === []) {
            return self::response(404, []);
        }
        $more = $path === '/api/v2/tickets' && $page * $size < $this->tickets;
        $next = '<https://example.freshdesk.com' . $path . '?page=' . ($page + 1) . '>; rel="next"';

        return self::response(200, $rows, $this->headers + ($more ? ['link' => $next] : []));
    }

    /**
     * @param array<string, mixed> $json
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function znuny(string $path, array $json): array
    {
        $operation = basename($path);
        $error = static fn (string $code): array => self::response(200, ['Error' => ['ErrorCode' => $operation . '.' . $code, 'ErrorMessage' => $operation . ': ' . $code]]);
        if (($json['UserLogin'] ?? '') !== 'lecture' || ($json['Password'] ?? '') !== $this->secret) {
            return $error('AuthFail');
        }
        if ($operation === 'TicketSearch') {
            return self::response(200, $this->tickets === 0 ? [] : ['TicketID' => array_map(strval(...), range(1, min($this->tickets, (int) $json['Limit'])))]);
        }
        $tickets = [];
        if (array_intersect((array) $json['TicketID'], $this->removed) !== []) {
            return $error('AccessDenied');
        }
        foreach ((array) $json['TicketID'] as $id) {
            $id = (int) $id;
            $article = static fn (int $n, string $from, string $sender, string $body, int $visible, string $mime = 'text/plain'): array => [
                'ArticleID' => 100 * $id + $n, 'From' => $from, 'SenderType' => $sender, 'Body' => $body, 'IsVisibleForCustomer' => $visible,
                'MimeType' => $mime, 'CreateTime' => sprintf('2026-02-10 10:0%d:00', $n),
            ];
            $closed = $id % 3 === 2;
            $tickets[] = [
                'TicketID' => $id, 'TicketNumber' => '20260210' . sprintf('%06d', $id), 'Title' => $id === 1 ? 'Imprimante en panne' : 'Demande ' . $id,
                'State' => ['pending reminder', 'open', 'closed successful'][$id % 3], 'StateType' => ['pending reminder', 'open', 'closed'][$id % 3],
                'Priority' => '4 high', 'Queue' => 'Support::Niveau 1', 'CustomerID' => 'Clinique des Lilas', 'CustomerUserID' => 'camille',
                'Owner' => $id === 1 ? 'dominique' : 'root@localhost', 'OwnerID' => $id === 1 ? 2 : 1, 'Type' => 'Incident', 'Service' => 'Impression::Couleur',
                'Created' => '2026-02-10 10:00:00', 'Changed' => '2026-02-20 10:00:00',
                'Article' => $id === 3 ? [$article(1, 'Dominique Petit', 'agent', 'Ouvert en interne', 0)] : [
                    $article(1, '"Camille Martin" <camille@example.test>', 'customer', '<p>Bonjour ' . $id . '</p>', 1, 'text/html'),
                    $article(2, 'Dominique Petit', 'agent', 'Note interne', 0),
                ],
            ] + ($closed ? ['Closed' => '2026-02-15 08:30:00'] : []);
        }

        return self::response(200, ['Ticket' => $tickets]);
    }
}
