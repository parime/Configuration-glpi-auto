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

namespace GlpiPlugin\Configurationglpiauto\Import;

/**
 * Issue #345 : correspondances proposées par défaut entre l'outil d'origine (Jira, puis tout
 * fichier CSV depuis l'issue #430) et GLPI, sans dépendance à GLPI (testées unitairement). Les
 * valeurs sont celles des constantes de GLPI (statuts de CommonITILObject, types de Ticket) ;
 * l'aperçu de l'import les rend modifiables.
 */
class TicketMapping
{
    public const STATUS_NEW = 1;
    public const STATUS_ASSIGNED = 2;
    public const STATUS_WAITING = 4;
    public const STATUS_SOLVED = 5;
    public const STATUS_CLOSED = 6;
    /** Clos avec le gabarit de solution « Demande non retenue » (pas un statut GLPI à part). */
    public const STATUS_NOT_RETAINED = 'not_retained';

    public const TYPE_INCIDENT = 1;
    public const TYPE_REQUEST = 2;

    /** Mots-clés (sans accents, en minuscules) => statut proposé, dans l'ordre de priorité. */
    private const STATUS_KEYWORDS = [
        [['non retenu', 'won t do', 'wont do', 'rejet', 'refus', 'abandon', 'annul', 'declined', 'cancel'],
            self::STATUS_NOT_RETAINED],
        [['attente', 'att retour', 'retour', 'feedback', 'waiting', 'pending', 'blocked', 'bloque', 'on hold'],
            self::STATUS_WAITING],
        [['en cours', 'in progress', 'progress', 'review', 'revue', 'test', 'recette'], self::STATUS_ASSIGNED],
        [['fini', 'termine', 'done', 'resolved', 'resolu', 'closed', 'clos', 'clotur', 'complete', 'ferme', 'livre',
            'archiv', 'deleted'], self::STATUS_CLOSED],
        [['a faire', 'to do', 'todo', 'open', 'ouvert', 'backlog', 'nouveau', 'new', 'selected'], self::STATUS_NEW],
    ];

    private const INCIDENT_KEYWORDS = ['incident', 'bug', 'panne', 'anomalie', 'defaut', 'erreur', 'problem', 'error'];

    /** Étiquettes « Sécurité » reconnues (après CsvReader::slug()). */
    private const SECURITY_LABELS = [
        'securite', 'security', 'secu', 'securite si', 'securite informatique', 'cybersecurite', 'cybersecurity',
        'cyber', 'ssi', 'incident de securite', 'security incident',
    ];

    /** Mots-clés de priorité Jira => priorité GLPI (1 très basse à 5 très haute). */
    private const PRIORITY_KEYWORDS = [
        [['highest', 'critique', 'critical', 'bloquant', 'blocker', 'urgent', 'tres haute',
            'emergency', 'urgence', 'very high'], 5],
        [['lowest', 'tres basse', 'trivial', 'very low'], 1],
        [['high', 'haute', 'elevee', 'major', 'majeure'], 4],
        [['low', 'basse', 'faible', 'minor', 'mineure'], 2],
        [['medium', 'moyenne', 'normal', 'normale'], 3],
    ];

    /** Mots sans valeur de sujet, ignorés dans les titres (français et anglais). */
    private const STOPWORDS = [
        'avec', 'pour', 'dans', 'sans', 'plus', 'tres', 'mais', 'nous', 'vous', 'leur', 'leurs', 'cette', 'ceux',
        'sont', 'etre', 'avoir', 'fait', 'faire', 'peut', 'pouvoir', 'depuis', 'apres', 'avant', 'entre', 'chez',
        'demande', 'demandes', 'probleme', 'problemes', 'souci', 'besoin', 'merci', 'bonjour', 'urgent', 'ticket',
        'with', 'from', 'that', 'this', 'have', 'need', 'please', 'issue', 'request', 'problem', 'cannot', 'does',
        'when', 'what', 'after', 'before', 'into', 'about', 'there',
    ];

    /**
     * Issue #345, bonus : sujets les plus fréquents des titres importés (mot de 4 lettres ou plus,
     * hors mots vides, compté une fois par ticket), pour proposer les formulaires du catalogue qui y
     * répondent. Seuls les sujets d'au moins `$minimum` tickets sont gardés.
     *
     * @param list<array<string, mixed>> $issues
     * @return list<array{word: string, count: int, examples: list<string>}>
     */
    public static function frequentSubjects(array $issues, int $top = 8, int $minimum = 2): array
    {
        $counts = [];
        $examples = [];
        foreach ($issues as $issue) {
            $summary = (string) ($issue['summary'] ?? '');
            $words = array_unique(preg_split('/\s+/', CsvReader::slug($summary)) ?: []);
            foreach ($words as $word) {
                if (strlen($word) < 4 || ctype_digit($word) || in_array($word, self::STOPWORDS, true)) {
                    continue;
                }
                $counts[$word] = ($counts[$word] ?? 0) + 1;
                if (count($examples[$word] ?? []) < 2) {
                    $examples[$word][] = $summary;
                }
            }
        }
        $counts = array_filter($counts, static fn (int $count): bool => $count >= $minimum);
        uksort($counts, static fn (string $a, string $b): int => [$counts[$b], $a] <=> [$counts[$a], $b]);
        $subjects = [];
        foreach (array_slice($counts, 0, $top, true) as $word => $count) {
            $subjects[] = ['word' => (string) $word, 'count' => $count, 'examples' => $examples[$word]];
        }

        return $subjects;
    }

