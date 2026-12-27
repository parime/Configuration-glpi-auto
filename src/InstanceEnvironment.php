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

use Glpi\Plugin\Hooks;
use Throwable;

/**
 * Issue #581 : environnement de cette instance (production, préproduction, recette, développement
 * ou libellé libre). Hors production, un bandeau s'affiche en haut de chaque page, interface
 * simplifiée comprise, et au choix sur la page de connexion.
 *
 * Production par défaut : sans réglage, rien ne s'affiche. Le réglage est propre au serveur : le
 * Blueprint ne le transporte pas (voir BlueprintSerializer::INSTANCE_SPECIFIC_FIELDS), pour qu'une
 * recette ne s'affiche jamais comme production après un import, ni l'inverse.
 *
 * Les fonctions de calcul sont pures (sans base ni session) et testées seules ; register() lit la
 * ligne de configuration et déclare les fichiers du bandeau auprès de GLPI.
 */
final class InstanceEnvironment
{
    public const PRODUCTION  = 'production';
    public const STAGING     = 'staging';
    public const TESTING     = 'testing';
    public const DEVELOPMENT = 'development';
    public const CUSTOM      = 'custom';

    /** Longueurs maximales du libellé libre, du texte du bandeau et de l'adresse de production. */
    public const LABEL_MAX = 60;
    public const TEXT_MAX = 300;
    public const URL_MAX = 255;

    /** Nom de la balise meta lue par public/js/environment-banner.js. */
    public const META_NAME = 'cga-instance-environment';

    /**
     * Fichiers du bandeau, servis depuis public/. Couleur fixe par environnement (classes
     * cga-env-banner--<environnement> de la feuille de style), texte blanc, contraste d'au moins 7:1.
     */
    public const JS_FILE = 'js/environment-banner.js';
    public const CSS_FILE = 'css/environment-banner.css';

    /**
     * Variables acceptées dans le texte du bandeau (forme française et forme anglaise).
     */
    private const VARIABLES = [
        'environment' => ['{environnement}', '{environment}'],
        'url'         => ['{adresse}', '{url}'],
        'entity'      => ['{entite}', '{entité}', '{entity}'],
    ];

    /**
     * @return list<string> environnements connus, production en premier.
     */
    public static function keys(): array
    {
        return [self::PRODUCTION, self::STAGING, self::TESTING, self::DEVELOPMENT, self::CUSTOM];
    }

