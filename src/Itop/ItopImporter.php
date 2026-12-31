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

use GlpiPlugin\Configurationglpiauto\Import\GenericSource;
use GlpiPlugin\Configurationglpiauto\Import\OrganizationEntities;
use GlpiPlugin\Configurationglpiauto\Import\OrganizationSource;
use GlpiPlugin\Configurationglpiauto\Import\TicketImporter;

/**
 * Issue #617 : import des demandes et incidents d'iTop, lus par ItopApiClient, en tickets GLPI. Le
 * moteur (aperçu, lots, journal, réimport sans doublon) est commun à tous les imports de tickets ;
 * seules les organisations, proposées en entités, sont propres à iTop.
 */
final class ItopImporter extends TicketImporter implements OrganizationSource
{
    use GenericSource;
    use OrganizationEntities;

    protected const SESSION_KEY = 'plugin_configurationglpiauto_itop_import';

    protected const LAST_KEY = 'plugin_configurationglpiauto_itop_import_last';

    protected const FILE_PREFIX = 'itop-import';

    private readonly string $baseUrl;

    /** @param string|null $baseUrl adresse d'iTop ; celle de l'import en attente par défaut */
    public function __construct(?string $baseUrl = null)
    {
        $this->sourceName = 'iTop';
        $this->baseUrl = $baseUrl ?? (string) (self::pending()['base_url'] ?? '');
    }

    /** Une source par iTop : deux installations peuvent porter les mêmes références de tickets. */
    public function source(): string
    {
        $address = (string) preg_replace('#^https?://#i', '', $this->baseUrl);

        return 'itop:' . mb_substr(mb_strtolower($address), 0, 200);
    }

    /** Les tickets d'iTop viennent toujours de l'API (storePendingIssues()), jamais d'un fichier. */
    protected static function parseFile(string $content, array $pending): array
    {
        return ['issues' => [], 'errors' => []];
    }

    /**
     * Éléments de configuration lus avec les tickets.
     *
     * @return array{assets: list<array{organization: string, cells: array<string, string>}>,
     *     software: list<array{name: string, vendor: string, version: string}>}
     */
    public static function pendingAssets(): array
    {
        $data = self::pendingData();

        return [
            'assets'   => array_values((array) ($data['assets'] ?? [])),
            'software' => array_values((array) ($data['software'] ?? [])),
        ];
    }

    public function preview(array $issues, ?int $entitiesId = null): array
    {
        $preview = parent::preview($issues, $entitiesId);
        foreach (array_keys($preview['statuses']) as $status) {
            $preview['statuses'][$status] = ItopMapper::defaultStatus((string) $status);
        }

        return $preview;
    }

    /**
     * Statuts choisis dans l'aperçu ; un état absent du formulaire garde le statut proposé pour iTop.
     *
     * @param list<string> $statuses
     * @param array<mixed> $posted
     * @return array<string, mixed>
     */
    public static function statusMap(array $statuses, array $posted): array
    {
        $map = self::valueMap($statuses, $posted);
        foreach ($statuses as $status) {
            $map[$status] ??= ItopMapper::defaultStatus($status);
        }

        return $map;
    }
}