    /** Clé de formulaire d'un projet Jira (nom quelconque, y compris crochets ou guillemets). */
    public static function projectKey(string $project): string
    {
        return substr(hash('sha256', $project), 0, 16);
    }

    public static function defaultStatus(string $jiraStatus): int|string
    {
        $slug = CsvReader::slug($jiraStatus);
        foreach (self::STATUS_KEYWORDS as [$keywords, $status]) {
            foreach ($keywords as $keyword) {
                if (str_contains($slug, $keyword)) {
                    return $status;
                }
            }
        }

        return self::STATUS_NEW;
    }

    public static function defaultType(string $jiraType): int
    {
        $slug = CsvReader::slug($jiraType);
        foreach (self::INCIDENT_KEYWORDS as $keyword) {
            if (str_contains($slug, $keyword)) {
                return self::TYPE_INCIDENT;
            }
        }

        return self::TYPE_REQUEST;
    }

    public static function defaultPriority(string $jiraPriority): int
    {
        $slug = CsvReader::slug($jiraPriority);
        foreach (self::PRIORITY_KEYWORDS as [$keywords, $priority]) {
            foreach ($keywords as $keyword) {
                if (str_contains($slug, $keyword)) {
                    return $priority;
                }
            }
        }

        return 3;
    }

    /**
     * Une correspondance choisie dans l'aperçu : seulement les valeurs connues, sinon le défaut.
     */
    public static function normalizeStatus(mixed $value, string $jiraStatus): int|string
    {
        if ($value === self::STATUS_NOT_RETAINED) {
            return $value;
        }
        $value = (int) $value;

        return in_array($value, [self::STATUS_NEW, self::STATUS_ASSIGNED, self::STATUS_WAITING, self::STATUS_SOLVED,
            self::STATUS_CLOSED], true) ? $value : self::defaultStatus($jiraStatus);
    }

    public static function normalizeType(mixed $value, string $jiraType): int
    {
        $value = (int) $value;

        return in_array($value, [self::TYPE_INCIDENT, self::TYPE_REQUEST], true) ? $value : self::defaultType($jiraType);
    }

    /** Issue #430 : priorité choisie dans l'aperçu (1 à 5), sinon celle proposée. */
    public static function normalizePriority(mixed $value, string $priority): int
    {
        $value = (int) $value;

        return $value >= 1 && $value <= 5 ? $value : self::defaultPriority($priority);
    }

    /**
     * Synthèse de l'aperçu : nombre de tickets par statut, type et projet Jira.
     *
     * @param list<array<string, mixed>> $issues
     * @return array{statuses: array<string, int>, types: array<string, int>, projects: array<string, int>}
     */
    public static function summarize(array $issues): array
    {
        $summary = ['statuses' => [], 'types' => [], 'projects' => []];
        foreach ($issues as $issue) {
            foreach (['statuses' => 'status', 'types' => 'type', 'projects' => 'project'] as $bucket => $field) {
                $value = (string) ($issue[$field] ?? '');
                $value = $value === '' ? '-' : $value;
                $summary[$bucket][$value] = ($summary[$bucket][$value] ?? 0) + 1;
            }
        }
        foreach ($summary as &$counts) {
            arsort($counts);
        }

        return $summary;
    }

    /**
     * Issue #345 : étiquette « Sécurité » (sans casse ni accents, en français ou en anglais) qui
     * propose de qualifier le ticket en incident de sécurité de grcmanager.
     */
    public static function isSecurityLabel(string $label): bool
    {
        return in_array(CsvReader::slug($label), self::SECURITY_LABELS, true);
    }

    /**
     * @param array<string, mixed> $issue
     */
    public static function hasSecurityLabel(array $issue): bool
    {
        foreach ((array) ($issue['labels'] ?? []) as $label) {
            if (self::isSecurityLabel((string) $label)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $issues
     */
    public static function countSecurityIssues(array $issues): int
    {
        return count(array_filter($issues, static fn (array $issue): bool => self::hasSecurityLabel($issue)));
    }

    /**
     * Personne Jira (nom affiché, éventuellement adresse e-mail) comparable à un compte GLPI :
     * clé « prénom nom » sans casse ni accents, dans les deux ordres.
     *
     * @return list<string>
     */
    public static function nameKeys(string $displayName): array
    {
        $words = array_values(array_filter(explode(' ', CsvReader::slug($displayName))));
        if (count($words) < 2) {
            return $words === [] ? [] : [$words[0]];
        }

        return array_values(array_unique([implode(' ', $words), implode(' ', array_reverse($words))]));
    }
}
