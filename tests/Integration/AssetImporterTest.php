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

use CommonDBTM;
use Computer;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Asset\AssetDefinition;
use Glpi\Asset\Capacity\HasInfocomCapacity;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImporter;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImportJournal;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetImportLabels;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetTableParser;
use GlpiPlugin\Configurationglpiauto\AssetImport\AssetTypes;
use GlpiPlugin\Configurationglpiauto\Compat\ReAuth;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\Import\CsvForm;
use GlpiPlugin\Configurationglpiauto\Import\ImportTransaction;
use Group;
use Infocom;
use Location;
use Manufacturer;
use Monitor;
use NetworkEquipment;
use Phone;
use PHPUnit\Framework\TestCase;
use Printer;
use Profile_User;
use RuntimeException;
use State;
use Supplier;
use User;

/**
 * Issue #608 : aperçu, création et annulation d'un import de matériels, avec les droits de la personne
 * connectée. Aucune assertion sur un libellé traduit. Données fictives.
 */
final class AssetImporterTest extends TestCase
{
    private string $prefix;

    /** @var array<string, mixed> */
    private array $session;

    /** @var array<string, mixed> Listes de types de $CFG_GLPI (tableau en GLPI 11, objet en GLPI 12). */
    private array $typeLists = [];

    private int $lastHistory;

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        $this->prefix = 'PHPUNIT608-' . random_int(10000, 99999) . ' ';
        $this->session = $_SESSION;
        foreach ($CFG_GLPI as $key => $value) {
            if (is_array($value) && str_ends_with((string) $key, '_types')) {
                $this->typeLists[$key] = $value;
            }
        }
        $this->lastHistory = (int) ($DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => ConfigHistory::getTable()])->current()['last'] ?? 0);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI, $DB;

        $_SESSION = $this->session;
        foreach (AssetDefinition::getDefinitionManagerClass()::getInstance()->getDefinitions() as $definition) {
            if (str_starts_with((string) $definition->fields['system_name'], 'Phpunit608')) {
                (new AssetDefinition())->delete(['id' => $definition->getID()], true);
            }
        }
        // GLPI ajoute l'actif personnalisé à ses listes de types en mémoire et ne l'en retire pas.
        foreach ($this->typeLists as $key => $types) {
            $CFG_GLPI[$key] = $types;
        }
        $itemtypes = [Computer::class, Monitor::class, Phone::class, Printer::class, NetworkEquipment::class, 'ComputerModel', 'ComputerType',
            'MonitorType', 'MonitorModel', Location::class, State::class, Manufacturer::class, Supplier::class, Group::class, User::class, Entity::class];
        foreach ($itemtypes as $itemtype) {
            foreach (iterator_to_array($DB->request([
                'SELECT' => ['id'],
                'FROM'   => $itemtype::getTable(),
                'WHERE'  => ['name' => ['LIKE', $this->prefix . '%']],
                'ORDER'  => 'id DESC',
            ]), false) as $row) {
                (new $itemtype())->delete(['id' => $row['id']], true);
            }
        }
        $DB->delete(ConfigHistory::getTable(), ['id' => ['>', $this->lastHistory]]);
    }

    /**
     * @param array<string, string> $types
     * @return array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>}
     */
    private function options(bool $createMissing = false, string $default = Computer::class, array $types = [], int $entitiesId = 0): array
    {
        return AssetImporter::options($entitiesId, $createMissing, $default, $types);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parse(string $csv): array
    {
        return AssetTableParser::parse($csv, AssetTableParser::PRESET_GENERIC, AssetTableParser::DATE_DMY)['rows'];
    }

    /**
     * @param array{entities_id: int, create_missing: bool, default_type: string, types: array<string, string>}|null $options
     * @return list<array<string, mixed>>
     */
    private function preview(string $csv, ?array $options = null): array
    {
        return AssetImporter::preview($this->parse($csv), $options ?? $this->options());
    }

    /**
     * @param class-string<CommonDBTM> $itemtype
     * @param array<string, mixed> $fields
     */
    private function add(string $itemtype, string $name, array $fields = []): int
    {
        $id = (int) (new $itemtype())->add(['name' => $this->prefix . $name] + $fields);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param class-string<CommonDBTM> $itemtype
     * @param array<string, mixed> $where
     */
    private function item(string $itemtype, array $where): CommonDBTM
    {
        $item = new $itemtype();
        $this->assertTrue($item->getFromDBByCrit($where));

        return $item;
    }

    /** Session d'un profil limité, sur l'entité donnée seulement. */
    private function restrictSession(int $entitiesId, array $rights): void
    {
        $_SESSION['glpiactiveprofile'] = $rights + ['id' => 0, 'interface' => 'central', 'entities' => [
            ['id' => $entitiesId, 'name' => 'x', 'is_recursive' => 0],
        ]];
        $_SESSION['glpiactiveentities'] = [$entitiesId => $entitiesId];
        $_SESSION['glpiactiveentities_string'] = "'" . $entitiesId . "'";
        $_SESSION['glpiactive_entity'] = $entitiesId;
        $_SESSION['glpiparententities'] = [0 => 0];
        $_SESSION['glpishowallentities'] = 0;
    }

    public function testAssetsAndMissingDropdownsAreCreatedOnceWithTheirPurchase(): void
    {
        $p = $this->prefix;
        $csv = "nom;numéro de série;numéro d'inventaire;catégorie;fabricant;modèle;référence du modèle;statut;lieu;fournisseur;numéro de commande;date d'achat;prix;garantie;commentaire\n"
            . "{$p}PC;{$p}SN1;{$p}INV1;{$p}Laptop;{$p}Dell;{$p}Latitude;L-1;{$p}Stock;{$p}Paris;{$p}Revendeur;CMD-1;2025-09-01;1234,50;36;Note\n"
            . ";{$p}SN2;{$p}INV2;{$p}Screen;{$p}Dell;{$p}P24;;{$p}Stock;{$p}Paris;;;;;;\n";
        $refused = $this->preview($csv);
        $this->assertSame([Computer::class, Monitor::class], array_column($refused, 'itemtype'));
        $this->assertContains('unknown:model:' . $p . 'Latitude', $refused[0]['errors']);
        $this->assertSame(['category_empty:' . $p . 'Laptop'], $refused[0]['notes'], 'un type absent des listes ne refuse pas la ligne');

        $options = $this->options(true);
        $rows = $this->preview($csv, $options);
        $this->assertSame([[], []], array_column($rows, 'errors'));
        $this->assertCount(1, AssetImporter::missingItems($rows)[Manufacturer::class]);
        $this->assertSame([Computer::class, Monitor::class], array_values(AssetImporter::missingItems($rows)[State::class])[0]['itemtypes']);
        $this->assertSame(0, countElementsInTable(Computer::getTable(), ['name' => $p . 'PC']), 'l\'aperçu n\'écrit rien');

        $result = AssetImporter::import($this->parse($csv), $options);
        // Fabricant, statut et lieu communs, deux modèles, deux types, un fournisseur.
        $this->assertSame([2, 0, 8, []], [$result['created'], $result['unchanged'], $result['dropdowns'], $result['errors']]);
        $computer = $this->item(Computer::class, ['serial' => $p . 'SN1']);
        $this->assertSame([$p . 'PC', $p . 'INV1', 'Note', 0], [
            $computer->fields['name'], $computer->fields['otherserial'], $computer->fields['comment'], (int) $computer->fields['entities_id'],
        ]);
        $this->assertSame('L-1', $this->item(\ComputerModel::class, ['id' => $computer->fields['computermodels_id']])->fields['product_number']);
        $this->assertSame($p . 'Laptop', $this->item(\ComputerType::class, ['id' => $computer->fields['computertypes_id']])->fields['name']);
        $this->assertInstanceOf(Computer::class, $computer);
        $this->assertTrue($computer->isStateVisible((int) $computer->fields['states_id']));
        $infocom = $this->item(Infocom::class, ['itemtype' => Computer::class, 'items_id' => $computer->getID()]);
        $this->assertSame(['CMD-1', '2025-09-01', '2025-09-01', 36, 1234.5], [
            $infocom->fields['order_number'], $infocom->fields['buy_date'], $infocom->fields['warranty_date'],
            (int) $infocom->fields['warranty_duration'], (float) $infocom->fields['value'],
        ]);
        $this->assertGreaterThan(0, (int) $infocom->fields['suppliers_id']);
        $this->assertSame($p . 'INV2', $this->item(Monitor::class, ['serial' => $p . 'SN2'])->fields['name'], 'sans nom : numéro d\'inventaire');

        $again = AssetImporter::import($this->parse($csv), $options);
        $this->assertSame([0, 2, 0, 0], [$again['created'], $again['unchanged'], $again['dropdowns'], $again['journal']]);
    }

    public function testExistingAssetsAreRecognisedAndNeverChanged(): void
    {
        $p = $this->prefix;
        $id = $this->add(Computer::class, 'Ancien', ['entities_id' => 0, 'serial' => $p . 'SN', 'otherserial' => $p . 'INV', 'comment' => 'avant']);
        $deleted = $this->add(Phone::class, 'Tel', ['entities_id' => 0]);
        (new Phone())->delete(['id' => $deleted]);
        $csv = "nom;numéro de série;numéro d'inventaire;catégorie;modèle;commentaire\n"
            . "Autre;" . mb_strtolower($p) . "sn;;Screen;{$p}absent;après\n"
            . "Autre;;{$p}INV;;;\n"
            . "{$p}Tel;;;Phone;;\n"
            . "{$p}Ancien;;;Phone;;\n"
            . "{$p}Neuf;{$p}SN9;;;;\n"
            . "{$p}Jumeau;{$p}SN9;;;;\n";
        $rows = $this->preview($csv);
        $this->assertSame(['same', 'same', 'same', 'create', 'create', null], array_column($rows, 'action'));
        $this->assertSame([], $rows[0]['errors'], 'déjà présent : le modèle inconnu est sans objet');
        $this->assertSame($p . 'Ancien', $rows[0]['existing']['name']);
        $this->assertTrue($rows[2]['existing']['deleted']);
        $this->assertSame(['duplicate_in_file:6'], $rows[5]['errors']);
        AssetImporter::import($this->parse($csv), $this->options());
        $this->assertSame('avant', $this->item(Computer::class, ['id' => $id])->fields['comment']);
    }

    public function testTypesFollowTheChoiceMadeForEachCategory(): void
    {
        $types = AssetTypes::importable();
        foreach (['Laptops' => Computer::class, 'Écrans' => Monitor::class, 'Smartphone portable' => Phone::class, 'Imprimantes' => Printer::class,
            'Switches' => NetworkEquipment::class, 'Switch réseau' => NetworkEquipment::class, 'Clavier' => \Peripheral::class, 'Fauteuil' => '', '' => ''] as $category => $expected) {
            $this->assertSame($expected, AssetTypes::suggest((string) $category, $types), (string) $category);
        }
        $csv = "nom;catégorie\n{$this->prefix}1;Laptop\n{$this->prefix}2;Fauteuil\n{$this->prefix}3;Divers\n{$this->prefix}4;\n";
        $rows = $this->preview($csv, $this->options(false, ''));
        $this->assertSame([Computer::class, '', '', ''], array_column($rows, 'itemtype'));
        $this->assertSame([[], ['type_unknown:Fauteuil'], ['type_unknown:Divers'], ['type_missing']], array_column($rows, 'errors'));

        $categories = AssetImporter::categories($this->parse($csv), $this->options());
        $keys = array_keys($categories);
        $posted = [$keys[0] => '', $keys[1] => AssetTypes::NONE, $keys[2] => 'User', 'autre' => Computer::class];
        $options = $this->options(false, Phone::class, AssetImporter::typesFromForm($categories, $posted));
        $this->assertSame(['laptop' => '', 'fauteuil' => AssetTypes::NONE], $options['types'], 'un type hors liste est écarté');
        $rows = $this->preview($csv, $options);
        $this->assertSame([Phone::class, '', Phone::class, Phone::class], array_column($rows, 'itemtype'));
        $this->assertSame(AssetImporter::ACTION_SKIP, $rows[1]['action']);
        $this->assertSame([], $rows[1]['errors']);
    }

    public function testCustomAssetsAreImportedLikeNativeOnes(): void
    {
        $p = $this->prefix;
        $name = 'Phpunit608' . random_int(1000, 9999);
        $definition = new AssetDefinition();
        $this->assertGreaterThan(0, (int) $definition->add([
            'system_name' => $name, 'label' => $name, 'is_active' => 1,
            'capacities'  => [['name' => HasInfocomCapacity::class]],
            'profiles'    => [(int) $_SESSION['glpiactiveprofile']['id'] => ALLSTANDARDRIGHT],
        ]));
        $_SESSION['glpiactiveprofile'][$definition->getCustomObjectRightname()] = ALLSTANDARDRIGHT;
        $itemtype = $definition->getAssetClassName();
        $this->assertArrayHasKey($itemtype, AssetTypes::importable());
        $csv = "nom;numéro de série;catégorie;modèle;statut;prix\n{$p}Objet;{$p}SNC;{$name};{$p}M;{$p}Actif;10\n";
        $options = $this->options(true);
        $this->assertSame($itemtype, $this->preview($csv, $options)[0]['itemtype'], 'catégorie du même nom que l\'actif');

        $result = AssetImporter::import($this->parse($csv), $options);
        $this->assertSame([1, 3, []], [$result['created'], $result['dropdowns'], $result['errors']]);
        $asset = $this->item($itemtype, ['serial' => $p . 'SNC']);
        $this->assertSame($p . 'M', $this->item($definition->getAssetModelClassName(), ['id' => $asset->fields['assets_assetmodels_id']])->fields['name']);
        $this->assertSame(10.0, (float) $this->item(Infocom::class, ['itemtype' => $itemtype, 'items_id' => $asset->getID()])->fields['value']);
        $this->assertSame(AssetImporter::ACTION_SAME, $this->preview($csv, $options)[0]['action']);

        $history = $this->item(ConfigHistory::class, ['id' => $result['journal']]);
        $journal = AssetImportJournal::decode((array) json_decode((string) $history->fields['snapshot'], true));
        $this->assertNotNull($journal);
        $this->assertSame(['deleted' => 1, 'modified' => 0, 'gone' => 0, 'denied' => 0], AssetImportJournal::undo($journal));
        $this->assertSame(0, countElementsInTable($itemtype::getTable(), ['serial' => $p . 'SNC']));
    }

    public function testUsersAndGroupsMustBeReadable(): void
    {
        $p = $this->prefix;
        $entity = $this->add(Entity::class, 'Site', ['entities_id' => 0]);
        $user = $this->add(User::class, 'jdupont', ['_useremails' => [-1 => 'jdupont-608@example.com']]);
        (new Profile_User())->add(['users_id' => $user, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 0]);
        $group = $this->add(Group::class, 'Parc', ['entities_id' => 0, 'is_recursive' => 0, 'is_itemgroup' => 1]);
        $this->add(Group::class, 'Tickets', ['entities_id' => 0, 'is_itemgroup' => 0]);
        $csv = "nom;utilisateur;courriel;usager;checkout type;groupe\n"
            . "{$p}1;{$p}jdupont;;;;{$p}Parc\n"
            . "{$p}2;;jdupont-608@example.com;Jean;user;\n"
            . "{$p}3;{$p}partie;;;;{$p}Tickets\n"
            . "{$p}4;;;Salle 1;location;{$p}absent\n"
            . "{$p}5;{$p}partie;;Ancienne collègue;user;\n";
        $rows = $this->preview($csv);
        $this->assertSame([$user, $group], [$rows[0]['input']['users_id'], $rows[0]['input']['groups_id']]);
        $this->assertSame($user, $rows[1]['input']['users_id']);
        $this->assertSame(['user_unknown:' . $p . 'partie'], $rows[2]['notes']);
        $this->assertSame(['group_no_item:' . $p . 'Tickets'], $rows[2]['errors']);
        $this->assertSame(['unknown:group:' . $p . 'absent'], $rows[3]['errors']);
        $this->assertArrayNotHasKey('contact', $rows[3]['input'], 'confié à un lieu : pas un usager');
        $this->assertSame('Ancienne collègue', $rows[4]['input']['contact']);
        AssetImporter::import($this->parse($csv), $this->options());
        $computer = $this->item(Computer::class, ['name' => $p . '1']);
        $this->assertSame($user, (int) $computer->fields['users_id']);
        $this->assertSame(1, countElementsInTable('glpi_groups_items', ['itemtype' => Computer::class, 'items_id' => $computer->getID(), 'groups_id' => $group]));

        // Depuis une autre entité, ni l'utilisateur ni le groupe ne sont consultables.
        $this->restrictSession($entity, ['computer' => ALLSTANDARDRIGHT, 'user' => READ, 'group' => READ]);
        $limited = $this->preview("nom;utilisateur;courriel;groupe\n{$p}6;{$p}jdupont;;\n{$p}7;;jdupont-608@example.com;{$p}Parc\n", $this->options(false, Computer::class, [], $entity));
        $this->assertSame(['user_unknown:' . $p . 'jdupont'], $limited[0]['notes']);
        $this->assertSame(['user_unknown:jdupont-608@example.com'], $limited[1]['notes']);
        $this->assertSame(['unknown:group:' . $p . 'Parc'], $limited[1]['errors']);
        $this->restrictSession($entity, ['computer' => ALLSTANDARDRIGHT]);
        $this->assertSame(['user_unknown:jdupont-608@example.com'], $this->preview("nom;courriel\n{$p}8;jdupont-608@example.com\n", $this->options(false, Computer::class, [], $entity))[0]['notes']);
    }

    public function testNativeRightsAndEntitiesAreEnforced(): void
    {
        $p = $this->prefix;
        $entity = $this->add(Entity::class, 'Site', ['entities_id' => 0]);
        $this->add(Computer::class, 'Racine', ['entities_id' => 0, 'serial' => $p . 'SNR']);
        $this->add(Location::class, 'Lieu racine', ['entities_id' => 0, 'is_recursive' => 0]);
        $csv = "nom;numéro de série;catégorie;lieu;prix\n{$p}A;{$p}SNA;Laptop;;5\n{$p}B;;Screen;;\n{$p}C;;Laptop;{$p}Lieu racine;\n";
        $this->restrictSession($entity, ['computer' => READ | CREATE]);
        $this->assertSame([Computer::class], array_keys(AssetTypes::importable()));
        $this->assertTrue(AssetImporter::canImport());
        $options = $this->options(true, '', [], $entity);
        $rows = $this->preview($csv, $options);
        $this->assertSame(['purchase_ignored'], array_values(array_diff($rows[0]['notes'], ['category_empty:Laptop'])));
        $this->assertSame(['type_unknown:Screen'], $rows[1]['errors']);
        $this->assertSame(['unknown:location:' . $p . 'Lieu racine'], $rows[2]['errors'], 'lieu d\'une autre entité, et aucun droit d\'en créer');
        $this->assertSame(0, AssetImporter::import($this->parse($csv), $this->options(false, Computer::class, [], 0))['created'], 'entité hors session');
        $result = AssetImporter::import($this->parse($csv), $options);
        $this->assertSame(1, $result['created']);
        $this->assertSame($entity, (int) $this->item(Computer::class, ['serial' => $p . 'SNA'])->fields['entities_id']);

        // Un matériel que la personne ne peut pas lire est reconnu, sans être nommé.
        $this->restrictSession($entity, ['computer' => CREATE]);
        $same = $this->preview($csv, $options)[0];
        $this->assertSame([AssetImporter::ACTION_SAME, '', ''], [$same['action'], $same['existing']['name'], $same['existing']['url']]);
        $this->restrictSession($entity, []);
        $this->assertFalse(AssetImporter::canImport());
    }

    public function testStatesAndAmbiguousNamesAreChecked(): void
    {
        $p = $this->prefix;
        $this->add(State::class, 'Caché', ['entities_id' => 0, 'is_visible_computer' => 0]);
        foreach (['A', 'B'] as $parent) {
            $id = $this->add(Location::class, $parent, ['entities_id' => 0]);
            $this->add(Location::class, 'Salle', ['entities_id' => 0, 'locations_id' => $id]);
        }
        $rows = $this->preview("nom;statut;lieu\n{$p}1;{$p}Caché;\n{$p}2;;{$p}Salle\n{$p}3;;{$p}B > {$p}Salle\n{$p}4;;{$p}C > {$p}Salle\n", $this->options(true));
        $this->assertSame(['state_hidden:' . $p . 'Caché'], $rows[0]['errors']);
        $this->assertSame(['ambiguous:location:' . $p . 'Salle'], $rows[1]['errors']);
        $this->assertSame([], $rows[2]['errors']);
        $this->assertSame(['unknown:location:' . $p . 'C > ' . $p . 'Salle'], $rows[3]['errors'], 'une arborescence n\'est pas créée par cet import');
    }

    public function testFingerprintChangesWithTheResultAndTheChoices(): void
    {
        $csv = "nom;lieu\n{$this->prefix}1;{$this->prefix}Lieu\n";
        $options = $this->options(true);
        $print = AssetImporter::fingerprint($this->preview($csv, $options), $options);
        $this->assertSame($print, AssetImporter::fingerprint($this->preview($csv, $options), $options));
        $csvTyped = "nom;catégorie\n{$this->prefix}2;Laptop\n";
        $confirmed = $this->options(true, '', ['Laptop' => Computer::class]);
        $this->assertSame(
            AssetImporter::fingerprint($this->preview($csvTyped, $options), $options),
            AssetImporter::fingerprint($this->preview($csvTyped, $confirmed), $confirmed),
            'type proposé puis confirmé tel quel à l\'écran'
        );
        $other = $this->options(true, Phone::class);
        $this->assertNotSame($print, AssetImporter::fingerprint($this->preview($csv, $other), $other));
        $this->add(Location::class, 'Lieu', ['entities_id' => 0]);
        $this->assertNotSame($print, AssetImporter::fingerprint($this->preview($csv, $options), $options));
    }

    public function testImportIsUndoneFromTheHistory(): void
    {
        $p = $this->prefix;
        $lines = implode('', array_map(static fn (int $i): string => "{$p}{$i};{$p}SN{$i}\n", range(1, 5)));
        $result = AssetImporter::import($this->parse("nom;numéro de série\n" . $lines), $this->options());
        $this->assertSame(5, $result['created']);
        $journal = AssetImportJournal::decode((array) json_decode((string) $this->item(ConfigHistory::class, ['id' => $result['journal']])->fields['snapshot'], true));
        $this->assertNotNull($journal);
        $ids = array_keys($journal[Computer::class]);
        (new Computer())->update(['id' => $ids[0], 'comment' => 'retouché']);
        (new Computer())->delete(['id' => $ids[1]], true);
        $ticket = new \Ticket();
        $ticketId = (int) $ticket->add(['name' => $p . 'ticket', 'content' => 'x', 'entities_id' => 0]);
        (new \Item_Ticket())->add(['tickets_id' => $ticketId, 'itemtype' => Computer::class, 'items_id' => $ids[2]]);

        $status = AssetImportJournal::status($journal);
        $this->assertSame(['modified', 'gone', 'modified', 'present', 'present'], array_column($status, 'state'));
        $this->assertSame([false, false, false, true, true], array_column($status, 'can_undo'));
        $this->assertSame($p . '4', $status[3]['name']);
        $status[3]['name'] = '<b>';
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/asset_import_undo.html.twig', [
            'action' => '/x', 'history_url' => '/h', 'item_id' => 1, 'date' => '2026-01-02 03:04:05', 'assets' => $status, 'can_undo' => true,
        ]);
        $this->assertStringContainsString('name="undo_asset_import"', $html);
        $this->assertStringNotContainsString('<b>', $html);

        // Sans le droit, rien n'est supprimé et les noms ne sont pas montrés.
        $full = $_SESSION;
        $this->restrictSession(0, []);
        $this->assertSame([''], array_values(array_unique(array_column(AssetImportJournal::status($journal), 'name'))));
        $this->assertSame(['deleted' => 0, 'modified' => 2, 'gone' => 1, 'denied' => 2], AssetImportJournal::undo($journal));
        $_SESSION = $full;
        $this->assertSame(['deleted' => 2, 'modified' => 2, 'gone' => 1, 'denied' => 0], AssetImportJournal::undo($journal));
        $this->assertSame(2, countElementsInTable(Computer::getTable(), ['name' => ['LIKE', $p . '%']]));
        $ticket->delete(['id' => $ticketId], true);

        $this->assertNull(AssetImportJournal::decode(['fields' => []]));
        $unknown = AssetImportJournal::decode(['format' => 'configurationglpiauto-asset-import', 'assets' => ['User' => [2 => 'x'], 'Computer' => 'x']]);
        $this->assertSame(['User' => [2 => 'x']], $unknown);
        $this->assertSame(['deleted' => 0, 'modified' => 0, 'gone' => 1, 'denied' => 0], AssetImportJournal::undo($unknown), 'un type hors du parc n\'est jamais supprimé');
    }

    public function testAFailedImportLeavesNothing(): void
    {
        $name = $this->prefix . 'annulé';
        try {
            ImportTransaction::run(function () use ($name): never {
                (new Manufacturer())->add(['name' => $name]);
                throw new RuntimeException('panne');
            });
        } catch (RuntimeException $e) {
            $this->assertSame('panne', $e->getMessage());
        }
        $this->assertSame(0, countElementsInTable(Manufacturer::getTable(), ['name' => $name]));
    }

    public function testPreviewOfAThousandLinesDoesNotQueryPerLine(): void
    {
        global $DB;

        $csv = "nom;numéro de série;fabricant;modèle;lieu;utilisateur\n";
        foreach (range(1, 1000) as $i) {
            $csv .= "{$this->prefix}{$i};{$this->prefix}SN{$i};F{$i};M{$i};L{$i};u{$i}\n";
        }
        $rows = $this->parse($csv);
        $options = $this->options(true);
        AssetImporter::preview(array_slice($rows, 0, 1), $options);
        $count = static fn (): int => (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
        $before = $count();
        $this->assertCount(1000, AssetImporter::preview($rows, $options));
        $this->assertLessThan(100, $count() - $before);
    }

    public function testReadCheckToleratesOnlyTheMissingConfirmation(): void
    {
        $id = $this->add(Group::class, 'Lisible', ['entities_id' => 0]);
        $group = new Group();
        $group->getFromDB($id);
        $this->assertTrue(ReAuth::canRead($group, $id));
        $this->restrictSession(0, []);
        $this->assertFalse(ReAuth::canRead($group, $id));
    }

    public function testRefusedRowsKeepTheirCellsAndTheReason(): void
    {
        $lines = CsvForm::refusedRows(['nom'], [
            ['values' => ['a'], 'errors' => [], 'messages' => []],
            ['values' => ['b'], 'errors' => ['x', 'y'], 'messages' => ['Un.', 'Deux.']],
        ]);
        $this->assertCount(2, $lines);
        $this->assertCount(2, $lines[0]);
        $this->assertSame(['b', 'Un. Deux.'], $lines[1]);
    }

    public function testEveryCodeHasAReadableMessage(): void
    {
        foreach (['type_missing', 'type_unknown:x', 'unknown:model:x', 'unknown:group:x', 'ambiguous:location:x', 'group_no_item:x', 'state_hidden:x',
            'category_empty:x', 'user_unknown:x', 'purchase_ignored', 'identity_missing', 'too_long:name', 'purchase_date_invalid:x',
            'purchase_cost_invalid:x', 'warranty_invalid:x', 'duplicate_in_file:3'] as $code) {
            $this->assertNotSame($code, AssetImportLabels::message($code));
        }
        $this->assertSame('inconnu', AssetImportLabels::message('inconnu'));
        $this->assertSame(array_keys(AssetTableParser::COLUMNS), array_keys(AssetImportLabels::fields()));
        $rows = AssetImportLabels::withMessages([['errors' => ['type_missing'], 'notes' => ['purchase_ignored']]]);
        $this->assertCount(1, $rows[0]['messages']);
        $this->assertCount(1, $rows[0]['remarks']);
        $this->assertNotSame('', AssetImportLabels::field('category'));
        $this->assertSame('inconnu', AssetImportLabels::field('inconnu'));
    }
}
