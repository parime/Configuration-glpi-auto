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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use Entity;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Form\AnswersHandler\AnswersHandler;
use Glpi\Form\Form;
use Glpi\Form\Question;
use GlpiPlugin\Configurationglpiauto\KnowbaseCategoryBuilder;
use GlpiPlugin\Configurationglpiauto\Space\ServiceSpace;
use GlpiPlugin\Configurationglpiauto\Space\SpaceContent;
use GlpiPlugin\Configurationglpiauto\Space\SpacePublisher;
use GlpiPlugin\Configurationglpiauto\Space\SpaceView;
use GlpiPlugin\Configurationglpiauto\UsageTabs;
use Group;
use Group_Ticket;
use ITILCategory;
use KnowbaseItem;
use MailCollector;
use PHPUnit\Framework\TestCase;
use Rule;
use RuleAction;
use Session;
use Ticket;

/**
 * Issue #473 : brouillon et publication d'un espace de service dans un GLPI réel. Aucune
 * assertion sur un libellé traduit (la CI tourne en anglais et en français).
 */
final class ServiceSpaceTest extends TestCase
{
    private const TABLES = [
        'glpi_groups', 'glpi_itilcategories', 'glpi_knowbaseitems', 'glpi_forms_forms', 'glpi_mailcollectors', 'glpi_rules',
    ];

    private int $entitiesId;

    /** Ajouté à chaque nom : la base de la suite contient déjà des objets de l'assistant. */
    private string $token;

    /** @var array<string, mixed> */
    private array $profile;

    protected function setUp(): void
    {
        global $DB;

        $DB->beginTransaction();
        $this->profile = $_SESSION['glpiactiveprofile'];
        $this->token = uniqid(' ');
        $this->entitiesId = (int) (new Entity())->add(['name' => 'Espaces ' . uniqid(), 'entities_id' => 0]);
        Session::changeActiveEntities('all');
    }

    protected function tearDown(): void
    {
        global $DB;

        $_SESSION['glpiactiveprofile'] = $this->profile;
        $DB->rollBack();
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        Session::changeActiveEntities('all');
    }

    /** @return array<string, mixed> contenu proposé, avec des noms propres à ce test */
    private function content(string $service = 'hr', string $language = 'fr_FR'): array
    {
        $content = SpaceContent::defaults($service, $language);
        array_walk_recursive($content, function (mixed &$value, string $field): void {
            $value = $field === 'name' ? $value . $this->token : $value;
        });

        return $content;
    }

    /** @param array<string, mixed>|null $content */
    private function draft(?array $content = null, string $service = 'hr', string $language = 'fr_FR'): ServiceSpace
    {
        $space = new ServiceSpace();
        $input = ServiceSpace::draftInput($service, $language, $this->entitiesId, true, $content ?? $this->content($service, $language));
        $this->assertTrue($space->can(-1, CREATE, $input));
        $this->assertGreaterThan(0, (int) $space->add($input));
        $space->getFromDB($space->getID());

        return $space;
    }

    /** @return array<string, array<string, mixed>> résultat par élément */
    private function publish(ServiceSpace $space): array
    {
        $publisher = new SpacePublisher($space->fields);
        $steps = $publisher->publish($publisher->fingerprint($publisher->preview()));
        $this->assertIsArray($steps);
        $space->getFromDB($space->getID());

        return array_column($steps, null, 'key');
    }

    /** @return array<string, int> */
    private static function counts(): array
    {
        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = countElementsInTable($table);
        }

