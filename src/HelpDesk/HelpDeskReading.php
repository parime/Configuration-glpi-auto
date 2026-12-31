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

/**
 * Issue #575 : lecture longue, découpée pour ne jamais atteindre le délai d'exécution de PHP ni celui du
 * serveur web. Chaque appel de la page fait des requêtes pendant BUDGET secondes au plus (une requête en
 * cours finit dans HelpDeskApi::TIMEOUT), puis rend la main avec le temps à attendre ; le navigateur
 * rappelle avec les identifiants encore dans son formulaire, que le serveur n'enregistre donc jamais.
 * Une attente demandée par l'éditeur (429, `Retry-After`) se passe dans le navigateur, pas dans PHP.
 */
final class HelpDeskReading
{
    public const BUDGET = 10.0;

    /** Échecs de suite (coupure, erreur du serveur) avant de le dire à l'écran. */
    private const MAX_ATTEMPTS = 3;

    /**
     * @param array<string, mixed> $state
     * @param (callable(): float)|null $clock heure en secondes
     * @return array{state: array<string, mixed>, wait: int, error: ?HelpDeskError}
     */
    public static function advance(HelpDeskReader $reader, HelpDeskApi $api, array $state, ?callable $clock = null): array
    {
        $clock ??= static fn (): float => microtime(true);
        $start = $clock();
        while ($state['phase'] !== 'done') {
            $now = $clock();
            if ($state['not_before'] > $now) {
                return ['state' => $state, 'wait' => (int) ceil($state['not_before'] - $now), 'error' => null];
            }
            if ($now - $start >= self::BUDGET) {
                break;
            }
            try {
                $reader->step($state, $api);
                $state['attempts'] = 0;
                $pause = max((float) $state['pause'], (float) $api->pause());
                $state['pause'] = 0;
                $state['not_before'] = $pause > 0 ? $clock() + $pause : 0;
            } catch (HelpDeskError $e) {
                $limited = $e->getMessage() === 'api_rate_limited';
                $state['attempts'] += $limited ? 0 : 1;
                if ($e->retryAfter === null || $state['attempts'] >= self::MAX_ATTEMPTS) {
                    // Ce qui est lu est gardé : la lecture peut reprendre à cette étape.
                    $state['attempts'] = 0;

                    return ['state' => $state, 'wait' => 0, 'error' => $e];
                }
                if (!$limited) {
                    $reader->slowDown($state);
                }
                $state['not_before'] = $clock() + $e->retryAfter;
            }
        }

        return ['state' => $state, 'wait' => 0, 'error' => null];
    }
}
