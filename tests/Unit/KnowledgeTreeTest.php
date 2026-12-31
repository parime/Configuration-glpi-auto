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

use GlpiPlugin\Configurationglpiauto\Knowledge\GuideTree;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgeSettings;
use GlpiPlugin\Configurationglpiauto\Knowledge\TreeBuilder;
use PHPUnit\Framework\TestCase;

/** Issue #349 : arbre de la carte, arbre d'un parcours guidé et réglages, sans GLPI. */
final class KnowledgeTreeTest extends TestCase
{
    /**
     * Arbre réduit à des clés et des compteurs : « c1:2[a5:0] ».
     *
     * @param list<array<string, mixed>> $nodes
     */
    private static function sketch(array $nodes): string
    {
        return implode(',', array_map(
            static fn (array $node): string => $node['key'] . ':' . $node['count']
                . ($node['children'] === [] ? '' : '[' . self::sketch($node['children']) . ']'),
            $nodes
        ));
    }

    public function testCategoriesWithoutReadableArticleAreLeftOut(): void
    {
        $builder = new TreeBuilder([10 => 'Certificat', 11 => 'Câble']);
        $nodes = $builder->fromCategories(
            [
                1 => ['name' => 'Réseau', 'parent' => 0],
                2 => ['name' => 'Wi-Fi', 'parent' => 1],
                3 => ['name' => 'Ressources humaines', 'parent' => 0],
                4 => ['name' => 'Salaires', 'parent' => 3],
            ],
            [1 => 0, 2 => 1, 3 => 0, 4 => 3],
            // 99 : article que la personne ne peut pas lire, absent de la liste des articles.
            [10 => [2], 11 => [1], 99 => [4]],
            'Sans catégorie'
        );

        $this->assertSame('c1:2[c2:1[a10:0],a11:0]', self::sketch($nodes));
        $this->assertSame(2, TreeBuilder::countArticles($nodes));
        $this->assertStringNotContainsString('Ressources', (string) json_encode($nodes, JSON_UNESCAPED_UNICODE));
    }

    public function testArticlesOfAnUnreadableCategoryMoveToTheNearestReadableOne(): void
    {
        // La catégorie 2 n'est pas lisible : absente des catégories, présente dans les parents.
        $nodes = (new TreeBuilder([10 => 'A', 11 => 'B', 12 => 'C']))->fromCategories(
            [1 => ['name' => 'Un', 'parent' => 0], 3 => ['name' => 'Trois', 'parent' => 2]],
            [1 => 0, 2 => 1, 3 => 2, 5 => 0],
            [10 => [2], 11 => [3], 12 => [5]],
            'Sans catégorie'
        );

        $this->assertSame('c1:2[c3:1[a11:0],a10:0],c0:1[a12:0]', self::sketch($nodes));
    }

    public function testAnArticleInTwoCategoriesCountsOnce(): void
    {
        $nodes = (new TreeBuilder([10 => 'A']))->fromCategories(
            [1 => ['name' => 'Un', 'parent' => 0], 2 => ['name' => 'Deux', 'parent' => 1], 3 => ['name' => 'Trois', 'parent' => 0]],
            [1 => 0, 2 => 1, 3 => 0, 4 => 0],
            [10 => [1, 2, 3, 4]],
            'Sans catégorie'
        );

        // Rangé aussi dans une catégorie non lisible (4) : pas répété « sans catégorie ».
        $this->assertSame('c3:1[a10:0],c1:1[c2:1[a10:0],a10:0]', self::sketch($nodes));
        $this->assertSame(1, TreeBuilder::countArticles($nodes));
        $this->assertSame('c3:1[a10:0]', self::sketch(TreeBuilder::only($nodes, ['c3', 'c77'])));
        $this->assertSame($nodes, TreeBuilder::only($nodes, []));
    }

    public function testCategoryLoopKeepsItsArticles(): void
    {
        $nodes = (new TreeBuilder([10 => 'A']))->fromCategories(
            [1 => ['name' => 'Un', 'parent' => 2], 2 => ['name' => 'Deux', 'parent' => 1]],
            [1 => 2, 2 => 1],
            [10 => [2]],
            'Sans catégorie'
        );

        $this->assertSame('c2:1[a10:0]', self::sketch($nodes));
    }

