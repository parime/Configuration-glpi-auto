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

namespace GlpiPlugin\Configurationglpiauto\Itop;

use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;

/**
 * Issue #617 : objets rendus par `core/get` ramenés à la forme des autres imports (TicketImporter pour
 * les tickets, AssetImporter pour le matériel). Sans dépendance à GLPI (testé unitairement).
 *
 * Attributs lus : modèles de données officiels d'iTop 3.2.2, modules itop-tickets, itop-request-mgmt,
 * itop-request-mgmt-itil, itop-incident-mgmt-itil et itop-config-mgmt
 * (https://github.com/Combodo/iTop/tree/3.2.2/datamodels/2.x). Journaux : ormCaseLog::GetForJSON().
 */
final class ItopMapper
{
    private const TICKET = [
        'ref', 'title', 'description', 'status', 'priority', 'org_name', 'caller_id', 'caller_id_friendlyname',
        'agent_id', 'agent_id_friendlyname', 'team_name', 'service_name', 'servicesubcategory_name', 'start_date',
        'resolution_date', 'close_date', 'solution', 'public_log', 'private_log',
    ];

    /** Classes de tickets lues => attributs demandés. */
    public const TICKET_FIELDS = [
        'UserRequest' => [...self::TICKET, 'request_type'],
        'Incident'    => self::TICKET,
    ];

    private const DEVICE = [
        'name', 'description', 'organization_name', 'status', 'serialnumber', 'asset_number', 'location_name',
        'brand_name', 'model_name', 'purchase_date', 'end_of_warranty',
    ];

    /** Éléments de configuration lus => attributs demandés. */
    public const ASSET_FIELDS = [
        'Server'   => self::DEVICE,
        'PC'       => [...self::DEVICE, 'type'],
        'Software' => ['name', 'vendor', 'version'],
    ];

    /** État d'un ticket iTop => statut GLPI proposé. */
    private const STATUSES = [
        'new'                  => TicketMapping::STATUS_NEW,
        'escalated_tto'        => TicketMapping::STATUS_NEW,
        'waiting_for_approval' => TicketMapping::STATUS_WAITING,
        'approved'             => TicketMapping::STATUS_NEW,
        'rejected'             => TicketMapping::STATUS_NOT_RETAINED,
        'assigned'             => TicketMapping::STATUS_ASSIGNED,
        'escalated_ttr'        => TicketMapping::STATUS_ASSIGNED,
        'pending'              => TicketMapping::STATUS_WAITING,
        'resolved'             => TicketMapping::STATUS_SOLVED,
        'closed'               => TicketMapping::STATUS_CLOSED,
    ];

    /** Priorité d'iTop (1 : la plus haute) => mot reconnu par TicketMapping::defaultPriority(). */
    private const PRIORITIES = ['1' => 'critical', '2' => 'high', '3' => 'medium', '4' => 'low'];

    /** Mois de garantie au-delà desquels la date de fin est jugée fausse (voir AssetTableParser). */
    private const MAX_WARRANTY = 600;

    public static function defaultStatus(string $status): int|string
    {
        return self::STATUSES[$status] ?? TicketMapping::defaultStatus($status);
    }

    /**
     * Tickets lus, sans doublon de référence ; un ticket sans référence ou sans titre est signalé.
     *
     * @param list<array{class: string, key: string, fields: array<string, mixed>}> $objects
     * @param array{ids: array<int, string>, names: array<string, string>} $emails
     * @param list<array{line: int, message: string, detail: string}> $errors complété
     * @return list<array<string, mixed>>
     */
    public static function tickets(array $objects, array $emails, array &$errors): array
    {
        $issues = [];
        foreach ($objects as $object) {
            $issue = self::ticket($object, $emails);
            if ($issue['key'] === '' || $issue['summary'] === '') {
                $errors[] = ['line' => 0, 'message' => 'missing_key_or_summary', 'detail' => $object['class'] . '::' . $object['key']];
                continue;
            }
            $issues[$issue['key']] ??= $issue;
        }

        return array_values($issues);
    }

    /**
     * @param array{class: string, key: string, fields: array<string, mixed>} $object
     * @param array{ids: array<int, string>, names: array<string, string>} $emails
     * @return array<string, mixed>
     */
    private static function ticket(array $object, array $emails): array
    {
        $get = static fn (string $field): string => trim(self::text($object['fields'][$field] ?? ''));
        $comments = array_merge(
            self::log($object['fields']['public_log'] ?? null, false, $emails['names']),
            self::log($object['fields']['private_log'] ?? null, true, $emails['names'])
        );
        usort($comments, static fn (array $a, array $b): int => (string) $a['date'] <=> (string) $b['date']);

        return [
            'key'            => mb_substr($get('ref'), 0, 100),
            'summary'        => mb_substr($get('title'), 0, 255),
            'description'    => self::htmlToText($get('description')),
            'type'           => $object['class'] === 'Incident' ? 'incident' : ($get('request_type') ?: 'service_request'),
            'status'         => $get('status'),
            'priority'       => self::PRIORITIES[$get('priority')] ?? $get('priority'),
            'project'        => $get('org_name'),
            'category'       => implode(' > ', array_filter([$get('service_name'), $get('servicesubcategory_name')], static fn (string $name): bool => $name !== '')),
            'group'          => $get('team_name'),
            'reporter'       => $get('caller_id_friendlyname'),
            'reporter_email' => $emails['ids'][(int) $get('caller_id')] ?? '',
            'assignee'       => $get('agent_id_friendlyname'),
            'assignee_email' => $emails['ids'][(int) $get('agent_id')] ?? '',
            'created'        => CsvReader::parseDate($get('start_date')),
            'resolved'       => CsvReader::parseDate($get('resolution_date')) ?? CsvReader::parseDate($get('close_date')),
            'closed'         => CsvReader::parseDate($get('close_date')),
            'solution'       => self::htmlToText($get('solution')),
            'labels'         => [],
            'comments'       => $comments,
        ];
    }

