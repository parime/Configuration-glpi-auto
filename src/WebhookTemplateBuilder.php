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

namespace GlpiPlugin\Configurationglpiauto;

use CommonITILObject;
use Ticket;
use Webhook;

/**
 * Issue #471 : modèles de webhooks natifs de GLPI (Configuration > Webhooks) prêts à l'emploi pour
 * Microsoft Teams, Mattermost et un SIEM, sur deux cas : nouveau ticket critique (priorité très
 * haute ou majeure) et ticket modifié alors que son temps de résolution est dépassé.
 *
 * Rien ne part par défaut :
 * - chaque webhook est créé désactivé (`is_active` = 0) ;
 * - son adresse est un exemple en `.invalid` (RFC 2606 : jamais résolu), que l'administrateur
 *   remplace par l'adresse fournie par Teams, Mattermost ou le SIEM ;
 * - aucun secret n'est saisi : GLPI génère lui-même la clé de signature (`X-GLPI-signature`) et la
 *   chiffre (Webhook::handleInput(), GLPIKey) ;
 * - un webhook du même nom n'est jamais modifié ni remplacé (relancer l'assistant ne touche pas
 *   à un webhook déjà réglé par l'administrateur).
 *
 * API vérifiée dans le cœur de GLPI 11.0 et 12.0 (src/Webhook.php, Glpi/Search/FilterableTrait.php) :
 * table `glpi_webhooks` identique (12.0 ajoute seulement `pinned_version`, rempli par GLPI),
 * événements `new`/`update`/`delete` pour tout type, filtre par critères de recherche
 * (`saveFilter()`), charge utile en gabarit Twig restreint (`payload`, `use_default_payload` = 0)
 * sur les champs de l'API (`item.id`, `item.name`, `item.priority`, `item.status.name`,
 * `item.entity.completename`). Options de recherche des tickets : 3 = priorité, 82 = temps de
 * résolution dépassé.
 *
 * Formats des destinataires, d'après leur documentation officielle :
 * - Teams (Workflows, les connecteurs Office 365 ont été retirés) : message avec une carte
 *   adaptative, https://learn.microsoft.com/en-us/microsoftteams/platform/webhooks-and-connectors/how-to/add-incoming-webhook
 * - Mattermost : `{"text": "..."}` en Markdown,
 *   https://docs.mattermost.com/developers/integrate/webhooks/incoming
 * - SIEM : charge utile JSON complète de GLPI (`item` et `event`), signée.
 */
class WebhookTemplateBuilder
{
    /** Adresse d'exemple, jamais résolue (domaine réservé `.invalid`). */
    public const PLACEHOLDER_URL = 'https://webhook.exemple.invalid/remplacez-par-l-adresse-du-destinataire';

    public const TARGET_TEAMS = 'teams';
    public const TARGET_MATTERMOST = 'mattermost';
    public const TARGET_SIEM = 'siem';

    public const SCENARIO_CRITICAL = 'critical';
    public const SCENARIO_LATE = 'late';

    /** Réglage de l'assistant qui active chaque destinataire. */
    public const TARGET_FIELDS = [
        self::TARGET_TEAMS      => 'webhook_teams_enabled',
        self::TARGET_MATTERMOST => 'webhook_mattermost_enabled',
        self::TARGET_SIEM       => 'webhook_siem_enabled',
    ];

    /** Option de recherche des tickets : priorité. */
    private const OPTION_PRIORITY = 3;

    /** Option de recherche des tickets : temps de résolution dépassé. */
    private const OPTION_TTR_LATE = 82;

    /**
     * @return int nombre de webhooks créés ou déjà présents (jamais modifiés)
     */
    public function build(Config $config): int
    {
        if (empty($config->fields['webhook_templates_enabled'])) {
            return 0;
        }

        $count = 0;
        foreach (self::getTemplates($config) as $template) {
            $webhook = new Webhook();
            if (Lookup::loadFirst($webhook, ['name' => $template['name']])) {
                $count++;
                continue;
            }
            $id = $webhook->add([
                'name'                => $template['name'],
                'comment'             => $template['comment'],
                'entities_id'         => 0,
                'is_recursive'        => 1,
                'itemtype'            => Ticket::class,
                'event'               => $template['event'],
                'url'                 => self::PLACEHOLDER_URL,
                'http_method'         => 'post',
                'use_default_payload' => $template['payload'] === null ? 1 : 0,
                'payload'             => $template['payload'] ?? '',
                'is_active'           => 0,
            ]);
            if (!$id) {
                continue;
            }
            $webhook->saveFilter($template['criteria']);
            $count++;
        }

        return $count;
    }