    public function testNestedArticlesFollowTheNearestReadableParent(): void
    {
        // 1 : racine ; 3 n'est pas lisible (absent), 4 remonte sous 2 ; 6 n'a aucun parent ; 7 et 8 bouclent.
        $builder = new TreeBuilder([1 => 'Racine', 2 => 'Réseau', 4 => 'Certificat', 6 => 'Seul', 7 => 'X', 8 => 'Y']);
        $nodes = $builder->fromArticles([2 => [1], 3 => [2], 4 => [3], 7 => [8], 8 => [7]], 1);

        $this->assertSame('a2:1[a4:0],a6:0,a7:1[a8:0]', self::sketch($nodes));
        $this->assertSame(5, TreeBuilder::countArticles($nodes));
        $this->assertFalse($builder->isTruncated());
    }

    public function testAnArticleWithTwoParentsAppearsUnderBoth(): void
    {
        $nodes = (new TreeBuilder([2 => 'A', 3 => 'B', 4 => 'C']))->fromArticles([4 => [2, 3]], 0);

        $this->assertSame('a2:1[a4:0],a3:1[a4:0]', self::sketch($nodes));
        $this->assertSame(3, TreeBuilder::countArticles($nodes));
    }

    public function testVeryLargeBasesAreCutAndSaySo(): void
    {
        $articles = array_map(static fn (int $id): string => 'Article ' . $id, array_combine(range(1, 50), range(1, 50)));
        $builder = new TreeBuilder($articles, 20);
        $builder->fromCategories([1 => ['name' => 'Un', 'parent' => 0]], [1 => 0], array_fill_keys(range(1, 50), [1]), '-');
        $this->assertTrue($builder->isTruncated());

        $builder = new TreeBuilder($articles, 20);
        $nodes = $builder->fromArticles(array_fill_keys(range(2, 50), [1]), 0);
        $this->assertTrue($builder->isTruncated());
        $this->assertLessThanOrEqual(21, TreeBuilder::countArticles($nodes));
    }

    public function testNamesAreSortedWithoutAccentsAndNaturally(): void
    {
        $nodes = (new TreeBuilder([1 => 'Zone', 2 => 'École', 3 => 'Étape 10', 4 => 'Étape 9', 5 => 'fin']))->fromArticles([], 0);

        $this->assertSame(['École', 'Étape 9', 'Étape 10', 'fin', 'Zone'], array_column($nodes, 'name'));
    }

    /** Question, deux réponses : un article, puis une seconde question sans réponse. */
    private static function guide(): GuideTree
    {
        $tree = new GuideTree();
        $tree->add(0, ['text' => 'Allumé ?', 'kind' => 'article', 'answer' => 'ignorée', 'items_id' => 5]);
        $tree->add(1, ['answer' => " Oui\n merci ", 'kind' => GuideTree::ARTICLE, 'items_id' => 7]);
        $tree->add(1, ['answer' => 'Non', 'kind' => GuideTree::QUESTION, 'text' => 'Branché ?', 'items_id' => 9]);

        return $tree;
    }

    public function testGuideStepsAreCleaned(): void
    {
        $tree = self::guide();

        $this->assertSame(['id' => 1, 'parent' => 0, 'answer' => '', 'kind' => 'question', 'text' => 'Allumé ?', 'items_id' => 0], $tree->root());
        $this->assertSame('Oui merci', $tree->get(2)['answer'] ?? null);
        $this->assertSame(0, $tree->get(3)['items_id'] ?? null);
        $this->assertSame([1, 3], array_column($tree->path(3), 'id'));
        $this->assertSame([], $tree->path(42));
        $this->assertSame(GuideTree::MAX_ANSWER, mb_strlen(GuideTree::decode((string) json_encode([
            ['id' => 1, 'parent' => 0, 'text' => 'Q'], ['id' => 2, 'parent' => 1, 'answer' => str_repeat('é', 500)],
        ]))->get(2)['answer'] ?? ''));
    }

    public function testGuideRefusesImpossibleChanges(): void
    {
        $tree = self::guide();

        $this->assertNull($tree->add(0, ['text' => 'Deuxième première question']));
        $this->assertNull($tree->add(2, ['answer' => 'Réponse à un article']));
        $this->assertNull($tree->add(42, ['answer' => 'Orpheline']));
        $this->assertFalse($tree->update(42, []));
        $this->assertTrue($tree->update(1, ['text' => 'Allumée ?', 'kind' => GuideTree::MESSAGE]));
        $this->assertSame(GuideTree::QUESTION, $tree->root()['kind'] ?? null);
        $this->assertSame(4, $tree->add(3, ['answer' => 'Oui', 'kind' => GuideTree::MESSAGE, 'text' => 'Appelez le 12.']));
        $this->assertFalse($tree->update(3, ['answer' => 'Non', 'kind' => GuideTree::MESSAGE, 'text' => 'Fin']));
        $this->assertFalse($tree->delete(1));
        $this->assertFalse($tree->delete(42));
    }

