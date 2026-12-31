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

namespace GlpiPlugin\Configurationglpiauto\Blueprint;

use CommonITILObject;
use GlpiPlugin\Configurationglpiauto\AssetsignTriggerBuilder;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\ConfigSource;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomCheckRules;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomChecks;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\SearchSource;
use GlpiPlugin\Configurationglpiauto\Audit\Database\DatabaseReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\CronHealth;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Audit\Unused\UnusedTypes;
use GlpiPlugin\Configurationglpiauto\CategoryBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\MailCollectorBuilder;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialBlueprint;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialSets;
use GlpiPlugin\Configurationglpiauto\WebhookTemplateBuilder;

/**
 * Valeur d'un réglage écrite pour être lue (« Oui », nom du choix, liste, court tableau) au lieu de sa
 * forme enregistrée (1, clé, JSON). Lecture seule : rien n'est modifié, ni ici ni dans la sauvegarde.
 *
 * Une sauvegarde ou un Blueprint importé peut contenir n'importe quoi : chaque forme est vérifiée, et
 * une valeur imprévue est affichée telle quelle plutôt que de faire échouer la page.
 *
 * @phpstan-type View array{kind: string, text: string, items: list<string>, head: list<string>, rows: list<list<string>>}
 */
final class SettingValue
{
    public const KIND_EMPTY = 'empty';
    public const KIND_TEXT  = 'text';
    public const KIND_COLOR = 'color';
    public const KIND_LIST  = 'list';
    public const KIND_TABLE = 'table';

    public const MASK = '••••••';

    /** Cases à cocher de la page de réglages, en plus de celles de l'assistant (Config::BOOLEAN_FIELDS). */
    private const BOOLEAN_SETTINGS = [
        'version_check', 'instance_banner_login', 'loginguard_enabled', 'loginguard_password_reset', 'loginguard_notify',
    ];

    /** Listes enregistrées en texte => séparateur. */
    private const TEXT_LISTS = [
        'audit_report_emails' => "\n",
        'audit_eol_mapping'   => "\n",
        'loginguard_trusted'  => "\n",
        'loginguard_proxies'  => "\n",
        'loginguard_excluded' => "\n",
        'mail_allowed_domains' => ',',
    ];

    /** Noms de clés dont la valeur n'est jamais montrée. */
    private const SECRET_KEY = 'pass|pwd|secret|token|credential|private_?key|api_?key|access_?key|auth_?key|^key$|^auth$|^sig$|signature';

    /**
     * Les deux valeurs d'un réglage, prêtes à afficher, et leur forme enregistrée.
     *
     * @param array{current: mixed, snapshot: mixed} $values
     * @return array{field: string, label: string, context: string, current: View, snapshot: View, same: bool, raw: array{current: string, snapshot: string}}
     */
    public static function compare(string $field, array $values): array
    {
        $current = self::view($field, $values['current']);
        $snapshot = self::view($field, $values['snapshot']);

        return [
            'field'    => $field,
            'label'    => SettingLabel::for($field),
            'context'  => SettingLabel::context($field),
            'current'  => $current,
            'snapshot' => $snapshot,
            'same'     => $current === $snapshot,
            'raw'      => ['current' => self::raw($field, $values['current']), 'snapshot' => self::raw($field, $values['snapshot'])],
        ];
    }

    public static function isBoolean(string $field): bool
    {
        return in_array($field, Config::BOOLEAN_FIELDS, true) || in_array($field, self::BOOLEAN_SETTINGS, true);
    }

    /** @return View */
    public static function view(string $field, mixed $value): array
    {
        if (self::isBoolean($field)) {
            return self::text(empty($value) ? __('No') : __('Yes'));
        }
        if (is_string($value) && preg_match('/^\s*[\[{]/', $value) === 1) {
            $value = json_decode($value, true) ?? $value;
        }

        return match ($field) {
            'audit_cron_essential'      => self::list(self::named(HealthRules::essential($value), CronHealth::choices())),
            'mail_collectors'           => self::list(self::mailboxes($value)),
            CustomChecks::FIELD         => self::list(self::customChecks($value)),
            ReferentialSets::FIELD      => self::list(self::referentials($value)),
            default                     => is_array($value) ? self::structured($field, $value) : self::scalar($field, $value),
        };
    }

