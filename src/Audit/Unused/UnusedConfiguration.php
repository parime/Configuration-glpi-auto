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

namespace GlpiPlugin\Configurationglpiauto\Audit\Unused;

use CommonDBTM;
use Entity;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\SearchSource;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthReport;
use GlpiPlugin\Configurationglpiauto\Audit\Health\HealthRules;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use Group;
use Html;
use ITILCategory;
use Profile;
use Rule;
use Throwable;

/**
 * Issue #616 : configuration qui ne sert plus (catégories, groupes, modèles, gabarits, profils, SLA et
 * OLA, calendriers, entités, règles désactivées). Lecture seule : rien n'est masqué, désactivé ni
 * supprimé. Chaque élément dit pourquoi il est signalé et mène à sa fiche.
 *
 * Les usages sont cherchés dans toute l'instance. Une personne qui ne voit pas toutes les entités, ou
 * pas ce type d'objet, obtient donc « non vérifiable » : sa vue partielle ne permet pas de conclure.
 *
 * @phpstan-import-type Type from UnusedTypes
 * @phpstan-import-type Row from HealthReport
 * @phpstan-type Scan array{checked: int, unused: array<int, list<string>>, doubtful: array<int, list<string>>, created: array<int, ?string>, columns: list<array{0: string, 1: string}>}
 * @phpstan-type Item array{name: string, url: string, sure: bool, why: string, created: string, last: string}
 */
final class UnusedConfiguration
{
    public const FIELD_MONTHS     = 'audit_unused_months';
    public const FIELD_EXCEPTIONS = 'audit_unused_exceptions';

    /** Règles que GLPI livre désactivées, ou déjà regardées par le contrôle des dictionnaires. */
    private const SKIPPED_RULES = ['RuleImportAsset', 'RuleSoftwareCategory'];

    /** @var array<string, array<string, Scan|null>> résultats de cette requête, par période */
    private static array $scans = [];

    private static ?ReferenceReader $reader = null;

    public static function months(): int
    {
        return HealthRules::bounded(Config::getConfig()->fields[self::FIELD_MONTHS] ?? null, UnusedRules::DEFAULT_MONTHS, UnusedRules::MAX_MONTHS);
    }

    /** @return array<string, string> */
    public static function exceptions(): array
    {
        return HealthRules::exceptions(Config::getConfig()->fields[self::FIELD_EXCEPTIONS] ?? '', UnusedTypes::keys());
    }

    /** Oublie les résultats déjà calculés. */
    public static function reset(): void
    {
        self::$scans  = [];
        self::$reader = null;
    }

    /** Vrai si la personne connectée ne voit pas toutes les entités. */
    private static function isPartial(): bool
    {
        return !SearchSource::isSystem() && count($_SESSION['glpiactiveentities'] ?? []) < countElementsInTable(Entity::getTable());
    }

    private static function canRead(string $key): bool
    {
        $class = UnusedTypes::all()[$key]['class'] ?? Rule::class;

        return SearchSource::isSystem() || (bool) $class::canView();
    }

    /** Vrai si les droits de la personne connectée empêchent de conclure : son audit est incomplet. */
    public static function limitedByRights(): bool
    {
        if (self::months() === 0) {
            return false;
        }
        foreach (UnusedTypes::keys() as $key) {
            if (!self::canRead($key)) {
                return true;
            }
        }

        return self::isPartial();
    }

    /** @return Scan|null null si la base n'a pas répondu */
    private static function scan(string $key): ?array
    {
        $since = UnusedRules::since(self::months(), time());
        if (!array_key_exists($key, self::$scans[$since] ?? [])) {
            try {
                $scan = $key === UnusedTypes::RULES ? self::scanRules($since) : self::scanType(UnusedTypes::all()[$key], $since);
            } catch (Throwable $e) {
                // Un contrôle illisible le dit ; l'audit continue.
                trigger_error(sprintf('Unused configuration audit, %s: %s', $key, $e->getMessage()), E_USER_WARNING);
                $scan = null;
            }
            self::$scans[$since][$key] = $scan;
        }

        return self::$scans[$since][$key];
    }

    private static function reader(): ReferenceReader
    {
        global $DB;

        return self::$reader ??= new ReferenceReader($DB, UnusedTypes::classes());
    }

