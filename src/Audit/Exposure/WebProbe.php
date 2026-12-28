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

use GlpiPlugin\Configurationglpiauto\Compat\Http;
use Throwable;

/**
 * Issue #606 : ce GLPI interroge sa propre adresse, sans cookie ni compte, pour savoir si files/ et
 * config/ sont servis par le serveur web.
 *
 * Garanties :
 * - seule l'adresse configurée dans GLPI (url_base) est appelée, jamais une adresse de la requête ;
 *   les protections SSRF de GLPI s'appliquent (Compat\Http), aucune redirection n'est suivie et le
 *   certificat est toujours vérifié ;
 * - files/ : un fichier témoin au contenu aléatoire est écrit dans le dossier temporaire de GLPI et
 *   supprimé même en cas d'erreur. Il n'est « servi » que si son contenu exact revient ;
 * - config/ : rien n'y est écrit. Requête HEAD (aucun contenu transmis) sur un fichier existant,
 *   comparée à celle d'un fichier qui n'existe pas ;
 * - un « non servi » n'est affirmé que si l'adresse a bien répondu au nom de ce GLPI (son icône,
 *   identique au fichier local) : sinon « non vérifiable ».
 */
final class WebProbe
{
    /** Délai de chaque requête, en secondes. Le premier échec réseau arrête tout. */
    public const TIMEOUT = 5;

    public const REASON_NO_URL       = 'no_url';
    public const REASON_NOT_ALLOWED  = 'not_allowed';
    public const REASON_TLS          = 'tls';
    public const REASON_UNREACHABLE  = 'unreachable';
    public const REASON_REDIRECT     = 'redirect';
    public const REASON_AUTH         = 'auth';
    public const REASON_SERVER_ERROR = 'server_error';
    public const REASON_OTHER_SITE   = 'other_site';
    public const REASON_WITNESS      = 'witness';
    public const REASON_AMBIGUOUS    = 'ambiguous';

    private const ICON = 'pics/favicon.ico';

    /** Fichiers de config/ testés s'ils existent : la clé (statique), puis un fichier PHP. */
    private const CONFIG_FILES = [['glpicrypt.key'], ['config_db.php', 'local_define.php']];

    /** @var callable(string, string): array{status: int, headers: array<string, list<string>>, body: string} */
    private $transport;

    /**
     * @param null|callable(string, string): array{status: int, headers: array<string, list<string>>, body: string} $transport
     *        (méthode, adresse) ; remplacé dans les tests
     */
    public function __construct(
        private readonly string $rootDir,
        private readonly string $tmpDir,
        ?callable $transport = null
    ) {
        $this->transport = $transport ?? static fn (string $method, string $url): array
            => Http::probe($method, $url, self::TIMEOUT, ExposureConnection::class);
    }

    /**
     * @param string $url adresse de l'application, déjà normalisée (sans identifiants ni requête)
     * @return array{
     *     web_root: string, files: string, config: string,
     *     reasons: array<string, string>,
     *     headers: null|array<string, list<string>>
     * }
     */
    public function run(string $url): array
    {
        $result = [
            'web_root' => ExposureRules::STATUS_UNVERIFIABLE,
            'files'    => ExposureRules::STATUS_UNVERIFIABLE,
            'config'   => ExposureRules::STATUS_UNVERIFIABLE,
            'reasons'  => [],
            'headers'  => null,
        ];
        if ($url === '') {
            return $this->stopped($result, self::REASON_NO_URL);
        }

        try {
            $icon = $this->request('GET', $url . '/' . self::ICON);
            $blocking = self::blockingReason($icon['status']);
            if ($blocking !== null) {
                return $this->stopped($result, $blocking);
            }
            $identified = $this->isOwnIcon($icon);
            // Racine web sur le dossier de GLPI au lieu de public/ : l'icône répond sous /public/.
            $exposedRoot = $this->isOwnIcon($this->request('GET', $url . '/public/' . self::ICON));
            $identified = $identified || $exposedRoot;

            $bases = [$url];
            if (str_ends_with($url, '/public')) {
                $bases[] = substr($url, 0, -strlen('/public'));
            }
            [$result['files'], $reason] = $this->files($bases, $identified);
            $result['reasons'] += $reason === null ? [] : ['files' => $reason];
            [$result['config'], $reason] = $this->config($bases, $identified);
            $result['reasons'] += $reason === null ? [] : ['config' => $reason];

            if ($exposedRoot) {
                $result['web_root'] = ExposureRules::STATUS_CRITICAL;
            } elseif ($identified) {
                $result['web_root'] = ExposureRules::STATUS_OK;
            } else {
                $result['reasons']['web_root'] = self::REASON_OTHER_SITE;
            }

            if ($identified) {
                $home = $this->request('HEAD', $url . '/');
                if ($home['status'] === 200) {
                    $result['headers'] = $home['headers'];
                } else {
                    $result['reasons']['headers'] = self::blockingReason($home['status']) ?? self::REASON_AMBIGUOUS;
                }
            } else {
                $result['reasons']['headers'] = self::REASON_OTHER_SITE;
            }
        } catch (Throwable $e) {
            return $this->stopped($result, self::reason($e));
        }

        return $result;
    }

