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

namespace GlpiPlugin\Configurationglpiauto\Audit\Exposure;

use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\ParkAudit;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\InstanceEnvironment;
use Session;
use User;

/**
 * Issue #606 : exposition de l'instance (adresse en HTTPS, cookie de session, mode débogage,
 * affichage des erreurs PHP, fichiers oubliés, dossiers servis par le web, en-têtes).
 *
 * Lecture seule : aucun réglage de GLPI, de PHP ou du serveur web n'est modifié. L'état est lu une
 * fois par exécution, puis partagé entre les deux contrôles d'audit et la page.
 *
 * @phpstan-type Row array{key: string, icon: string, label: string, status: string, value: string, title: string, description: string, advice: string, url: string, links: array<string, string>, exception: string}
 */
final class InstanceExposure
{
    private const DOC = 'https://glpi-install.readthedocs.io/en/latest/';
    private const DOC_WEB_SERVER  = self::DOC . 'prerequisites.html#web-server';
    private const DOC_SESSIONS    = self::DOC . 'prerequisites.html#security-configuration-for-sessions';
    private const DOC_DIRECTORIES = self::DOC . 'install/index.html#files-and-directories-locations';

    /** Contrôles lus sur le serveur, et contrôles qui demandent une requête vers l'adresse de GLPI. */
    public const SETTINGS_KEYS = ['https', 'cookies', 'debug', 'display_errors', 'leftovers', 'code_writable'];
    public const WEB_KEYS      = ['web_root', 'files', 'config', 'headers', 'php_version'];

    /** Noms affichés au plus dans une liste. */
    private const MAX_LISTED = 10;

    /** @var array<string, mixed>|null */
    private static ?array $state = null;

    /** Oublie l'état lu (tests, changement de réglage dans la même exécution). */
    public static function reset(): void
    {
        self::$state = null;
    }

    public static function isWebProbeEnabled(): bool
    {
        return !empty(Config::getConfig()->fields['audit_exposure_http']);
    }

    /**
     * État réel de l'instance.
     *
     * @return array{
     *     url: string,
     *     ini: null|array{secure: bool, httponly: bool, samesite: string, display_errors: bool, code_writable: bool},
     *     environment: string,
     *     debug_users: array<string, string>,
     *     public_names: null|list<string>,
     *     web: null|array{web_root: string, files: string, config: string, reasons: array<string, string>, headers: null|array<string, list<string>>}
     * }
     */
    public static function collect(): array
    {
        if (self::$state === null) {
            $values = \Config::getConfigurationValues('core', ['url_base']);
            $url = InstanceEnvironment::normalizeUrl($values['url_base'] ?? '');
            $names = is_dir(GLPI_ROOT . '/public') ? scandir(GLPI_ROOT . '/public') : false;

            self::$state = [
                'url'          => $url,
                'ini'          => self::webServerSettings(),
                'environment'  => defined('GLPI_ENVIRONMENT_TYPE') ? (string) constant('GLPI_ENVIRONMENT_TYPE') : 'production',
                'debug_users'  => self::debugUsers(),
                'public_names' => $names === false ? null : $names,
                'web'          => self::isWebProbeEnabled() ? (new WebProbe(GLPI_ROOT, GLPI_TMP_DIR))->run($url) : null,
            ];
        }

        /** @var array{url: string, ini: null|array{secure: bool, httponly: bool, samesite: string, display_errors: bool, code_writable: bool}, environment: string, debug_users: array<string, string>, public_names: null|list<string>, web: null|array{web_root: string, files: string, config: string, reasons: array<string, string>, headers: null|array<string, list<string>>}} $state */
        $state = self::$state;

        return $state;
    }