    /**
     * @param Type $type
     * @return Scan
     */
    private static function scanType(array $type, string $since): array
    {
        $reader = self::reader();
        $class  = $type['class'];
        $table  = $class::getTable();
        $nodes  = $reader->nodes($table, []);

        // Seulement ce qui est proposé dans un ticket : une catégorie déjà retirée des formulaires
        // d'incident et de demande n'encombre plus personne.
        $eligible = $class === ITILCategory::class
            ? array_intersect_key($nodes, $reader->nodes($table, ['OR' => ['is_incident' => 1, 'is_request' => 1]]))
            : $nodes;
        if ($class === Profile::class) {
            // Le profil par défaut est donné aux nouveaux comptes.
            $eligible = array_diff_key($eligible, $reader->nodes($table, ['is_default' => 1]));
        }

        [$left, $undated] = self::oldEnough($reader, $class, $eligible, $since);
        $left = array_diff_key($left, $left === [] ? [] : $reader->written()[$table] ?? []);

        $dated = [];
        foreach ($reader->columnsTo($table, $type['ignored']) as [$from, $column]) {
            if ($type['history'] !== null && array_key_exists($from, ReferenceReader::DATED)) {
                $dated[] = [$from, $column];
            } elseif ($left !== []) {
                $left = array_diff_key($left, $reader->used($from, $column, $left));
            }
        }
        foreach ($dated as [$from, $column]) {
            if ($left !== []) {
                $left = array_diff_key($left, $reader->usedSince($from, $column, $left, $since));
            }
        }

        $members = [];
        if ($class === Group::class && $left !== []) {
            $members = $reader->used('glpi_groups_users', 'groups_id', $left);
            // Des membres sans ticket ne disent rien d'un groupe qui n'en reçoit pas.
            $left = array_diff_key($left, array_diff_key($members, $reader->nodes($table, ['is_assign' => 1])));
        }
        $left = UnusedRules::withoutParentsOfUsed($left, $nodes);

        $scan = ['checked' => count($eligible), 'unused' => [], 'doubtful' => [], 'created' => array_map(static fn (array $node): ?string => $node['created'], array_intersect_key($nodes, $left)), 'columns' => $dated];
        if ($left === []) {
            return $scan;
        }

        $doubts    = self::commonDoubts($type, $since);
        $automatic = self::automatic($reader, $class);
        foreach (array_keys($left) as $id) {
            $own = $doubts;
            if (isset($undated[$id])) {
                $own[] = __('Date de création inconnue.', 'configurationglpiauto');
            }
            if (isset($automatic[$id])) {
                $own[] = __('Rempli automatiquement d\'après un annuaire, un domaine ou une étiquette : il peut encore servir.', 'configurationglpiauto');
            }
            if (isset($members[$id])) {
                $own[] = sprintf(__('Ce groupe a des membres, mais n\'a reçu aucun ticket depuis le %s.', 'configurationglpiauto'), Html::convDate($since));
            }
            $scan[$own === [] ? 'unused' : 'doubtful'][$id] = [...(isset($members[$id]) ? [] : [self::reason($type, $since)]), ...$own];
        }

        return $scan;
    }

    /**
     * Écarte les éléments récents. Sans date de création, l'historique de GLPI est regardé ; s'il ne
     * dit rien, l'élément reste, marqué sans date.
     *
     * @param class-string<CommonDBTM>                             $class
     * @param array<int, array{parent: int, created: ?string}> $nodes
     * @return array{0: array<int, true>, 1: array<int, true>}
     */
    private static function oldEnough(ReferenceReader $reader, string $class, array $nodes, string $since): array
    {
        $undated = array_filter($nodes, static fn (array $node): bool => $node['created'] === null);
        $logs    = $undated === [] ? [] : $reader->firstLogs($class, array_keys($undated));
        $old     = [];
        $unknown = [];
        foreach ($nodes as $id => $node) {
            $first = $node['created'] ?? $logs[$id]['date'] ?? null;
            if ($first !== null && $first < $since) {
                $old[$id] = true;
            } elseif ($node['created'] === null && !($logs[$id]['created'] ?? false)) {
                $old[$id] = $unknown[$id] = true;
            }
        }

        return [$old, $unknown];
    }