    /**
     * Forme enregistrée, pour qui la cherche. Les mots de passe et les clés n'y sont pas ; les
     * référentiels, qui peuvent compter des centaines de lignes, y restent résumés.
     */
    public static function raw(string $field, mixed $value): string
    {
        if ($field === ReferentialSets::FIELD) {
            return implode("\n", self::referentials($value));
        }
        if (is_string($value) && preg_match('/^\s*[\[{]/', $value) === 1) {
            $value = json_decode($value, true) ?? $value;
        }
        if ($field === CustomChecks::FIELD && is_array($value)) {
            $value = array_map(static fn (array $check): array => self::withoutHiddenSearch($check), CustomCheckRules::portable($value));
        }
        if (is_array($value)) {
            return (string) json_encode(self::masked($value), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return self::isSecret($field) && !SettingLabel::isKnown($field) && (string) $value !== '' ? self::MASK : self::clean($value);
    }

    /** @return View */
    private static function scalar(string $field, mixed $value): array
    {
        $text = self::clean($value);
        if ($text === '') {
            return self::build(self::KIND_EMPTY);
        }
        if (self::isSecret($field) && !SettingLabel::isKnown($field)) {
            return self::text(self::MASK);
        }
        if (isset(self::TEXT_LISTS[$field])) {
            $lines = array_map('trim', explode(self::TEXT_LISTS[$field], $text));

            return self::list(array_values(array_filter($lines, static fn (string $line): bool => $line !== '')));
        }
        if ($field === 'branding_primary_color' && preg_match('/^#[0-9a-fA-F]{6}$/', $text) === 1) {
            return ['text' => $text] + self::build(self::KIND_COLOR);
        }

        return self::text(match ($field) {
            'entity_mode'                      => Config::getModes()[$text] ?? $text,
            'native_palette'                   => self::palettes()[$text] ?? $text,
            'sla_escalation_threshold_percent' => $text . ' %',
            default                            => $text,
        });
    }

    /**
     * @param array<array-key, mixed> $value
     * @return View
     */
    private static function structured(string $field, array $value): array
    {
        return match ($field) {
            'sla_tiers', 'ola_tiers'    => self::tiers($value),
            'ldap_function_rights'      => self::table(
                [__('Groupe', 'configurationglpiauto'), __('Profil', 'configurationglpiauto')],
                self::rows($value, ['group', 'profile'])
            ),
            'calendar_days'             => self::list(self::named(self::sortedDays($value), self::days())),
            'calendar_day_hours'        => self::list(self::dayHours($value)),
            'category_branches'         => self::list(self::named($value, array_column(CategoryBuilder::getCategoriesPreview(), 'name', 'key'))),
            'assetsign_trigger_fields'  => self::list(self::named($value, AssetsignTriggerBuilder::labels())),
            'entity_tree'               => self::list(self::entities($value)),
            'audit_health_exceptions'   => self::list(self::reasons($value, HealthReport::labels())),
            'audit_database_exceptions' => self::list(self::reasons($value, DatabaseReport::labels())),
            'audit_unused_exceptions'   => self::list(self::reasons($value, UnusedTypes::labels())),
            default                     => self::list(self::flat(self::masked($value))),
        };
    }

    /**
     * Libellés des clés connues ; une clé inconnue garde son nom.
     *
     * @param array<array-key, mixed> $keys
     * @param array<array-key, string> $labels
     * @return list<string>
     */
    private static function named(array $keys, array $labels): array
    {
        return array_values(array_map(static function (mixed $key) use ($labels): string {
            $key = self::clean($key);

            return $labels[$key] ?? $key;
        }, $keys));
    }

    /**
     * @param array<array-key, mixed> $reasons
     * @param array<string, string> $labels
     * @return list<string>
     */
    private static function reasons(array $reasons, array $labels): array
    {
        $lines = [];
        foreach ($reasons as $key => $reason) {
            $lines[] = ($labels[$key] ?? $key) . ' : ' . self::clean($reason);
        }

        return $lines;
    }

    /**
     * @param array<array-key, mixed> $tiers
     * @return View
     */
    private static function tiers(array $tiers): array
    {
        $rows = [];
        foreach (Config::PRIORITY_LEVELS as $level) {
            $tier = $tiers[$level] ?? null;
            if (is_array($tier)) {
                $rows[] = [CommonITILObject::getPriorityName($level), self::clean($tier['tto_hours'] ?? ''), self::clean($tier['ttr_hours'] ?? '')];
            }
        }

        return self::table([
            __('Priorité', 'configurationglpiauto'),
            __('Prise en charge (h)', 'configurationglpiauto'),
            __('Résolution (h)', 'configurationglpiauto'),
        ], $rows);
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param list<string> $keys
     * @return list<list<string>>
     */
    private static function rows(array $rows, array $keys): array
    {
        return array_values(array_map(
            static fn (array $row): array => array_map(static fn (string $key): string => self::clean($row[$key] ?? ''), $keys),
            array_filter($rows, 'is_array')
        ));
    }

    /** @return array<int, string> numéro du jour (0 = dimanche) => nom, dans la langue de l'utilisateur */
    private static function days(): array
    {
        return \Toolbox::getDaysOfWeekArray();
    }

    /**
     * Semaine à partir du lundi, comme dans l'assistant.
     *
     * @param array<array-key, mixed> $days
     * @return list<int>
     */
    private static function sortedDays(array $days): array
    {
        $days = array_map('intval', array_filter($days, 'is_scalar'));
        usort($days, static fn (int $a, int $b): int => ($a + 6) % 7 <=> ($b + 6) % 7);

        return $days;
    }

    /**
     * @param array<array-key, mixed> $hours
     * @return list<string>
     */
    private static function dayHours(array $hours): array
    {
        $lines = [];
        foreach (self::sortedDays(array_keys($hours)) as $day) {
            $range = $hours[$day] ?? null;
            if (is_array($range)) {
                $lines[] = (self::days()[$day] ?? (string) $day) . ' : ' . self::range($range, 'begin', 'end');
            }
        }

        return $lines;
    }

    /** @param array<array-key, mixed> $range */
    private static function range(array $range, string $begin, string $end): string
    {
        return self::clean($range[$begin] ?? '') . ' - ' . self::clean($range[$end] ?? '');
    }

    /**
     * Une ligne par entité, avec son chemin, puis ses réglages propres.
     *
     * @param array<array-key, mixed> $nodes
     * @return list<string>
     */
    private static function entities(array $nodes, string $parent = '', int $depth = 1): array
    {
        $lines = [];
        foreach ($nodes as $node) {
            if (!is_array($node) || $depth > Config::MAX_LEVELS) {
                continue;
            }
            $path = ($parent === '' ? '' : $parent . ' > ') . self::clean($node['name'] ?? '');
            $lines[] = $path;
            foreach (self::entitySettings(is_array($node['settings'] ?? null) ? $node['settings'] : []) as $setting) {
                $lines[] = $path . ' : ' . $setting;
            }
            array_push($lines, ...self::entities(is_array($node['children'] ?? null) ? $node['children'] : [], $path, $depth + 1));
        }

        return $lines;
    }

    /**
     * Réglages propres à un client ou un site : calendrier, SLA et escalade.
     *
     * @param array<array-key, mixed> $settings
     * @return list<string>
     */
    private static function entitySettings(array $settings): array
    {
        $lines = [];
        $calendar = $settings['calendar'] ?? null;
        if (is_array($calendar)) {
            $parts = [
                implode(', ', self::named(self::sortedDays(is_array($calendar['days'] ?? null) ? $calendar['days'] : []), self::days())),
                self::range($calendar, 'begin', 'end'),
                ...self::dayHours(is_array($calendar['dayHours'] ?? null) ? $calendar['dayHours'] : []),
            ];
            if (!empty($calendar['lunchBreakEnabled'])) {
                $parts[] = __('Coupure déjeuner', 'configurationglpiauto') . ' ' . self::range($calendar, 'lunchBegin', 'lunchEnd');
            }
            $lines[] = self::own(__('Calendrier', 'configurationglpiauto'), !empty($calendar['enabled']), $parts);
        }
        $sla = $settings['sla'] ?? null;
        if (is_array($sla)) {
            $parts = self::tierLine($sla['tiers'] ?? null);
            if (!empty($sla['astreinte'])) {
                $parts[] = __('24h/24, 7j/7', 'configurationglpiauto');
            }
            $lines[] = self::own(__('SLA', 'configurationglpiauto'), !empty($sla['enabled']), $parts);
            $lines[] = self::own(__('OLA', 'configurationglpiauto'), !empty($sla['ola_enabled']), self::tierLine($sla['ola_tiers'] ?? null));
        }
        $escalation = $settings['escalation'] ?? null;
        if (is_array($escalation)) {
            $parts = [];
            foreach (['includes_n0' => 'N0', 'auto_n1_n2' => 'N1 → N2', 'auto_n2_n3' => 'N2 → N3'] as $key => $label) {
                if (!empty($escalation[$key])) {
                    $parts[] = $label;
                }
            }
            $lines[] = self::own(__('Escalade', 'configurationglpiauto'), !empty($escalation['enabled']), $parts);
        }

        return $lines;
    }

    /** @param list<string> $parts */
    private static function own(string $name, bool $enabled, array $parts): string
    {
        $parts = array_filter($parts, static fn (string $part): bool => $part !== '');

        return $name . ' : ' . ($enabled ? implode(', ', $parts ?: [__('Yes')]) : __('No'));
    }

    /** @return list<string> « Majeure 1 h / 4 h » pour chaque priorité */
    private static function tierLine(mixed $tiers): array
    {
        return array_map(
            static fn (array $row): string => $row[0] . ' ' . $row[1] . ' h / ' . $row[2] . ' h',
            self::tiers(is_array($tiers) ? $tiers : [])['rows']
        );
    }

    /**
     * Boîtes relues par le même filtre qu'à l'enregistrement, qui ne garde aucun mot de passe.
     *
     * @return list<string>
     */
    private static function mailboxes(mixed $value): array
    {
        $rows = array_filter(is_array($value) ? $value : [], static fn (mixed $row): bool => is_array($row) && array_filter($row, 'is_array') === []);
        $security = ['ssl' => 'SSL/TLS', 'tls' => 'STARTTLS', 'none' => __('Aucun chiffrement', 'configurationglpiauto')];
        $lines = [];
        foreach (MailCollectorBuilder::sanitizeMailboxes($rows) as $box) {
            $parts = [
                __('Serveur de messagerie', 'configurationglpiauto')    => $box['server'] === '' ? '' : $box['server'] . ':' . $box['port'],
                __('Protocole', 'configurationglpiauto')                => $box['protocol'] === 'pop' ? 'POP3' : 'IMAP',
                __('Sécurité', 'configurationglpiauto')                 => $security[$box['security']],
                __('Vérifier le certificat du serveur', 'configurationglpiauto') => $box['validate_cert'] ? __('Yes') : __('No'),
                __('Identifiant de connexion', 'configurationglpiauto') => $box['login'],
                __('Dossier relevé', 'configurationglpiauto')           => $box['folder'],
                __('Ranger les messages traités dans', 'configurationglpiauto') => $box['accepted_folder'],
                __('Ranger les messages refusés dans', 'configurationglpiauto') => $box['refused_folder'],
                __('Taille maximale des pièces jointes', 'configurationglpiauto') => $box['filesize_max_mb'] . ' Mio',
                __('Entité', 'configurationglpiauto')                   => $box['entity'],
                __('Catégorie', 'configurationglpiauto')                => $box['category'],
                __('Groupe en charge', 'configurationglpiauto')         => $box['group'],
                __('Activer la relève dès maintenant', 'configurationglpiauto') => $box['activate'] ? __('Yes') : __('No'),
            ];
            foreach (array_filter($parts, static fn (string $part): bool => $part !== '') as $label => $part) {
                $lines[] = $box['address'] . ' : ' . $label . ' : ' . self::clean($part);
            }
        }

        return $lines;
    }

    /**
     * Contrôles personnalisés : nom, résultat attendu, source et état. Une recherche que la personne ne
     * peut pas lire n'est pas nommée.
     *
     * @return list<string>
     */
    private static function customChecks(mixed $value): array
    {
        $lines = [];
        foreach (CustomCheckRules::portable($value) as $check) {
            $source = $check['source'] === CustomCheckRules::SOURCE_CONFIG
                ? ConfigSource::labels()[$check['config']]
                : (self::searchLabel($check) ?? __('Recherche introuvable ou non accessible', 'configurationglpiauto'));
            $lines[] = $check['name'] . ' : ' . $source . ', ' . CustomChecks::expected($check) . ', '
                . ($check['enabled'] ? __('Activé', 'configurationglpiauto') : __('Désactivé', 'configurationglpiauto'));
        }

        return $lines;
    }

    /** @param array<string, mixed> $check */
    private static function searchLabel(array $check): ?string
    {
        $search = SearchSource::find($check);

        return $search !== null && SearchSource::isReadable($search) ? SearchSource::label($search) : null;
    }

    /**
     * @param array<string, mixed> $check
     * @return array<string, mixed>
     */
    private static function withoutHiddenSearch(array $check): array
    {
        if ($check['source'] === CustomCheckRules::SOURCE_SEARCH && self::searchLabel($check) === null) {
            $check['search']['name'] = self::MASK;
        }

        return $check;
    }

    /** @return list<string> */
    private static function referentials(mixed $value): array
    {
        return explode("\n", ReferentialBlueprint::describe($value));
    }

    /** @return array<string, string> */
    private static function palettes(): array
    {
        $names = [];
        foreach (\Glpi\UI\ThemeManager::getInstance()->getCoreThemes() as $theme) {
            $names[$theme->getKey()] = $theme->getName();
        }

        return $names;
    }

    private static function isSecret(string $key): bool
    {
        return preg_match('/' . self::SECRET_KEY . '/i', $key) === 1;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    private static function masked(array $values): array
    {
        $masked = [];
        foreach ($values as $key => $value) {
            $masked[$key] = match (true) {
                self::isSecret((string) $key) => $value === '' || $value === null ? $value : self::MASK,
                is_array($value)              => self::masked($value),
                is_string($value)             => self::clean($value),
                default                       => $value,
            };
        }

        return $masked;
    }

    /** Texte d'une valeur simple. Un mot de passe ou une clé glissés dans une adresse sont masqués. */
    private static function clean(mixed $value): string
    {
        if (is_array($value)) {
            return (string) json_encode(self::masked($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_bool($value)) {
            return $value ? __('Yes') : __('No');
        }
        $text = is_scalar($value) ? (string) $value : '';
        $text = (string) preg_replace('#(://)[^/\s@?\#]+@#', '$1' . self::MASK . '@', $text);

        return (string) preg_replace_callback(
            '/([?&;])([^=&\s?#]+)=([^&\s#]+)/',
            static fn (array $match): string => $match[1] . $match[2] . '=' . (self::isSecret($match[2]) ? self::MASK : $match[3]),
            $text
        );
    }

    /**
     * Tableau quelconque en lignes « clé : valeur ».
     *
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    private static function flat(array $values): array
    {
        $lines = [];
        foreach ($values as $key => $value) {
            $lines[] = (is_int($key) ? '' : $key . ' : ') . self::clean($value);
        }

        return $lines;
    }

    /** @return View */
    private static function text(string $text): array
    {
        return ['text' => $text] + self::build(self::KIND_TEXT);
    }

    /**
     * @param list<string> $items
     * @return View
     */
    private static function list(array $items): array
    {
        return $items === [] ? self::build(self::KIND_EMPTY) : ['items' => $items] + self::build(self::KIND_LIST);
    }

    /**
     * @param list<string> $head
     * @param list<list<string>> $rows
     * @return View
     */
    private static function table(array $head, array $rows): array
    {
        return $rows === [] ? self::build(self::KIND_EMPTY) : ['head' => $head, 'rows' => $rows] + self::build(self::KIND_TABLE);
    }

    /** @return View */
    private static function build(string $kind): array
    {
        return ['kind' => $kind, 'text' => '', 'items' => [], 'head' => [], 'rows' => []];
    }
}
