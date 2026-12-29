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

namespace GlpiPlugin\Configurationglpiauto\Audit\Api;

use APIClient;
use CommonDBTM;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\ParkAudit;
use GlpiPlugin\Configurationglpiauto\Audit\PrivilegedAccounts;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use Log;
use OAuthClient;
use ProfileRight;
use Session;
use User;

/**
 * Issue #612 : accès par API. Réglages, clients de l'API historique, clients OAuth de l'API v2 et
 * comptes qui ont un jeton personnel.
 *
 * Aucun jeton ni secret n'est lu par ces requêtes : la présence d'un jeton est testée dans la
 * condition SQL, la colonne n'est jamais demandée. Seuls le nom du compte ou du client sont montrés.
 *
 * Références dans le cœur (GLPI 11 et 12) : Glpi\Api\API::initApi() et checkAppToken() pour le choix
 * du client, logEndpointUsage() pour l'historique des appels, Glpi\OAuth\AccessTokenRepository pour
 * la suppression des jetons expirés. L'état « actif » d'un client OAuth n'y est jamais lu : tous les
 * clients OAuth sont donc contrôlés, et le conseil est de supprimer un client inutile.
 *
 * @phpstan-import-type Client from ApiAccessRules
 * @phpstan-import-type OauthClientRow from ApiAccessRules
 * @phpstan-type Named array{id: int, name: string}
 * @phpstan-type State array{legacy: bool, v2: bool, login_password: bool, user_token: bool, clients: list<Client>, history_months: int, oauth: list<OauthClientRow>, oauth_quiet_since: ?string, admin_api: list<Named>, admin_remote: list<Named>, disabled: list<Named>}
 * @phpstan-type Row array{key: string, icon: string, label: string, status: string, value: string, title: string, description: string, advice: string, links: array<string, string>}
 */
final class ApiAccess
{
    public const KEYS = [
        'legacy_usage', 'client_address', 'client_token', 'login_password',
        'admin_api_token', 'admin_remote_token', 'disabled_token', 'oauth_scope', 'oauth_usage',
    ];

    /** Durée de vie d'un jeton d'accès OAuth : Glpi\OAuth\Server::GLPI_OAUTH_ACCESS_TOKEN_EXPIRES (PT1H). */
    private const OAUTH_TOKEN_LIFETIME = 3600;

    /** Longueur d'un texte vide chiffré par GLPIKey::encrypt() (24 + 16 octets, en base 64). */
    private const EMPTY_TOKEN_LENGTH = 56;

    /** Garde-fou de lecture : jamais plus de lignes chargées que cela par liste. */
    private const MAX_ROWS = 500;

    private const ICONS = [
        'legacy_usage'       => 'ti-api',
        'client_address'     => 'ti-network',
        'client_token'       => 'ti-key',
        'login_password'     => 'ti-password',
        'admin_api_token'    => 'ti-user-shield',
        'admin_remote_token' => 'ti-calendar-share',
        'disabled_token'     => 'ti-user-off',
        'oauth_scope'        => 'ti-lock-access',
        'oauth_usage'        => 'ti-clock-pause',
    ];

    public static function days(): int
    {
        return ApiAccessRules::days(Config::getConfig()->fields['audit_api_days'] ?? null);
    }

