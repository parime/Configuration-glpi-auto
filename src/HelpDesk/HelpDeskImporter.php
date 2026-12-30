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

use GlpiPlugin\Configurationglpiauto\Import\GenericSource;
use GlpiPlugin\Configurationglpiauto\Import\OrganizationEntities;
use GlpiPlugin\Configurationglpiauto\Import\OrganizationSource;
use GlpiPlugin\Configurationglpiauto\Import\TicketImporter;
use GlpiPlugin\Configurationglpiauto\Itop\ItopQuery;
use GlpiPlugin\Configurationglpiauto\Jira\JiraApiMapper;

/**
 * Issue #575 : import des tickets de Zendesk, Freshdesk et Znuny. Le moteur (aperçu, lots, journal,
 * réimport sans doublon) est celui de tous les imports de tickets ; ici se trouve seulement la lecture
 * en plusieurs appels de la page. Le fichier de l'import en attente contient d'abord la lecture en cours
 * (`reading`), puis les tickets : loadPending() n'en rend donc aucun avant la fin de la lecture.
 */
abstract class HelpDeskImporter extends TicketImporter implements OrganizationSource
{
    use GenericSource;
    use OrganizationEntities;

    /** Outils proposés par la page : clé de l'adresse => import. */
    public const TOOLS = [
        'zendesk'   => ZendeskImporter::class,
        'freshdesk' => FreshdeskImporter::class,
        'znuny'     => ZnunyImporter::class,
    ];

    private readonly string $baseUrl;

    abstract public static function reader(): HelpDeskReader;

    /** @param string|null $baseUrl adresse de l'outil ; celle de l'import en attente par défaut */
    final public function __construct(?string $baseUrl = null)
    {
        $this->sourceName = static::reader()->name();
        $this->baseUrl = $baseUrl ?? (string) (static::pending()['base_url'] ?? '');
    }

    /** Une source par adresse : deux comptes peuvent porter les mêmes numéros de tickets. */
    public function source(): string
    {
        $address = (string) preg_replace('#^https?://#i', '', $this->baseUrl);

        return array_search(static::class, self::TOOLS, true) . ':' . mb_substr(mb_strtolower($address), 0, 200);
    }

    /** Les tickets viennent toujours de l'API, jamais d'un fichier. */
    protected static function parseFile(string $content, array $pending): array
    {
        return ['issues' => [], 'errors' => []];
    }

    public function preview(array $issues, ?int $entitiesId = null): array
    {
        $preview = parent::preview($issues, $entitiesId);
        $preview['statuses'] = self::knownStatuses() + $preview['statuses'];
        $preview['statuses'] = array_intersect_key($preview['statuses'], $preview['summary']['statuses']);

        return $preview;
    }

    /**
     * Statuts choisis dans l'aperçu ; un statut absent du formulaire garde celui proposé pour l'outil.
     *
     * @param list<string> $statuses
     * @param array<mixed> $posted
     * @return array<string, mixed>
     */
    public static function statusMap(array $statuses, array $posted): array
    {
        return self::valueMap($statuses, $posted) + self::knownStatuses();
    }

    /** @return array<string, int|string> statut d'origine => statut GLPI proposé par la lecture */
    private static function knownStatuses(): array
    {
        return (array) (static::pendingData()['statuses'] ?? []);
    }

    /**
     * Commence une lecture avec l'adresse, les dates et l'entité du formulaire. Les identifiants sont
     * contrôlés, pas gardés.
     *
     * @param array<array-key, mixed> $posted
     * @return string|null code du refus, null si la lecture peut commencer
     */
    public static function beginReading(array $posted): ?string
    {
        $entitiesId = is_numeric($posted['entities_id'] ?? null) ? (int) $posted['entities_id'] : 0;
        $address = is_string($posted['base_url'] ?? null) ? $posted['base_url'] : '';
        $baseUrl = JiraApiMapper::normalizeBaseUrl(static::reader()->trimAddress($address), !empty($posted['allow_http']));
        if ($baseUrl === null || static::reader()->credentials($posted) === null || !\Session::haveAccessToEntity($entitiesId)) {
            return 'form_incomplete';
        }
        $dates = ItopQuery::dates($posted);
        if ($dates === null) {
            return 'form_date';
        }
        static::storePendingIssues([], [], $entitiesId);
        static::updatePending(['base_url' => $baseUrl]);
        file_put_contents((string) static::pending()['file'], (string) json_encode(['reading' => static::reader()->begin($dates)]));

        return null;
    }

    /**
     * Lecture en cours, ou null.
     *
     * @return array<string, mixed>|null
     */
    public static function reading(): ?array
    {
        $reading = static::pendingData()['reading'] ?? null;

        return is_array($reading) ? $reading : null;
    }

    /**
     * Continue la lecture avec les identifiants du formulaire. Rien n'est écrit en session : l'appelant
     * peut la libérer avant, pour que les autres pages de la personne restent utilisables.
     *
     * @param array<array-key, mixed> $posted
     * @param (callable(string, array<string, string>, array<string, mixed>|null): array{status: int, body: string, headers: array<string, string>})|null $transport
     * @return array{done: bool, wait: int, error: ?HelpDeskError, reading: array<string, mixed>|null, empty: bool}
     */
    public static function continueReading(
        #[\SensitiveParameter]
        array $posted,
        ?callable $transport = null
    ): array {
        $result = ['done' => false, 'wait' => 0, 'error' => null, 'reading' => null, 'empty' => false];
        $file = (string) (static::pending()['file'] ?? '');
        $credentials = static::reader()->credentials($posted);
        $handle = static::isOurPendingFile($file) ? fopen($file, 'r+') : false;
        if ($handle === false || $credentials === null) {
            return ['error' => new HelpDeskError($handle === false ? 'reading_lost' : 'form_incomplete')] + $result;
        }
        // Un seul appel à la fois : la même page ouverte dans deux onglets lirait deux fois.
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            return ['wait' => 5] + $result;
        }
        $state = json_decode((string) stream_get_contents($handle), true)['reading'] ?? null;
        if (!is_array($state)) {
            return ['done' => true] + $result;
        }
        $api = new HelpDeskApi((string) static::pending()['base_url'], $credentials['headers'], $credentials['body'], $transport);
        $progress = HelpDeskReading::advance(static::reader(), $api, $state);
        $done = $progress['state']['phase'] === 'done';
        $read = $done ? static::reader()->finish($progress['state']) : null;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string) json_encode($read ?? ['reading' => $progress['state']], JSON_INVALID_UTF8_SUBSTITUTE));
        fclose($handle);

        return [
            'done'    => $done,
            'wait'    => $progress['wait'],
            'error'   => $progress['error'],
            'reading' => $done ? null : $progress['state'],
            'empty'   => $read !== null && $read['issues'] === [],
        ];
    }
}
