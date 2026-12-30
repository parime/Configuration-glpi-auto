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

use CommonDBTM;
use CommonITILObject;
use Computer;
use ComputerModel;
use Entity;
use GlpiPlugin\Configurationglpiauto\Import\TicketImportPage;
use GlpiPlugin\Configurationglpiauto\Import\TicketMapping;
use GlpiPlugin\Configurationglpiauto\Itop\ItopAssets;
use GlpiPlugin\Configurationglpiauto\Itop\ItopConnection;
use GlpiPlugin\Configurationglpiauto\Itop\ItopImporter;
use ITILFollowup;
use ITILSolution;
use Location;
use Manufacturer;
use PHPUnit\Framework\TestCase;
use Software;
use Ticket;
use User;
use UserEmail;

/** Issue #617 : import des tickets et du matériel d'iTop. Données fictives, retirées à la fin. */
final class ItopImporterTest extends TestCase
{
    private const BASE_URL = 'https://itop.exemple.invalid/phpunit';

    private string $prefix;

    /** @var list<array{0: class-string<CommonDBTM>, 1: int}> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->prefix = 'PHPUNIT' . random_int(10000, 99999);
        \Session::changeActiveEntities(0, true);
    }

    protected function tearDown(): void
    {
        global $DB;

        ItopImporter::forgetPending();
        ItopImporter::forgetLast();
        foreach ($DB->request(['FROM' => ItopImporter::TABLE, 'WHERE' => ['jira_key' => ['LIKE', $this->prefix . '-%']]]) as $row) {
            (new Ticket())->delete(['id' => $row['tickets_id']], true);
        }
        $DB->delete(ItopImporter::TABLE, ['jira_key' => ['LIKE', $this->prefix . '-%']]);
        foreach ([Computer::class, Software::class, Manufacturer::class, ComputerModel::class, Location::class, Entity::class] as $class) {
            foreach ($DB->request(['SELECT' => 'id', 'FROM' => $class::getTable(), 'WHERE' => ['name' => ['LIKE', $this->prefix . '%']]]) as $row) {
                (new $class())->delete(['id' => $row['id']], true);
            }
        }
        foreach ($this->created as [$class, $id]) {
            (new $class())->delete(['id' => $id], true);
        }
        \Session::changeActiveEntities(0, true);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function issue(int $number, array $values = []): array
    {
        return $values + [
            'key' => $this->prefix . '-' . $number, 'summary' => 'Demande ' . $number, 'description' => 'Texte', 'type' => 'service_request',
            'status' => 'new', 'priority' => 'medium', 'project' => $this->prefix . ' Clinique', 'category' => '', 'group' => '',
            'reporter' => '', 'reporter_email' => '', 'assignee' => '', 'assignee_email' => '', 'created' => '2026-03-02 09:15:00',
            'resolved' => null, 'solution' => '', 'labels' => [], 'comments' => [],
        ];
    }

    public function testImportsHistoryPrivateFollowupsAndSolutionWithoutDuplicates(): void
    {
        $author = (int) (new User())->add(['name' => strtolower($this->prefix), 'firstname' => 'Alex', 'realname' => 'Itop' . $this->prefix]);
        (new UserEmail())->add(['users_id' => $author, 'email' => $this->prefix . '@exemple.invalid']);
        $this->created[] = [User::class, $author];
        $issues = [
            $this->issue(1, [
                'status' => 'resolved', 'resolved' => '2026-03-03 16:40:00', 'solution' => "Droits rétablis.\n- groupe <A> corrigé",
                'comments' => [
                    ['date' => '2026-03-02 10:00:00', 'author' => 'Nom affiché', 'author_email' => $this->prefix . '@exemple.invalid', 'body' => 'Je regarde.', 'private' => false],
                    ['date' => '2026-03-02 11:00:00', 'author' => 'Personne partie', 'author_email' => '', 'body' => 'Note interne', 'private' => true],
                ],
            ]),
            $this->issue(2, ['type' => 'incident', 'status' => 'rejected', 'resolved' => '2026-03-04 08:00:00', 'closed' => '2026-03-08 10:00:00']),
        ];
        $importer = new ItopImporter(self::BASE_URL);
        $preview = $importer->preview($issues, 0);
        $this->assertSame(TicketMapping::STATUS_NOT_RETAINED, $preview['statuses']['rejected']);
        $this->assertSame(['public' => 1, 'private' => 1], ItopImporter::countComments($issues));

        $statuses = ItopImporter::statusMap(['resolved', 'rejected'], []);
        $this->assertSame(2, $importer->import($issues, $statuses, [], 0)['created']);
        $ticketsId = $importer->findTicket($this->prefix . '-1');
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($ticketsId));
        $this->assertSame('2026-03-02 09:15:00', $ticket->fields['date']);
        $this->assertSame('2026-03-03 16:40:00', $ticket->fields['solvedate']);
        $this->assertSame(CommonITILObject::SOLVED, (int) $ticket->fields['status']);

        $followups = array_values((new ITILFollowup())->find(['itemtype' => Ticket::class, 'items_id' => $ticketsId], ['date']));
        $this->assertSame([0, 1], array_map(static fn (array $row): int => (int) $row['is_private'], $followups));
        $this->assertSame($author, (int) $followups[0]['users_id'], 'Auteur reconnu par son adresse.');
        $this->assertStringContainsString('Personne partie', $followups[1]['content']);
        $solutions = array_values((new ITILSolution())->find(['itemtype' => Ticket::class, 'items_id' => $ticketsId]));
        $this->assertCount(1, $solutions);
        $this->assertStringContainsString('Droits rétablis.', $solutions[0]['content']);
        $this->assertStringNotContainsString('<A>', $solutions[0]['content']);

        $rejected = new Ticket();
        $this->assertTrue($rejected->getFromDB($importer->findTicket($this->prefix . '-2')));
        $this->assertSame(['2026-03-04 08:00:00', '2026-03-08 10:00:00'], [$rejected->fields['solvedate'], $rejected->fields['closedate']]);

        $again = (new ItopImporter(self::BASE_URL))->import($issues, $statuses, [], 0);
        $this->assertSame([0, 2], [$again['created'], $again['updated']]);
        $this->assertSame(2, countElementsInTable(ITILFollowup::getTable(), ['itemtype' => Ticket::class, 'items_id' => $ticketsId]));
        $this->assertSame(1, countElementsInTable(ITILSolution::getTable(), ['itemtype' => Ticket::class, 'items_id' => $ticketsId]));

        // Un autre iTop peut porter les mêmes références.
        $this->assertSame(0, (new ItopImporter('https://autre.exemple.invalid'))->findTicket($this->prefix . '-1'));
    }

    public function testOrganizationsBecomeEntitiesOnlyWhenAskedAndAllowed(): void
    {
        $known = (int) (new Entity())->add(['name' => $this->prefix . ' CLINIQUE', 'entities_id' => 0]);
        \Session::changeActiveEntities(0, true);
        $assets = [['organization' => $this->prefix . ' Atelier', 'cells' => []], ['organization' => '', 'cells' => []]];
        $organizations = ItopImporter::organizations([$this->issue(1), $this->issue(2)], $assets, 0);
        $clinic = $this->prefix . ' Clinique';
        $workshop = $this->prefix . ' Atelier';
        $this->assertSame([$workshop, $clinic], array_keys($organizations));
        $this->assertSame(['tickets' => 2, 'assets' => 0, 'entity' => $known, 'found' => true], $organizations[$clinic]);
        $this->assertSame(['tickets' => 0, 'assets' => 1, 'entity' => 0, 'found' => false], $organizations[$workshop]);

        $key = TicketMapping::projectKey($workshop);
        $unchanged = ItopImporter::entityMap($organizations, [$key => 999999999], [], 0);
        $this->assertSame(0, $unchanged['map'][$workshop]['entities_id'], 'Entité inaccessible : celle de l\'import.');
        $this->assertSame([], $unchanged['created']);

        $this->assertTrue(ItopImporter::canCreateEntity(0));
        $made = ItopImporter::entityMap($organizations, [], [$key => '1'], 0);
        $this->assertSame([$workshop], $made['created']);
        $entity = new Entity();
        $this->assertTrue($entity->getFromDB($made['map'][$workshop]['entities_id']));
        $this->assertSame($workshop, $entity->fields['name']);

        $right = $_SESSION['glpiactiveprofile']['entity'];
        $_SESSION['glpiactiveprofile']['entity'] = READ;
        try {
            $this->assertFalse(ItopImporter::canCreateEntity(0));
            $refused = ItopImporter::entityMap($organizations, [], [$key => '1'], 0);
            $this->assertSame([$workshop], $refused['refused']);
        } finally {
            $_SESSION['glpiactiveprofile']['entity'] = $right;
        }
    }

    public function testImportsComputersAndSoftwareOnce(): void
    {
        $p = $this->prefix;
        $assets = [
            ['organization' => "$p Clinique", 'cells' => ['name' => "$p-PC", 'serial' => "$p-SN", 'category' => 'Laptop', 'manufacturer' => "$p Marque", 'model' => "$p Modèle", 'location' => "$p Lyon", 'comment' => 'iTop : PC::7 (production)']],
            ['organization' => '', 'cells' => ['name' => "$p-SRV", 'category' => 'Server']],
        ];
        $entity = (int) (new Entity())->add(['name' => "$p Clinique", 'entities_id' => 0]);
        \Session::changeActiveEntities(0, true);
        $map = ["$p Clinique" => ['entities_id' => $entity, 'itilcategories_id' => 0]];

        $this->assertTrue(ItopAssets::canImportComputers());
        $this->assertSame(['create' => 2, 'same' => 0, 'refused' => []], ItopAssets::preview($assets, $map, 0));
        $this->assertSame(0, countElementsInTable(Computer::getTable(), ['name' => "$p-PC"]), 'Aperçu : rien n\'est écrit.');
        $result = ItopAssets::import($assets, $map, 0);
        $this->assertSame(['created' => 2, 'unchanged' => 0, 'errors' => []], $result);
        $this->assertSame(1, countElementsInTable(Computer::getTable(), ['name' => "$p-PC", 'serial' => "$p-SN", 'entities_id' => $entity]));
        $this->assertSame(2, ItopAssets::import($assets, $map, 0)['unchanged']);

        $software = [
            ['name' => "$p Suite", 'vendor' => "$p Éditeur", 'version' => '4.2'], ['name' => "$p Suite", 'vendor' => "$p Éditeur", 'version' => '5.0'],
            ['name' => "$p Outil", 'vendor' => '', 'version' => ''], ['name' => '', 'vendor' => '', 'version' => ''],
        ];
        $this->assertTrue(ItopAssets::canImportSoftware());
        $this->assertSame(['created' => 3, 'unchanged' => 0, 'refused' => []], ItopAssets::importSoftware($software, 0));
        $this->assertSame(['created' => 0, 'unchanged' => 3, 'refused' => []], ItopAssets::importSoftware($software, 0));
        $this->assertSame(2, countElementsInTable(Software::getTable(), ['name' => ['LIKE', "$p%"]]));

        $right = $_SESSION['glpiactiveprofile']['software'];
        $_SESSION['glpiactiveprofile']['software'] = READ;
        try {
            $this->assertSame(["$p Autre"], ItopAssets::importSoftware([['name' => "$p Autre", 'vendor' => '', 'version' => '1']], 0)['refused']);
        } finally {
            $_SESSION['glpiactiveprofile']['software'] = $right;
        }
    }

    public function testPendingImportRunsInBatchesAndKeepsItsNotes(): void
    {
        $issues = [$this->issue(1, ['category' => 'Réseau > Partages']), $this->issue(2)];
        ItopImporter::storePendingIssues($issues, [], 0, '', ['assets' => [['organization' => 'X', 'cells' => []]], 'software' => []]);
        ItopImporter::updatePending(['base_url' => self::BASE_URL]);
        $this->assertCount(1, ItopImporter::pendingAssets()['assets']);
        $this->assertSame('itop:itop.exemple.invalid/phpunit', (new ItopImporter())->source());
        $page = new TicketImportPage('/itopimport.php', ItopImporter::class, 'journal');
        $this->assertSame($issues, $page->requirePending()['issues']);
        $this->assertNull($page->progress('preview'));

        $importer = new ItopImporter();
        $maps = TicketImportPage::valueMaps($importer->preview($issues, 0), $importer->previewValues($issues, 0), 0);
        $this->assertSame([['value' => 'new', 'empty' => false, 'key' => TicketMapping::projectKey('new'), 'count' => 2, 'default' => TicketMapping::STATUS_NEW]], $maps['statuses']);
        $this->assertSame([2, 'Réseau > Partages'], [$maps['priorities'][0]['count'], $maps['categories'][0]['value']]);
        $this->assertSame(['', 'Réseau > Partages'], array_values(array_unique([...TicketImportPage::values([['category' => '']], 'category'), ...array_filter(TicketImportPage::values($issues, 'category'))])));
        $this->assertArrayHasKey(TicketMapping::STATUS_NOT_RETAINED, TicketImportPage::labels()['status_labels']);

        ItopImporter::startJob(['status_map' => [], 'type_map' => [], 'import_labels' => false, 'project_map' => [], 'qualify_security' => false], 2);
        ItopImporter::addJobNotes(['Une note'], ['Une erreur']);
        $running = (array) $page->progress('run');
        $this->assertSame([0, 2, 0, false], [$running['job']['done'], $running['job']['total'], $running['job']['percent'], $running['job']['resumed']]);
        $this->assertTrue($importer->runNextBatch());
        $result = (array) $page->progress('result');
        $this->assertSame([2, ['Une note'], ['Une erreur']], [$result['result']['created'], $result['result']['notes'], $result['result']['errors']]);
        $this->assertCount(4, $result['log']);

        ItopImporter::addJobNotes(['Sans import en cours'], []);
        $this->assertNull(ItopImporter::job());
        $this->assertSame('iTop', ItopConnection::getTypeName());
    }
}