    /**
     * État réel de l'instance, relu à chaque appel.
     *
     * @return State
     */
    public static function collect(): array
    {
        global $DB;

        $values = \Config::getConfigurationValues('core', [
            'enable_api', 'enable_hlapi', 'enable_api_login_credentials', 'enable_api_login_external_token', 'purge_all',
        ]);
        $withOauth = $DB->tableExists('glpi_oauthclients') && $DB->tableExists('glpi_oauth_access_tokens');
        $adminProfiles = self::adminProfileIds();
        $activeAdmin = ['is_active' => 1, 'is_deleted' => 0];

        return [
            'legacy'            => !empty($values['enable_api']),
            'v2'                => $withOauth && !empty($values['enable_hlapi']),
            'login_password'    => !empty($values['enable_api_login_credentials']),
            'user_token'        => !empty($values['enable_api_login_external_token']),
            'clients'           => self::legacyClients(),
            'history_months'    => (int) ($values['purge_all'] ?? 0),
            'oauth'             => $withOauth ? self::oauthClients() : [],
            'oauth_quiet_since' => $withOauth ? self::oauthQuietSince() : null,
            'admin_api'         => self::usersWithToken(['api_token'], $activeAdmin, $adminProfiles),
            'admin_remote'      => self::usersWithToken(['personal_token'], $activeAdmin, $adminProfiles),
            'disabled'          => self::usersWithToken(['api_token', 'personal_token'], ['OR' => ['is_active' => 0, 'is_deleted' => 1]]),
        ];
    }

    /**
     * Condition « colonne remplie », sans lire la colonne.
     *
     * @return array<int, mixed>
     */
    private static function filled(string $column): array
    {
        return [['NOT' => [$column => null]], [$column => ['<>', '']]];
    }

