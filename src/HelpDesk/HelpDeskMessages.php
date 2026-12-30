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
 * Issue #575 : textes affichés pendant et après la lecture d'un outil d'assistance (codes de
 * HelpDeskError et de HelpDeskReader::finish(), avancement).
 */
final class HelpDeskMessages
{
    /** Erreur ou remarque de la lecture, en clair. */
    public static function describe(string $tool, string $code, string $detail = ''): string
    {
        $text = match ($code) {
            'form_incomplete'     => __('Renseignez l\'adresse (HTTPS), les identifiants demandés et une entité à laquelle vous avez accès.', 'configurationglpiauto'),
            'form_date'           => __('Date invalide : utilisez le format AAAA-MM-JJ.', 'configurationglpiauto'),
            'reading_lost'        => __('Lecture introuvable (annulée ou session expirée) : rechargez la page et recommencez.', 'configurationglpiauto'),
            'api_unauthorized'    => sprintf(__('%s refuse l\'accès : vérifiez les identifiants saisis.', 'configurationglpiauto'), $tool),
            'api_forbidden'       => sprintf(__('%s refuse cette lecture : le compte n\'a pas les droits nécessaires.', 'configurationglpiauto'), $tool),
            'api_not_found'       => sprintf(__('API introuvable à cette adresse : vérifiez l\'adresse de %s, sans redirection.', 'configurationglpiauto'), $tool),
            'api_refused'         => sprintf(__('%s refuse la demande.', 'configurationglpiauto'), $tool),
            'api_unexpected'      => sprintf(__('Réponse inattendue : ce n\'est pas l\'API de %s.', 'configurationglpiauto'), $tool),
            'api_unreachable'     => sprintf(__('%s ne répond pas (réseau, proxy, certificat ou service en panne).', 'configurationglpiauto'), $tool),
            'api_not_allowed'     => __('Adresse refusée par les réglages de sécurité de GLPI.', 'configurationglpiauto'),
            'api_private_network' => sprintf(
                __('GLPI refuse par défaut les appels vers un réseau privé. Pour un serveur interne, un administrateur ajoute %s à la constante GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS (fichier config/local_define.php).', 'configurationglpiauto'),
                HelpDeskConnection::class
            ),
            'missing_key_or_summary' => __('Ticket sans référence ou sans titre : ignoré.', 'configurationglpiauto'),
            'ticket_removed'      => __('Ticket supprimé pendant la lecture : ignoré.', 'configurationglpiauto'),
            'list_forbidden'      => __('Liste illisible avec ce compte : les noms correspondants manquent.', 'configurationglpiauto'),
            'truncated'           => __('Limite atteinte : seuls les premiers tickets sont repris, choisissez des dates plus proches pour le reste.', 'configurationglpiauto'),
            'attachments_skipped' => __('Pièces jointes non reprises : elles restent dans l\'outil d\'origine.', 'configurationglpiauto'),
            default               => $code,
        };

        return $text . ($detail !== '' ? ' (' . $detail . ')' : '');
    }

    /**
     * Avancement d'une lecture : texte et pourcentage (null tant que le total est inconnu).
     *
     * @param array<string, mixed> $reading HelpDeskImporter::reading()
     * @return array{message: string, percent: int|null}
     */
    public static function progress(array $reading): array
    {
        $total = (int) $reading['total'];
        if ($total === 0) {
            return [
                'message' => sprintf(__('Lecture des tickets : %d lu(s).', 'configurationglpiauto'), count($reading['tickets'])),
                'percent' => null,
            ];
        }
        $done = $total - count($reading['queue']);

        return [
            'message' => sprintf(__('Lecture des conversations : %1$d ticket(s) sur %2$d.', 'configurationglpiauto'), $done, $total),
            'percent' => (int) floor(100 * $done / $total),
        ];
    }

    /**
     * Réponse de ajax/helpdesk_read.php.
     *
     * @param array{done: bool, wait: int, error: ?HelpDeskError, reading: array<string, mixed>|null, empty: bool} $result
     * @return array{done: bool, wait: int, error: string, message: string, percent: int|null}
     */
    public static function answer(string $tool, array $result): array
    {
        $progress = $result['reading'] === null
            ? ['message' => '', 'percent' => $result['done'] ? 100 : null]
            : self::progress($result['reading']);
        if ($result['wait'] > 0 && $result['reading'] !== null) {
            $progress['message'] .= ' ' . sprintf(__('Pause de %1$d s pour respecter la limite de %2$s.', 'configurationglpiauto'), $result['wait'], $tool);
        }

        return [
            'done'  => $result['done'],
            'wait'  => $result['wait'],
            'error' => $result['error'] === null ? '' : self::describe($tool, $result['error']->getMessage(), $result['error']->detail),
        ] + $progress;
    }
}
