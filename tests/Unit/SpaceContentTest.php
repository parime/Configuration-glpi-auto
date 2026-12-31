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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\CategoryBuilder;
use GlpiPlugin\Configurationglpiauto\Space\SpaceCatalog;
use GlpiPlugin\Configurationglpiauto\Space\SpaceContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #473 : contenus proposés pour les espaces de service, et brouillon (sans GLPI).
 */
final class SpaceContentTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string}> */
    public static function catalogs(): iterable
    {
        foreach (array_keys(SpaceCatalog::SERVICES) as $service) {
            foreach (array_keys(SpaceCatalog::LANGUAGES) as $language) {
                yield $service . ' ' . $language => [$service, $language];
            }
        }
    }

    #[DataProvider('catalogs')]
    public function testCatalogIsConsistent(string $service, string $language): void
    {
        $catalog = SpaceCatalog::get($service, $language);
        $categories = array_column($catalog['categories'], 'parent', 'key');
        $this->assertSame('', $categories['root']);
        foreach (array_diff_key($categories, ['root' => 1]) as $parent) {
            $this->assertArrayHasKey($parent, $categories);
        }
        $this->assertGreaterThanOrEqual(2, count($catalog['articles']));
        $this->assertGreaterThanOrEqual(3, count($catalog['forms']));
        foreach ($catalog['forms'] as $form) {
            $this->assertArrayHasKey($form['category'], $categories);
            $questions = array_column($form['questions'], null, 'key');
            foreach ($form['title'] as $key) {
                $this->assertTrue($questions[$key]['mandatory'], $form['key'] . ' : question du titre obligatoire');
            }
            foreach ($form['questions'] as $question) {
                if (isset($question['visible_if'])) {
                    [$target, $option] = $question['visible_if'];
                    $this->assertArrayHasKey($option, $questions[$target]['options']);
                }
            }
        }
        $this->assertStringNotContainsString("\u{2014}", (string) json_encode($catalog, JSON_UNESCAPED_UNICODE));
    }

    /** Mêmes éléments, mêmes questions et mêmes conditions dans les deux langues, textes différents. */
    public function testLanguagesHaveTheSameStructure(): void
    {
        $structure = static fn (string $service, string $language): array => array_map(
            static fn (array $form): array => [
                $form['key'], $form['category'], $form['title'],
                array_map(static fn (array $question): array => [
                    $question['key'], $question['type'], $question['mandatory'], $question['visible_if'] ?? null,
                    array_keys($question['options'] ?? []), isset($question['help']),
                ], $form['questions']),
            ],
            SpaceCatalog::get($service, $language)['forms']
        );
        foreach (array_keys(SpaceCatalog::SERVICES) as $service) {
            $this->assertSame($structure($service, 'fr_FR'), $structure($service, 'en_GB'));
            $french = SpaceCatalog::get($service, 'fr_FR');
            $english = SpaceCatalog::get($service, 'en_GB');
            foreach (['categories', 'articles', 'forms'] as $part) {
                $this->assertSame(array_column($french[$part], 'key'), array_column($english[$part], 'key'));
                $this->assertSame([], array_intersect(array_column($french[$part], 'name'), array_column($english[$part], 'name')));
            }
        }
    }

    /** L'assistant et les espaces partagent les racines : aucune branche en double. */
    public function testFrenchRootCategoriesAreThoseOfTheWizard(): void
    {
        $wizard = array_column(CategoryBuilder::getCategoriesPreview(), 'name');
        foreach (array_keys(SpaceCatalog::SERVICES) as $service) {
            $this->assertContains(SpaceCatalog::get($service, 'fr_FR')['categories'][0]['name'], $wizard);
        }
    }

    public function testDefaultLanguageAndUnknownService(): void
    {
        $this->assertSame('fr_FR', SpaceCatalog::defaultLanguage('fr_CA'));
        $this->assertSame('en_GB', SpaceCatalog::defaultLanguage('de_DE'));
        $this->assertFalse(SpaceCatalog::exists('hr', '../fr_FR'));
        $this->expectException(\InvalidArgumentException::class);
        SpaceCatalog::get('finance', 'fr_FR');
    }

    public function testDefaultsKeepEverythingButTheCollector(): void
    {
        $content = SpaceContent::defaults('hr', 'fr_FR');
        $pieces = SpaceContent::pieces('hr', 'fr_FR', $content);
        $kinds = array_count_values(array_column($pieces, 'kind'));
        $this->assertSame(['group' => 1, 'category' => 4, 'knowbase' => 1, 'article' => 2, 'form' => 4], $kinds);

        // Chaque élément vient après ceux dont il dépend.
        $seen = [];
        foreach ($pieces as $piece) {
            $this->assertSame([], array_diff($piece['requires'], $seen));
            $seen[] = $piece['key'];
        }
    }

    public function testInputIsCleanedAndLimitedToTheCatalog(): void
    {
        $content = SpaceContent::fromInput('hr', 'fr_FR', [
            'group'      => ['include' => '1', 'name' => "  Paie\n> Siège  "],
            'categories' => ['root' => ['include' => '1', 'name' => ''], 'inconnue' => ['include' => '1', 'name' => 'x']],
            'forms'      => ['leave' => ['include' => '1', 'name' => ['tableau'], 'description' => '']],
            'articles'   => ['leave' => ['include' => '1', 'name' => 'Congés', 'text' => "Un\r\n\r\nDeux"]],
        ]);
        $this->assertSame(['include' => true, 'name' => 'Paie - Siège'], $content['group']);
        $this->assertSame('Ressources Humaines', $content['categories']['root']['name'], 'un nom vidé reprend celui du catalogue');
        $this->assertArrayNotHasKey('inconnue', $content['categories']);
        $this->assertFalse($content['categories']['leave']['include']);
        $this->assertSame(['include' => true, 'name' => 'Demande de congé ou absence', 'description' => ''], $content['forms']['leave']);
        $this->assertSame("Un\n\nDeux", $content['articles']['leave']['text']);
        $this->assertFalse($content['knowbase']['include']);
        $this->assertSame($content, SpaceContent::decode('hr', 'fr_FR', (string) json_encode($content)));
    }

    public function testCreatedPiecesKeepTheirTexts(): void
    {
        $previous = SpaceContent::defaults('hr', 'fr_FR');
        $content = SpaceContent::fromInput('hr', 'fr_FR', ['group' => ['name' => 'Autre']], $previous, ['group', 'form:leave']);
        $this->assertSame($previous['group'], $content['group']);
        $this->assertSame($previous['forms']['leave'], $content['forms']['leave']);
        $this->assertFalse($content['forms']['training']['include']);
    }

    public function testFormsFallBackToTheNearestCategory(): void
    {
        $content = SpaceContent::defaults('legal', 'en_GB');
        $content['categories']['contracts']['include'] = false;
        $content['categories']['legal']['include'] = false;
        $content['group']['include'] = false;
        $content['knowbase']['include'] = false;
        $pieces = array_column(SpaceContent::pieces('legal', 'en_GB', $content), null, 'key');
        $this->assertSame('category:root', $pieces['form:contract']['parent']);
        $this->assertSame('category:root', $pieces['category:privacy']['parent']);
        $this->assertSame(['category:privacy'], $pieces['form:privacy']['requires']);
        $this->assertNull($pieces['article:contact']['parent']);

        $content['categories']['root']['include'] = false;
        $pieces = array_column(SpaceContent::pieces('legal', 'en_GB', $content), null, 'key');
        $this->assertNull($pieces['form:contract']['parent']);
        $this->assertSame([], $pieces['form:contract']['requires']);
    }

    public function testCollectorNeedsARealMailboxAndNeverInventsAnAccount(): void
    {
        $content = SpaceContent::defaults('hr', 'fr_FR');
        $content['collector'] = ['include' => true, 'address' => 'pas une adresse', 'server' => 'imap.exemple.test'];
        $this->assertNull(SpaceContent::mailbox($content));
        $content['collector'] = ['include' => true, 'address' => 'rh@exemple.test', 'server' => ''];
        $this->assertNull(SpaceContent::mailbox($content));

        $content['collector']['server'] = 'imap.exemple.test';
        $mailbox = SpaceContent::mailbox($content);
        $this->assertIsArray($mailbox);
        $this->assertSame('', $mailbox['login']);
        $this->assertFalse($mailbox['activate']);
        $keys = array_column(SpaceContent::pieces('hr', 'fr_FR', $content), 'key');
        $this->assertSame(['collector', 'rule:entity', 'rule:ticket'], array_slice($keys, -3));

        // Ni groupe ni catégorie : rien à attribuer, donc pas de règle des tickets.
        $content = SpaceContent::fromInput('hr', 'fr_FR', ['collector' => $content['collector']]);
        $this->assertSame(['collector', 'rule:entity'], array_column(SpaceContent::pieces('hr', 'fr_FR', $content), 'key'));
    }

    public function testArticleTextIsSplitIntoParagraphsAndLists(): void
    {
        $this->assertSame([
            ['list' => false, 'lines' => ['Un', 'Deux']],
            ['list' => true, 'lines' => ['a', 'b']],
            ['list' => false, 'lines' => ['Fin']],
            ['list' => true, 'lines' => ['c']],
        ], SpaceContent::blocks("Un\nDeux\n- a\n- b\n\nFin\n\n- c"));
        $this->assertSame([], SpaceContent::blocks(" \n\n "));
    }
}
