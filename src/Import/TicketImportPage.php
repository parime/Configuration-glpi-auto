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

namespace GlpiPlugin\Configurationglpiauto\Import;

use CommonITILObject;
use Entity;
use Html;
use ITILCategory;
use Session;
use Ticket;

/**
 * Issue #617 : ce que partagent les pages d'import de tickets (Jira, CSV, iTop) : annulation, journal,
 * enchaînement des lots, données d'avancement et de résultat, libellés des correspondances.
 */
final class TicketImportPage
{
    /**
     * @param class-string<TicketImporter> $importer
     * @param string $logName début du nom du journal téléchargé
     */
    public function __construct(
        private readonly string $url,
        private readonly string $importer,
        private readonly string $logName
    ) {
    }

    /** Adresse d'une étape de la page, qui peut déjà porter un paramètre (« ?source=zendesk »). */
    public function link(string $query): string
    {
        return $this->url . (str_contains($this->url, '?') ? '&' : '?') . $query;
    }

    /** Annulation et téléchargement du journal, demandés depuis n'importe quelle étape. */
    public function handleCommonActions(): void
    {
        $importer = $this->importer;
        if (isset($_POST['cancel'])) {
            // Import par lots en cours : on l'arrête, les tickets déjà importés et le journal restent.
            if ($importer::job() !== null) {
                $importer::abandonJob();
                Html::redirect($this->link('step=result'));
            }
            $importer::forgetPending();
            Html::redirect($this->url);
        }
        // Journal CSV du dernier import (ou de l'import en cours).
        if (isset($_GET['download_log'])) {
            $log = $importer::logFile();
            if ($log === '') {
                Html::redirect($this->url);
            }
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $this->logName . '-' . date('Ymd-His') . '.csv"');
            header('Content-Length: ' . (string) filesize($log));
            readfile($log);
            exit;
        }
    }

    /** Lot suivant de l'import en cours, puis page d'avancement ou de résultat. */
    public function handleContinue(): void
    {
        if (!isset($_POST['continue_import'])) {
            return;
        }
        $importer = $this->importer;
        if ($importer::job() === null) {
            Html::redirect($this->url);
        }
        if (!Session::haveAccessToEntity($importer::pendingEntity())) {
            $importer::abandonJob();
            Html::redirect($this->link('step=result'));
        }
        $done = (new $importer())->runNextBatch();
        Html::redirect($this->link($done ? 'step=result' : 'step=run'));
    }

    /**
     * Import en attente, ou retour à la première étape s'il a expiré.
     *
     * @return array{issues: list<array<string, mixed>>, errors: list<array{line: int, message: string}>}
     */
    public function requirePending(): array
    {
        $parsed = $this->importer::loadPending();
        if ($parsed === null || !Session::haveAccessToEntity($this->importer::pendingEntity())) {
            $this->fail(__('Fichier d\'import expiré : recommencez.', 'configurationglpiauto'));
        }

        return $parsed;
    }

    /**
     * Issues #617 et #575 : entités de l'aperçu, puis import par lots des tickets avec les correspondances
     * choisies. Le matériel d'iTop est importé entre les deux ($between).
     *
     * @param array{issues: list<array<string, mixed>>, errors: list<array{line: int, message: string}>} $parsed
     * @param array<string, array{tickets: int, assets: int, entity: int, found: bool}> $organizations
     * @param array<array-key, mixed> $posted formulaire de l'aperçu
     * @param (callable(array<string, array{entities_id: int, itilcategories_id: int}>): array{notes: list<string>, errors: list<string>})|null $between
     */
    public function startWithOrganizations(array $parsed, array $organizations, array $posted, ?callable $between = null): never
    {
        $importer = $this->importer;
        if (!is_subclass_of($importer, OrganizationSource::class)) {
            throw new \LogicException($importer . ' : import sans organisations.');
        }
        $entitiesId = $importer::pendingEntity();
        $choice = static fn (string $name): array => (array) ($posted[$name] ?? []);
        $entities = $importer::entityMap($organizations, $choice('project_entity'), $choice('project_create'), $entitiesId);
        $notes = [];
        $errors = [];
        if ($entities['created'] !== []) {
            $notes[] = sprintf(__('Entités créées : %s', 'configurationglpiauto'), implode(', ', $entities['created']));
        }
        if ($entities['refused'] !== []) {
            $errors[] = sprintf(__('Entités refusées par GLPI : %s', 'configurationglpiauto'), implode(', ', $entities['refused']));
        }
        $more = $between === null ? ['notes' => [], 'errors' => []] : $between($entities['map']);
        $values = static fn (string $field): array => self::values($parsed['issues'], $field);
        $importer::startJob([
            'status_map'       => $importer::statusMap($values('status'), $choice('status_map')),
            'type_map'         => $importer::valueMap($values('type'), $choice('type_map')),
            'import_labels'    => !empty($posted['import_labels']),
            'project_map'      => $entities['map'],
            'qualify_security' => !empty($posted['qualify_security']),
            'value_maps'       => [
                'priority' => array_map('intval', $importer::valueMap($values('priority'), $choice('priority_map'))),
                'category' => $importer::categoryMap($values('category'), $choice('category_map'), $entitiesId),
            ],
        ], count($parsed['issues']));
        $importer::addJobNotes(array_merge($notes, $more['notes']), array_merge($errors, $more['errors']));
        Html::redirect($this->link('step=run'));
    }

    /** Message d'erreur, puis retour à la première étape. */
    public function fail(string $message): never
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
        Html::redirect($this->url);
    }

    /**
     * Données de la page d'avancement (y compris après une interruption) ou de résultat, null si
     * l'import n'en est pas là.
     *
     * @return array<string, mixed>|null
     */
    public function progress(string $step): ?array
    {
        $job = $this->importer::job();
        $last = $this->importer::last();
        $logUrl = $this->link('download_log=1');
        if ($job !== null) {
            return [
                'step'       => 'run',
                'job'        => [
                    'done'    => (int) $job['cursor'],
                    'total'   => (int) $job['total'],
                    'percent' => (int) $job['total'] > 0 ? (int) floor(100 * (int) $job['cursor'] / (int) $job['total']) : 100,
                    'result'  => $job['result'],
                    'resumed' => $step !== 'run',
                ],
                'batch_size' => TicketImporter::BATCH_SIZE,
                'log_url'    => $logUrl,
            ];
        }

        return $step !== 'result' || $last === null ? null : [
            'step'        => 'result',
            'result'      => $last['result'],
            'total'       => (int) $last['total'],
            'log'         => $this->importer::logLines(),
            'log_url'     => $logUrl,
            'tickets_url' => Ticket::getSearchURL(),
        ];
    }

    /**
     * Lignes du tableau des organisations de l'aperçu (templates/import/_organizations.html.twig).
     *
     * @param array<string, array{tickets: int, assets: int, entity: int, found: bool}> $organizations
     * @return list<array<string, mixed>>
     */
    public static function organizationRows(array $organizations, bool $canCreateEntity): array
    {
        $rows = [];
        foreach ($organizations as $name => $organization) {
            $key = TicketMapping::projectKey((string) $name);
            $rows[] = [
                'name'       => (string) $name,
                'key'        => $key,
                'tickets'    => $organization['tickets'],
                'assets'     => $organization['assets'],
                'found'      => $organization['found'],
                'can_create' => $canCreateEntity && !$organization['found'],
                'dropdown'   => Entity::dropdown([
                    'name'    => 'project_entity[' . $key . ']',
                    'width'   => '100%',
                    'value'   => $organization['entity'],
                    'entity'  => $_SESSION['glpiactiveentities'],
                    'display' => false,
                    'comments' => false,
                    'rand'    => random_int(1, 999_999_999),
                ]),
            ];
        }

        return $rows;
    }

    /**
     * Libellés des listes de l'aperçu.
     *
     * @return array{status_labels: array<int|string, string>, type_labels: array<int, string>, priority_labels: array<int, string>}
     */
    public static function labels(): array
    {
        $priorities = [];
        foreach ([5, 4, 3, 2, 1] as $priority) {
            $priorities[$priority] = CommonITILObject::getPriorityName($priority);
        }

        return [
            'status_labels'   => [
                TicketMapping::STATUS_NEW          => __('Nouveau', 'configurationglpiauto'),
                TicketMapping::STATUS_ASSIGNED     => __('En cours (attribué)', 'configurationglpiauto'),
                TicketMapping::STATUS_WAITING      => __('En attente', 'configurationglpiauto'),
                TicketMapping::STATUS_SOLVED       => __('Résolu', 'configurationglpiauto'),
                TicketMapping::STATUS_CLOSED       => __('Clos', 'configurationglpiauto'),
                TicketMapping::STATUS_NOT_RETAINED => __('Clos: « Demande non retenue »', 'configurationglpiauto'),
            ],
            'type_labels'     => [
                TicketMapping::TYPE_INCIDENT => __('Incident', 'configurationglpiauto'),
                TicketMapping::TYPE_REQUEST  => __('Demande', 'configurationglpiauto'),
            ],
            'priority_labels' => $priorities,
        ];
    }

    /**
     * Valeurs distinctes d'un champ des tickets.
     *
     * @param list<array<string, mixed>> $issues
     * @return list<string>
     */
    public static function values(array $issues, string $field): array
    {
        return array_values(array_unique(array_map(
            static fn (array $issue): string => (string) ($issue[$field] ?? ''),
            $issues
        )));
    }

    /**
     * Tableaux de correspondance de l'aperçu (templates/import/_value_maps.html.twig).
     *
     * @param array<string, mixed> $preview TicketImporter::preview()
     * @param array<string, mixed> $values GenericSource::previewValues()
     * @return array{values: array<string, mixed>, statuses: list<array<string, mixed>>, types: list<array<string, mixed>>,
     *     priorities: list<array<string, mixed>>, categories: list<array<string, mixed>>}
     */
    public static function valueMaps(array $preview, array $values, int $entitiesId): array
    {
        $categories = [];
        foreach ($values['categories'] as $value => $category) {
            $categories[] = [
                'value'    => (string) $value,
                'count'    => $category['count'],
                'dropdown' => ITILCategory::dropdown([
                    'name'    => 'category_map[' . TicketMapping::projectKey((string) $value) . ']',
                    'width'   => '100%',
                    'value'   => $category['default'],
                    'entity'  => $entitiesId,
                    'display' => false,
                    'comments' => false,
                    'rand'    => random_int(1, 999_999_999),
                ]),
            ];
        }

        return [
            'values'     => $values,
            'statuses'   => self::rows($preview['statuses'], $preview['summary']['statuses']),
            'types'      => self::rows($preview['types'], $preview['summary']['types']),
            'priorities' => self::rows(
                array_map(static fn (array $priority): int => $priority['default'], $values['priorities']),
                array_map(static fn (array $priority): int => $priority['count'], $values['priorities'])
            ),
            'categories' => $categories,
        ];
    }

    /**
     * @param array<array-key, int|string> $defaults valeur d'origine => choix proposé
     * @param array<array-key, int> $counts
     * @return list<array{value: string, empty: bool, key: string, count: int, default: int|string}>
     */
    private static function rows(array $defaults, array $counts): array
    {
        $rows = [];
        foreach ($defaults as $value => $default) {
            // « - » : cellule vide (TicketMapping::summarize()), à qui l'on peut aussi donner une valeur.
            $rows[] = [
                'value'   => (string) $value,
                'empty'   => $value === '-',
                'key'     => TicketMapping::projectKey($value === '-' ? '' : (string) $value),
                'count'   => (int) ($counts[$value] ?? 0),
                'default' => $default,
            ];
        }

        return $rows;
    }
}