    /**
     * Entrées d'un journal ; celles du journal privé deviennent des suivis privés.
     *
     * @param array<string, string> $emails nom => adresse
     * @return list<array{date: ?string, author: string, author_email: string, body: string, private: bool}>
     */
    private static function log(mixed $log, bool $private, array $emails): array
    {
        $comments = [];
        foreach (self::entries($log) as $entry) {
            // `message` est déjà en texte ; `message_html` seul dans les versions qui le laissent vide.
            $body = trim(self::text($entry['message'] ?? ''));
            $body = $body !== '' ? $body : self::htmlToText(self::text($entry['message_html'] ?? ''));
            if ($body === '') {
                continue;
            }
            $author = trim(self::text($entry['user_login'] ?? ''));
            $comments[] = [
                'date'         => CsvReader::parseDate(self::text($entry['date'] ?? '')),
                'author'       => $author,
                'author_email' => $emails[$author] ?? '',
                'body'         => $body,
                'private'      => $private,
            ];
        }

        return $comments;
    }

    /** @return list<array<array-key, mixed>> */
    private static function entries(mixed $log): array
    {
        $entries = is_array($log) && is_array($log['entries'] ?? null) ? $log['entries'] : [];

        return array_values(array_filter($entries, is_array(...)));
    }

    /**
     * Identifiants des personnes (demandeurs, agents) et des comptes (auteurs du journal) cités.
     *
     * @param list<array{class: string, key: string, fields: array<string, mixed>}> $objects
     * @return array{persons: list<int>, users: list<int>}
     */
    public static function people(array $objects): array
    {
        $persons = [];
        $users = [];
        foreach ($objects as $object) {
            foreach (['caller_id', 'agent_id'] as $field) {
                $persons[(int) self::text($object['fields'][$field] ?? '')] = true;
            }
            foreach (['public_log', 'private_log'] as $field) {
                foreach (self::entries($object['fields'][$field] ?? null) as $entry) {
                    $users[(int) self::text($entry['user_id'] ?? '')] = true;
                }
            }
        }
        unset($persons[0], $users[0]);

        return ['persons' => array_keys($persons), 'users' => array_keys($users)];
    }

    /**
     * Matériel sous la forme d'une ligne d'AssetTableParser, avec son organisation.
     *
     * @param array{class: string, key: string, fields: array<string, mixed>} $object
     * @return array{organization: string, cells: array<string, string>}
     */
    public static function asset(array $object): array
    {
        $get = static fn (string $field): string => trim(self::text($object['fields'][$field] ?? ''));
        $origin = sprintf('iTop : %s::%s (%s)', $object['class'], $object['key'], $get('status'));
        $warranty = self::months($get('purchase_date'), $get('end_of_warranty'));

        return [
            'organization' => $get('organization_name'),
            'cells'        => [
                'name'          => $get('name'),
                'serial'        => $get('serialnumber'),
                'asset_tag'     => $get('asset_number'),
                'category'      => match ($get('type')) {
                    'laptop'  => 'Laptop',
                    'desktop' => 'Desktop',
                    default   => $object['class'],
                },
                'manufacturer'  => $get('brand_name'),
                'model'         => $get('model_name'),
                'location'      => $get('location_name'),
                'purchase_date' => $get('purchase_date'),
                'warranty'      => $warranty,
                'comment'       => trim(self::htmlToText($get('description')) . "\n" . $origin),
            ],
        ];
    }

    /**
     * @param array{class: string, key: string, fields: array<string, mixed>} $object
     * @return array{name: string, vendor: string, version: string}
     */
    public static function software(array $object): array
    {
        return [
            'name'    => trim(self::text($object['fields']['name'] ?? '')),
            'vendor'  => trim(self::text($object['fields']['vendor'] ?? '')),
            'version' => trim(self::text($object['fields']['version'] ?? '')),
        ];
    }

    /** Durée de garantie en mois entiers, '' sans les deux dates. */
    private static function months(string $from, string $to): string
    {
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if ($start === false || $end === false || $end <= $start) {
            return '';
        }
        $duration = $start->diff($end);
        $months = 12 * $duration->y + $duration->m;

        return $months > 0 && $months <= self::MAX_WARRANTY ? (string) $months : '';
    }

    /**
     * Texte d'un champ mis en forme par iTop (HTML depuis iTop 2.3) : paragraphes, listes et sauts de
     * ligne gardés, mise en forme et images retirées.
     */
    public static function htmlToText(string $html): string
    {
        if (!str_contains($html, '<') && !str_contains($html, '&')) {
            return trim($html);
        }
        $text = (string) preg_replace('/\s+/u', ' ', $html);
        $text = (string) preg_replace('#<li\b[^>]*>#i', "\n- ", $text);
        $text = (string) preg_replace('#<br\s*/?>|</(?:p|div|h[1-6]|tr|ul|ol|table|pre|blockquote)>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \x{00A0}]*\n[ \x{00A0}]*/u', "\n", $text);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }

    /** Valeur simple d'un attribut, '' pour toute autre forme. */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