    public function testGuideIsCompleteOnlyWhenEveryBranchEnds(): void
    {
        $this->assertFalse((new GuideTree())->isComplete());
        $tree = self::guide();
        $this->assertSame([3 => GuideTree::NO_ANSWER], $tree->problems());
        $tree->add(3, ['answer' => 'Oui', 'kind' => GuideTree::FORM]);
        $tree->add(3, ['answer' => 'Non', 'kind' => GuideTree::MESSAGE]);
        $tree->add(3, ['answer' => '', 'kind' => GuideTree::ARTICLE, 'items_id' => 3]);
        $this->assertSame([4 => GuideTree::NO_TARGET, 5 => GuideTree::NO_TEXT, 6 => GuideTree::NO_TEXT], $tree->problems());
        $this->assertSame(4, $tree->size(3));
        $this->assertTrue($tree->delete(3));
        $this->assertSame(2, $tree->count());
        $this->assertTrue($tree->isComplete());
    }

    public function testGuideAnswersChangeOrderAndSurviveStorage(): void
    {
        $tree = self::guide();
        $tree->add(3, ['answer' => 'Oui', 'kind' => GuideTree::MESSAGE, 'text' => "Ligne 1\r\nLigne 2"]);
        $this->assertFalse($tree->moveUp(2));
        $this->assertFalse($tree->moveUp(42));
        $this->assertTrue($tree->moveUp(3));

        $read = GuideTree::decode($tree->encode());
        $this->assertSame([3, 2], array_column($read->children(1), 'id'));
        $this->assertSame("Ligne 1\nLigne 2", $read->get(4)['text'] ?? null);
        $this->assertSame($read->encode(), $tree->encode());
    }

    public function testDamagedGuideIsReadWithoutItsBrokenSteps(): void
    {
        $this->assertNull(GuideTree::decode(null)->root());
        $this->assertNull(GuideTree::decode('{"pas":"une liste"}')->root());
        $tree = GuideTree::decode((string) json_encode([
            'texte',
            ['id' => 5, 'parent' => 4],
            ['id' => 1, 'parent' => 0, 'text' => 'Q'],
            ['id' => 1, 'parent' => 1],
            ['id' => 2, 'parent' => 0, 'text' => 'Autre début'],
            ['id' => 3, 'parent' => 3],
            ['id' => 4, 'parent' => 1, 'kind' => 'inconnu', 'text' => ['tableau']],
        ]));

        $this->assertSame(2, $tree->count());
        $this->assertSame(GuideTree::QUESTION, $tree->get(4)['kind'] ?? null);
        $this->assertSame('', $tree->get(4)['text'] ?? null);
    }

    public function testGuideHasAMaximumSize(): void
    {
        $tree = new GuideTree();
        $tree->add(0, ['text' => 'Q']);
        for ($i = 1; $i < GuideTree::MAX_STEPS; $i++) {
            $this->assertNotNull($tree->add(1, ['answer' => 'R' . $i, 'kind' => GuideTree::MESSAGE, 'text' => 'M']));
        }
        $this->assertNull($tree->add(1, ['answer' => 'Une de trop']));
    }

    public function testSettingsAreOffByDefaultAndCleaned(): void
    {
        $this->assertSame(['map' => false, 'guides' => false, 'branches' => []], KnowledgeSettings::normalize([]));
        $this->assertSame(
            ['map' => true, 'guides' => true, 'branches' => ['c12', 'a3', 'c0']],
            KnowledgeSettings::normalize([
                'knowledge_map' => '1', 'knowledge_guides' => 1,
                'knowledge_branches' => ['c12', 'a3', 'c12', 'x9', "c1\n", ['c4'], 5, 'c0', 'c01'],
            ])
        );
        $this->assertSame(['a7'], KnowledgeSettings::normalize(['knowledge_branches' => '["a7"]'])['branches']);
        $this->assertSame([], KnowledgeSettings::normalize(['knowledge_branches' => 'abîmé'])['branches']);
        $this->assertTrue(KnowledgeSettings::isPost(['save_knowledge' => '1']));
        $this->assertFalse(KnowledgeSettings::isPost([]));
    }
}
