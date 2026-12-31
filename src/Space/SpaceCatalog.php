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

namespace GlpiPlugin\Configurationglpiauto\Space;

/**
 * Issue #473 : contenu proposé pour l'espace d'un service (ressources humaines, services généraux,
 * juridique), en français et en anglais. Données seules, dans data/service-spaces/<langue>.json.
 *
 * Les noms français des catégories, et ceux des formulaires au même usage, sont ceux de l'assistant
 * (`CategoryBuilder`, `ServiceCatalogBuilder`) : ce qu'il a déjà créé est repris, pas doublé.
 * Les questions suivent le format de `RequestFormLibraryCatalog::definitions()`.
 */
final class SpaceCatalog
{
    /** Clé du service => icône. */
    public const SERVICES = [
        'hr'         => 'ti ti-users',
        'facilities' => 'ti ti-building',
        'legal'      => 'ti ti-scale',
    ];

    public const LANGUAGES = ['fr_FR' => 'Français', 'en_GB' => 'English'];

    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $loaded = [];

    /**
     * Langue des textes proposée d'office : celle de la personne si elle existe, l'anglais sinon.
     */
    public static function defaultLanguage(string $sessionLanguage): string
    {
        return str_starts_with($sessionLanguage, 'fr') ? 'fr_FR' : 'en_GB';
    }

    public static function exists(string $service, string $language): bool
    {
        return isset(self::SERVICES[$service], self::LANGUAGES[$language]);
    }

    /**
     * Contenu proposé d'un service.
     *
     * @return array<string, mixed>
     */
    public static function get(string $service, string $language): array
    {
        if (!self::exists($service, $language)) {
            throw new \InvalidArgumentException('Service ou langue inconnu.');
        }
        // Le nom du fichier est une constante : la langue reçue ne sert jamais à composer un chemin.
        $file = match ($language) {
            'fr_FR' => 'fr_FR.json',
            'en_GB' => 'en_GB.json',
        };
        self::$loaded[$language] ??= (array) json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/data/service-spaces/' . $file),
            true
        );

        return self::$loaded[$language][$service];
    }

    /**
     * Définition d'un formulaire au format de `RequestFormLibraryBuilder`, avec les textes du brouillon.
     *
     * @return array<string, mixed>
     */
    public static function formDefinition(string $service, string $language, string $key, string $name, string $description): array
    {
        $form = array_column(self::get($service, $language)['forms'], null, 'key')[$key];

        return [
            'name'         => $name,
            'description'  => $description,
            'request_type' => $form['request_type'] ?? 'demand',
            'sections'     => [['name' => $form['section'], 'questions' => $form['questions']]],
        ] + $form;
    }
}
