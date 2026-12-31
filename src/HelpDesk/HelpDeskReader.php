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

use GlpiPlugin\Configurationglpiauto\Itop\ItopMapper;
use GlpiPlugin\Configurationglpiauto\Jira\JiraApiMapper;

/**
 * Issue #575 : lecture d'un outil d'assistance, une requête à la fois. Tout ce qui est nécessaire pour
 * continuer est dans `$state` (tableau écrit en JSON entre deux requêtes de GLPI, voir HelpDeskReading) :
 * la lecture s'arrête et reprend n'importe où. Sans dépendance à GLPI (testé unitairement).
 *
 * Contenu commun de `$state` :
 * - `phase` : étape en cours, 'done' à la fin ; `dates` : voir ItopQuery::dates() ;
 * - `tickets` : identifiant => ticket (forme de TicketImporter, personnes en identifiants) ;
 * - `queue` : identifiants dont la conversation reste à lire ; `total` : leur nombre au départ ;
 * - `people`, `groups`, `organizations` : identifiant => nom (et adresse e-mail des personnes) ;
 * - `statuses` : statut d'origine => statut GLPI proposé ; `notes` : messages de l'aperçu ;
 * - `not_before` : heure avant laquelle ne rien demander ; `pause` : attente voulue après cette requête ;
 * - `bytes` : volume de texte gardé.
 */
abstract class HelpDeskReader
{
    public const MAX_TICKETS = 5000;

    /** Volume de texte gardé entre deux requêtes : au-delà, les tickets restants sont laissés. */
    public const MAX_BYTES = 40 * 1024 * 1024;

    /** Pages d'une même liste (Freshdesk n'en rend pas plus de 300). */
    protected const MAX_PAGES = 300;

    /** Nom de l'outil. */
    abstract public function name(): string;

    /**
     * Identifiants saisis, ou null s'il en manque.
     *
     * @param array<array-key, mixed> $posted
     * @return array{headers: array<string, string>, body: array<string, string>}|null
     */
    abstract public function credentials(array $posted): ?array;

    /** Fin d'une adresse copiée depuis une page de l'outil, à retirer (expression régulière). */
    abstract protected function pagePattern(): string;

    /** Première étape de la lecture. */
    abstract protected function firstPhase(): string;

    /**
     * Une requête, puis `$state` mis à jour.
     *
     * @param array<string, mixed> $state
     * @throws HelpDeskError
     */
    abstract public function step(array &$state, HelpDeskApi $api): void;

    /** Adresse de l'outil, même copiée depuis l'une de ses pages. */
    public function trimAddress(string $address): string
    {
        return (string) preg_replace($this->pagePattern(), '', trim($address));
    }

    /**
     * @param array<string, string> $dates voir ItopQuery::dates()
     * @return array<string, mixed>
     */
    public function begin(array $dates): array
    {
        return [
            'phase' => $this->firstPhase(), 'dates' => $dates, 'tickets' => [], 'queue' => [], 'total' => 0, 'people' => [],
            'groups' => [], 'organizations' => [], 'statuses' => [], 'notes' => [], 'not_before' => 0, 'pause' => 0, 'bytes' => 0,
            'attachments' => 0, 'truncated' => false, 'page' => 1, 'cursor' => '', 'attempts' => 0,
        ];
    }

    /**
     * Requête trop longue ou refusée par un serveur chargé : la suivante peut demander moins.
     *
     * @param array<string, mixed> $state
     */
    public function slowDown(array &$state): void
    {
    }

    /**
     * Tickets lus, sous la forme commune des imports, avec les noms des personnes, groupes et organisations.
     *
     * @param array<string, mixed> $state
     * @return array{issues: list<array<string, mixed>>, errors: list<array{line: int, message: string, detail: string}>,
     *     statuses: array<string, int|string>}
     */
    public function finish(array $state): array
    {
        $errors = $state['notes'];
        $issues = [];
        foreach ($state['tickets'] as $issue) {
            if ($issue['summary'] === '') {
                $errors[] = self::note('missing_key_or_summary', (string) $issue['key']);
                continue;
            }
            foreach (['reporter', 'assignee'] as $role) {
                $person = $state['people'][$issue[$role . '_id'] ?? 0] ?? null;
                if ($person !== null) {
                    [$issue[$role], $issue[$role . '_email']] = [$person['name'], $person['email']];
                }
            }
            $issue['group'] = $state['groups'][$issue['group_id'] ?? 0] ?? $issue['group'];
            $issue['project'] = $state['organizations'][$issue['organization_id'] ?? 0] ?? $issue['project'];
            foreach ($issue['comments'] as $i => $comment) {
                $person = $state['people'][$comment['author_id'] ?? 0] ?? ['name' => $comment['author'], 'email' => $comment['author_email']];
                unset($comment['author_id']);
                $issue['comments'][$i] = ['author' => $person['name'], 'author_email' => $person['email']] + $comment;
            }
            unset($issue['reporter_id'], $issue['assignee_id'], $issue['group_id'], $issue['organization_id']);
            $issues[] = $issue;
        }
        if ($state['truncated']) {
            $errors[] = self::note('truncated', (string) count($issues));
        }
        if ($state['attachments'] > 0) {
            $errors[] = self::note('attachments_skipped', (string) $state['attachments']);
        }

        return ['issues' => $issues, 'errors' => $errors, 'statuses' => $state['statuses']];
    }

    /** @return array{line: int, message: string, detail: string} */
    protected static function note(string $message, string $detail = ''): array
    {
        return ['line' => 0, 'message' => $message, 'detail' => $detail];
    }

