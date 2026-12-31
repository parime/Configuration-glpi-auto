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

use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Règles d'ergonomie des écrans : blocs repliables utilisables par un lien, retour sur le bloc
 * enregistré, confirmation avant une correction, textes jamais affichés en double. Lecture de
 * fichiers seulement : ni GLPI ni base.
 */
final class ScreenErgonomicsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testEveryFoldHasAnAnchorAndASummary(): void
    {
        $folds = 0;
        foreach (self::templates() as $name => $source) {
            preg_match_all('/<details class="[^"]*\bcga-fold\b(?!-)[^>]*>\s*(\{% include \'@configurationglpiauto\/_fold_summary|)/', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $folds++;
                self::assertStringContainsString(' id="cga-', str_replace('id="blueprint-', 'id="cga-', $match[0]), $name);
                self::assertNotSame('', $match[1], $name . ' : résumé commun attendu');
            }
        }
        self::assertGreaterThan(15, $folds);
        self::assertStringContainsString('_fold_script.html.twig', self::templates()['audit.html.twig']);
        self::assertStringContainsString('_fold_script.html.twig', self::templates()['config.html.twig']);
    }

    /** @return iterable<string, array{0: string}> */
    public static function auditButtons(): iterable
    {
        foreach (['save_park', 'save_exposure', 'save_api_access', 'save_health', 'save_database', 'save_unused', 'save_custom_check', 'delete_custom_check', 'save_drift', 'save_report'] as $button) {
            yield $button => [$button];
        }
    }

    #[DataProvider('auditButtons')]
    public function testSavingAnAuditBlockComesBackToIt(string $button): void
    {
        $anchor = ConfigSettings::anchor(['_glpi_csrf_token' => 'x', $button => '1']);
        self::assertStringStartsWith('#cga-', $anchor);
        self::assertStringContainsString('id="' . substr($anchor, 1) . '"', implode('', self::templates()));
    }

    public function testOtherSettingsHaveNoAnchor(): void
    {
        self::assertSame('', ConfigSettings::anchor(['save_eol' => '1']));
        self::assertSame('', ConfigSettings::anchor([]));
    }

    public function testACorrectionIsConfirmedFirst(): void
    {
        self::assertMatchesRegularExpression(
            '/<button type="submit"[^>]*data-confirm="\{\{ finding\.title \}\}[^>]*return confirm\(/s',
            self::templates()['audit/_finding.html.twig']
        );
    }

    /** Une traduction collée à une autre (« ...administrateurRé-exécuter... ») s'affiche en double. */
    public function testNoTranslationIsDoubled(): void
    {
        $doubled = [];
        foreach ((array) glob(self::ROOT . '/locales/*.po') as $file) {
            // Une entrée par bloc ; chaînes sur plusieurs lignes recollées.
            foreach (explode("\n\n", str_replace("\"\n\"", '', (string) file_get_contents((string) $file))) as $entry) {
                if (preg_match('/^msgid "(.+)"$/m', $entry, $id) !== 1 || preg_match('/^msgstr "(.+)"$/m', $entry, $text) !== 1) {
                    continue;
                }
                $start = mb_substr($text[1], 0, 25);
                if (
                    mb_strlen($id[1]) > 40
                    && (str_contains(mb_substr($text[1], 1), $id[1]) || str_contains(mb_substr($text[1], 25), $start))
                ) {
                    $doubled[] = basename((string) $file) . ' : ' . $id[1];
                }
            }
        }
        self::assertSame([], $doubled);
    }

    /** Une suppression demande toujours confirmation : sur le bouton ou sur son formulaire. */
    public function testDeletionsAskForConfirmation(): void
    {
        $attributes = '(?:\{%.*?%\}|\{\{.*?\}\}|"[^"]*"|\'[^\']*\'|[^>"\'])*?';
        $silent = [];
        $found = 0;
        foreach (self::templates() as $name => $source) {
            preg_match_all('#<button\b' . $attributes . '>#s', $source, $buttons, PREG_OFFSET_CAPTURE);
            foreach ($buttons[0] as [$button, $offset]) {
                if (preg_match('/\bname="[^"]*(?:purge|delete|remove|unlink|clear|reset|erase)/', $button) !== 1) {
                    continue;
                }
                $found++;
                $start = strrpos(substr($source, 0, $offset), '<form');
                $form = '';
                if ($start !== false && !str_contains(substr($source, $start, $offset - $start), '</form>')) {
                    preg_match('#<form\b' . $attributes . '>#s', $source, $match, 0, $start);
                    $form = $match[0] ?? '';
                }
                if (preg_match('/confirm\(|data-cga-confirm=/', $button . $form) !== 1) {
                    $silent[] = $name . ' : ' . $button;
                }
            }
        }
        self::assertGreaterThan(5, $found);
        self::assertSame([], $silent);
    }

    /** La saisie n'est gardée que pour des formulaires nommés, sans champ confidentiel. */
    public function testKeptFormsHaveANameAndNoConfidentialField(): void
    {
        $kept = [];
        foreach (self::templates() as $name => $source) {
            preg_match_all('#<form\b[^\n]*data-cga-keep="([a-z-]+)".*?</form>#s', $source, $forms, PREG_SET_ORDER);
            self::assertCount(substr_count($source, 'data-cga-keep='), $forms, $name);
            foreach ($forms as [$form, $key]) {
                self::assertStringContainsString('method="post"', $form, $name);
                self::assertDoesNotMatchRegularExpression(
                    '/type="password"|name="[^"]*(?:passw|secret|(?<!csrf_)token|api_?key|credential)/i',
                    $form,
                    $name
                );
                $kept[] = $key;
            }
        }
        self::assertSame(array_unique($kept), $kept);
        self::assertGreaterThan(6, count($kept));
        self::assertStringContainsString("'js/form-draft.js'", (string) file_get_contents(self::ROOT . '/setup.php'));
    }

    /** Une liste vide passe par l'encadré commun, dont chaque bouton a une adresse, un libellé et une icône. */
    public function testEmptyListsOfferAnAction(): void
    {
        $lists = 0;
        foreach (self::templates() as $name => $source) {
            preg_match_all('/_empty_list\.html\.twig\' with \{(.*?)\} only %\}/s', $source, $blocks);
            self::assertCount(substr_count($source, '/_empty_list.html.twig'), $blocks[1], $name);
            foreach ($blocks[1] as $block) {
                $lists++;
                self::assertMatchesRegularExpression('/\btext:.*\burl:.*\blabel:.*\bicon: \'ti-/s', $block, $name);
                if (preg_match("/'#([\w-]+)'/", $block, $anchor) === 1) {
                    self::assertStringContainsString('id="' . $anchor[1] . '"', $source, $name);
                }
            }
        }
        self::assertGreaterThan(8, $lists);
    }

    /** @return array<string, string> gabarit => source */
    private static function templates(): array
    {
        $root = self::ROOT . '/templates/';
        $sources = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
            $sources[$name] = (string) file_get_contents($file->getPathname());
        }

        return $sources;
    }
}