    /**
     * Libellés traduits des environnements.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::PRODUCTION  => __('Production', 'configurationglpiauto'),
            self::STAGING     => __('Préproduction', 'configurationglpiauto'),
            self::TESTING     => __('Recette', 'configurationglpiauto'),
            self::DEVELOPMENT => __('Développement', 'configurationglpiauto'),
            self::CUSTOM      => __('Autre (libellé libre)', 'configurationglpiauto'),
        ];
    }

    /** Environnement connu, ou la production pour toute autre valeur. */
    public static function normalize(mixed $value): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, self::keys(), true) ? $value : self::PRODUCTION;
    }

    /** Texte sur une ligne, sans balise ni caractère de contrôle, tronqué. */
    public static function cleanText(mixed $value, int $max): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        $text = strip_tags($text);
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, $max);
    }

    /**
     * Adresse http(s) ramenée à une forme comparable (minuscules pour l'hôte, sans barre finale),
     * ou chaîne vide si elle n'est pas valide.
     */
    public static function normalizeUrl(mixed $value): string
    {
        $url = is_string($value) ? trim($value) : '';
        if ($url === '' || mb_strlen($url) > self::URL_MAX) {
            return '';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return '';
        }
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        return $scheme . '://' . strtolower($parts['host']) . $port . $path;
    }

    /**
     * Réglages lus dans une ligne de configuration (valeurs absentes ou invalides : production).
     *
     * @param array<string, mixed> $fields
     * @return array{environment: string, label: string, text: string, login: bool, production_url: string}
     */
    public static function settings(array $fields): array
    {
        return [
            'environment'    => self::normalize($fields['instance_environment'] ?? self::PRODUCTION),
            'label'          => self::cleanText($fields['instance_environment_label'] ?? '', self::LABEL_MAX),
            'text'           => self::cleanText($fields['instance_banner_text'] ?? '', self::TEXT_MAX),
            'login'          => !empty($fields['instance_banner_login']),
            'production_url' => self::normalizeUrl($fields['instance_production_url'] ?? ''),
        ];
    }

    /**
     * @param array{environment: string} $settings
     */
    public static function isProduction(array $settings): bool
    {
        return $settings['environment'] === self::PRODUCTION;
    }

    /**
     * Nom affiché de l'environnement : le libellé libre pour « Autre », le libellé traduit sinon.
     *
     * @param array{environment: string, label: string} $settings
     * @param array<string, string> $labels libellés traduits (labels()).
     */
    public static function displayName(array $settings, array $labels): string
    {
        if ($settings['environment'] === self::CUSTOM && $settings['label'] !== '') {
            return $settings['label'];
        }

        return $labels[$settings['environment']] ?? $settings['environment'];
    }

    /**
     * Texte du bandeau, variables remplacées. Texte vide : message par défaut fourni par l'appelant.
     */
    public static function bannerText(string $template, string $default, string $name, string $url, string $entity): string
    {
        $text = $template !== '' ? $template : $default;
        $values = ['environment' => $name, 'url' => $url, 'entity' => $entity];
        $replace = [];
        foreach (self::VARIABLES as $key => $tokens) {
            foreach ($tokens as $token) {
                $replace[$token] = $values[$key];
            }
        }

        return trim(strtr($text, $replace));
    }

    /**
     * Balises et fichiers à déclarer pour GLPI : rien du tout en production.
     *
     * @param array{environment: string, label: string, text: string, login: bool, production_url: string} $settings
     * @param string $name nom affiché de l'environnement (displayName()).
     * @param string $text texte du bandeau, variables déjà remplacées (bannerText()).
     * @return array<string, mixed> clé de hook GLPI => valeur à ajouter.
     */
    public static function hooks(array $settings, string $name, string $text): array
    {
        if (self::isProduction($settings)) {
            return [];
        }

        $tag = [[
            'tag'        => 'meta',
            'properties' => [
                'name'             => self::META_NAME,
                'content'          => $text,
                'data-environment' => $settings['environment'],
                'data-label'       => $name,
            ],
        ]];

        // La feuille de style est déjà chargée sur les pages connectées (setup.php, pour l'aperçu de
        // la page du plugin) : seule la page de connexion la reçoit ici.
        $hooks = [
            Hooks::ADD_HEADER_TAG => $tag,
            Hooks::ADD_JAVASCRIPT => [self::JS_FILE],
        ];
        if ($settings['login']) {
            $hooks[Hooks::ADD_HEADER_TAG_ANONYMOUS_PAGE] = $tag;
            $hooks[Hooks::ADD_JAVASCRIPT_ANONYMOUS_PAGE] = [self::JS_FILE];
            $hooks[Hooks::ADD_CSS_ANONYMOUS_PAGE] = [self::CSS_FILE];
        }

        return $hooks;
    }

    /**
     * Réglages de l'instance, lus directement dans la table de configuration (sans créer la ligne
     * comme Config::getConfig()). Production si la table, la ligne ou les colonnes manquent.
     *
     * @return array{environment: string, label: string, text: string, login: bool, production_url: string}
     */
    public static function current(): array
    {
        global $DB;

        try {
            $row = $DB->request([
                'FROM'  => Config::getTable(),
                'WHERE' => ['id' => Config::SINGLETON_ID],
                'LIMIT' => 1,
            ])->current();
        } catch (Throwable) {
            $row = null;
        }

        return self::settings(is_array($row) ? $row : []);
    }

    /** Message par défaut du bandeau. */
    public static function defaultText(): string
    {
        return __('Ceci n\'est pas la production : les tickets et les réglages saisis ici ne sont pas ceux de l\'équipe.', 'configurationglpiauto');
    }

    /**
     * Texte final du bandeau, avec l'adresse de l'instance et l'entité active.
     *
     * @param array{environment: string, label: string, text: string, login: bool, production_url: string} $settings
     */
    public static function renderText(array $settings): string
    {
        global $CFG_GLPI;

        $entity = isset($_SESSION['glpiactive_entity_name']) && is_string($_SESSION['glpiactive_entity_name'])
            ? $_SESSION['glpiactive_entity_name']
            : '';

        return self::bannerText(
            $settings['text'],
            self::defaultText(),
            self::displayName($settings, self::labels()),
            (string) ($CFG_GLPI['url_base'] ?? ''),
            $entity
        );
    }

    /**
     * Appelée à l'initialisation du plugin, à chaque page : en production, une seule lecture de la
     * ligne de configuration et rien d'autre.
     */
    public static function register(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        self::apply(self::current());
    }

    /**
     * Ajoute aux hooks de GLPI les fichiers et la balise du bandeau ; rien en production.
     *
     * @param array{environment: string, label: string, text: string, login: bool, production_url: string} $settings
     */
    public static function apply(array $settings): void
    {
        global $PLUGIN_HOOKS;

        if (self::isProduction($settings)) {
            return;
        }

        $hooks = self::hooks($settings, self::displayName($settings, self::labels()), self::renderText($settings));
        foreach ($hooks as $hook => $values) {
            $existing = $PLUGIN_HOOKS[$hook]['configurationglpiauto'] ?? [];
            $PLUGIN_HOOKS[$hook]['configurationglpiauto'] = array_merge(is_array($existing) ? $existing : [$existing], $values);
        }
    }
}