    /**
     * Réglages PHP du serveur web. Null en ligne de commande (tâche planifiée du système, console) :
     * son php.ini et son compte ne sont pas ceux du serveur web.
     *
     * @return null|array{secure: bool, httponly: bool, samesite: string, display_errors: bool, code_writable: bool}
     */
    private static function webServerSettings(): ?array
    {
        if (PHP_SAPI === 'cli') {
            return null;
        }
        // GLPI force display_errors à « Off » pendant l'exécution : la valeur utile est celle du
        // serveur (global_value), qui s'applique aux erreurs survenues avant le démarrage de GLPI.
        $all = ini_get_all(null, true);
        $displayErrors = is_array($all) ? ($all['display_errors']['global_value'] ?? '') : '';

        return [
            'secure'         => ExposureRules::isIniOn((string) ini_get('session.cookie_secure')),
            'httponly'       => ExposureRules::isIniOn((string) ini_get('session.cookie_httponly')),
            'samesite'       => (string) ini_get('session.cookie_samesite'),
            'display_errors' => ExposureRules::isIniOn((string) $displayErrors),
            'code_writable'  => is_writable(GLPI_ROOT . '/src') || is_writable(GLPI_ROOT . '/public'),
        ];
    }

    /**
     * @return array<string, string> identifiant => adresse de la fiche
     */
    private static function debugUsers(): array
    {
        global $DB;

        $users = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => User::getTable(),
                'WHERE'  => ['use_mode' => Session::DEBUG_MODE, 'is_active' => 1, 'is_deleted' => 0],
                'ORDER'  => 'name',
                'LIMIT'  => 200,
            ]) as $row
        ) {
            $users[(string) $row['name']] = User::getFormURLWithID((int) $row['id']);
        }

        return $users;
    }

    /**
     * Une ligne par contrôle, dans l'ordre d'affichage.
     *
     * @param array{
     *     url: string,
     *     ini: null|array{secure: bool, httponly: bool, samesite: string, display_errors: bool, code_writable: bool},
     *     environment: string,
     *     debug_users: array<string, string>,
     *     public_names: null|list<string>,
     *     web: null|array{web_root: string, files: string, config: string, reasons: array<string, string>, headers: null|array<string, list<string>>}
     * } $state
     * @param array<string, string> $exceptions justifications par contrôle
     * @return list<Row>
     */
    public static function rows(array $state, array $exceptions = []): array
    {
        $rows = [
            self::httpsRow($state['url']),
            self::cookiesRow($state),
            self::debugRow($state['environment'], $state['debug_users']),
            self::displayErrorsRow($state['ini']),
            self::leftoversRow($state['public_names']),
            self::codeWritableRow($state['ini']),
        ];
        if ($state['web'] !== null) {
            $rows = array_merge($rows, self::webRows($state['web'], $state['url']));
        }
        foreach ($rows as $i => $row) {
            $reason = $exceptions[$row['key']] ?? '';
            if ($reason !== '' && in_array($row['status'], [ExposureRules::STATUS_WARNING, ExposureRules::STATUS_CRITICAL], true)) {
                $rows[$i]['status'] = ExposureRules::STATUS_INFO;
                $rows[$i]['exception'] = $reason;
            }
        }

        return $rows;
    }

    /**
     * Constats d'un groupe de contrôles : un par écart, et un seul pour tout ce qui n'a pas pu être
     * vérifié.
     *
     * @param list<string> $keys
     * @return list<AuditFinding>
     */
    public static function findings(string $checkKey, string $domain, array $keys): array
    {
        $state = self::collect();
        $findings = [];
        $unverifiable = [];
        foreach (self::rows($state, ExposureRules::exceptions(Config::getConfig()->fields['audit_exposure_exceptions'] ?? '')) as $row) {
            if (!in_array($row['key'], $keys, true) || $row['status'] === ExposureRules::STATUS_OK) {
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
                title: $row['exception'] !== '' ? sprintf(__('Exception acceptée : %s', 'configurationglpiauto'), $row['title']) : $row['title'],
                description: $row['description'] . ($row['exception'] !== '' ? ' ' . sprintf(__('Justification : %s', 'configurationglpiauto'), $row['exception']) : ''),
                recommendation: $row['advice'],
                links: $row['links'] + ($row['url'] !== '' ? [__('Documentation officielle de GLPI', 'configurationglpiauto') => $row['url']] : [])
            );
        }
        if ($unverifiable !== []) {
            $findings[] = new AuditFinding(
                checkKey: $checkKey,
                domain: $domain,
                severity: AuditFinding::SEVERITY_INFO,
                title: sprintf(__('Non vérifiable : %s', 'configurationglpiauto'), implode(', ', array_column($unverifiable, 'label'))),
                description: implode(' ', array_unique(array_column($unverifiable, 'description'))),
                recommendation: implode(' ', array_unique(array_filter(array_column($unverifiable, 'advice')))),
                links: [__('Réglages de ce contrôle', 'configurationglpiauto') => ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-exposure-settings'],
                unverifiable: true
            );
        }

        return $findings;
    }

    /**
     * Données de la section « Exposition de l'instance » de la page d'audit.
     *
     * @return array{rows: list<Row>, web_enabled: bool, url: string, settings_url: string}
     */
    public static function view(): array
    {
        $state = self::collect();
        $rows = self::rows($state, ExposureRules::exceptions(Config::getConfig()->fields['audit_exposure_exceptions'] ?? ''));
        // Même cause sur plusieurs lignes : le conseil n'est écrit qu'une fois.
        $seen = [];
        foreach ($rows as $i => $row) {
            if ($row['status'] !== ExposureRules::STATUS_UNVERIFIABLE) {
                continue;
            }
            $rows[$i]['advice'] = in_array($row['advice'], $seen, true) ? '' : $row['advice'];
            $seen[] = $row['advice'];
        }

        return [
            'rows'         => array_values($rows),
            'web_enabled'  => $state['web'] !== null,
            'url'          => $state['url'],
            'settings_url' => ConfigSettings::url(ConfigSettings::TAB_AUDIT) . '#cga-exposure-settings',
        ];
    }

    /**
     * Contrôles qui acceptent une exception justifiée, pour les réglages.
     *
     * @return array<string, string>
     */
    public static function exceptionLabels(): array
    {
        return array_intersect_key(self::labels(), array_flip(ExposureRules::EXCEPTION_KEYS));
    }

    /**
     * @return array<string, string>
     */
    private static function labels(): array
    {
        return [
            'https'          => __('Adresse en HTTPS', 'configurationglpiauto'),
            'cookies'        => __('Cookie de session protégé', 'configurationglpiauto'),
            'debug'          => __('Mode débogage arrêté', 'configurationglpiauto'),
            'display_errors' => __('Erreurs PHP non affichées', 'configurationglpiauto'),
            'leftovers'      => __('Aucun fichier oublié dans la racine publique', 'configurationglpiauto'),
            'code_writable'  => __('Code de GLPI protégé en écriture', 'configurationglpiauto'),
            'web_root'       => __('Racine web sur le dossier public/', 'configurationglpiauto'),
            'files'          => __('Dossier files/ non accessible', 'configurationglpiauto'),
            'config'         => __('Dossier config/ non accessible', 'configurationglpiauto'),
            'headers'        => __('En-têtes de sécurité', 'configurationglpiauto'),
            'php_version'    => __('Version de PHP non annoncée', 'configurationglpiauto'),
        ];
    }

    private const ICONS = [
        'https'          => 'ti-lock',
        'cookies'        => 'ti-cookie',
        'debug'          => 'ti-bug-off',
        'display_errors' => 'ti-eye-off',
        'leftovers'      => 'ti-file-off',
        'code_writable'  => 'ti-pencil-off',
        'web_root'       => 'ti-world',
        'files'          => 'ti-folder-off',
        'config'         => 'ti-key-off',
        'headers'        => 'ti-shield-lock',
        'php_version'    => 'ti-tag-off',
    ];

    /**
     * @param array{value?: string, title?: string, description?: string, advice?: string, url?: string, links?: array<string, string>} $texts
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
            'url'         => $texts['url'] ?? '',
            'links'       => $texts['links'] ?? [],
            'exception'   => '',
        ];
    }

    /** @return Row */
    private static function cliRow(string $key): array
    {
        return self::row($key, ExposureRules::STATUS_UNVERIFIABLE, [
            'description' => __('L\'audit tourne en ligne de commande, dont les réglages PHP ne sont pas ceux du serveur web.', 'configurationglpiauto'),
            'advice'      => __('Ouvrez la page « Audit de configuration » dans GLPI pour vérifier ces réglages.', 'configurationglpiauto'),
        ]);
    }

    /** @return Row */
    private static function httpsRow(string $url): array
    {
        $status = ExposureRules::https($url);
        $general = [__('Configuration générale', 'configurationglpiauto') => \Config::getFormURL()];

        return match ($status) {
            ExposureRules::STATUS_OK => self::row('https', $status, ['value' => $url]),
            ExposureRules::STATUS_UNVERIFIABLE => self::row('https', $status, [
                'description' => __('L\'adresse de l\'application n\'est pas renseignée dans GLPI, ou n\'est pas valide.', 'configurationglpiauto'),
                'advice'      => __('Indiquez-la dans Configuration > Générale, champ « URL de l\'application ».', 'configurationglpiauto'),
                'links'       => $general,
            ]),
            default => self::row('https', $status, [
                'value'       => $url,
                'title'       => __('L\'adresse de GLPI est en HTTP, pas en HTTPS', 'configurationglpiauto'),
                'description' => sprintf(__('Adresse enregistrée : %s. Les pages ouvertes à cette adresse, et depuis les liens des courriels, font circuler les mots de passe et la session en clair sur le réseau.', 'configurationglpiauto'), $url),
                'advice'      => __('Installez un certificat sur le serveur web, redirigez HTTP vers HTTPS, puis corrigez l\'adresse dans Configuration > Générale.', 'configurationglpiauto'),
                'url'         => self::DOC_WEB_SERVER,
                'links'       => $general,
            ]),
        };
    }

    /**
     * Cookie réellement envoyé par la page d'accueil s'il a été observé, sinon réglages PHP.
     *
     * @param array{url: string, ini: null|array{secure: bool, httponly: bool, samesite: string, display_errors: bool, code_writable: bool}, web: null|array{headers: null|array<string, list<string>>, ...}, ...} $state
     * @return Row
     */
    private static function cookiesRow(array $state): array
    {
        $cookie = ExposureRules::sessionCookie($state['web']['headers']['set-cookie'] ?? []) ?? $state['ini'];
        if ($cookie === null) {
            return self::cliRow('cookies');
        }
        $https = str_starts_with($state['url'], 'https://');
        $missing = ExposureRules::missingCookieFlags($cookie, $https);
        $value = $https ? '' : __('« Secure » sera à activer avec HTTPS.', 'configurationglpiauto');
        if ($missing === []) {
            return self::row('cookies', ExposureRules::STATUS_OK, ['value' => $value]);
        }

        return self::row('cookies', ExposureRules::STATUS_WARNING, [
            'value'       => sprintf(__('Manque : %s', 'configurationglpiauto'), implode(', ', $missing)),
            'title'       => sprintf(__('Cookie de session sans protection : %s', 'configurationglpiauto'), implode(', ', $missing)),
            'description' => __('Le cookie de session vaut un mot de passe tant que la personne est connectée. Sans ces attributs, il peut être intercepté ou utilisé depuis un autre site.', 'configurationglpiauto'),
            'advice'      => __('Dans la configuration PHP du serveur : session.cookie_secure = On (site en HTTPS), session.cookie_httponly = On et session.cookie_samesite = Lax.', 'configurationglpiauto'),
            'url'         => self::DOC_SESSIONS,
        ]);
    }

    /**
     * @param array<string, string> $users
     * @return Row
     */
    private static function debugRow(string $environment, array $users): array
    {
        $values = [];
        if ($environment !== 'production') {
            $values[] = 'GLPI_ENVIRONMENT_TYPE = ' . $environment;
        }
        if ($users !== []) {
            $values[] = sprintf(
                _n('%d compte en mode débogage', '%d comptes en mode débogage', count($users), 'configurationglpiauto'),
                count($users)
            );
        }
        if ($values === []) {
            return self::row('debug', ExposureRules::STATUS_OK);
        }

        return self::row('debug', ExposureRules::STATUS_WARNING, [
            'value'       => implode(', ', $values),
            'title'       => __('Le mode débogage est actif', 'configurationglpiauto'),
            'description' => sprintf(__('Constaté : %s. Le débogage affiche les requêtes SQL, les variables et les chemins du serveur.', 'configurationglpiauto'), implode(', ', $values))
                . ($users !== [] ? ' ' . sprintf(__('Comptes : %s.', 'configurationglpiauto'), ParkAudit::summarize(array_keys($users))) : ''),
            'advice'      => __('En production, repassez ces comptes en mode normal (fiche de l\'utilisateur, « Utiliser GLPI en mode ») et laissez GLPI_ENVIRONMENT_TYPE à « production ».', 'configurationglpiauto'),
            'links'       => array_slice($users, 0, self::MAX_LISTED, true),
        ]);
    }

    /**
     * @param null|array{display_errors: bool, ...} $ini
     * @return Row
     */
    private static function displayErrorsRow(?array $ini): array
    {
        if ($ini === null) {
            return self::cliRow('display_errors');
        }
        if (!$ini['display_errors']) {
            return self::row('display_errors', ExposureRules::STATUS_OK, ['value' => 'display_errors = Off']);
        }

        return self::row('display_errors', ExposureRules::STATUS_WARNING, [
            'value'       => 'display_errors = On',
            'title'       => __('PHP affiche ses erreurs aux visiteurs', 'configurationglpiauto'),
            'description' => __('GLPI coupe cet affichage une fois démarré, mais une erreur survenue avant montre à n\'importe quel visiteur les chemins et le code du serveur.', 'configurationglpiauto'),
            'advice'      => __('Dans la configuration PHP du serveur web : display_errors = Off et log_errors = On, puis redémarrez le service.', 'configurationglpiauto'),
        ]);
    }

    /**
     * @param null|list<string> $names
     * @return Row
     */
    private static function leftoversRow(?array $names): array
    {
        if ($names === null) {
            return self::row('leftovers', ExposureRules::STATUS_UNVERIFIABLE, [
                'description' => __('Le dossier public/ de GLPI n\'est pas lisible.', 'configurationglpiauto'),
            ]);
        }
        $found = ExposureRules::leftovers($names);
        if ($found === []) {
            return self::row('leftovers', ExposureRules::STATUS_OK);
        }
        $list = ParkAudit::summarize($found);

        return self::row('leftovers', ExposureRules::STATUS_CRITICAL, [
            'value'       => $list,
            'title'       => sprintf(
                _n('%d fichier oublié dans la racine publique', '%d fichiers oubliés dans la racine publique', count($found), 'configurationglpiauto'),
                count($found)
            ),
            'description' => sprintf(__('Dans le dossier public/ de GLPI : %s. N\'importe qui peut télécharger ou ouvrir ces fichiers sans se connecter.', 'configurationglpiauto'), $list),
            'advice'      => __('Déplacez-les hors du dossier public/, ou supprimez-les. Si une copie de la base s\'y trouvait, changez les mots de passe qu\'elle contient.', 'configurationglpiauto'),
        ]);
    }

    /**
     * @param null|array{code_writable: bool, ...} $ini
     * @return Row
     */
    private static function codeWritableRow(?array $ini): array
    {
        if ($ini === null) {
            return self::cliRow('code_writable');
        }
        if (!$ini['code_writable']) {
            return self::row('code_writable', ExposureRules::STATUS_OK);
        }

        return self::row('code_writable', ExposureRules::STATUS_INFO, [
            'title'       => __('Le serveur web peut modifier le code de GLPI', 'configurationglpiauto'),
            'description' => __('Une faille permettrait alors d\'installer un programme durable dans GLPI. C\'est le cas par défaut de l\'image Docker officielle.', 'configurationglpiauto'),
            'advice'      => __('Si vous mettez GLPI à jour à la main, ne laissez le compte du serveur web écrire que dans files/, config/ et marketplace/.', 'configurationglpiauto'),
            'url'         => self::DOC_DIRECTORIES,
        ]);
    }

    /**
     * @param array{web_root: string, files: string, config: string, reasons: array<string, string>, headers: null|array<string, list<string>>} $web
     * @return list<Row>
     */
    private static function webRows(array $web, string $url): array
    {
        $advice = __('Faites pointer la racine du site sur le dossier public/ de GLPI, jamais sur le dossier de GLPI lui-même, puis relancez l\'audit.', 'configurationglpiauto');
        $texts = [
            'web_root' => [
                'title'       => __('La racine web pointe sur le dossier de GLPI, pas sur public/', 'configurationglpiauto'),
                'description' => __('Le serveur web publie tout le dossier de GLPI, alors que seul public/ est prévu pour être vu depuis un navigateur.', 'configurationglpiauto'),
                'advice'      => $advice,
            ],
            'files' => [
                'title'       => __('Le dossier files/ est lisible depuis un navigateur', 'configurationglpiauto'),
                'description' => __('Le fichier témoin déposé par l\'audit a été téléchargé sans connexion : les documents, les journaux et les sauvegardes de GLPI peuvent l\'être aussi.', 'configurationglpiauto'),
                'advice'      => $advice . ' ' . __('Considérez les documents et les journaux comme déjà lus par un tiers.', 'configurationglpiauto'),
            ],
            'config' => [
                'title'       => __('Le dossier config/ est accessible depuis un navigateur', 'configurationglpiauto'),
                'description' => __('Le serveur web répond pour un fichier de config/ (son contenu n\'a pas été demandé). Ce dossier contient l\'accès à la base et la clé qui chiffre les mots de passe.', 'configurationglpiauto'),
                'advice'      => $advice . ' ' . __('Changez ensuite le mot de passe de la base et la clé de GLPI.', 'configurationglpiauto'),
            ],
        ];
        $rows = [];
        foreach ($texts as $key => $text) {
            $rows[] = match ($web[$key]) {
                ExposureRules::STATUS_OK           => self::row($key, ExposureRules::STATUS_OK),
                ExposureRules::STATUS_UNVERIFIABLE => self::webUnverifiable($key, $web['reasons'][$key] ?? '', $url),
                default                            => self::row($key, $web[$key], $text + ['url' => self::DOC_WEB_SERVER]),
            };
        }
        if ($web['headers'] === null) {
            $reason = $web['reasons']['headers'] ?? '';

            return array_merge($rows, [self::webUnverifiable('headers', $reason, $url), self::webUnverifiable('php_version', $reason, $url)]);
        }

        $missing = ExposureRules::missingHeaders($web['headers'], str_starts_with($url, 'https://'));
        $major = array_intersect($missing, ['X-Content-Type-Options', 'X-Frame-Options']) !== [];
        $rows[] = $missing === [] ? self::row('headers', ExposureRules::STATUS_OK) : self::row(
            'headers',
            $major ? ExposureRules::STATUS_WARNING : ExposureRules::STATUS_INFO,
            [
                'value'       => sprintf(__('Manque : %s', 'configurationglpiauto'), implode(', ', $missing)),
                'title'       => __('En-têtes de sécurité absents de la page d\'accueil', 'configurationglpiauto'),
                'description' => sprintf(__('Absents : %s. Ils demandent au navigateur de refuser l\'affichage de GLPI dans un autre site, la lecture trompeuse d\'un fichier ou le retour en HTTP.', 'configurationglpiauto'), implode(', ', $missing)),
                'advice'      => __('Ajoutez ces en-têtes dans la configuration du serveur web ou du proxy inverse, puis vérifiez que GLPI fonctionne toujours.', 'configurationglpiauto'),
                'url'         => self::DOC_WEB_SERVER,
            ]
        );
        $announced = str_contains(strtolower(implode(' ', $web['headers']['x-powered-by'] ?? [])), 'php');
        $rows[] = !$announced ? self::row('php_version', ExposureRules::STATUS_OK) : self::row('php_version', ExposureRules::STATUS_INFO, [
            'value'       => 'expose_php = On',
            'title'       => __('Le serveur annonce sa version de PHP', 'configurationglpiauto'),
            'description' => __('L\'en-tête X-Powered-By aide un attaquant à choisir une faille connue.', 'configurationglpiauto'),
            'advice'      => __('Dans la configuration PHP du serveur web : expose_php = Off.', 'configurationglpiauto'),
        ]);

        return $rows;
    }

    /** @return Row */
    private static function webUnverifiable(string $key, string $reason, string $url): array
    {
        $descriptions = [
            WebProbe::REASON_NO_URL       => __('L\'adresse de l\'application n\'est pas renseignée dans GLPI, ou n\'est pas valide.', 'configurationglpiauto'),
            WebProbe::REASON_NOT_ALLOWED  => __('GLPI interdit au serveur d\'appeler cette adresse (réseau privé ou adresse non autorisée).', 'configurationglpiauto'),
            WebProbe::REASON_TLS          => __('Le certificat HTTPS n\'est pas reconnu par le serveur de GLPI.', 'configurationglpiauto'),
            WebProbe::REASON_REDIRECT     => __('L\'adresse redirige ailleurs ; l\'audit ne suit jamais une redirection.', 'configurationglpiauto'),
            WebProbe::REASON_AUTH         => __('Une authentification est demandée avant GLPI.', 'configurationglpiauto'),
            WebProbe::REASON_SERVER_ERROR => __('Le serveur web a répondu par une erreur ou une limite de débit.', 'configurationglpiauto'),
            WebProbe::REASON_OTHER_SITE   => __('L\'adresse a répondu, mais rien ne prouve que c\'est ce GLPI.', 'configurationglpiauto'),
            WebProbe::REASON_WITNESS      => __('Le fichier témoin n\'a pas pu être écrit dans le dossier temporaire de GLPI.', 'configurationglpiauto'),
            WebProbe::REASON_AMBIGUOUS    => __('Le serveur web donne une réponse qui ne permet pas de conclure.', 'configurationglpiauto'),
        ];
        $advice = $url === ''
            ? __('Indiquez-la dans Configuration > Générale, champ « URL de l\'application ».', 'configurationglpiauto')
            : sprintf(__('Vérifiez à la main, sans être connecté : %s doit répondre « interdit » ou « introuvable ».', 'configurationglpiauto'), $url . '/files/_log/php-errors.log');
        if ($reason === WebProbe::REASON_NOT_ALLOWED) {
            $advice = (class_exists(\Glpi\Toolbox\HttpClient::class)
                ? sprintf(__('Pour l\'autoriser, ajoutez %1$s à la constante %2$s (fichier config/local_define.php).', 'configurationglpiauto'), ExposureConnection::class, 'GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS')
                : sprintf(__('Pour l\'autoriser, complétez la constante %s (fichier config/local_define.php).', 'configurationglpiauto'), 'GLPI_SERVERSIDE_URL_ALLOWLIST'))
                . ' ' . $advice;
        }

        return self::row($key, ExposureRules::STATUS_UNVERIFIABLE, [
            'description' => $descriptions[$reason] ?? __('Le serveur de GLPI n\'arrive pas à joindre sa propre adresse (délai dépassé, nom inconnu ou connexion refusée), ce qui est fréquent dans un conteneur.', 'configurationglpiauto'),
            'advice'      => $advice,
        ]);
    }
}