    /**
     * Ce qui empêche de conclure pour tout le type.
     *
     * @param Type $type
     * @return list<string>
     */
    private static function commonDoubts(array $type, string $since): array
    {
        $reader = self::reader();
        $doubts = [];
        if (!$type['recorded']) {
            $doubts[] = __('GLPI n\'enregistre pas l\'utilisation de ce gabarit : un technicien le choisit peut-être.', 'configurationglpiauto');
        }
        if ($type['history'] !== null) {
            $oldest = $reader->oldest($type['history']);
            if ($oldest === null || $oldest > $since) {
                $doubts[] = __('L\'historique de GLPI ne couvre pas toute la période regardée.', 'configurationglpiauto');
            }
            if ($type['history'] === 'glpi_tickets' && $reader->purgesTicketsBefore(30 * self::months())) {
                $doubts[] = __('Des tickets fermés sont supprimés automatiquement : un usage a pu disparaître.', 'configurationglpiauto');
            }
        }
        if (isset($reader->dynamic()[$type['class']::getTable()])) {
            $doubts[] = __('Une règle active choisit ce type d\'élément d\'après un texte : cet usage ne peut pas être vérifié.', 'configurationglpiauto');
        }

        return $doubts;
    }

    /**
     * Éléments remplis par GLPI d'après un annuaire, un domaine de messagerie ou une étiquette
     * d'inventaire.
     *
     * @param class-string<CommonDBTM> $class
     * @return array<int, mixed>
     */
    private static function automatic(ReferenceReader $reader, string $class): array
    {
        $fields = match ($class) {
            Group::class  => ['ldap_value', 'ldap_group_dn'],
            Entity::class => ['ldap_dn', 'entity_ldapfilter', 'mail_domain', 'tag'],
            default       => [],
        };
        $found = [];
        foreach ($fields as $field) {
            $found += $reader->nodes($class::getTable(), [['NOT' => [$field => null]], [$field => ['<>', '']]]);
        }

        return $found;
    }

    /** @param Type $type */
    private static function reason(array $type, string $since): string
    {
        return match (true) {
            $type['class'] === Group::class   => sprintf(__('Aucun membre, aucun ticket depuis le %s, et rien d\'autre dans GLPI ne cite ce groupe.', 'configurationglpiauto'), Html::convDate($since)),
            $type['class'] === Profile::class => __('Aucun utilisateur n\'a ce profil, et rien d\'autre dans GLPI ne le cite.', 'configurationglpiauto'),
            $type['class'] === Entity::class  => __('Aucun utilisateur, aucun élément et aucun ticket dans cette entité ni dans ses sous-entités.', 'configurationglpiauto'),
            $type['history'] === null         => __('Rien dans GLPI ne cite cet élément : ni entité, ni règle, ni modèle, ni formulaire.', 'configurationglpiauto'),
            default                           => sprintf(__('Aucun ticket, changement ni problème depuis le %s, et aucune règle, aucun modèle ni formulaire ne cite cet élément.', 'configurationglpiauto'), Html::convDate($since)),
        };
    }

