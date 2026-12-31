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
 * Issue #444 : garde-fou léger d'accessibilité sur les gabarits (WCAG 1.1.1, 1.3.1 et 4.1.2). Lecture de
 * fichiers seulement : ni GLPI, ni base, ni navigateur. Les champs créés par les scripts et les listes
 * déroulantes de GLPI ne sont pas couverts : voir docs/ACCESSIBILITY.md.
 */
final class TemplateAccessibilityTest extends TestCase
{
    public function testEveryFieldHasAName(): void
    {
        $unnamed = [];
        foreach (self::templates() as $name => $source) {
            preg_match_all('/<label\b[^>]*?\bfor="([^"]*)"/', $source, $labels);
            preg_match_all('/<(?:input|select|textarea)\b[^>]*>/', $source, $fields, PREG_OFFSET_CAPTURE);
            foreach ($fields[0] as [$tag, $offset]) {
                // Les champs invisibles et les boutons n'ont pas de libellé à porter.
                if (preg_match('/type="(?:hidden|submit|button|reset)"|\shidden[\s>]|aria-label/', $tag) === 1) {
                    continue;
                }
                if (preg_match('/\bid="([^"]*)"/', $tag, $id) === 1 && in_array($id[1], $labels[1], true)) {
                    continue;
                }
                $before = substr($source, 0, $offset);
                if ((int) strrpos($before, '<label') > (int) strrpos($before, '</label')) {
                    continue;
                }
                // Champs de fichier fabriqués par un script, nommés à la création.
                if ($tag === '<input type="file">') {
                    continue;
                }
                $unnamed[] = $name . ' : ' . $tag;
            }
        }

        self::assertSame([], $unnamed, 'Champ sans libellé : <label for>, libellé englobant ou aria-label.');
    }

    public function testIconOnlyControlsAndImagesHaveAName(): void
    {
        $unnamed = [];
        foreach (self::templates() as $name => $source) {
            preg_match_all('#<(button|a)\b([^>]*)>\s*(?:<i\b[^>]*></i>\s*)+</\1>#', $source, $controls, PREG_SET_ORDER);
            foreach ($controls as $control) {
                if (preg_match('/aria-label|aria-labelledby|title=/', $control[2]) !== 1) {
                    $unnamed[] = $name . ' : ' . $control[0];
                }
            }
            preg_match_all('/<img\b(?![^>]*\balt=)[^>]*>/', $source, $images);
            foreach ($images[0] as $image) {
                $unnamed[] = $name . ' : ' . $image;
            }
        }

        self::assertSame([], $unnamed, 'Bouton, lien à icône seule ou image sans nom.');
    }

    public function testTooltipsAreNotCarriedByElementsTheKeyboardCannotReach(): void
    {
        $unreachable = [];
        foreach (self::templates() as $name => $source) {
            preg_match_all('/<(?:span|div|i|td|th|li|p)\b[^>]*\btitle=[^>]*>/', $source, $tags);
            foreach ($tags[0] as $tag) {
                if (!str_contains($tag, 'tabindex=')) {
                    $unreachable[] = $name . ' : ' . $tag;
                }
            }
        }

        self::assertSame([], $unreachable, 'Infobulle inaccessible au clavier : écrire le texte à l\'écran.');
    }

    /** Le bouton d'information que GLPI ajoute à côté d'une liste n'a pas de nom accessible. */
    public function testGlpiDropdownsHaveNoUnnamedInformationButton(): void
    {
        $root = dirname(__DIR__, 2);
        $checked = 0;
        foreach (['front', 'src/Import', 'src/Space', 'src/Team'] as $directory) {
            foreach (glob($root . '/' . $directory . '/*.php') ?: [] as $file) {
                $source = (string) file_get_contents($file);
                preg_match_all('/\b(?:Entity|ITILCategory|Group)::dropdown\(\[.*?\]\)/s', $source, $calls);
                foreach ($calls[0] as $call) {
                    ++$checked;
                    self::assertMatchesRegularExpression("/'comments'\\s*=>\\s*false/", $call, basename($file));
                }
            }
        }
        self::assertGreaterThan(5, $checked);
    }

    public function testAddressPlanErrorIsLinkedToBothFields(): void
    {
        $source = self::templates()['address_plan.html.twig'];

        self::assertSame(2, substr_count($source, 'aria-describedby="cga-address-template-error"'));
    }

    /**
     * Gabarits affichés à l'écran, commentaires retirés. Les « > » des expressions Twig sont neutralisés
     * pour ne pas couper une balise en deux.
     *
     * @return array<string, string>
     */
    private static function templates(): array
    {
        $root = dirname(__DIR__, 2) . '/templates';
        $templates = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (!str_ends_with($path, '.twig') || str_contains($path, '/notifications/')) {
                continue;
            }
            $source = (string) preg_replace('/\{#.*?#\}/s', '', (string) file_get_contents($path));
            $templates[substr($path, strlen(str_replace('\\', '/', $root)) + 1)] = (string) preg_replace_callback(
                '/\{\{.*?\}\}|\{%.*?%\}/s',
                static fn (array $match): string => str_replace(['<', '>'], ['&lt;', '&gt;'], $match[0]),
                $source
            );
        }

        return $templates;
    }
}