    /**
     * Modèles à créer pour les destinataires cochés.
     *
     * @return list<array{target: string, scenario: string, name: string, comment: string, event: string,
     *     payload: ?string, criteria: list<array<string, mixed>>}>
     */
    public static function getTemplates(Config $config): array
    {
        $templates = [];
        foreach (self::TARGET_FIELDS as $target => $field) {
            if (empty($config->fields[$field])) {
                continue;
            }
            foreach ([self::SCENARIO_CRITICAL, self::SCENARIO_LATE] as $scenario) {
                $templates[] = [
                    'target'   => $target,
                    'scenario' => $scenario,
                    'name'     => self::name($target, $scenario),
                    'comment'  => self::comment($target),
                    'event'    => $scenario === self::SCENARIO_CRITICAL ? 'new' : 'update',
                    'payload'  => self::payload($target, $scenario),
                    'criteria' => self::criteria($scenario),
                ];
            }
        }

        return $templates;
    }

    /**
     * Aperçu de l'assistant : destinataires proposés avec leur libellé.
     *
     * @return array<string, string>
     */
    public static function getTargetsPreview(): array
    {
        return [
            self::TARGET_TEAMS      => __('Microsoft Teams (application Workflows)', 'configurationglpiauto'),
            self::TARGET_MATTERMOST => __('Mattermost (webhook entrant)', 'configurationglpiauto'),
            self::TARGET_SIEM       => __('SIEM ou collecteur de journaux (JSON signé de GLPI)', 'configurationglpiauto'),
        ];
    }

    /**
     * Cas couverts, pour l'aperçu de l'assistant.
     *
     * @return array<string, string>
     */
    public static function getScenariosPreview(): array
    {
        return [
            self::SCENARIO_CRITICAL => __('Nouveau ticket de priorité très haute ou majeure', 'configurationglpiauto'),
            self::SCENARIO_LATE     => __('Ticket modifié alors que son temps de résolution est dépassé', 'configurationglpiauto'),
        ];
    }

    private static function name(string $target, string $scenario): string
    {
        $targets = [
            self::TARGET_TEAMS      => 'Teams',
            self::TARGET_MATTERMOST => 'Mattermost',
            self::TARGET_SIEM       => 'SIEM',
        ];

        return sprintf(
            $scenario === self::SCENARIO_CRITICAL
                ? __('%s : nouveau ticket critique', 'configurationglpiauto')
                : __('%s : ticket en retard sur le temps de résolution', 'configurationglpiauto'),
            $targets[$target]
        );
    }

    private static function comment(string $target): string
    {
        $setup = match ($target) {
            self::TARGET_TEAMS => __('Dans Teams, ajoutez au canal le flux Workflows « Send webhook alerts to a channel » et collez ici l\'adresse qu\'il fournit.', 'configurationglpiauto'),
            self::TARGET_MATTERMOST => __('Dans Mattermost, créez un webhook entrant (Intégrations > Webhooks entrants) et collez ici son adresse.', 'configurationglpiauto'),
            default => __('Collez ici l\'adresse de réception HTTPS de votre SIEM. Il peut vérifier l\'en-tête X-GLPI-signature avec le secret de l\'onglet Sécurité.', 'configurationglpiauto'),
        };

        return __('Modèle créé désactivé par Configuration GLPI Auto : rien n\'est envoyé tant que vous ne remplacez pas l\'adresse d\'exemple et n\'activez pas le webhook.', 'configurationglpiauto')
            . "\n" . $setup;
    }

    /**
     * Critères de recherche du filtre natif (onglet « Filtre » du webhook).
     *
     * @return list<array<string, mixed>>
     */
    private static function criteria(string $scenario): array
    {
        if ($scenario === self::SCENARIO_LATE) {
            return [
                ['link' => 'AND', 'field' => self::OPTION_TTR_LATE, 'searchtype' => 'equals', 'value' => 1],
            ];
        }

        return [
            ['link' => 'AND', 'field' => self::OPTION_PRIORITY, 'searchtype' => 'equals', 'value' => 5],
            ['link' => 'OR', 'field' => self::OPTION_PRIORITY, 'searchtype' => 'equals', 'value' => 6],
        ];
    }