    /**
     * Règles désactivées et non modifiées depuis le début de la période.
     *
     * @return Scan
     */
    private static function scanRules(string $since): array
    {
        global $DB;

        $scan = ['checked' => 0, 'unused' => [], 'doubtful' => [], 'created' => [], 'columns' => []];
        $shipped = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'sub_type', 'uuid', 'date_mod', 'date_creation'],
            'FROM'   => Rule::getTable(),
            // Les dictionnaires ont leur propre contrôle.
            'WHERE'  => ['is_active' => 0, ['NOT' => ['sub_type' => ['LIKE', '%RuleDiction%']]], ['NOT' => ['sub_type' => self::SKIPPED_RULES]]],
        ]) as $row) {
            $class = (string) $row['sub_type'];
            if (!is_a($class, Rule::class, true)) {
                continue;
            }
            $shipped[$class] ??= self::shippedRules($class);
            if (in_array($row['uuid'], $shipped[$class], true)) {
                continue;
            }
            $id = (int) $row['id'];
            $scan['checked']++;
            if ($row['date_mod'] === null) {
                $scan['doubtful'][$id] = [__('Règle désactivée, mais GLPI ne dit pas depuis quand.', 'configurationglpiauto')];
            } elseif ($row['date_mod'] < $since) {
                $scan['unused'][$id] = [sprintf(__('Règle désactivée, sans aucune modification depuis le %s.', 'configurationglpiauto'), Html::convDate($row['date_mod']))];
            }
            $scan['created'][$id] = $row['date_creation'];
        }

        return $scan;
    }

    /**
     * Identifiants des règles livrées par GLPI : celles qui sont désactivées à l'origine sont normales.
     *
     * @return list<string>
     */
    private static function shippedRules(string $class): array
    {
        $file = GLPI_ROOT . '/resources/Rules/' . $class . '.xml';
        if (!preg_match('/^\w+$/', $class) || !is_file($file)) {
            return [];
        }
        preg_match_all('#<uuid>(?:<!\[CDATA\[)?([^<\]]+)#', (string) file_get_contents($file), $found);

        return $found[1];
    }

    /**
     * Une ligne par type d'objet.
     *
     * @return list<Row>
     */
    public static function rows(): array
    {
        if (self::months() === 0) {
            return [];
        }
        $labels     = UnusedTypes::labels();
        $exceptions = self::exceptions();
        $partial    = self::isPartial();
        $rows       = [];
        foreach ($labels as $key => $label) {
            $texts  = [];
            $status = ExposureRules::STATUS_UNVERIFIABLE;
            if ($partial) {
                $texts = [
                    'description' => __('Vous ne voyez pas toutes les entités : un élément peut servir dans une autre.', 'configurationglpiauto'),
                    'advice'      => __('Demandez l\'audit à une personne qui voit toutes les entités, ou affichez toute l\'arborescence.', 'configurationglpiauto'),
                ];
            } elseif (!self::canRead($key)) {
                $texts = [
                    'description' => __('Votre profil ne permet pas de lire ces éléments.', 'configurationglpiauto'),
                    'advice'      => __('Demandez l\'audit à une personne qui a ce droit.', 'configurationglpiauto'),
                ];
            } elseif (($scan = self::scan($key)) === null) {
                $texts = [
                    'description' => __('La base de données n\'a pas permis cette recherche.', 'configurationglpiauto'),
                    'advice'      => __('Regardez le journal des erreurs de GLPI, puis relancez l\'audit.', 'configurationglpiauto'),
                ];
            } else {
                $unused   = count($scan['unused']);
                $doubtful = count($scan['doubtful']);
                $status   = $unused > 0 ? ExposureRules::STATUS_WARNING : ($doubtful > 0 ? ExposureRules::STATUS_INFO : ExposureRules::STATUS_OK);
                $texts    = [
                    'value'  => sprintf(__('%1$d inutilisé(s), %2$d à vérifier, sur %3$d', 'configurationglpiauto'), $unused, $doubtful, $scan['checked']),
                    'advice' => $status === ExposureRules::STATUS_OK ? '' : __('Ouvrez chaque fiche avant de décider.', 'configurationglpiauto'),
                ];
            }
            $rows[] = HealthReport::build($key, UnusedTypes::all()[$key]['icon'] ?? 'ti-player-pause', $label, $exceptions[$key] ?? '', $status, $texts);
        }

        return $rows;
    }

    /**
     * Au plus trois constats : inutilisé, à vérifier, non vérifiable. Aucun nom d'élément : les listes
     * sont dans la section de la page d'audit, avec les droits de la personne connectée.
     *
     * @return list<AuditFinding>
     */
    public static function findings(string $checkKey, string $domain): array
    {
        $grouped = [];
        $blocked = [];
        foreach (self::rows() as $row) {
            if ($row['status'] === ExposureRules::STATUS_UNVERIFIABLE) {
                $blocked[] = $row;
            } elseif ($row['status'] !== ExposureRules::STATUS_OK) {
                $text = $row['label'] . ' : ' . $row['value'];
                $grouped[$row['status']][] = $row['exception'] === '' ? $text : $text . ' (' . sprintf(__('Exception acceptée : %s', 'configurationglpiauto'), $row['exception']) . ')';
            }
        }
        $findings = [];
        foreach ($grouped as $status => $lines) {
            $findings[] = new AuditFinding(
                checkKey: $checkKey,
                domain: $domain,
                severity: $status,
                title: $status === ExposureRules::STATUS_WARNING
                    ? __('Des éléments de configuration ne servent plus', 'configurationglpiauto')
                    : __('Des éléments de configuration servent peut-être encore', 'configurationglpiauto'),
                description: implode(' ; ', $lines) . '.',
                recommendation: __('Ouvrez la liste, puis chaque fiche, avant de décider. L\'audit ne masque, ne désactive et ne supprime rien.', 'configurationglpiauto'),
                links: [__('Voir la liste et les raisons', 'configurationglpiauto') => FrontUrl::get('audit.php') . '#cga-unused']
            );
        }

        return [...$findings, ...HealthReport::findings($blocked, $checkKey, $domain, self::settingsUrl())];
    }

    public static function settingsUrl(): string
    {
        return ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-unused-settings';
    }

    /**
     * Données de la section « Configuration inutilisée » de la page d'audit.
     *
     * @return array{enabled: bool, months: int, since: string, rows: list<Row>, lists: list<array{key: string, label: string, items: list<Item>, more: int, closed: int, confirm_url: string}>, settings_url: string}
     */
    public static function view(): array
    {
        $rows  = self::rows();
        $lists = [];
        foreach ($rows as $row) {
            $scan = in_array($row['status'], [ExposureRules::STATUS_WARNING, ExposureRules::STATUS_INFO], true) ? self::scan($row['key']) : null;
            if ($scan !== null) {
                $lists[] = ['key' => $row['key'], 'label' => $row['label']] + self::items($row['key'], $scan);
            }
        }

        return [
            'enabled'      => self::months() > 0,
            'months'       => self::months(),
            'since'        => (string) Html::convDate(UnusedRules::since(self::months(), time())),
            'rows'         => $rows,
            'lists'        => $lists,
            'settings_url' => self::settingsUrl(),
        ];
    }

    /**
     * Éléments affichés, chacun lisible par la personne connectée.
     *
     * @param Scan $scan
     * @return array{items: list<Item>, more: int, closed: int, confirm_url: string}
     */
    private static function items(string $key, array $scan): array
    {
        global $DB;

        $reasons = $scan['unused'] + $scan['doubtful'];
        $shown   = array_slice(array_keys($reasons), 0, UnusedRules::MAX_SHOWN);
        $class   = UnusedTypes::all()[$key]['class'] ?? null;
        $last    = self::reader()->lastUses($scan['columns'], $shown);
        $fields  = [];
        foreach ($DB->request(['FROM' => $class === null ? Rule::getTable() : $class::getTable(), 'WHERE' => ['id' => $shown]]) as $row) {
            $fields[(int) $row['id']] = $row;
        }

        $items = [];
        foreach ($shown as $id) {
            $itemclass = $class ?? (string) ($fields[$id]['sub_type'] ?? '');
            $item      = $id > 0 && isset($fields[$id]) ? getItemForItemtype($itemclass) : false;
            if (!$item instanceof CommonDBTM) {
                continue;
            }
            // Fiche déjà lue avec les autres : can() vérifie le droit et l'entité sans la relire.
            $item->getFromResultSet($fields[$id]);
            if (!$item->can($id, READ)) {
                continue;
            }
            $name    = (string) ($fields[$id]['completename'] ?? $fields[$id]['name'] ?? '');
            $items[] = [
                'name'    => $name === '' ? '#' . $id : $name,
                'url'     => $itemclass::getFormURLWithID($id),
                'sure'    => isset($scan['unused'][$id]),
                'why'     => implode(' ', $reasons[$id]),
                'created' => (string) Html::convDate($scan['created'][$id] ?? null),
                'last'    => (string) Html::convDate($last[$id] ?? null),
            ];
        }

        $closed = count($shown) - count($items);

        return [
            'items'       => $items,
            'more'        => count($reasons) - count($shown),
            'closed'      => $closed,
            'confirm_url' => $closed > 0 && $class !== null && $class::canView() && self::needsConfirmation($class) ? $class::getSearchURL() : '',
        ];
    }

    /**
     * GLPI 12 redemande le mot de passe avant d'ouvrir certaines fiches (groupes, profils) : can() les
     * refuse jusque-là. La méthode n'existe pas dans GLPI 11.
     *
     * @param class-string<CommonDBTM> $class
     */
    private static function needsConfirmation(string $class): bool
    {
        $check = $class . '::isUserReauthenticationNeeded';

        return is_callable($check) && (bool) call_user_func($check);
    }

    /**
     * Données du bloc de réglages.
     *
     * @return array<string, mixed>
     */
    public static function settingsView(): array
    {
        return [
            'months'     => self::months(),
            'max'        => UnusedRules::MAX_MONTHS,
            'labels'     => UnusedTypes::labels(),
            'exceptions' => self::exceptions(),
            'reason_max' => HealthRules::REASON_MAX,
        ];
    }
}
