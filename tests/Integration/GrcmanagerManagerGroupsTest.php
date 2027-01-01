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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\GrcmanagerCisoGroupBuilder;
use GlpiPlugin\Configurationglpiauto\GrcmanagerManagerGroups;
use GlpiPlugin\Configurationglpiauto\Tests\Integration\Fake\GrcManagerGroups;
use GlpiPlugin\Configurationglpiauto\Tests\Integration\Fake\GrcManagerGroupsNextContract;
use PHPUnit\Framework\TestCase;

/**
 * Issue #687 : groupes des responsables de GRC Manager. La CI n'installe pas GRC Manager : une doublure
 * de son contrat public en tient lieu.
 */
final class GrcmanagerManagerGroupsTest extends TestCase
{
    use ThirdPartyPluginStub;

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        $this->session = $_SESSION;
        GrcManagerGroups::reset();
        GrcmanagerManagerGroups::$contractClass = GrcManagerGroups::class;
        $_SESSION['glpiactiveprofile'][Config::$rightname] = READ | UPDATE;
    }

    protected function tearDown(): void
    {
        GrcmanagerManagerGroups::$contractClass = null;
        $this->removeThirdPartyStubs();
        $_SESSION = $this->session;
    }

    /** @return array<string, mixed> */
    private function view(): array
    {
        $view = GrcmanagerManagerGroups::viewData();
        $this->assertNotNull($view);

        return $view;
    }

    /** @return array<string, array<string, mixed>> place => ligne */
    private function rows(): array
    {
        return array_column($this->view()['roles'], null, 'slot');
    }

    /** @param array<string, mixed>|null $view */
    private function html(?array $view = null, bool $canUpdate = true): string
    {
        return TemplateRenderer::getInstance()->render('@configurationglpiauto/wizard_manager_groups.html.twig', [
            'manager_groups' => $view ?? $this->view(), 'can_update' => $canUpdate,
        ]);
    }

    private function ciso(bool $enabled): int
    {
        $config = new Config();
        $config->fields = ['grcmanager_ciso_group_enabled' => $enabled ? 1 : 0] + Config::getDefaults();

        return (new GrcmanagerCisoGroupBuilder())->build($config);
    }

    public function testTheCapabilityReadByGrcManagerIsStable(): void
    {
        $this->assertSame(1, GrcmanagerManagerGroups::MANAGER_GROUPS_CONTRACT);
        $this->activatePluginStub('grcmanager');
        $this->assertStringEndsWith(
            '/plugins/configurationglpiauto/front/wizard.php?step=14#cga-manager-groups',
            GrcmanagerManagerGroups::managerGroupsUrl()
        );
        $_SESSION['glpiactiveprofile'][Config::$rightname] = READ;
        $this->assertSame('', GrcmanagerManagerGroups::managerGroupsUrl(), 'Sans droit de créer, pas de lien.');
    }

    public function testNothingChangesWithoutACompatibleGrcManager(): void
    {
        if (!GrcmanagerCisoGroupBuilder::isGrcmanagerActive()) {
            $this->assertNothingIsOffered('GRC Manager absent ou inactif.');
        }
        $this->activatePluginStub('grcmanager');
        GrcmanagerManagerGroups::$contractClass = 'GlpiPlugin\\Grcmanager\\ClasseAbsente687';
        $this->assertNothingIsOffered('GRC Manager plus ancien.');
        GrcmanagerManagerGroups::$contractClass = self::class;
        $this->assertNothingIsOffered('Classe sans contrat.');
        GrcmanagerManagerGroups::$contractClass = GrcManagerGroupsNextContract::class;
        $this->assertNothingIsOffered('Autre version du contrat.');
    }

    private function assertNothingIsOffered(string $case): void
    {
        $this->assertFalse(GrcmanagerManagerGroups::isAvailable(), $case);
        $this->assertNull(GrcmanagerManagerGroups::viewData(), $case);
        $this->assertSame('', GrcmanagerManagerGroups::managerGroupsUrl(), $case);
        $this->assertFalse(GrcmanagerManagerGroups::isCisoMissing(), $case);
        $this->assertFalse(GrcmanagerManagerGroups::createCiso(), $case);
        $posted = ['role:ciso' => ['checked' => '1', 'name' => 'RSSI']];
        $this->assertSame(0, GrcmanagerManagerGroups::createFromForm($posted), $case);
        GrcmanagerManagerGroups::checkReAuthentication();
        $this->assertSame(0, GrcManagerGroups::$passwordChecks, $case);
        $this->assertSame([], GrcManagerGroups::$groups, $case);
    }

    public function testTheListComesFromGrcManagerAndNothingIsCreatedByShowingIt(): void
    {
        $this->activatePluginStub('grcmanager');
        GrcManagerGroups::$covered = ['standard:iso9001'];
        $view = $this->view();
        $this->assertSame(array_keys(GrcManagerGroups::$names), array_column($view['roles'], 'slot'));
        $this->assertSame([true, true, false], array_column($view['roles'], 'checked'), 'Rôle couvert : décoché.');
        $this->assertSame([2, 3, true], [$view['pending'], $view['missing'], $view['ciso_missing']]);
        $html = $this->html($view);
        $this->assertSame(3, substr_count($html, 'class="form-check-input cga-manager-group-check"'));
        $this->assertSame(2, preg_match_all('/cga-manager-group-check"[^>]* checked/', $html));
        $this->assertStringContainsString('value="Qualité fictive"', $html);
        $this->assertSame(
            substr_count($html, '<input ') + 1,
            substr_count($html, 'form="cga-manager-groups-form"'),
            'Aucun champ ne part avec « Terminer ».'
        );
        $this->assertSame([], GrcManagerGroups::$groups);
    }

    public function testOnlyTheCheckedRolesAreCreatedAndASecondSendingChangesNothing(): void
    {
        $this->activatePluginStub('grcmanager');
        $posted = [
            'role:ciso'        => ['checked' => '1', 'name' => 'RSSI', 'accepted' => '0'],
            'role:dpo'         => ['name' => 'Nom gardé', 'accepted' => '0'],
            'standard:iso9001' => ['checked' => '1', 'name' => 'Équipe qualité', 'accepted' => '0'],
            'standard:inconnu' => ['checked' => '1', 'name' => 'Place forgée'],
            'role:faux'        => 'texte',
        ];
        $this->assertTrue(GrcmanagerManagerGroups::hasSelection($posted));
        $this->assertSame(2, GrcmanagerManagerGroups::createFromForm($posted));
        $this->assertSame(['RSSI', 'Équipe qualité'], array_values(GrcManagerGroups::$groups));

        $view = $this->view();
        $this->assertCount(2, $view['notices']);
        $this->assertSame([true, true], array_column($view['notices'], 'ok'));
        $rows = array_column($view['roles'], null, 'slot');
        $this->assertTrue($rows['role:ciso']['filled']);
        $this->assertTrue($rows['role:ciso']['is_empty'], 'Groupe neuf : avertir qu\'il est vide.');
        $this->assertSame('Nom gardé', $rows['role:dpo']['name']);
        $this->assertFalse($rows['role:dpo']['checked']);
        $html = $this->html($view);
        $this->assertStringContainsString('id="cga-manager-groups-empty"', $html);
        $this->assertStringContainsString('href="/front/group.form.php?id=900000"', $html);
        $this->assertSame([], $this->view()['notices'], 'Le résultat ne se montre qu\'une fois.');

        $this->assertSame(0, GrcmanagerManagerGroups::createFromForm($posted));
        $this->assertCount(2, GrcManagerGroups::$groups);
        $this->assertSame([false, false], array_column($this->view()['notices'], 'ok'));
    }

    public function testAGroupWithTheSameNameIsOfferedNeverDuplicated(): void
    {
        $this->activatePluginStub('grcmanager');
        GrcManagerGroups::$groups = [42 => 'RSSI', 43 => 'Support', 44 => 'Direction'];
        GrcManagerGroups::$hidden = [44];
        $this->assertSame(42, $this->rows()['role:ciso']['existing_id']);
        $this->assertStringContainsString('[accepted]" value="42"', $this->html());

        GrcmanagerManagerGroups::createFromForm([
            'role:ciso'        => ['checked' => '1', 'name' => 'RSSI', 'accepted' => '42'],
            'role:dpo'         => ['checked' => '1', 'name' => 'Support', 'accepted' => '0'],
            'standard:iso9001' => ['checked' => '1', 'name' => 'Direction', 'accepted' => '0'],
        ]);
        $this->assertSame(['role:ciso' => 42], GrcManagerGroups::$chosen);
        $this->assertCount(3, GrcManagerGroups::$groups);
        $view = $this->view();
        $this->assertSame([true, false, false], array_column($view['notices'], 'ok'));
        $rows = array_column($view['roles'], null, 'slot');
        $this->assertSame(['Support', 43], [$rows['role:dpo']['name'], $rows['role:dpo']['existing_id']]);
        $this->assertSame(0, $rows['standard:iso9001']['existing_id'], 'Groupe illisible : jamais proposé.');

        // La personne valide la reprise proposée.
        GrcmanagerManagerGroups::createFromForm([
            'role:dpo' => ['checked' => '1', 'name' => 'Support', 'accepted' => '43'],
        ]);
        $this->assertSame(43, GrcManagerGroups::$chosen['role:dpo']);
    }

    public function testRefusalsAreExplained(): void
    {
        $this->activatePluginStub('grcmanager');
        $this->assertFalse(GrcmanagerManagerGroups::hasSelection(['role:ciso' => ['name' => 'RSSI'], 'x' => 'y']));
        $this->assertSame(0, GrcmanagerManagerGroups::createFromForm([]));
        $this->assertCount(1, $this->view()['notices']);

        GrcmanagerManagerGroups::createFromForm([
            'role:ciso' => ['checked' => '1', 'name' => ['tableau']],
        ]);
        $view = $this->view();
        $this->assertFalse($view['notices'][0]['ok']);
        $this->assertSame('', array_column($view['roles'], null, 'slot')['role:ciso']['name']);

        GrcManagerGroups::$canCreate = false;
        $this->assertSame(0, GrcmanagerManagerGroups::createFromForm([
            'role:ciso' => ['checked' => '1', 'name' => 'RSSI'],
        ]));
        $this->assertSame([], GrcManagerGroups::$groups);
        $html = $this->html();
        $this->assertStringNotContainsString('<input', $html, 'Sans droit : liste lue, aucun champ.');
        $this->assertStringNotContainsString('name="create_manager_groups"', $html);
        $this->assertStringContainsString('ti-lock', $html);
        GrcManagerGroups::$canCreate = true;
        $this->assertStringNotContainsString('name="create_manager_groups"', $this->html(null, false));
    }

    public function testAChosenGroupThatCannotBeReadIsNotNamed(): void
    {
        $this->activatePluginStub('grcmanager');
        GrcManagerGroups::$groups = [44 => 'Direction'];
        GrcManagerGroups::$hidden = [44];
        GrcManagerGroups::$chosen = ['role:ciso' => 44];
        $row = $this->rows()['role:ciso'];
        $this->assertSame(['', '', false], [$row['group_name'], $row['members_url'], $row['is_empty']]);
    }

    public function testNamesAreEscaped(): void
    {
        $this->activatePluginStub('grcmanager');
        GrcmanagerManagerGroups::createFromForm([
            'role:ciso' => ['name' => '"><svg onload=alert(1)>'],
        ]);
        $this->assertStringNotContainsString('<svg', $this->html());
    }

    public function testTheCisoOptionOfABlueprintGoesThroughGrcManager(): void
    {
        $this->activatePluginStub('grcmanager');
        $this->assertSame(0, $this->ciso(false));
        $this->assertTrue(GrcmanagerManagerGroups::isCisoMissing());
        GrcManagerGroups::$groups = [42 => 'RSSI'];
        $this->assertSame(1, $this->ciso(true));
        $this->assertSame(['role:ciso' => 42], GrcManagerGroups::$chosen, 'Seul le RSSI, groupe existant repris.');
        $this->assertFalse(GrcmanagerManagerGroups::isCisoMissing());
        $this->assertSame(0, $this->ciso(true), 'Déjà choisi.');
        GrcmanagerManagerGroups::checkReAuthentication();
        $this->assertSame(1, GrcManagerGroups::$passwordChecks);
    }
}