    /**
     * @param list<string> $bases
     * @return array{string, ?string} statut et raison quand il n'est pas vérifiable
     */
    private function files(array $bases, bool $identified): array
    {
        $name  = 'cga-exposure-' . bin2hex(random_bytes(12)) . '.txt';
        $token = bin2hex(random_bytes(24));
        $path  = $this->tmpDir . '/' . $name;

        try {
            if (!is_dir($this->tmpDir) || !is_writable($this->tmpDir) || file_put_contents($path, $token) === false) {
                return [ExposureRules::STATUS_UNVERIFIABLE, self::REASON_WITNESS];
            }
            // Dossier rangé hors de GLPI (/var/lib/glpi...) : l'adresse habituelle est testée.
            $relative = ($this->relative($this->tmpDir) ?? 'files/_tmp') . '/' . $name;
            foreach ($bases as $base) {
                $response = $this->request('GET', $base . '/' . self::encode($relative));
                if ($response['status'] >= 200 && $response['status'] < 300 && trim($response['body']) === $token) {
                    return [ExposureRules::STATUS_CRITICAL, null];
                }
                $blocking = self::blockingReason($response['status']);
                if ($blocking !== null) {
                    return [ExposureRules::STATUS_UNVERIFIABLE, $blocking];
                }
            }
        } finally {
            if (is_file($path)) {
                unlink($path); // nosemgrep: php.lang.security.unlink-use.unlink-use
            }
        }

        return $identified
            ? [ExposureRules::STATUS_OK, null]
            : [ExposureRules::STATUS_UNVERIFIABLE, self::REASON_OTHER_SITE];
    }

    /**
     * @param list<string> $bases
     * @return array{string, ?string}
     */
    private function config(array $bases, bool $identified): array
    {
        if (!$identified) {
            return [ExposureRules::STATUS_UNVERIFIABLE, self::REASON_OTHER_SITE];
        }
        foreach ($this->configFiles() as $file) {
            foreach ($bases as $base) {
                $status = $this->request('HEAD', $base . '/config/' . $file)['status'];
                $blocking = self::blockingReason($status);
                if ($blocking !== null) {
                    return [ExposureRules::STATUS_UNVERIFIABLE, $blocking];
                }
                if ($status < 200 || $status >= 300) {
                    continue;
                }
                // Un serveur qui répond « 200 » à tout ne prouve rien : fichier inexistant en témoin.
                $missing = 'cga-' . bin2hex(random_bytes(12)) . '.' . pathinfo($file, PATHINFO_EXTENSION);
                $control = $this->request('HEAD', $base . '/config/' . $missing)['status'];

                return in_array($control, [403, 404, 410], true)
                    ? [ExposureRules::STATUS_CRITICAL, null]
                    : [ExposureRules::STATUS_UNVERIFIABLE, self::REASON_AMBIGUOUS];
            }
        }

        return [ExposureRules::STATUS_OK, null];
    }

    /**
     * Noms à tester : seule l'existence des fichiers est regardée, jamais leur contenu. Sans aucun
     * fichier dans config/ (dossier rangé hors de GLPI), l'adresse habituelle de la clé est testée.
     *
     * @return list<string>
     */
    private function configFiles(): array
    {
        $files = [];
        foreach (self::CONFIG_FILES as $candidates) {
            foreach ($candidates as $candidate) {
                if (is_file($this->rootDir . '/config/' . $candidate)) {
                    $files[] = $candidate;
                    break;
                }
            }
        }

        return $files === [] ? [self::CONFIG_FILES[0][0]] : $files;
    }

    /**
     * @param array{status: int, headers: array<string, list<string>>, body: string} $response
     */
    private function isOwnIcon(array $response): bool
    {
        $icon = $this->rootDir . '/public/' . self::ICON;

        return $response['status'] === 200 && $response['body'] !== '' && is_file($icon)
            && hash('sha256', $response['body']) === hash_file('sha256', $icon);
    }

    /** Chemin d'un dossier par rapport à celui de GLPI, ou null s'il est ailleurs. */
    private function relative(string $dir): ?string
    {
        $root = str_replace('\\', '/', (string) realpath($this->rootDir)) . '/';
        $dir  = str_replace('\\', '/', (string) realpath($dir));

        return $root !== '/' && str_starts_with($dir, $root) ? substr($dir, strlen($root)) : null;
    }

    private static function encode(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    private function request(string $method, string $url): array
    {
        return ($this->transport)($method, $url);
    }

    /** Réponse qui ne dit rien de l'exposition réelle : redirection, authentification, erreur. */
    private static function blockingReason(int $status): ?string
    {
        return match (true) {
            $status >= 300 && $status < 400              => self::REASON_REDIRECT,
            in_array($status, [401, 407], true)          => self::REASON_AUTH,
            $status >= 500 || $status === 429 || $status < 200 => self::REASON_SERVER_ERROR,
            default                                      => null,
        };
    }

    /** Raison d'un échec réseau, sans reprendre le message (il peut contenir l'adresse d'un proxy). */
    public static function reason(Throwable $e): string
    {
        $message = $e->getMessage();
        if ($e->getCode() === Http::ERROR_URL_NOT_ALLOWED || str_contains($message, 'is blocked')) {
            return self::REASON_NOT_ALLOWED;
        }

        return preg_match('/\b(ssl|tls|certificate)\b/i', $message) === 1 ? self::REASON_TLS : self::REASON_UNREACHABLE;
    }

    /**
     * Arrêt : ce qui n'est pas déjà établi reste non vérifiable, pour la même raison.
     *
     * @param array{web_root: string, files: string, config: string, reasons: array<string, string>, headers: null|array<string, list<string>>} $result
     * @return array{web_root: string, files: string, config: string, reasons: array<string, string>, headers: null|array<string, list<string>>}
     */
    private function stopped(array $result, string $reason): array
    {
        foreach (['web_root', 'files', 'config'] as $key) {
            if ($result[$key] === ExposureRules::STATUS_UNVERIFIABLE) {
                $result['reasons'] += [$key => $reason];
            }
        }
        if ($result['headers'] === null) {
            $result['reasons'] += ['headers' => $reason];
        }

        return $result;
    }
}
