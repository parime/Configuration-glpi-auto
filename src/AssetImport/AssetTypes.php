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

namespace GlpiPlugin\Configurationglpiauto\AssetImport;

use CommonDBTM;
use Computer;
use Glpi\Asset\AssetDefinition;
use Glpi\Asset\AssetDefinitionManager;
use GlpiPlugin\Configurationglpiauto\Import\CsvReader;
use Monitor;
use NetworkEquipment;
use Peripheral;
use Phone;
use Printer;

/**
 * Issue #608 : types de matériel qu'un import peut créer : ceux du menu Parc de GLPI et les actifs
 * personnalisés actifs (GLPI 11 et 12), chacun avec son propre droit de création.
 */
final class AssetTypes
{
    /** Choix « ne pas importer » d'une catégorie. */
    public const NONE = 'none';

    private const NATIVE = [
        Computer::class, Monitor::class, NetworkEquipment::class, Peripheral::class, Phone::class, Printer::class,
    ];

    /** Mots d'une catégorie d'origine (CsvReader::slug()) qui désignent un type, du plus sûr au moins sûr. */
    private const KEYWORDS = [
        'phone|telephone|smartphone|iphone'                                                          => Phone::class,
        'laptop|notebook|desktop|workstation|computer|ordinateur|portable|pc|macbook|server|serveur' => Computer::class,
        'monitor|display|screen|ecran|moniteur'                                                      => Monitor::class,
        'printer|imprimante|copier|copieur'                                                          => Printer::class,
        'switch|switche|router|routeur|firewall|pare feu|access point|network|reseau'                => NetworkEquipment::class,
        'keyboard|clavier|mouse|souris|dock|station d accueil|webcam|headset|casque|scanner|peripheral|peripherique' => Peripheral::class,
        'mobile'                                                                                     => Phone::class,
    ];

    /**
     * Tous les types, dans la langue de la personne connectée : classe => libellé.
     *
     * @return array<class-string<CommonDBTM>, string>
     */
    public static function all(): array
    {
        $types = [];
        foreach (self::NATIVE as $itemtype) {
            $types[$itemtype] = $itemtype::getTypeName(1);
        }
        foreach (AssetDefinitionManager::getInstance()->getDefinitions(true) as $definition) {
            if ($definition instanceof AssetDefinition) {
                $types[$definition->getCustomObjectClassInstance()::class] = $definition->getTranslatedName(1);
            }
        }

        return $types;
    }

    /**
     * Types que la personne connectée a le droit de créer.
     *
     * @return array<class-string<CommonDBTM>, string>
     */
    public static function importable(): array
    {
        return array_filter(self::all(), static fn (string $itemtype): bool => (bool) $itemtype::canCreate(), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Type proposé pour une catégorie d'origine : le type du même nom (un actif personnalisé
     * « Véhicule »), sinon d'après un mot reconnu ; '' si rien ne correspond.
     *
     * @param array<class-string<CommonDBTM>, string> $types types permis
     */
    public static function suggest(string $category, array $types): string
    {
        $slug = CsvReader::slug($category);
        if ($slug === '') {
            return '';
        }
        foreach ($types as $itemtype => $label) {
            if (in_array($slug, [CsvReader::slug($label), CsvReader::slug($itemtype::getTypeName(2))], true)) {
                return $itemtype;
            }
        }
        foreach (self::KEYWORDS as $words => $itemtype) {
            if (isset($types[$itemtype]) && preg_match('/\b(?:' . $words . ')s?\b/', $slug) === 1) {
                return $itemtype;
            }
        }

        return '';
    }
}
