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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Contraste des écrans du plugin dans toutes les palettes de GLPI, « midnight » comprise (WCAG 1.4.3).
 * La feuille public/css/plugin-screens.css corrige les classes dont la couleur ne suit pas le thème.
 * Ce test échoue quand un gabarit emploie une classe de texte, de bouton, de ligne ou de liste colorée
 * qu'elle ne couvre pas, ou une couleur claire fixe. Lecture de fichiers seulement : ni GLPI ni base.
 */
final class ScreenContrastTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const SHEET = self::ROOT . '/public/css/plugin-screens.css';

    /** Classes dont la couleur est à vérifier sur fond clair et sur fond sombre. */
    private const WATCHED = '(?:text-(?:muted|secondary|body-secondary|primary|success|warning|danger|info|azure)'
        . '|form-hint|btn-outline-(?!secondary)[a-z]+|btn-outline-secondary|list-group-item-(?!action)[a-z]+'
        . '|table-(?:primary|secondary|success|warning|danger|info|active)|bg-[a-z]+-lt)';

    public function testWatchedClassesAreCovered(): void
    {
        $css = (string) file_get_contents(self::SHEET);
        $missing = [];
        foreach (self::screenTemplates() as $path => $source) {
            preg_match_all('/(?<![\w-])' . self::WATCHED . '(?![\w-])/', $source, $matches);
            foreach ($matches[0] as $class) {
                if (preg_match('/\.' . $class . '(?![\w-])/', $css) !== 1) {
                    $missing[$class] = $class . ' (' . basename($path) . ')';
                }
            }
        }

        self::assertSame(
            [],
            array_values($missing),
            'Classe à couvrir dans public/css/plugin-screens.css, après mesure du contraste en « midnight ».'
        );
    }

    public function testTemplatesKeepThemeColors(): void
    {
        $found = [];
        foreach (self::screenTemplates() as $path => $source) {
            // Seule exception : le titre de l'aperçu de marque, posé sur le fond coloré choisi.
            $source = str_replace('<strong style="color: #fff;">GLPI</strong>', '', $source);
            $pattern = '/(?<![\w-])(?:bg-white|bg-light|table-light|text-dark|text-black|text-bg-light)(?![\w-])'
                . '|style="(?:[^"]*;)?\s*color:\s*(?:#|rgb|white|black)[^"]*"/';
            if (preg_match($pattern, $source, $match) === 1) {
                $found[] = basename($path) . ' : ' . $match[0];
            }
        }

        self::assertSame([], $found, 'Couleur fixe : elle devient illisible dans l\'un des deux thèmes.');
    }

    public function testSheetStaysOnPluginScreensWithoutFixedColor(): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(self::SHEET));

        self::assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $css);
        // Une requête @media n'est pas un sélecteur : les règles qu'elle contient restent contrôlées.
        preg_match_all('/([^{}]+)\{/', (string) preg_replace('/@media[^{]*\{/', '', $css), $rules);
        self::assertNotEmpty($rules[1]);
        foreach ($rules[1] as $selector) {
            self::assertStringContainsString('.page-body', $selector);
        }

        $setup = (string) file_get_contents(self::ROOT . '/setup.php');
        self::assertMatchesRegularExpression(
            '#REQUEST_URI.*/configurationglpiauto/front/.*\{\s*[^}]*css/plugin-screens\.css#',
            $setup
        );
    }

    /**
     * Gabarits affichés à l'écran : les courriels et le contenu des tickets ont leurs propres couleurs.
     *
     * @return array<string, string>
     */
    private static function screenTemplates(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT . '/templates', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (str_ends_with($path, '.twig') && !str_contains($path, '/notifications/')) {
                $files[$path] = (string) file_get_contents($path);
            }
        }

        return $files;
    }
}
