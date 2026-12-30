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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\Audit;

use Computer;
use Entity;
use GLPIKey;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditHistory;
use GlpiPlugin\Configurationglpiauto\Audit\AuditReportCron;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\ConfigSource;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomCheck;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomCheckRules;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\CustomChecks;
use GlpiPlugin\Configurationglpiauto\Audit\Custom\SearchSource;
use GlpiPlugin\Configurationglpiauto\Audit\Framework\ReferenceReport;
use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\NotificationTargetConfig;
use PHPUnit\Framework\TestCase;
use SavedSearch;
use Session;

/**
 * Issue #614 : contrôles personnalisés dans un vrai GLPI, avec les droits de la personne connectée
 * puis sans personne (tâche planifiée). Les données créées sont supprimées à la fin.
 */
final class CustomChecksTest extends TestCase
{
    private const NAME = 'cga614-poste';

    /** @var array<string, mixed> */
    private array $session = [];

    private mixed $stored = null;

    private int $childEntity = 0;

    /** @var list<int> */
    private array $computers = [];

    /** @var list<int> */
    private array $searches = [];

    protected function setUp(): void
    {
        $this->session = $_SESSION;
        $this->stored  = Config::getConfig()->fields[CustomChecks::FIELD] ?? null;
        $this->store([]);

        $this->childEntity = (int) (new Entity())->add(['name' => 'cga614-entite', 'entities_id' => 0]);
        Session::changeActiveEntities('all');
        // Deux postes à la racine, un troisième dans la sous-entité.
        foreach ([0, 0, $this->childEntity] as $i => $entity) {
            $this->computers[] = (int) (new Computer())->add(['name' => self::NAME . $i, 'entities_id' => $entity]);
        }
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        foreach ($this->computers as $id) {
            (new Computer())->delete(['id' => $id], true);
        }
        foreach ($this->searches as $id) {
            (new SavedSearch())->delete(['id' => $id], true);
        }
        (new Entity())->delete(['id' => $this->childEntity], true);
        Session::changeActiveEntities('all');
        $this->store($this->stored);
        global $DB;
        $DB->delete(AuditHistory::TABLE, ['source' => 'test614']);
    }

    private function store(mixed $list): void
    {
        global $DB;

        $DB->update(Config::getTable(), [CustomChecks::FIELD => is_array($list) ? json_encode($list) : $list], ['id' => Config::getConfig()->getID()]);
        CustomChecks::reset();
    }

