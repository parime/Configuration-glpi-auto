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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use Auth;
use Config as CoreConfig;
use Entity;
use Entity_KnowbaseItem;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Form\AccessControl\ControlType\AllowList;
use Glpi\Form\AccessControl\ControlType\AllowListConfig;
use Glpi\Form\AccessControl\FormAccessControl;
use Glpi\Form\Form;
use GlpiPlugin\Configurationglpiauto\Compat\GlpiVersion;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\Knowledge\Guide;
use GlpiPlugin\Configurationglpiauto\Knowledge\GuideEditor;
use GlpiPlugin\Configurationglpiauto\Knowledge\GuideTarget;
use GlpiPlugin\Configurationglpiauto\Knowledge\GuideTree;
use GlpiPlugin\Configurationglpiauto\Knowledge\GuideView;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgeMap;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgePage;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgeSettings;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgeTab;
use KnowbaseItem;
use PHPUnit\Framework\TestCase;
use Profile;
use Session;
use User;

/**
 * Issue #349 : carte de la base de connaissances et parcours guidés, avec de vrais comptes (interface
 * simplifiée, technicien). Chaque test tourne dans une transaction annulée à la fin ; aucune assertion sur
 * un libellé traduit.
 */
final class KnowledgeTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $session;

    protected function setUp(): void
    {
        global $DB;

        $this->session = $_SESSION;
        $DB->beginTransaction();
        CoreConfig::setConfigurationValues(KnowledgeSettings::CONTEXT, [
            'knowledge_map' => 1, 'knowledge_guides' => 1, 'knowledge_branches' => '[]',
        ]);
        // Parcours déjà présents sur l'instance : hors du jeu d'essai.
        $DB->update(Guide::getTable(), ['is_published' => 0], ['is_published' => 1]);
        Session::changeActiveEntities('all');
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->rollBack();
        $_SESSION = $this->session;
        (new CoreConfig())->getEmpty();
    }

    /** Nouveau compte du premier profil de cette interface, connecté pour de vrai. */
    private function connect(string $interface, int $entity = 0, ?int $knowbaseRight = null): void
    {
        $profile = new Profile();
        $profilesId = (int) $profile->add(['name' => 'Essai 349 ' . $interface . uniqid(), 'interface' => $interface]);
        \ProfileRight::updateProfileRights($profilesId, [
            'knowbase' => $knowbaseRight ?? ($interface === 'helpdesk' ? KnowbaseItem::READFAQ : READ | KnowbaseItem::READFAQ),
        ]);
        $login = 'essai349' . uniqid();
        $password = 'Essai#' . uniqid();
        $user = new User();
        $usersId = (int) $user->add([
            'name'          => $login,
            'password'      => $password,
            'password2'     => $password,
            'entities_id'   => $entity,
            '_profiles_id'  => $profilesId,
            '_entities_id'  => $entity,
            '_is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $usersId);
        $this->assertTrue((new Auth())->login($login, $password, true));
        $this->assertSame($interface, Session::getCurrentInterface());
    }

    /**
     * Branche : catégorie en GLPI 11, article en GLPI 12.
     */
    private function branch(string $name, int $parent = 0, bool $readable = true): int
    {
        if (GlpiVersion::isAtLeast12()) {
            return $this->article($name, $parent, $readable);
        }
        return self::category(['name' => $name, 'knowbaseitemcategories_id' => $parent, 'entities_id' => 0, 'is_recursive' => 1]);
    }

    /**
     * Catégorie de GLPI 11 (classe absente de GLPI 12).
     *
     * @param array<string, mixed> $input
     */
    private static function category(array $input): int
    {
        $category = getItemForItemtype('KnowbaseItemCategory');

        return $category instanceof \CommonDBTM ? (int) $category->add($input) : 0;
    }

    private function article(string $name, int $branch, bool $readable = true, bool $faq = true, int $entity = 0): int
    {
        global $DB;

        $id = (int) (new KnowbaseItem())->add([
            'name'   => $name,
            'answer' => 'essai',
            'is_faq' => $faq ? 1 : 0,
        ] + ($branch === 0 ? [] : [GlpiVersion::isAtLeast12() ? '_parents' : '_categories' => [$branch]]));
        $this->assertGreaterThan(0, $id);
        // Sans auteur : celui qui écrit un article le lit toujours.
        $DB->update('glpi_knowbaseitems', ['users_id' => 0], ['id' => $id]);
        if ($readable) {
            (new Entity_KnowbaseItem())->add(['knowbaseitems_id' => $id, 'entities_id' => $entity, 'is_recursive' => $entity === 0 ? 1 : 0]);
        }

        return $id;
    }

    /**
     * Noms et compteurs de tous les nœuds de la carte.
     *
     * @param list<array<string, mixed>>|null $nodes
     * @return array<string, int>
     */
    private static function names(?array $nodes = null): array
    {
        $names = [];
        foreach ($nodes ?? KnowledgeMap::load([])['nodes'] as $node) {
            $names[$node['name']] = $node['count'];
            $names += self::names($node['children']);
        }

        return $names;
    }

    public function testNothingAppearsWithoutTheRightToReadIt(): void
    {
        // GLPI 12 : un article hérite de la visibilité de son parent, l'article réservé est donc rangé ailleurs.
        $nested = GlpiVersion::isAtLeast12() ? 1 : 0;
        $network = $this->branch('Réseau 349');
        $wifi = $this->branch('Wi-Fi 349', $network);
        $this->article('Certificat 349', $wifi);
        $this->article('Réservé 349', $nested === 1 ? 0 : $wifi, false);
        $this->article('Technique 349', $wifi, true, false);
        $secret = $this->branch('Confidentiel 349', 0, false);
        $this->article('Licenciement 349', $secret, false);

        $admin = self::names();
        $this->assertArrayHasKey('Licenciement 349', $admin);
        $this->assertSame(3 - $nested, $admin['Wi-Fi 349']);

        $this->connect('helpdesk');
        $user = self::names();
        $this->assertSame(1, $user['Wi-Fi 349'] ?? null);
        // GLPI 12 : « Wi-Fi » est lui-même un article, compté sous « Réseau ».
        $this->assertSame(1 + $nested, $user['Réseau 349'] ?? null);
        $this->assertArrayHasKey('Certificat 349', $user);
        foreach (['Réservé 349', 'Technique 349', 'Confidentiel 349', 'Licenciement 349'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $user);
        }
        $html = $this->render(KnowledgePage::MAP);
        $this->assertStringContainsString('Certificat 349', $html);
        $this->assertStringNotContainsString('Licenciement 349', $html);
        $this->assertStringNotContainsString('Confidentiel 349', $html);
        $this->assertStringNotContainsString('Technique 349', $html);

        // Technicien : la base et la FAQ, mais toujours pas ce qui n'est partagé avec personne.
        $_SESSION = $this->session;
        $this->connect('central');
        $technician = self::names();
        $this->assertSame(2, $technician['Wi-Fi 349'] ?? null);
        $this->assertArrayHasKey('Technique 349', $technician);
        $this->assertArrayNotHasKey('Réservé 349', $technician);
        $this->assertArrayNotHasKey('Confidentiel 349', $technician);
    }

    public function testEveryArticleOfTheMapCanBeOpened(): void
    {
        $this->article('Ouvert 349', $this->branch('Branche 349'));
        $this->connect('helpdesk');
        $ids = [];
        $collect = static function (array $nodes) use (&$collect, &$ids): void {
            foreach ($nodes as $node) {
                if ($node['type'] === 'article') {
                    $ids[] = $node['id'];
                }
                $collect($node['children']);
            }
        };
        $collect(KnowledgeMap::load([])['nodes']);
        $this->assertNotSame([], $ids);
        foreach ($ids as $id) {
            $this->assertTrue((new KnowbaseItem())->can($id, READ), 'article ' . $id);
        }
    }

    public function testOtherEntitiesAndPublicationDatesAreRespected(): void
    {
        global $DB;

        $first = (int) (new Entity())->add(['name' => 'Entité A 349', 'entities_id' => 0]);
        $second = (int) (new Entity())->add(['name' => 'Entité B 349', 'entities_id' => 0]);
        // GLPI 12 : branche non partagée, sinon ses articles hériteraient de sa visibilité.
        $branch = $this->branch('Branche 349', 0, !GlpiVersion::isAtLeast12());
        $this->article('Pour A 349', $branch, true, true, $first);
        $this->article('Pour B 349', $branch, true, true, $second);
        $expired = $this->article('Expiré 349', $branch);
        $DB->update('glpi_knowbaseitems', ['end_date' => '2020-01-01 00:00:00'], ['id' => $expired]);
        $categoryOfB = 0;
        if (!GlpiVersion::isAtLeast12()) {
            $categoryOfB = self::category(['name' => 'Catégorie de B 349', 'entities_id' => $second, 'is_recursive' => 0]);
            $this->article('Rangé chez B 349', $categoryOfB);
        }

        $this->connect('helpdesk', $first);
        $names = self::names();
        $this->assertArrayHasKey('Pour A 349', $names);
        $this->assertArrayNotHasKey('Pour B 349', $names);
        $this->assertArrayNotHasKey('Expiré 349', $names);
        if ($categoryOfB > 0) {
            // L'article reste lisible, le nom de la catégorie d'une autre entité n'est pas montré.
            $this->assertArrayHasKey('Rangé chez B 349', $names);
            $this->assertArrayNotHasKey('Catégorie de B 349', $names);
        }
    }

    public function testOnlyChosenBranchesAreShown(): void
    {
        $this->article('Dedans 349', $kept = $this->branch('Gardée 349'));
        $this->article('Dehors 349', $this->branch('Écartée 349'));
        $key = (GlpiVersion::isAtLeast12() ? 'a' : 'c') . $kept;

        $map = KnowledgeMap::load([$key]);
        $this->assertSame([$key], array_column($map['nodes'], 'key'));
        $this->assertSame(GlpiVersion::isAtLeast12() ? 2 : 1, $map['count']);
        $this->assertFalse($map['truncated']);

        // Enregistrement : une branche que la personne ne voit pas est gardée, une valeur forgée est refusée.
        CoreConfig::setConfigurationValues(KnowledgeSettings::CONTEXT, ['knowledge_branches' => '["c999999"]']);
        $this->assertSame(ConfigSettings::TAB_KNOWLEDGE, ConfigSettings::save([
            'save_knowledge' => 1, 'knowledge_map' => 1, 'knowledge_branches' => [$key, 'forgé'],
        ], []));
        $this->assertSame(['map' => true, 'guides' => false, 'branches' => [$key, 'c999999']], KnowledgeSettings::get());
        $view = ConfigSettings::view(ConfigSettings::TAB_KNOWLEDGE);
        $this->assertSame(1, $view['knowledge']['hidden']);
        $this->assertNull($view['knowledge']['guides_url']);
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/config.html.twig', $view);
        $this->assertStringContainsString('value="' . $key . '"', $html);
        $this->assertLessThanOrEqual(7, count(ConfigSettings::tabs()));
        $this->assertSame(ConfigSettings::TAB_ENVIRONMENT, ConfigSettings::tab('environment'));
    }

    /** Vue rendue comme sur la page. */
    private function render(string $view): string
    {
        [$template, $data] = KnowledgePage::content($view);

        return TemplateRenderer::getInstance()->render($template, $data);
    }

    /**
     * Parcours : une question, une réponse qui mène à cette étape.
     *
     * @param array<string, mixed> $end
     * @param array<string, mixed> $fields
     */
    private function guide(array $end, array $fields = []): Guide
    {
        $tree = new GuideTree();
        $tree->add(0, ['text' => 'Question 349 ?']);
        $tree->add(1, ['answer' => 'Oui'] + $end);
        $guide = new Guide();
        $id = (int) $guide->add($fields + [
            'name' => 'Parcours 349', 'entities_id' => 0, 'is_recursive' => 1, 'audience' => Guide::AUDIENCE_ALL,
            'is_published' => 1, 'steps' => $tree->encode(),
        ]);
        $this->assertTrue($guide->getFromDB($id));

        return $guide;
    }

    public function testGuidesFollowPublicationAudienceAndEntity(): void
    {
        $entity = (int) (new Entity())->add(['name' => 'Entité 349', 'entities_id' => 0]);
        $end = ['kind' => GuideTree::MESSAGE, 'text' => 'Fin'];
        $open = $this->guide($end)->getID();
        $draft = $this->guide($end, ['is_published' => 0])->getID();
        $central = $this->guide($end, ['audience' => Guide::AUDIENCE_CENTRAL])->getID();
        $elsewhere = $this->guide($end, ['entities_id' => $entity, 'is_recursive' => 0])->getID();
        $this->assertCount(4, array_intersect([$open, $draft, $central, $elsewhere], array_column(Guide::visible(), 'id')));

        $this->connect('helpdesk');
        Session::changeActiveEntities(0, false);
        $expected = [[$open, true], [$draft, false], [$central, false], [$elsewhere, false]];
        foreach ($expected as [$id, $readable]) {
            $this->assertSame($readable, (new Guide())->can($id, READ), 'parcours ' . $id);
            $this->assertFalse((new Guide())->can($id, UPDATE));
            $this->assertSame($readable, in_array($id, array_column(Guide::visible(), 'id'), true));
        }
        $this->assertFalse(Guide::canCreate());

        $_SESSION = $this->session;
        $this->connect('central');
        $this->assertTrue((new Guide())->can($central, READ));
        $this->assertFalse((new Guide())->can($draft, READ));
        $this->assertFalse(Guide::isManager());

        // Fonction désactivée : plus rien, même pour qui gérait les parcours.
        $_SESSION = $this->session;
        CoreConfig::setConfigurationValues(KnowledgeSettings::CONTEXT, ['knowledge_guides' => 0]);
        $this->assertFalse(Guide::canView());
        $this->assertSame([], Guide::visible());
        $this->assertFalse((new Guide())->can($open, READ));
    }

    public function testEndOfGuideNeverNamesAClosedArticle(): void
    {
        $branch = $this->branch('Branche 349');
        $open = $this->guide(['kind' => GuideTree::ARTICLE, 'items_id' => $this->article('Ouvert 349', $branch)]);
        $closed = $this->guide(['kind' => GuideTree::ARTICLE, 'items_id' => $this->article('Fermé 349', GlpiVersion::isAtLeast12() ? 0 : $branch, false)]);
        $missing = $this->guide(['kind' => GuideTree::ARTICLE, 'items_id' => 99999999]);

        $this->connect('helpdesk');
        $this->assertSame('Ouvert 349', GuideView::follow($open, 2)['target']['name'] ?? null);
        $view = GuideView::follow($closed, 2);
        $this->assertNull($view['target']);
        $this->assertTrue($view['has_target']);
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/knowledge/guide.html.twig', $view);
        $this->assertStringNotContainsString('Fermé 349', $html);
        $this->assertNull(GuideView::follow($missing, 2)['target']);
        // Étape inconnue : on repart de la première question.
        $first = GuideView::follow($open, 42);
        $this->assertSame(1, $first['step']['id'] ?? null);
        $this->assertNull($first['back_url']);
        $this->assertNull($first['edit_url']);
    }

    public function testFormIsOfferedOnlyToItsAudience(): void
    {
        global $DB;

        $forms = [];
        foreach (['open' => true, 'closed' => false] as $name => $access) {
            $id = (int) (new Form())->add(['name' => 'Formulaire 349 ' . $name, 'entities_id' => 0, 'is_recursive' => 1, 'is_active' => 1]);
            $form = new Form();
            $form->getFromDB($id);
            $DB->delete(FormAccessControl::getTable(), ['forms_forms_id' => $id]);
            if ($access) {
                (new FormAccessControl())->add([
                    'forms_forms_id' => $id, 'strategy' => AllowList::class, 'is_active' => 1,
                    '_config' => new AllowListConfig(user_ids: ['all']),
                ]);
            }
            $forms[$name] = $id;
        }
        $this->connect('helpdesk');
        $this->assertStringContainsString('open', GuideTarget::resolve(GuideTree::FORM, $forms['open'])['name'] ?? '');
        $this->assertNull(GuideTarget::resolve(GuideTree::FORM, $forms['closed']));
        $this->assertNull(GuideTarget::resolve(GuideTree::FORM, 0));
        $this->assertNull(GuideTarget::resolve(GuideTree::MESSAGE, 1));
    }

    public function testAnAdministratorBuildsAndPublishesAGuide(): void
    {
        $article = $this->article('Bourrage 349', $this->branch('Imprimantes 349'));
        $this->assertStringNotContainsString('id=', GuideEditor::create(['name' => 'Sans question']));
        $url = GuideEditor::create([
            'name' => ' Imprimante 349 ', 'text' => 'Bourrage ?', 'audience' => 'all', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertSame(1, preg_match('/id=(\d+)&parent=1$/', $url, $found));
        $guide = new Guide();
        $this->assertTrue($guide->getFromDB((int) $found[1]));
        $this->assertSame('Imprimante 349', $guide->fields['name']);

        // Incomplet : la publication est refusée.
        GuideEditor::handle($guide, ['publish' => 1]);
        $this->assertSame(0, (int) $guide->fields['is_published']);

        $post = ['add_step' => 1, 'parent' => 1, 'answer' => 'Oui', 'kind' => GuideTree::ARTICLE];
        $this->assertStringEndsWith('&parent=1', GuideEditor::handle($guide, $post + ['articles_id' => 99999999]));
        $this->assertSame(1, $guide->getTree()->count());
        GuideEditor::handle($guide, $post + ['articles_id' => $article, 'forms_id' => 12]);
        GuideEditor::handle($guide, ['parent' => 1, 'add_step' => 1, 'answer' => 'Non', 'kind' => GuideTree::MESSAGE, 'text' => 'Appelez.']);
        GuideEditor::handle($guide, ['publish' => 1]);
        $this->assertSame(1, (int) $guide->fields['is_published']);
        $this->assertSame($article, $guide->getTree()->get(2)['items_id'] ?? null);

        GuideEditor::handle($guide, ['up_step' => 1, 'step' => 3]);
        $this->assertSame([3, 2], array_column($guide->getTree()->children(1), 'id'));
        $this->assertSame(1, (int) $guide->fields['is_published']);

        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/knowledge/editor.html.twig', GuideView::editor($guide, 2, 0));
        $this->assertStringContainsString('Bourrage 349', $html);
        $this->assertStringContainsString('name="articles_id"', $html);
        $this->assertNull(GuideView::editor($guide, 0, 3)['parent']);
        $this->assertStringContainsString('Imprimante 349', $this->render(KnowledgePage::GUIDES));

        // Une nouvelle question sans réponse : le parcours redevient un brouillon.
        GuideEditor::handle($guide, ['parent' => 1, 'add_step' => 1, 'answer' => 'Peut-être', 'kind' => GuideTree::QUESTION, 'text' => 'Sûr ?']);
        $this->assertSame(0, (int) $guide->fields['is_published']);
        $this->assertNotNull(GuideView::editor($guide, 0, 4)['root']['children'][2]['problem']);
        GuideEditor::handle($guide, ['delete_step' => 1, 'step' => 4]);
        GuideEditor::handle($guide, ['delete_step' => 1, 'step' => 1]);
        $this->assertSame(3, $guide->getTree()->count());

        GuideEditor::handle($guide, ['save_step' => 1, 'step' => 3, 'answer' => 'Non merci', 'kind' => GuideTree::MESSAGE, 'text' => 'Appelez.']);
        $this->assertSame('Non merci', $guide->getTree()->get(3)['answer'] ?? null);
        GuideEditor::handle($guide, ['save_header' => 1, 'name' => '', 'audience' => 'central']);
        $this->assertSame('Imprimante 349', $guide->fields['name']);
        GuideEditor::handle($guide, ['save_header' => 1, 'name' => 'Renommé 349', 'audience' => 'forgé']);
        $this->assertSame([Guide::AUDIENCE_CENTRAL, 'Renommé 349'], [$guide->fields['audience'], $guide->fields['name']]);
        GuideEditor::handle($guide, ['publish' => 1]);
        GuideEditor::handle($guide, ['unpublish' => 1]);
        $this->assertSame(0, (int) $guide->fields['is_published']);
        $id = $guide->getID();
        GuideEditor::handle($guide, ['autre' => 1]);
        GuideEditor::handle($guide, ['purge' => 1]);
        $this->assertFalse((new Guide())->getFromDB($id));
        $this->assertTrue((new KnowbaseItem())->getFromDB($article));
        $this->assertStringContainsString('name="create"', TemplateRenderer::getInstance()->render(
            '@configurationglpiauto/knowledge/create.html.twig',
            GuideView::creation()
        ));
    }

    public function testTabsAndMenuAppearOnlyWhenThereIsSomethingToSee(): void
    {
        $host = $this->host();
        $tab = new KnowledgeTab();
        $this->assertSame([1, 2], array_keys((array) $tab->getTabNameForItem($host)));
        $this->assertSame('', $tab->getTabNameForItem(new User()));
        ob_start();
        $shown = KnowledgeTab::displayTabContentForItem($host, 2);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('cga-knowledge-map', $html);

        $menu = ['home' => ['title' => 'x'], 'faq' => ['title' => 'x'], 'plugins' => ['title' => 'x']];
        $this->assertSame($menu, KnowledgePage::redefineMenus($menu));

        // Interface simplifiée : l'entrée suit la FAQ ; « Être guidé » attend un parcours publié.
        $guide = $this->guide(['kind' => GuideTree::MESSAGE, 'text' => 'Fin']);
        $this->connect('helpdesk');
        $this->assertSame(
            ['home', 'faq', KnowledgePage::HELPDESK_MENU, 'plugins'],
            array_keys(KnowledgePage::redefineMenus($menu))
        );
        $this->assertSame([KnowledgePage::GUIDES, KnowledgePage::MAP], array_keys(KnowledgePage::views()));
        $this->assertCount(2, KnowledgePage::navigation(KnowledgePage::MAP));
        $guide->update(['id' => $guide->getID(), 'is_published' => 0]);
        $this->assertSame([KnowledgePage::MAP], array_keys(KnowledgePage::views()));

        CoreConfig::setConfigurationValues(KnowledgeSettings::CONTEXT, ['knowledge_map' => 0]);
        $this->assertSame([], KnowledgePage::views());
        $this->assertSame($menu, KnowledgePage::redefineMenus($menu));
        $this->assertSame([], (array) $tab->getTabNameForItem($host));
        $this->assertFalse(KnowledgeTab::displayTabContentForItem($host, 2));

        // Sans droit sur la base de connaissances : rien, même activé.
        $_SESSION = $this->session;
        CoreConfig::setConfigurationValues(KnowledgeSettings::CONTEXT, ['knowledge_map' => 1]);
        $this->connect('central', 0, 0);
        $this->assertSame([], KnowledgePage::views());
        $this->assertSame([], KnowledgeMap::load([])['nodes']);
    }

    /** Page qui porte les onglets : la base en GLPI 11, un article en GLPI 12. */
    private function host(): \CommonGLPI
    {
        if (!GlpiVersion::isAtLeast12()) {
            return new \Knowbase();
        }
        $article = new KnowbaseItem();
        $article->getFromDB($this->article('Porteur 349', 0));

        return $article;
    }

    public function testNumberOfQueriesDoesNotFollowTheNumberOfArticles(): void
    {
        $branch = $this->branch('Volume 349');
        $this->article('Volume 349, 0', $branch);
        KnowledgeMap::load([]);
        $few = $this->countQueries();
        for ($i = 1; $i <= 40; $i++) {
            $this->article('Volume 349, ' . $i, $branch);
        }
        $this->assertSame($few, $this->countQueries());
        $this->assertSame(41, self::names()['Volume 349']);
    }

    private function countQueries(): int
    {
        $before = $this->queries();
        KnowledgeMap::load([]);

        return $this->queries() - $before;
    }

    private function queries(): int
    {
        global $DB;

        foreach ($DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'") as $row) {
            return (int) $row['Value'];
        }

        return 0;
    }
}