        return $counts;
    }

    /** @return array<string, mixed> */
    private function withCollector(string $address): array
    {
        $content = $this->content();
        $content['collector'] = ['include' => true, 'address' => $address, 'server' => 'imap.exemple.test'];

        return $content;
    }

    public function testDraftAndPreviewWriteNothing(): void
    {
        $before = self::counts();
        $space = $this->draft($this->withCollector('rh-apercu@exemple.test'));
        $steps = (new SpacePublisher($space->fields))->preview();
        $this->assertSame([SpacePublisher::CREATE], array_values(array_unique(array_column($steps, 'status'))));
        $this->assertSame($before, self::counts());
        $this->assertSame(ServiceSpace::DRAFT, $space->fields['status']);
    }

    public function testPublishCreatesEverythingInTheChosenEntityOnlyOnce(): void
    {
        $before = self::counts();
        $space = $this->draft($this->withCollector('rh-publication@exemple.test'));
        $steps = $this->publish($space);

        $this->assertSame([SpacePublisher::CREATE], array_values(array_unique(array_column($steps, 'status'))));
        $this->assertSame(ServiceSpace::PUBLISHED, $space->fields['status']);
        $this->assertNotEmpty($space->fields['date_publication']);

        $group = new Group();
        $this->assertTrue($group->getFromDB($steps['group']['id']));
        $category = new ITILCategory();
        $this->assertTrue($category->getFromDB($steps['category:leave']['id']));
        $form = new Form();
        $this->assertTrue($form->getFromDB($steps['form:leave']['id']));
        $article = new KnowbaseItem();
        $this->assertTrue($article->getFromDB($steps['article:leave']['id']));
        foreach ([$group, $category, $form, $article] as $item) {
            $this->assertSame($this->entitiesId, (int) $item->fields['entities_id'], $item::class);
            $this->assertSame(1, (int) $item->fields['is_recursive'], $item::class);
        }
        $this->assertSame($steps['category:root']['id'], (int) $category->fields['itilcategories_id']);
        $this->assertSame($steps['group']['id'], (int) $category->fields['groups_id']);
        $this->assertSame(1, (int) $form->fields['is_active']);
        $this->assertSame(1, (int) $article->fields['is_faq']);
        $this->assertSame(1, countElementsInTable('glpi_entities_knowbaseitems', ['knowbaseitems_id' => $article->getID(), 'entities_id' => $this->entitiesId]));
        $this->assertStringContainsString('<li>', (string) $article->fields['answer']);

        // Collecteur désactivé, sans compte ni mot de passe, et ses règles vers l'espace.
        $collector = new MailCollector();
        $this->assertTrue($collector->getFromDB($steps['collector']['id']));
        $this->assertSame(0, (int) $collector->fields['is_active']);
        $this->assertSame('', (string) $collector->fields['login']);
        $this->assertSame('', (string) $collector->fields['passwd']);
        $rule = new Rule();
        $this->assertTrue($rule->getFromDB($steps['rule:ticket']['id']));
        $this->assertSame($this->entitiesId, (int) $rule->fields['entities_id']);
        $actions = array_column((new RuleAction())->find(['rules_id' => [$steps['rule:entity']['id'], $steps['rule:ticket']['id']]]), 'value', 'field');
        $this->assertEquals([
            'entities_id' => $this->entitiesId, 'itilcategories_id' => $steps['category:root']['id'], '_groups_id_assign' => $steps['group']['id'],
        ], $actions);

        // Relance : aucun doublon, aucun objet retouché, même ceux que quelqu'un a renommés.
        $after = self::counts();
        $this->assertNotSame($before, $after);
        $group->update(['id' => $group->getID(), 'name' => 'Nom choisi par l\'administrateur']);
        $again = $this->publish($space);
        $this->assertSame([SpacePublisher::DONE], array_values(array_unique(array_column($again, 'status'))));
        $this->assertSame($after, self::counts());
        $group->getFromDB($group->getID());
        $this->assertSame('Nom choisi par l\'administrateur', $group->fields['name']);
        $this->assertEqualsCanonicalizing(array_keys($again), $space->getLockedKeys());
    }

    public function testSubmittedFormReachesTheGroupInTheSpaceEntity(): void
    {
        $content = $this->content();
        $steps = $this->publish($this->draft($content));
        $form = new Form();
        $form->getFromDB($steps['form:question']['id']);
        $answers = [];
        foreach ($form->getQuestions() as $question) {
            $this->assertInstanceOf(Question::class, $question);
            $answers[$question->getID()] = str_contains((string) $question->fields['type'], 'Radio') ? ['2'] : 'Une question';
        }
        $set = AnswersHandler::getInstance()->saveAnswers($form, $answers, (int) Session::getLoginUserID());
        $ticket = current($set->getCreatedItems());
        $this->assertInstanceOf(Ticket::class, $ticket);
        $this->assertSame($this->entitiesId, (int) $ticket->fields['entities_id']);
        $this->assertSame($steps['category:root']['id'], (int) $ticket->fields['itilcategories_id']);
        $this->assertSame(1, countElementsInTable(Group_Ticket::getTable(), [
            'tickets_id' => $ticket->getID(), 'groups_id' => $steps['group']['id'], 'type' => \CommonITILActor::ASSIGN,
        ]));
    }

    public function testEnglishFacilitiesAndLegalSpacesCanBePublished(): void
    {
        foreach (['facilities', 'legal'] as $service) {
            $space = $this->draft(null, $service, 'en_GB');
            $this->publish($space);
            $this->assertSame(ServiceSpace::PUBLISHED, $space->fields['status'], $service);
        }
    }

    public function testExistingObjectsAreUsedAndLeftUntouched(): void
    {
        $groupId = (int) (new Group())->add(['name' => 'Ressources humaines' . $this->token, 'entities_id' => 0, 'is_recursive' => 1, 'is_assign' => 0, 'comment' => 'à moi']);
        $rootId = (int) (new ITILCategory())->add(['name' => 'Ressources Humaines' . $this->token, 'entities_id' => $this->entitiesId]);
        $collectorId = (int) (new MailCollector())->add([
            'name' => 'rh-existant@exemple.test', 'mail_server' => 'ancien.exemple.test', 'server_type' => '/imap', 'is_active' => 1,
        ]);
        $rules = countElementsInTable('glpi_rules');

        $steps = $this->publish($this->draft($this->withCollector('rh-existant@exemple.test')));

        $this->assertSame(SpacePublisher::EXISTS, $steps['group']['status']);
        $this->assertSame($groupId, $steps['group']['id']);
        $this->assertSame('not_assignable', $steps['group']['reason']);
        $this->assertNotSame('', SpacePublisher::reasonLabel($steps['group']['reason']));
        $group = new Group();
        $group->getFromDB($groupId);
        $this->assertSame('à moi', $group->fields['comment']);
        $this->assertSame($rootId, $steps['category:root']['id']);
        $category = new ITILCategory();
        $category->getFromDB($steps['category:leave']['id']);
        $this->assertSame($rootId, (int) $category->fields['itilcategories_id']);

        // Le collecteur de l'administrateur garde son serveur, son état et son routage.
        $this->assertSame(SpacePublisher::EXISTS, $steps['collector']['status']);
        $this->assertSame(SpacePublisher::EXISTS, $steps['rule:entity']['status']);
        $this->assertSame('routing', $steps['rule:ticket']['reason']);
        $collector = new MailCollector();
        $collector->getFromDB($collectorId);
        $this->assertSame(1, (int) $collector->fields['is_active']);
        $this->assertStringContainsString('ancien.exemple.test', (string) $collector->fields['host']);
        $this->assertSame($rules, countElementsInTable('glpi_rules'));

        // Seconde publication : les mêmes objets, rien de plus.
        $before = self::counts();
        $this->publish($this->draft());
        $this->assertSame($before, self::counts());
    }

    /** Un objet d'une entité voisine n'est ni réutilisé ni montré. */
    public function testObjectsOfAnotherEntityAreIgnored(): void
    {
        $other = (int) (new Entity())->add(['name' => 'Voisine ' . uniqid(), 'entities_id' => 0]);
        (new Group())->add(['name' => 'Ressources humaines' . $this->token, 'entities_id' => $other]);
        $steps = array_column((new SpacePublisher($this->draft()->fields))->preview(), 'status', 'key');
        $this->assertSame(SpacePublisher::CREATE, $steps['group']);
    }

    public function testMissingNativeRightsAreReportedAndCompletedLater(): void
    {
        $space = $this->draft($this->withCollector('rh-droits@exemple.test'));
        foreach (['group', 'config', KnowbaseItem::$rightname, KnowbaseCategoryBuilder::emptyRubric()::$rightname] as $right) {
            $_SESSION['glpiactiveprofile'][$right] = 0;
        }
        $before = self::counts();
        $steps = $this->publish($space);
        $this->assertSame('right', $steps['group']['reason']);
        $this->assertSame(SpacePublisher::REFUSED, $steps['article:leave']['status']);
        $this->assertSame('right', $steps['collector']['reason']);
        $this->assertStringStartsWith('depends:', $steps['form:leave']['reason']);
        $this->assertStringStartsWith('depends:', $steps['rule:entity']['reason']);
        $this->assertSame($before, self::counts());
        $this->assertSame(ServiceSpace::DRAFT, $space->fields['status']);

        // Droits d'un type rendus : la partie possible est créée, le reste demeure à faire.
        $_SESSION['glpiactiveprofile']['group'] = $this->profile['group'];
        $steps = $this->publish($space);
        $this->assertSame(SpacePublisher::CREATE, $steps['form:leave']['status']);
        $this->assertSame(ServiceSpace::PARTIAL, $space->fields['status']);

        $_SESSION['glpiactiveprofile'] = $this->profile;
        $steps = $this->publish($space);
        $this->assertSame(SpacePublisher::DONE, $steps['form:leave']['status']);
        $this->assertSame(SpacePublisher::CREATE, $steps['collector']['status']);
        $this->assertSame(ServiceSpace::PUBLISHED, $space->fields['status']);
    }

    public function testStaleConfirmationWritesNothing(): void
    {
        $space = $this->draft();
        $publisher = new SpacePublisher($space->fields);
        $fingerprint = $publisher->fingerprint($publisher->preview());
        (new Group())->add(['name' => 'Ressources humaines' . $this->token, 'entities_id' => $this->entitiesId]);
        $before = self::counts();
        $this->assertNull($publisher->publish($fingerprint));
        $this->assertNull($publisher->publish(''));
        $this->assertSame($before, self::counts());
    }

    public function testTrashedFormIsLeftInTheTrashAndPurgedOneIsProposedAgain(): void
    {
        $space = $this->draft();
        $steps = $this->publish($space);
        $form = new Form();
        $form->delete(['id' => $steps['form:leave']['id']]);
        $steps = array_column((new SpacePublisher($space->fields))->preview(), null, 'key');
        $this->assertSame(SpacePublisher::DONE, $steps['form:leave']['status']);
        $this->assertSame('trash', $steps['form:leave']['reason']);

        $form->delete(['id' => $steps['form:leave']['id']], true);
        $steps = array_column((new SpacePublisher($space->fields))->preview(), null, 'key');
        $this->assertSame(SpacePublisher::CREATE, $steps['form:leave']['status']);
        $this->assertNotContains('form:leave', $space->getLockedKeys());
    }

    public function testIncompleteCollectorIsNotCreated(): void
    {
        $content = $this->content();
        $content['collector']['include'] = true;
        $steps = array_column((new SpacePublisher($this->draft($content)->fields))->preview(), null, 'key');
        $this->assertSame('mailbox', $steps['collector']['reason']);
        $this->assertSame(SpacePublisher::REFUSED, $steps['rule:entity']['status']);
    }

    public function testSpaceOfAForbiddenEntityCannotBeOpened(): void
    {
        $space = $this->draft();
        $id = (int) $space->getID();
        Session::changeActiveEntities(0, false);
        $_SESSION['glpiactiveentities'] = [0 => 0];
        $this->assertFalse((new ServiceSpace())->can($id, READ));
        $this->assertFalse((new ServiceSpace())->can($id, UPDATE));
        $input = ServiceSpace::draftInput('hr', 'fr_FR', $this->entitiesId, true, []);
        $this->assertFalse((new ServiceSpace())->can(-1, CREATE, $input));
        $this->assertNotContains($id, array_map('intval', array_column(ServiceSpace::visible(), 'id')));
    }

    public function testArticleTextIsEscaped(): void
    {
        $this->assertSame(
            '<p>a &lt;b&gt;<br>c</p><ul><li>&lt;img src=x&gt;</li></ul>',
            SpacePublisher::answer("a <b>\nc\n\n- <img src=x>")
        );
    }

    public function testScreensRender(): void
    {
        $twig = TemplateRenderer::getInstance();
        $space = $this->draft($this->withCollector('rh-ecran@exemple.test'));
        $index = $twig->render('@configurationglpiauto/spaces/index.html.twig', SpaceView::index(true, 'fr_FR'));
        $this->assertStringContainsString('space.form.php?id=' . $space->getID() . '"', $index);
        $this->assertStringContainsString('name="entities_id"', $index);
        $this->assertStringNotContainsString('name="service"', $twig->render('@configurationglpiauto/spaces/index.html.twig', SpaceView::index(false, 'en_GB')));

        $view = SpaceView::form($space->fields, true, true) + ['result' => null, 'result_counts' => SpaceView::counts([])];
        $html = $twig->render('@configurationglpiauto/spaces/form.html.twig', $view);
        foreach (['content[group][name]', 'content[forms][leave][name]', 'content[articles][leave][text]', 'content[collector][address]'] as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $html);
        }
        $this->assertStringContainsString('name="review"', $html);
        $readOnly = $twig->render('@configurationglpiauto/spaces/form.html.twig', array_merge($view, SpaceView::form($space->fields, false, false)));
        $this->assertStringNotContainsString('name="review"', $readOnly);
        $this->assertStringNotContainsString('name="purge"', $readOnly);

        $confirmation = SpaceView::confirmation($space->fields, true);
        $html = $twig->render('@configurationglpiauto/spaces/confirm.html.twig', $confirmation);
        $this->assertStringContainsString($confirmation['fingerprint'], $html);
        $this->assertStringContainsString('name="publish"', $html);

        $steps = $this->publish($space);
        $view = SpaceView::form($space->fields, true, true) + [
            'result' => SpaceView::labelledAll(array_values($steps)), 'result_counts' => SpaceView::counts(array_values($steps)),
        ];
        $html = $twig->render('@configurationglpiauto/spaces/form.html.twig', $view);
        $this->assertStringContainsString('group.form.php?id=' . $steps['group']['id'], $html);
        $this->assertStringContainsString('mailcollector.form.php?id=' . $steps['collector']['id'], $html);
    }

    public function testSpacesShareTheProfilesTab(): void
    {
        $pages = UsageTabs::subPages('profiles', 'space.php')['pages'];
        $this->assertSame(['profile.php', 'space.php'], array_map(static fn (array $page): string => basename($page['url']), $pages));
        $this->assertSame([false, true], array_column($pages, 'active'));
        $this->assertStringEndsWith('/front/space.php', ServiceSpace::getSearchURL());
        $this->assertStringEndsWith('/front/space.form.php', ServiceSpace::getFormURL());
        $this->assertNotSame('', ServiceSpace::getTypeName(1));
        $this->assertStringStartsWith('ti ', ServiceSpace::getIcon());
        $this->assertArrayHasKey('collector', SpacePublisher::kinds());
        foreach (['', 'depends:x', 'mailbox', 'right', 'faq', 'trash', 'routing', 'core'] as $reason) {
            $this->assertSame($reason === '', SpacePublisher::reasonLabel($reason) === '');
        }
    }
}