    /**
     * Charge utile (gabarit Twig de GLPI) ; null pour le SIEM, qui reçoit le JSON complet de GLPI.
     *
     * Les jetons `@@...@@` sont remplacés après json_encode() : chaque chaîne qui en contient devient
     * une expression Twig encodée en JSON (filtre json_encode, autorisé par le bac à sable des
     * webhooks, TemplateManager::getSecurityPolicy() de GLPI 11 et 12). `|raw` : la sortie est du
     * JSON, pas du HTML.
     */
    public static function payload(string $target, string $scenario): ?string
    {
        if ($target === self::TARGET_SIEM) {
            return null;
        }
        global $CFG_GLPI;

        $title = ($scenario === self::SCENARIO_CRITICAL
            ? __('Ticket critique', 'configurationglpiauto')
            : __('Ticket en retard sur le temps de résolution', 'configurationglpiauto'))
            . ' n°@@ID@@ : @@NAME@@';
        $link = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . '/front/ticket.form.php?id=@@ID@@';
        $facts = [
            __('Priorité', 'configurationglpiauto') => '@@PRIORITY@@',
            __('Statut', 'configurationglpiauto')   => '@@STATUS@@',
            __('Entité', 'configurationglpiauto')   => '@@ENTITY@@',
        ];

        if ($target === self::TARGET_MATTERMOST) {
            $lines = ['#### :rotating_light: ' . $title];
            foreach ($facts as $label => $value) {
                $lines[] = '- **' . $label . '** : ' . $value;
            }
            $lines[] = '[' . __('Ouvrir le ticket', 'configurationglpiauto') . '](' . $link . ')';
            $body = ['text' => implode("\n", $lines)];
        } else {
            $factSet = [];
            foreach ($facts as $label => $value) {
                $factSet[] = ['title' => $label, 'value' => $value];
            }
            $body = [
                'type'        => 'message',
                'attachments' => [[
                    'contentType' => 'application/vnd.microsoft.card.adaptive',
                    'content'     => [
                        '$schema' => 'https://adaptivecards.io/schemas/adaptive-card.json',
                        'type'    => 'AdaptiveCard',
                        'version' => '1.2',
                        'body'    => [
                            ['type' => 'TextBlock', 'size' => 'Medium', 'weight' => 'Bolder', 'wrap' => true,
                                'text' => $title],
                            ['type' => 'FactSet', 'facts' => $factSet],
                        ],
                        'actions' => [[
                            'type'  => 'Action.OpenUrl',
                            'title' => __('Ouvrir le ticket', 'configurationglpiauto'),
                            'url'   => $link,
                        ]],
                    ],
                ]],
            ];
        }

        $json = (string) json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // Chaque chaîne JSON qui contient un jeton devient UNE expression Twig, guillemets compris,
        // encodée par le filtre json_encode : un titre de ticket ne peut ni fermer la chaîne, ni
        // ajouter de clé (guillemet, barre oblique inverse, retour à la ligne, caractère de contrôle).
        return (string) preg_replace_callback(
            '/"((?:[^"\\\\]|\\\\.)*)"/u',
            static function (array $match): string {
                if (!str_contains($match[1], '@@')) {
                    return $match[0];
                }
                $text = (string) json_decode($match[0]);
                $parts = preg_split('/(@@[A-Z]+@@)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
                $expression = array_map(
                    static fn (string $part): string => self::tokenExpression($part) ?? self::twigString($part),
                    $parts
                );

                return '{{ (' . implode(' ~ ', $expression) . ')|json_encode|raw }}';
            },
            $json
        );
    }

    /**
     * Expression Twig d'un jeton, null pour un texte fixe.
     *
     * Webhook::getWebhookBody() (GLPI 11 et 12) remplace chaque `"` des données de l'API par `\"`
     * avant le rendu : `replace` le défait, pour que json_encode reçoive le texte d'origine.
     * L'identifiant passe par `abs` : le lien vers le ticket ne contient qu'un nombre.
     */
    private static function tokenExpression(string $part): ?string
    {
        $raw = static fn (string $value): string => '(' . $value . "|replace({'\\\\\"': '\"'}))";

        return match ($part) {
            '@@ID@@'       => '(item.id|abs)',
            '@@NAME@@'     => $raw('item.name'),
            '@@STATUS@@'   => $raw('item.status.name'),
            '@@ENTITY@@'   => $raw('item.entity.completename'),
            '@@PRIORITY@@' => '(' . self::priorityMap() . '[item.priority]|default(item.priority))',
            default        => null,
        };
    }

    /** Littéral Twig entre guillemets simples. */
    private static function twigString(string $text): string
    {
        return "'" . strtr($text, ['\\' => '\\\\', "'" => "\\'"]) . "'";
    }

    /** Libellés des priorités en littéral Twig ({1: '...', ...}), dans la langue de l'administrateur. */
    private static function priorityMap(): string
    {
        $pairs = [];
        foreach (range(1, 6) as $priority) {
            $pairs[] = $priority . ': ' . self::twigString((string) CommonITILObject::getPriorityName($priority));
        }

        return '{' . implode(', ', $pairs) . '}';
    }
}