    /**
     * Garde un ticket lu, s'il a été ouvert dans les dates demandées.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $issue
     * @return bool faux quand la limite est atteinte
     */
    protected static function keep(array &$state, int $id, array $issue): bool
    {
        $created = substr((string) $issue['created'], 0, 10);
        ['opened_from' => $from, 'opened_to' => $to] = $state['dates'];
        if ($id <= 0 || ($from !== '' && $created < $from) || ($to !== '' && $created > $to)) {
            return true;
        }
        if (!isset($state['tickets'][$id]) && (count($state['tickets']) >= self::MAX_TICKETS || $state['bytes'] >= self::MAX_BYTES)) {
            $state['truncated'] = true;

            return false;
        }
        $state['bytes'] += strlen((string) $issue['description']);
        $state['tickets'][$id] = $issue + [
            'type' => '', 'status' => '', 'priority' => '', 'project' => '', 'category' => '', 'group' => '', 'reporter' => '',
            'reporter_email' => '', 'assignee' => '', 'assignee_email' => '', 'resolved' => null, 'closed' => null,
            'solution' => '', 'labels' => [], 'comments' => [],
        ];

        return true;
    }

    /**
     * Passe à la lecture des conversations, ticket par ticket.
     *
     * @param array<string, mixed> $state
     * @param list<int> $ids
     */
    protected static function readConversations(array &$state, array $ids): void
    {
        $state['phase'] = 'comments';
        $state['queue'] = $ids;
        $state['total'] = count($ids);
        $state['cursor'] = '';
        $state['page'] = 1;
    }

    /**
     * Conversation du premier ticket de la file, page par page. Un ticket supprimé pendant la lecture est
     * retiré et signalé. Au-delà du volume permis, les tickets dont la conversation manque sont laissés :
     * importés sans elle, ils ne la retrouveraient pas au réimport.
     *
     * @param array<string, mixed> $state
     * @param callable(int): array{comments: list<array<string, mixed>>, more: bool} $read
     * @param callable(array<string, mixed>, int): void $complete ticket dont toute la conversation est lue
     */
    protected static function readNextConversation(array &$state, callable $read, callable $complete): void
    {
        if ($state['queue'] !== [] && $state['bytes'] >= self::MAX_BYTES) {
            $state['tickets'] = array_diff_key($state['tickets'], array_flip($state['queue']));
            $state['queue'] = [];
            $state['truncated'] = true;
        }
        $id = (int) ($state['queue'][0] ?? 0);
        if ($id === 0) {
            $state['phase'] = 'people';

            return;
        }
        try {
            $answer = $read($id);
        } catch (HelpDeskError $e) {
            if ($e->getMessage() !== 'api_not_found') {
                throw $e;
            }
            unset($state['tickets'][$id]);
            $state['notes'][] = self::note('ticket_removed', (string) $id);
            $answer = null;
        }
        if ($answer !== null) {
            foreach ($answer['comments'] as $comment) {
                $state['bytes'] += strlen((string) $comment['body']);
                $state['tickets'][$id]['comments'][] = $comment;
            }
            if ($answer['more']) {
                return;
            }
            usort($state['tickets'][$id]['comments'], static fn (array $a, array $b): int => (string) $a['date'] <=> (string) $b['date']);
            $complete($state['tickets'][$id], $id);
        }
        array_shift($state['queue']);
        $state['cursor'] = '';
        $state['page'] = 1;
    }

    /**
     * Premier message : description du ticket s'il est public. Une note interne reste un suivi privé, car
     * le demandeur lit la description de son ticket.
     *
     * @param array<string, mixed> $issue
     */
    protected static function useFirstMessage(array &$issue): void
    {
        $first = 0;
        foreach ($issue['comments'] as $i => $comment) {
            if (trim($comment['body']) === trim((string) $issue['description'])) {
                $first = $i;
                break;
            }
        }
        if (!isset($issue['comments'][$first])) {
            return;
        }
        if ($issue['comments'][$first]['private']) {
            $issue['description'] = '';

            return;
        }
        $issue['description'] = $issue['comments'][$first]['body'];
        array_splice($issue['comments'], $first, 1);
    }

    /**
     * @return array{date: ?string, author_id: int, author: string, author_email: string, body: string, private: bool}
     */
    protected static function comment(string $date, int $authorId, string $body, bool $private, string $author = '', string $email = ''): array
    {
        return [
            'date'         => JiraApiMapper::parseDate($date),
            'author_id'    => $authorId,
            'author'       => $author,
            'author_email' => $email,
            'body'         => trim($body),
            'private'      => $private,
        ];
    }

    /**
     * Noms (et adresses e-mail) d'une liste d'objets.
     *
     * @return array<int, array{name: string, email: string}>
     */
    protected static function people(mixed $rows): array
    {
        $people = [];
        foreach (self::rows($rows) as $row) {
            $people[(int) self::text($row, 'id')] = ['name' => self::text($row, 'name'), 'email' => self::text($row, 'email')];
        }

        return $people;
    }

    /** @return array<int, string> */
    protected static function names(mixed $rows): array
    {
        return array_map(static fn (array $row): string => $row['name'], self::people($rows));
    }

    /** @return list<array<array-key, mixed>> objets d'une liste, sans ce qui n'en est pas un */
    protected static function rows(mixed $rows): array
    {
        return array_values(array_filter(is_array($rows) ? $rows : [], is_array(...)));
    }

    /**
     * Valeur simple d'un champ, '' s'il manque ou s'il a une autre forme.
     *
     * @param array<array-key, mixed> $row
     */
    protected static function text(array $row, string $field): string
    {
        return trim(ItopMapper::text($row[$field] ?? ''));
    }
}