    /** @return list<Client> */
    private static function legacyClients(): array
    {
        global $DB;

        $table = APIClient::getTable();
        // Sans jeton, la fiche enregistre un texte vide chiffré (APIClient::prepareInputForUpdate()) : la
        // colonne n'est pas vide, mais GLPI ne demande aucun jeton. Seule la longueur les distingue.
        $withToken = [];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => $table, 'WHERE' => ['app_token' => ['LIKE', str_repeat('_', self::EMPTY_TOKEN_LENGTH + 1) . '%']]]) as $row) {
            $withToken[(int) $row['id']] = true;
        }
        // Un appel par ligne « message simple » dans l'historique du client ; le texte n'est pas lu.
        $lastCalls = [];
        foreach (
            $DB->request([
                'SELECT'  => ['items_id', 'MAX' => 'date_mod AS last_call'],
                'FROM'    => Log::getTable(),
                'WHERE'   => ['itemtype' => APIClient::class, 'linked_action' => Log::HISTORY_LOG_SIMPLE_MESSAGE],
                'GROUPBY' => 'items_id',
            ]) as $row
        ) {
            $lastCalls[(int) $row['items_id']] = (string) $row['last_call'];
        }

        $clients = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'ipv4_range_start', 'ipv4_range_end', 'ipv6', 'dolog_method', 'date_mod'],
                'FROM'   => $table,
                'WHERE'  => ['is_active' => 1],
                'ORDER'  => ['name', 'id'],
                'LIMIT'  => self::MAX_ROWS,
            ]) as $row
        ) {
            $id = (int) $row['id'];
            $clients[] = [
                'id'          => $id,
                'name'        => (string) $row['name'],
                'ipv4_start'  => $row['ipv4_range_start'] === null ? null : (int) $row['ipv4_range_start'],
                'ipv4_end'    => $row['ipv4_range_end'] === null ? null : (int) $row['ipv4_range_end'],
                'ipv6'        => $row['ipv6'] === null ? null : (string) $row['ipv6'],
                'has_token'   => isset($withToken[$id]),
                'logged'      => (int) $row['dolog_method'] === APIClient::DOLOG_HISTORICAL,
                'last_change' => $row['date_mod'] === null ? null : (string) $row['date_mod'],
                'last_call'   => $lastCalls[$id] ?? null,
            ];
        }

        return $clients;
    }

    /** @return list<OauthClientRow> */
    private static function oauthClients(): array
    {
        global $DB;

        $lastTokens = [];
        foreach (
            $DB->request([
                'SELECT'     => ['glpi_oauthclients.id', 'MAX' => 'glpi_oauth_access_tokens.date_expiration AS expiration'],
                'FROM'       => 'glpi_oauth_access_tokens',
                'INNER JOIN' => ['glpi_oauthclients' => ['ON' => ['glpi_oauthclients' => 'identifier', 'glpi_oauth_access_tokens' => 'client']]],
                'GROUPBY'    => 'glpi_oauthclients.id',
            ]) as $row
        ) {
            $expiration = strtotime((string) $row['expiration']);
            if ($expiration !== false) {
                $lastTokens[(int) $row['id']] = date('Y-m-d H:i:s', $expiration - self::OAUTH_TOKEN_LIFETIME);
            }
        }

        $clients = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'scopes', 'grants', 'allowed_ips'],
                'FROM'   => 'glpi_oauthclients',
                'ORDER'  => ['name', 'id'],
                'LIMIT'  => self::MAX_ROWS,
            ]) as $row
        ) {
            $clients[] = [
                'id'         => (int) $row['id'],
                'name'       => (string) $row['name'],
                'scopes'     => self::stringList($row['scopes']),
                'grants'     => self::stringList($row['grants']),
                'restricted' => trim((string) $row['allowed_ips']) !== '',
                'last_token' => $lastTokens[(int) $row['id']] ?? null,
            ];
        }

        return $clients;
    }

    /** @return list<string> */
    private static function stringList(mixed $json): array
    {
        $values = json_decode((string) $json, true);

        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }

    private static function oauthQuietSince(): ?string
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['MIN' => 'date_expiration AS expiration'],
            'FROM'   => 'glpi_oauth_access_tokens',
            'WHERE'  => ['date_expiration' => ['<', date('Y-m-d H:i:s')]],
        ])->current();

        return ($row['expiration'] ?? null) === null ? null : (string) $row['expiration'];
    }

    /**
     * Profils d'administration, quel que soit leur nom : ils peuvent modifier la configuration
     * générale (Super-Admin) ou l'authentification des autres comptes (Admin).
     *
     * @return list<int>
     */
    public static function adminProfileIds(): array
    {
        global $DB;

        $ids = PrivilegedAccounts::superAdminProfileIds();
        foreach (
            $DB->request([
                'SELECT' => ['profiles_id', 'rights'],
                'FROM'   => ProfileRight::getTable(),
                'WHERE'  => ['name' => User::$rightname],
            ]) as $row
        ) {
            if (((int) $row['rights'] & User::UPDATEAUTHENT) === User::UPDATEAUTHENT) {
                $ids[] = (int) $row['profiles_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Comptes qui ont au moins un des jetons donnés. Seuls l'identifiant interne et le nom sont lus.
     *
     * @param list<'api_token'|'personal_token'> $columns
     * @param array<string, mixed>               $where
     * @param null|list<int>                     $profiles limite aux comptes qui ont un de ces profils
     * @return list<Named>
     */
    private static function usersWithToken(array $columns, array $where, ?array $profiles = null): array
    {
        global $DB;

        if ($profiles === []) {
            return [];
        }
        if ($profiles !== null) {
            $holders = [];
            foreach ($DB->request(['SELECT' => ['users_id'], 'DISTINCT' => true, 'FROM' => 'glpi_profiles_users', 'WHERE' => ['profiles_id' => $profiles]]) as $row) {
                $holders[] = (int) $row['users_id'];
            }
            if ($holders === []) {
                return [];
            }
            $where['id'] = $holders;
        }
        $users = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => User::getTable(),
                'WHERE'  => [$where, ['OR' => array_map(static fn (string $column): array => ['AND' => self::filled($column)], $columns)]],
                'ORDER'  => ['name', 'id'],
                'LIMIT'  => self::MAX_ROWS,
            ]) as $row
        ) {
            $users[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }

        return $users;
    }

    /**
     * Noms et liens des éléments que la personne connectée peut lire ; les autres sont seulement
     * comptés. Sans session (tâche planifiée, console), tout est nommé : l'audit y a tous les droits.
     *
     * @param class-string<CommonDBTM>              $itemtype
     * @param list<array{id: int, name: string, ...}> $items
     * @return array{text: string, links: array<string, string>}
     */
    private static function named(string $itemtype, array $items): array
    {
        $links = [];
        foreach ($items as $item) {
            if (count($links) >= ParkAudit::LISTED) {
                break;
            }
            if (Session::getLoginUserID() !== false && !(new $itemtype())->can($item['id'], READ)) {
                continue;
            }
            $label = $item['name'] === '' ? '#' . $item['id'] : $item['name'];
            $links[isset($links[$label]) ? $label . ' #' . $item['id'] : $label] = $itemtype::getFormURLWithID($item['id']);
        }
        $text = implode(', ', array_map('strval', array_keys($links)));
        if (count($items) > count($links)) {
            $text = trim($text . ' ' . sprintf(__('… et %d autre(s)', 'configurationglpiauto'), count($items) - count($links)));
        }

        return ['text' => $text, 'links' => $links];
    }

    /** @return array<string, string> */
    private static function labels(): array
    {
        return [
            'legacy_usage'       => __('API REST historique utilisée', 'configurationglpiauto'),
            'client_address'     => __('Clients d\'API limités à des adresses IP', 'configurationglpiauto'),
            'client_token'       => __('Clients d\'API avec un jeton d\'application', 'configurationglpiauto'),
            'login_password'     => __('Connexion à l\'API par mot de passe refusée', 'configurationglpiauto'),
            'admin_api_token'    => __('Comptes d\'administration sans jeton d\'API', 'configurationglpiauto'),
            'admin_remote_token' => __('Comptes d\'administration sans jeton de flux distant', 'configurationglpiauto'),
            'disabled_token'     => __('Comptes désactivés sans jeton', 'configurationglpiauto'),
            'oauth_scope'        => __('Portées et adresses des clients OAuth', 'configurationglpiauto'),
            'oauth_usage'        => __('Clients OAuth utilisés', 'configurationglpiauto'),
        ];
    }

    /**
     * @param array{value?: string, title?: string, description?: string, advice?: string, links?: array<string, string>} $texts
     * @return Row
     */
    private static function row(string $key, string $status, array $texts = []): array
    {
        return [
            'key'         => $key,
            'icon'        => self::ICONS[$key],
            'label'       => self::labels()[$key],
            'status'      => $status,
            'value'       => $texts['value'] ?? '',
            'title'       => $texts['title'] ?? '',
            'description' => $texts['description'] ?? '',
            'advice'      => $texts['advice'] ?? '',
            'links'       => $texts['links'] ?? [],
        ];
    }

    /**
     * Une ligne par contrôle, dans l'ordre d'affichage.
     *
     * @param State $state
     * @return list<Row>
     */
    public static function rows(array $state, int $days, int $now): array
    {
        return array_merge(
            self::legacyRows($state, $days, $now),
            self::accountRows($state),
            self::oauthRows($state, $days, $now)
        );
    }

    /** @return array<string, string> */
    private static function apiSettingsLink(): array
    {
        return [__('Configuration de l\'API', 'configurationglpiauto') => \Config::getFormURL() . '?forcetab=' . urlencode('Config$8')];
    }

    /**
     * @param State $state
     * @return list<Row>
     */
    private static function legacyRows(array $state, int $days, int $now): array
    {
        if (!$state['legacy']) {
            $off = ['value' => __('API REST historique désactivée', 'configurationglpiauto')];

            return [
                self::row('legacy_usage', ExposureRules::STATUS_OK, $off),
                self::row('client_address', ApiAccessRules::STATUS_NOT_APPLICABLE, $off),
                self::row('client_token', ApiAccessRules::STATUS_NOT_APPLICABLE, $off),
                self::row('login_password', ApiAccessRules::STATUS_NOT_APPLICABLE, $off),
            ];
        }

        $rows = [self::legacyUsageRow($state, $days, $now)];

        $open = array_values(array_filter($state['clients'], static fn (array $c): bool => ApiAccessRules::addressStatus($c) !== ExposureRules::STATUS_OK));
        $named = self::named(APIClient::class, $open);
        $rows[] = self::row('client_address', ApiAccessRules::worst(array_map(ApiAccessRules::addressStatus(...), $open)), $open === [] ? [] : [
            'value'       => $named['text'],
            'title'       => sprintf(
                _n('%d client d\'API accepte toutes les adresses IPv4 ou IPv6', '%d clients d\'API acceptent toutes les adresses IPv4 ou IPv6', count($open), 'configurationglpiauto'),
                count($open)
            ),
            'description' => sprintf(__('Clients : %s. Sans plage IPv4, GLPI accepte toute adresse IPv4 ; sans adresse IPv6, il accepte toute adresse IPv6, même si la plage IPv4 est remplie.', 'configurationglpiauto'), $named['text']),
            'advice'      => __('Sur la fiche du client, indiquez la plage IPv4 du programme qui appelle GLPI et une adresse IPv6 (« ::1 » si IPv6 ne sert pas).', 'configurationglpiauto'),
            'links'       => $named['links'],
        ]);

        $without = array_values(array_filter($state['clients'], static fn (array $c): bool => !$c['has_token']));
        $named = self::named(APIClient::class, $without);
        $rows[] = self::row('client_token', ApiAccessRules::worst(array_map(ApiAccessRules::tokenStatus(...), $without)), $without === [] ? [] : [
            'value'       => $named['text'],
            'title'       => sprintf(
                _n('%d client d\'API n\'a pas de jeton d\'application', '%d clients d\'API n\'ont pas de jeton d\'application', count($without), 'configurationglpiauto'),
                count($without)
            ),
            'description' => sprintf(__('Clients : %s. Tout programme placé à une adresse acceptée peut alors essayer de se connecter à l\'API.', 'configurationglpiauto'), $named['text']),
            'advice'      => __('Sur la fiche du client, cochez « Regénérer » à côté du jeton d\'application, puis donnez ce jeton au programme : sans lui, ses appels seront refusés.', 'configurationglpiauto'),
            'links'       => $named['links'],
        ]);

        $rows[] = $state['login_password']
            ? self::row('login_password', ExposureRules::STATUS_WARNING, [
                'title'       => __('L\'API accepte un identifiant et un mot de passe', 'configurationglpiauto'),
                'description' => __('Un programme peut essayer des mots de passe par l\'API, et ceux qui s\'en servent gardent un mot de passe de compte dans leur configuration.', 'configurationglpiauto'),
                'advice'      => __('Passez les programmes à un jeton d\'API, puis coupez « Activer la connexion avec identifiants » dans Configuration > Générale > API.', 'configurationglpiauto'),
                'links'       => self::apiSettingsLink(),
            ])
            : self::row('login_password', ExposureRules::STATUS_OK);

        return $rows;
    }

    /**
     * @param State $state
     * @return Row
     */
    private static function legacyUsageRow(array $state, int $days, int $now): array
    {
        $status = ApiAccessRules::legacyUsage($state['clients'], $days, $state['history_months'], $now);
        $calls = array_filter(array_column($state['clients'], 'last_call'));
        $value = $calls === [] ? '' : sprintf(__('Dernier appel connu : %s', 'configurationglpiauto'), \Html::convDateTime(max($calls)));
        $off = __('Si aucun programme ne s\'en sert, coupez « Activer l\'API REST legacy » dans Configuration > Générale > API.', 'configurationglpiauto');

        if ($state['clients'] === []) {
            return self::row('legacy_usage', $status, [
                'title'       => __('L\'API REST historique est activée sans aucun client actif', 'configurationglpiauto'),
                'description' => __('GLPI refuse alors tous les appels : l\'API est ouverte pour rien.', 'configurationglpiauto'),
                'advice'      => $off,
                'links'       => self::apiSettingsLink(),
            ]);
        }

        return match ($status) {
            ExposureRules::STATUS_WARNING => self::row('legacy_usage', $status, [
                'value'       => $value,
                'title'       => sprintf(__('API REST historique activée, mais sans aucun appel depuis plus de %d jours', 'configurationglpiauto'), $days),
                'description' => __('L\'historique de chaque client d\'API actif le montre. Une API inutilisée reste une porte d\'entrée.', 'configurationglpiauto'),
                'advice'      => $off,
                'links'       => self::apiSettingsLink(),
            ]),
            ExposureRules::STATUS_UNVERIFIABLE => self::row('legacy_usage', $status, [
                'value'       => $value,
                'description' => __('GLPI n\'enregistre pas la dernière utilisation d\'un client d\'API, sauf si ses connexions vont dans son historique depuis assez longtemps.', 'configurationglpiauto'),
                'advice'      => __('Sur la fiche de chaque client d\'API, réglez « Enregistrer les connexions » sur « Historique » : l\'audit pourra conclure une fois le délai écoulé.', 'configurationglpiauto'),
                'links'       => self::apiSettingsLink(),
            ]),
            default => self::row('legacy_usage', $status, ['value' => $value]),
        };
    }

    /**
     * @param State $state
     * @return list<Row>
     */
    private static function accountRows(array $state): array
    {
        $rows = [];

        $named = self::named(User::class, $state['admin_api']);
        $count = count($state['admin_api']);
        $usable = $state['legacy'] && $state['user_token'];
        $rows[] = $count === 0 ? self::row('admin_api_token', ExposureRules::STATUS_OK) : self::row(
            'admin_api_token',
            $usable ? ExposureRules::STATUS_WARNING : ExposureRules::STATUS_INFO,
            [
                'value'       => $named['text'],
                'title'       => sprintf(_n('%d compte d\'administration a un jeton d\'API', '%d comptes d\'administration ont un jeton d\'API', $count, 'configurationglpiauto'), $count),
                'description' => sprintf(__('Comptes : %s.', 'configurationglpiauto'), $named['text']) . ' ' . ($usable
                    ? __('Ce jeton ouvre l\'API avec tous les droits du compte, sans mot de passe ni double authentification, et n\'expire jamais.', 'configurationglpiauto')
                    : __('L\'API refuse ces jetons pour l\'instant ; ils serviront de nouveau si elle est activée.', 'configurationglpiauto')),
                'advice'      => __('Donnez aux programmes un compte dédié, avec un profil limité. Sur la fiche de ces comptes, regénérez le jeton d\'API : l\'ancien cesse de fonctionner.', 'configurationglpiauto'),
                'links'       => $named['links'],
            ]
        );

        $named = self::named(User::class, $state['admin_remote']);
        $count = count($state['admin_remote']);
        $rows[] = $count === 0 ? self::row('admin_remote_token', ExposureRules::STATUS_OK) : self::row('admin_remote_token', ExposureRules::STATUS_INFO, [
            'value'       => $named['text'],
            'title'       => sprintf(_n('%d compte d\'administration a un jeton de flux distant', '%d comptes d\'administration ont un jeton de flux distant', $count, 'configurationglpiauto'), $count),
            'description' => sprintf(__('Comptes : %s.', 'configurationglpiauto'), $named['text']) . ' ' . __('GLPI crée ce jeton pour l\'export du planning (iCal). Il figure dans l\'adresse de l\'export : qui a cette adresse lit le planning.', 'configurationglpiauto'),
            'advice'      => __('N\'exportez pas le planning depuis un compte d\'administration : utilisez un compte aux droits limités. GLPI n\'a pas d\'écran pour changer ce jeton.', 'configurationglpiauto'),
            'links'       => $named['links'],
        ]);

        $named = self::named(User::class, $state['disabled']);
        $count = count($state['disabled']);
        $rows[] = $count === 0 ? self::row('disabled_token', ExposureRules::STATUS_OK) : self::row('disabled_token', ExposureRules::STATUS_INFO, [
            'value'       => $named['text'],
            'title'       => sprintf(_n('%d compte désactivé ou supprimé a encore un jeton', '%d comptes désactivés ou supprimés ont encore un jeton', $count, 'configurationglpiauto'), $count),
            'description' => sprintf(__('Comptes : %s.', 'configurationglpiauto'), $named['text']) . ' ' . __('GLPI refuse la connexion d\'un compte désactivé, mais le jeton fonctionnera de nouveau si le compte est réactivé.', 'configurationglpiauto'),
            'advice'      => __('Supprimez définitivement les comptes qui ne reviendront pas ; pour les autres, regénérez le jeton d\'API avant toute réactivation.', 'configurationglpiauto'),
            'links'       => $named['links'],
        ]);

        return $rows;
    }

    /**
     * @param State $state
     * @return list<Row>
     */
    private static function oauthRows(array $state, int $days, int $now): array
    {
        if (!$state['v2'] || $state['oauth'] === []) {
            $value = ['value' => $state['v2']
                ? __('Aucun client OAuth', 'configurationglpiauto')
                : __('API v2 désactivée ou absente de cette version de GLPI', 'configurationglpiauto')];
            $status = $state['v2'] ? ExposureRules::STATUS_OK : ApiAccessRules::STATUS_NOT_APPLICABLE;

            return [self::row('oauth_scope', $status, $value), self::row('oauth_usage', $status, $value)];
        }

        $wide = array_values(array_filter($state['oauth'], static fn (array $c): bool => ApiAccessRules::oauthStatus($c) !== ExposureRules::STATUS_OK));
        $named = self::named(OAuthClient::class, $wide);
        $rows = [self::row('oauth_scope', ApiAccessRules::worst(array_map(ApiAccessRules::oauthStatus(...), $wide)), $wide === [] ? [] : [
            'value'       => $named['text'],
            'title'       => sprintf(_n('%d client OAuth a un accès étendu', '%d clients OAuth ont un accès étendu', count($wide), 'configurationglpiauto'), count($wide)),
            'description' => sprintf(__('Clients : %s. Chacun peut lire et modifier les données de GLPI (portée « api » ou « graphql »), ou accepte directement un mot de passe (« password »).', 'configurationglpiauto'), $named['text']),
            'advice'      => __('Sur la fiche du client, gardez les seules portées utiles, retirez « password » des autorisations et limitez les adresses IP.', 'configurationglpiauto'),
            'links'       => $named['links'],
        ])];

        if ($days === 0) {
            $rows[] = self::row('oauth_usage', ApiAccessRules::STATUS_NOT_APPLICABLE);

            return $rows;
        }
        $groups = [];
        foreach ($state['oauth'] as $client) {
            $groups[ApiAccessRules::oauthUsage($client, $state['oauth_quiet_since'], $days, $now)][] = $client;
        }
        $idle = $groups[ExposureRules::STATUS_WARNING] ?? [];
        $unknown = $groups[ExposureRules::STATUS_UNVERIFIABLE] ?? [];
        if ($idle !== []) {
            $named = self::named(OAuthClient::class, $idle);
            $rows[] = self::row('oauth_usage', ExposureRules::STATUS_WARNING, [
                'value'       => $named['text'],
                'title'       => sprintf(_n('%1$d client OAuth sans connexion depuis plus de %2$d jours', '%1$d clients OAuth sans connexion depuis plus de %2$d jours', count($idle), 'configurationglpiauto'), count($idle), $days),
                'description' => sprintf(__('Clients : %s.', 'configurationglpiauto'), $named['text']),
                'advice'      => __('Supprimez les clients OAuth qui ne servent plus : GLPI ne tient pas compte de l\'état « actif » d\'un client OAuth.', 'configurationglpiauto'),
                'links'       => $named['links'],
            ]);
        } elseif ($unknown !== []) {
            $named = self::named(OAuthClient::class, $unknown);
            $rows[] = self::row('oauth_usage', ExposureRules::STATUS_UNVERIFIABLE, [
                'value'       => $named['text'],
                'description' => __('GLPI n\'enregistre pas la dernière utilisation d\'un client OAuth et efface ses jetons expirés.', 'configurationglpiauto'),
                'advice'      => __('Vérifiez avec le responsable de chaque client OAuth qu\'il sert encore, et supprimez les autres.', 'configurationglpiauto'),
                'links'       => $named['links'],
            ]);
        } else {
            $rows[] = self::row('oauth_usage', ExposureRules::STATUS_OK);
        }

        return $rows;
    }

    /**
     * Un constat par écart, et un seul pour tout ce qui n'a pas pu être vérifié.
     *
     * @return list<AuditFinding>
     */
    public static function findings(string $checkKey, string $domain): array
    {
        $findings = [];
        $unverifiable = [];
        foreach (self::rows(self::collect(), self::days(), time()) as $row) {
            if (in_array($row['status'], [ExposureRules::STATUS_OK, ApiAccessRules::STATUS_NOT_APPLICABLE], true)) {
                continue;
            }
            if ($row['status'] === ExposureRules::STATUS_UNVERIFIABLE) {
                $unverifiable[] = $row;
                continue;
            }
            $findings[] = new AuditFinding(
                checkKey: $checkKey,
                domain: $domain,
                severity: $row['status'],
                title: $row['title'],
                description: $row['description'],
                recommendation: $row['advice'],
                links: $row['links']
            );
        }
        if ($unverifiable !== []) {
            $findings[] = new AuditFinding(
                checkKey: $checkKey,
                domain: $domain,
                severity: AuditFinding::SEVERITY_INFO,
                title: sprintf(__('Non vérifiable : %s', 'configurationglpiauto'), implode(', ', array_column($unverifiable, 'label'))),
                description: implode(' ', array_column($unverifiable, 'description')),
                recommendation: implode(' ', array_column($unverifiable, 'advice')),
                links: [__('Réglages de ce contrôle', 'configurationglpiauto') => self::settingsUrl()],
                unverifiable: true
            );
        }

        return $findings;
    }

    private static function settingsUrl(): string
    {
        return ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-api-settings';
    }

    /**
     * Données de la section « Accès par API » de la page d'audit.
     *
     * @return array{rows: list<Row>, days: int, unused: array<int, string>, settings_url: string}
     */
    public static function view(): array
    {
        $state = self::collect();
        $days = self::days();
        $unused = [];
        foreach (self::unusedClients($state, $days, time()) as $client) {
            if ((new APIClient())->can($client['id'], UPDATE)) {
                $unused[$client['id']] = $client['name'] === '' ? '#' . $client['id'] : $client['name'];
            }
        }

        return [
            'rows'         => self::rows($state, $days, time()),
            'days'         => $days,
            'unused'       => $unused,
            'settings_url' => self::settingsUrl(),
        ];
    }

    /**
     * @param State $state
     * @return list<Client>
     */
    private static function unusedClients(array $state, int $days, int $now): array
    {
        if (!$state['legacy']) {
            return [];
        }

        return array_values(array_filter(
            $state['clients'],
            static fn (array $c): bool => ApiAccessRules::isNeverUsed($c, $days, $state['history_months'], $now)
        ));
    }

    /**
     * Désactive un client de l'API historique, seulement si son historique prouve encore, au moment
     * de l'action, qu'il n'a jamais servi. Réversible depuis sa fiche, et noté dans son historique.
     * Le droit de modifier la configuration est vérifié par l'appelant, celui sur le client ici.
     */
    public static function disableUnusedClient(int $id): bool
    {
        $candidates = array_column(self::unusedClients(self::collect(), self::days(), time()), 'id');
        $client = new APIClient();

        return in_array($id, $candidates, true)
            && $client->can($id, UPDATE)
            && $client->update(['id' => $id, 'is_active' => 0]);
    }
}
