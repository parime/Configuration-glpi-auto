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

/**
 * Import dont les tickets portent une organisation, proposée en entité (iTop, Zendesk, Freshdesk, Znuny).
 * Fourni par les traits GenericSource et OrganizationEntities, utilisé par TicketImportPage.
 */
interface OrganizationSource
{
    /**
     * @param array<string, array{tickets: int, assets: int, entity: int, found: bool}> $organizations
     * @param array<mixed> $entities
     * @param array<mixed> $create
     * @return array{map: array<string, array{entities_id: int, itilcategories_id: int}>, created: list<string>,
     *     refused: list<string>}
     */
    public static function entityMap(array $organizations, array $entities, array $create, int $defaultEntity): array;

    /**
     * @param list<string> $statuses
     * @param array<mixed> $posted
     * @return array<string, mixed>
     */
    public static function statusMap(array $statuses, array $posted): array;

    /**
     * @param list<string> $values
     * @param array<mixed> $posted
     * @return array<string, mixed>
     */
    public static function valueMap(array $values, array $posted): array;

    /**
     * @param list<string> $values
     * @param array<mixed> $posted
     * @return array<string, int>
     */
    public static function categoryMap(array $values, array $posted, int $entitiesId): array;
}