    /**
     * @param list<array<string, mixed>>|null $criteria
     * @param array<string, mixed>            $values
     */
    private function search(?array $criteria = null, array $values = []): int
    {
        $criteria ??= [['field' => 1, 'searchtype' => 'contains', 'value' => self::NAME]];
        $id = (int) (new SavedSearch())->add($values + [
            'name' => 'cga614-recherche', 'type' => SavedSearch::SEARCH, 'itemtype' => Computer::class, 'is_private' => 0,
            'users_id' => Session::getLoginUserID(), 'entities_id' => 0, 'is_recursive' => 1,
            'url' => '/front/computer.php?' . http_build_query(['is_deleted' => 0, 'criteria' => $criteria]),
        ]);
        $this->assertGreaterThan(0, $id);
        $this->searches[] = $id;

        return $id;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function form(int $searchId, array $values = []): array
    {
        return ['save_custom_check' => 1, 'custom_check' => $values + [
            'name' => 'cga614 postes de test', 'enabled' => 1, 'source' => 'search', 'search_id' => (string) $searchId,
            'operator' => 'max', 'threshold' => '0', 'severity' => 'critical', 'weight' => '3',
            'recommendation' => 'Traiter les postes', 'references' => ['iso' => 'A.5.9', 'cis' => '1.1', 'anssi' => ''],
        ]];
    }

    /** @return array<string, mixed> */
    private function only(): array
    {
        $all = CustomChecks::all();
        $this->assertCount(1, $all);

        return $all[0];
    }

    /** @return array{state: string, reason: string, value: ?int} */
    private function outcome(): array
    {
        CustomChecks::reset();

        return CustomChecks::outcome($this->only()); // @phpstan-ignore argument.type
    }

    /** Se place dans une tâche planifiée : GLPI accorde alors tous les droits de profil. */
    private function enterCron(): void
    {
        $_SESSION['glpicronuserrunning'] = 'cron_test614';
        unset($_SESSION['glpiID']);
        $_SESSION['glpiactiveprofile'] = [];
        $this->assertTrue(Session::isCron());
        $this->assertTrue((bool) Session::haveRight('computer', READ));
    }

    public function testASearchCheckEntersTheAuditLikeADeliveredCheck(): void
    {
        ConfigSettings::save($this->form($this->search()), []);
        $check = $this->only();
        $key   = 'custom_' . $check['id'];
        $this->assertSame(['state' => 'failed', 'reason' => '', 'value' => 3], $this->outcome());

        $findings = array_values(array_filter(AuditService::runAll(), static fn (AuditFinding $f): bool => $f->checkKey === $key));
        $this->assertCount(1, $findings);
        $this->assertSame('critical', $findings[0]->severity);
        $this->assertSame('cga614 postes de test', $findings[0]->title);
        $this->assertSame('Traiter les postes', $findings[0]->recommendation);
        $this->assertStringContainsString('3', $findings[0]->description);

        $evaluation = AuditControlCatalog::evaluate();
        $this->assertSame('critical', $evaluation['statuses'][$key]);
        $this->assertSame(3, AuditControlCatalog::weight($key));
        $this->assertSame('cga614 postes de test', AuditControlCatalog::label($key));
        $this->assertSame(['iso' => ['5.9'], 'cis' => ['1.1'], 'anssi' => []], ReferenceReport::references($key));

        // Seuil relevé : le contrôle est respecté, sans constat.
        ConfigSettings::save($this->form($check['search']['id'], ['id' => $check['id'], 'threshold' => '3']), []);
        $this->assertSame('ok', $this->outcome()['state']);
        $this->assertSame([], (new CustomCheck($this->only()))->analyze()); // @phpstan-ignore argument.type
        $this->assertSame('ok', CustomChecks::view()['rows'][0]['status']);

        // Désactivé, il sort de l'audit ; supprimé, il garde une ligne lisible dans l'historique.
        ConfigSettings::save($this->form($check['search']['id'], ['id' => $check['id'], 'enabled' => 0]), []);
        $this->assertSame([], CustomChecks::checks());
        $this->assertSame([], CustomChecks::view()['rows']);
        ConfigSettings::save(['delete_custom_check' => $check['id']], []);
        $this->assertSame([], CustomChecks::all());
        $this->assertFalse(CustomChecks::delete($check['id']));
        $this->assertNotSame($key, AuditControlCatalog::label($key));
    }

    public function testACustomCheckIsNeverFixed(): void
    {
        ConfigSettings::save($this->form($this->search()), []);
        $this->expectException(\LogicException::class);
        AuditService::fix('custom_' . $this->only()['id']);
    }

    public function testAnUnsafeSourceIsRefused(): void
    {
        $private = $this->search(null, ['is_private' => 1]);
        $url     = $this->search(null, ['type' => SavedSearch::URI]);
        foreach ([0, -1, 999999999, $private, $url] as $id) {
            $this->assertFalse(CustomChecks::save($this->form($id)), 'recherche ' . $id);
        }
        // Une recherche glissée à la main dans le formulaire est ignorée.
        $this->assertFalse(CustomChecks::save($this->form(0, ['search' => ['id' => $private, 'name' => 'x', 'itemtype' => Computer::class]])));
        foreach (['smtp_passwd', 'glpinetwork_registration_key', 'url_base', ''] as $key) {
            $this->assertFalse(CustomChecks::save($this->form(0, ['source' => 'config', 'config' => $key])), 'configuration ' . $key);
        }
        $this->assertFalse(CustomChecks::save([]));
        $this->assertSame([], CustomChecks::all());
        $this->assertArrayNotHasKey($private, SearchSource::choices());
    }

    public function testConfigurationValuesAreNumbersAndNeverSecrets(): void
    {
        $secured = (new GLPIKey())->getConfigs()['core'] ?? [];
        $this->assertSame([], array_intersect(ConfigSource::KEYS, $secured, \Config::$undisclosedFields));
        $this->assertSame([], array_intersect(ConfigSource::KEYS, \Config::$undisclosedFields));
        $this->assertSame(ConfigSource::KEYS, array_keys(ConfigSource::labels()));
        foreach (ConfigSource::KEYS as $key) {
            $this->assertIsInt(ConfigSource::read($key), $key . ' existe dans cette version de GLPI');
        }

        $length = (int) ConfigSource::read('password_min_length');
        $this->assertTrue(CustomChecks::save($this->form(0, ['source' => 'config', 'config' => 'password_min_length', 'operator' => 'min', 'threshold' => (string) ($length + 1)])));
        $this->assertSame(['state' => 'failed', 'reason' => '', 'value' => $length], $this->outcome());
        $this->assertStringContainsString((string) $length, CustomChecks::view()['rows'][0]['value']);
    }

    public function testADeletedChangedOrBrokenSearchIsNotVerifiable(): void
    {
        $id = $this->search();
        ConfigSettings::save($this->form($id), []);
        $check = $this->only();

        // Devenue privée : elle n'est plus utilisée, même par un administrateur.
        (new SavedSearch())->update(['id' => $id, 'is_private' => 1]);
        $this->assertSame('missing', $this->outcome()['reason']);
        (new SavedSearch())->update(['id' => $id, 'is_private' => 0]);
        $this->assertSame('failed', $this->outcome()['state']);

        // Critère disparu (plugin retiré) : GLPI l'ignorerait et compterait tout.
        global $DB;
        $query = http_build_query(['criteria' => [['criteria' => [['field' => 987654, 'searchtype' => 'contains', 'value' => 'x']]]]]);
        $DB->update(SavedSearch::getTable(), ['query' => $query], ['id' => $id]);
        $this->assertSame('broken', $this->outcome()['reason']);
        $DB->update(SavedSearch::getTable(), ['query' => 'criteria=x'], ['id' => $id]);
        $this->assertSame('broken', $this->outcome()['reason']);
        $DB->update(SavedSearch::getTable(), ['itemtype' => 'PluginDisparuObjet'], ['id' => $id]);
        $this->assertSame('missing', $this->outcome()['reason']);

        (new SavedSearch())->delete(['id' => $id], true);
        $this->assertSame(['state' => 'unverifiable', 'reason' => 'missing', 'value' => null], $this->outcome());

        // L'audit continue : contrôle hors de la note, constat « non vérifiable » sans gravité.
        $evaluation = AuditControlCatalog::evaluate();
        $this->assertSame('unverifiable', $evaluation['statuses']['custom_' . $check['id']]);
        $finding = (new CustomCheck($this->only()))->analyze()[0]; // @phpstan-ignore argument.type
        $this->assertTrue($finding->unverifiable);
        $this->assertSame(AuditFinding::SEVERITY_INFO, $finding->severity);
        $this->assertSame([], CustomChecks::view()['rows'][0]['links']);
        $this->assertSame(0, CustomChecks::settingsView($check['id'])['edited']['search']['id']);
    }

    public function testThePersonOnlySeesWhatTheirRightsAllow(): void
    {
        $id = $this->search();
        ConfigSettings::save($this->form($id), []);
        $key = 'custom_' . $this->only()['id'];
        AuditHistory::record(50, [$key => 'critical', 'cron_health' => 'ok'], 'test614');
        $this->assertArrayHasKey($key, AuditHistory::list(1)[0]['statuses']);

        // Racine seule : deux postes visibles suffisent à dépasser le seuil ; sinon, pas de conclusion.
        Session::changeActiveEntities(0, false);
        $this->assertSame(['state' => 'failed', 'reason' => '', 'value' => 2], $this->outcome());
        $check = $this->only();
        ConfigSettings::save($this->form($id, ['id' => $check['id'], 'threshold' => '2']), []);
        $this->assertSame(['state' => 'unverifiable', 'reason' => 'partial', 'value' => null], $this->outcome());
        $this->assertTrue(CustomChecks::limitedByRights());

        // Un audit limité ne remplace pas la photo du jour.
        $today = AuditHistory::list(1)[0]['id'];
        $this->assertSame($today, AuditHistory::record(99, [], 'test614', null, true));
        $this->assertSame(50, AuditHistory::list(1)[0]['score']);

        // Sans droit sur les ordinateurs, puis sans droit sur les recherches publiques : ni nombre, ni
        // nom de la recherche, ni état enregistré par quelqu'un d'autre.
        Session::changeActiveEntities('all');
        foreach ([Computer::$rightname, SavedSearch::$rightname] as $right) {
            $rights = $_SESSION['glpiactiveprofile'];
            $_SESSION['glpiactiveprofile'][$right] = 0;
            // Consultation seule de l'audit : le droit de modifier la configuration ouvre toutes les recherches.
            $_SESSION['glpiactiveprofile']['config'] = READ;
            $this->assertSame(['state' => 'unverifiable', 'reason' => 'rights', 'value' => null], $this->outcome(), $right);
            $this->assertSame([$key], CustomChecks::hiddenKeys());
            $this->assertArrayNotHasKey($key, AuditHistory::list(1)[0]['statuses']);
            $this->assertArrayNotHasKey($id, SearchSource::choices());
            $this->assertFalse(CustomChecks::save($this->form($id)));
            $settings = CustomChecks::settingsView('');
            $this->assertStringNotContainsString('cga614-recherche', $settings['list'][0]['source_label']);
            $this->assertSame([], CustomChecks::view()['rows'][0]['links']);
            $_SESSION['glpiactiveprofile'] = $rights;
        }
        CustomChecks::reset();
        $this->assertFalse(CustomChecks::limitedByRights());
    }

    public function testAScheduledTaskGivesTheStateButNeverTheNumber(): void
    {
        ConfigSettings::save($this->form($this->search()), []);
        $check = $this->only();
        // Session d'une personne limitée à une entité vide de postes : la tâche ne doit pas en dépendre.
        $_SESSION['glpiactiveentities'] = [];
        $this->enterCron();
        $before = $_SESSION;

        $this->assertSame(['state' => 'failed', 'reason' => '', 'value' => null], $this->outcome());
        $this->assertSame($before, $_SESSION, 'la session est remise telle quelle');
        $this->assertFalse(Session::isRightChecksDisabled());

        // Toutes les entités sont comptées : trois postes, ni plus ni moins.
        foreach ([['2', 'failed'], ['3', 'ok']] as [$threshold, $state]) {
            $this->store([['threshold' => $threshold] + $check]);
            $this->assertSame($state, $this->outcome()['state'], 'seuil ' . $threshold);
        }
        $this->store([$check]);

        $finding = (new CustomCheck($this->only()))->analyze()[0]; // @phpstan-ignore argument.type
        $this->assertStringNotContainsString('3', $finding->title . $finding->description . $finding->recommendation);

        // Rapport par e-mail : titre et état, sans nombre ni nom d'élément.
        $target = new NotificationTargetConfig(0, AuditReportCron::EVENT, Config::getConfig());
        $target->addDataForTemplate(AuditReportCron::EVENT, ['check_keys' => ['custom_' . $check['id']]]);
        /** @var list<array<string, string>> $problems */
        $problems = $target->data['problems'];
        $mine = array_values(array_filter($problems, static fn (array $p): bool => $p['##problem.title##'] === $check['name']));
        $this->assertCount(1, $mine);
        $this->assertSame('ISO A.5.9, CIS 1.1', $mine[0]['##problem.references##']);
        $this->assertStringNotContainsString(self::NAME, (string) json_encode($problems));
    }

    public function testAScheduledTaskRefusesPrivateAndPersonalSearches(): void
    {
        $id = $this->search([['field' => 70, 'searchtype' => 'equals', 'value' => 'myself']]);
        ConfigSettings::save($this->form($id), []);
        $this->assertSame('ok', $this->outcome()['state'], 'avec une personne connectée, la recherche a un sens');
        $this->enterCron();
        $this->assertSame('personal', $this->outcome()['reason']);

        // Tous les droits sont accordés, y compris sur les recherches privées : elles restent refusées.
        global $DB;
        $DB->update(SavedSearch::getTable(), ['is_private' => 1], ['id' => $id]);
        $this->assertTrue((new SavedSearch())->can($id, READ));
        $this->assertSame('missing', $this->outcome()['reason']);
    }

    public function testTheConsoleHasNoPersonAndGivesNoNumberEither(): void
    {
        ConfigSettings::save($this->form($this->search()), []);
        $_SESSION = [];
        $this->assertTrue(SearchSource::isSystem());
        $this->assertSame(['state' => 'failed', 'reason' => '', 'value' => null], $this->outcome());
        $this->assertSame([], $_SESSION);
    }

    public function testABlueprintFindsTheSearchByNameOnAnotherInstance(): void
    {
        $id = $this->search();
        ConfigSettings::save($this->form($id), []);
        $blueprint = BlueprintSerializer::export(Config::getConfig()->fields, 'cga614', '1.0.0');
        $this->store([]);

        $config = Config::getConfig();
        $config->update(['id' => $config->getID()] + BlueprintSerializer::fieldsToRestore($blueprint, Config::getDefaults(), [CustomChecks::FIELD]));
        $this->assertSame(0, $this->only()['search']['id']);
        $this->assertSame(3, $this->outcome()['value']);

        // Deux recherches du même nom : le plugin ne choisit pas à la place de l'administrateur.
        $this->search();
        $this->assertSame('missing', $this->outcome()['reason']);

        // Contrôle piégé dans un Blueprint : écarté.
        $blueprint['config'][CustomChecks::FIELD] = [['name' => 'x', 'source' => 'config', 'config' => 'smtp_passwd', 'threshold' => 1, 'enabled' => true]];
        $config->update(['id' => $config->getID()] + BlueprintSerializer::fieldsToRestore($blueprint, Config::getDefaults(), [CustomChecks::FIELD]));
        $this->assertSame([], CustomChecks::all());
    }

    public function testTheSettingsScreenListsAndEditsTheChecks(): void
    {
        $id = $this->search();
        ConfigSettings::save($this->form($id), []);
        $check = $this->only();
        $_GET['custom_check'] = $check['id'];
        $html = TemplateRenderer::getInstance()->render('@configurationglpiauto/config.html.twig', ConfigSettings::view(ConfigSettings::TAB_AUDIT));
        unset($_GET['custom_check']);

        $this->assertStringContainsString('id="cga-custom-checks"', $html);
        $this->assertStringContainsString('data-check="' . $check['id'] . '"', $html);
        $this->assertMatchesRegularExpression('/<option value="' . $id . '" selected/', $html);
        foreach (['smtp_passwd', 'proxy_passwd', 'registration_key', 'refresh_token'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertTrue(ConfigSettings::isSettingsPost(['save_custom_check' => 1]));
        $this->assertTrue(ConfigSettings::isSettingsPost(['delete_custom_check' => 'x']));
        $this->assertNull(ConfigSettings::view(ConfigSettings::TAB_GENERAL)['custom_checks']);
        $this->assertLessThanOrEqual(7, count(ConfigSettings::tabs()));

        $audit = TemplateRenderer::getInstance()->render('@configurationglpiauto/audit/_custom_checks.html.twig', ['custom_checks' => CustomChecks::view()]);
        $this->assertMatchesRegularExpression('/data-control="custom_' . $check['id'] . '" data-status="critical"/', $audit);
        $this->assertStringContainsString('action=load&amp;id=' . $id, $audit);
    }

    public function testNoMoreThanTheMaximumNumberOfChecks(): void
    {
        $id = $this->search();
        ConfigSettings::save($this->form($id), []);
        $check = $this->only();
        $this->store(array_map(static fn (int $i): array => ['id' => sprintf('%08x', $i)] + $check, range(1, CustomCheckRules::MAX_CHECKS)));
        $this->assertFalse(CustomChecks::save($this->form($id)));
        $this->assertTrue(CustomChecks::save($this->form($id, ['id' => '00000001', 'name' => 'cga614 renommé'])));
        $this->assertSame('cga614 renommé', CustomChecks::label('custom_00000001'));
    }
}
