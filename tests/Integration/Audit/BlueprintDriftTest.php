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

use Calendar;
use CalendarSegment;
use GlpiPlugin\Configurationglpiauto\Audit\BlueprintDrift;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\BlueprintDriftCheck;
use GlpiPlugin\Configurationglpiauto\CalendarBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\Lookup;
use GlpiPlugin\Configurationglpiauto\SlaBuilder;
use GlpiPlugin\Configurationglpiauto\StateBuilder;
use PHPUnit\Framework\TestCase;
use Rule;
use RuleAction;
use RuleTicket;
use SLA;
use SLM;
use State;

/**
 * Issue #468 : calendrier modifié à la main après application du Blueprint. Les SLA, catégories et
 * statuts sont désactivés ici : l'instance de test est partagée, le SLM « SLA standard » n'est pas
 * touché.
 */
final class BlueprintDriftTest extends TestCase
{
    private const CALENDAR_NAME = 'PHPUnit: drift calendar';

    private const RULE_NAME = 'SLA standard : PHPUnit drift rule';

    protected function tearDown(): void
    {
        $calendar = new Calendar();
        if ($calendar->getFromDBByCrit(['name' => self::CALENDAR_NAME])) {
            $calendar->delete(['id' => $calendar->getID()], true);
        }
        $rule = new RuleTicket();
        if ($rule->getFromDBByCrit(['name' => self::RULE_NAME])) {
            $rule->delete(['id' => $rule->getID()], true);
        }
    }

    private function buildConfig(): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'calendar_enabled'             => 1,
            'calendar_name'                => self::CALENDAR_NAME,
            'calendar_days'                => json_encode([1, 2]),
            'calendar_begin'               => '08:00',
            'calendar_end'                 => '18:00',
            'calendar_lunch_break_enabled' => 0,
            'sla_enabled'                  => 0,
            'category_enabled'             => 0,
            'state_enabled'                => 0,
        ]);

        return $config;
    }

    public function testMissingCalendarIsReportedAsRemoved(): void
    {
        $drift = BlueprintDrift::detect($this->buildConfig());

        $this->assertCount(1, $drift);
        $this->assertSame(BlueprintDrift::REMOVED, $drift[0]['change']);
        $this->assertSame(self::CALENDAR_NAME, $drift[0]['item']);
    }

    public function testHandEditedCalendarIsDetectedWithoutChangingAnything(): void
    {
        $config = $this->buildConfig();
        $calendarId = (int) (new CalendarBuilder())->build($config);
        $this->assertSame([], BlueprintDrift::detect($config));

        $segment = new CalendarSegment();
        $this->assertTrue($segment->getFromDBByCrit(['calendars_id' => $calendarId, 'day' => 1]));
        $segment->update(['id' => $segment->getID(), 'end' => '17:00:00']);
        $this->assertTrue($segment->getFromDBByCrit(['calendars_id' => $calendarId, 'day' => 2]));
        $segment->delete(['id' => $segment->getID()], true);
        (new CalendarSegment())->add(['calendars_id' => $calendarId, 'day' => 6, 'begin' => '09:00:00', 'end' => '12:00:00']);
        $before = countElementsInTable(CalendarSegment::getTable(), ['calendars_id' => $calendarId]);

        $changes = array_column(BlueprintDrift::detect($config), 'change');

        $this->assertSame([BlueprintDrift::MODIFIED, BlueprintDrift::REMOVED, BlueprintDrift::ADDED], $changes);
        $this->assertSame($before, countElementsInTable(CalendarSegment::getTable(), ['calendars_id' => $calendarId]));
    }

    public function testUnwatchedFamilyIsNotCompared(): void
    {
        $config = $this->buildConfig();
        $config->fields['audit_drift_objects'] = json_encode(['sla', 'rules']);

        $this->assertSame(['sla', 'rules'], $config->getDriftObjects());
        $this->assertSame([], BlueprintDrift::detect($config));

        $config->fields['audit_drift_objects'] = '';
        $this->assertSame(BlueprintDrift::OBJECTS, $config->getDriftObjects());
    }

    public function testDisabledSlaRuleIsReported(): void
    {
        $rule = new RuleTicket();
        $ruleId = (int) $rule->add([
            'name'         => self::RULE_NAME,
            'sub_type'     => RuleTicket::class,
            'match'        => Rule::AND_MATCHING,
            'condition'    => RuleTicket::ONADD,
            'is_active'    => 0,
            'is_recursive' => 1,
        ]);
        (new RuleAction())->add(['rules_id' => $ruleId, 'action_type' => 'assign', 'field' => 'slas_id_ttr', 'value' => 999999999]);
        $config = $this->buildConfig();
        $config->fields['sla_enabled'] = 1;
        $config->fields['audit_drift_objects'] = json_encode(['rules']);

        $mine = array_values(array_filter(BlueprintDrift::detect($config), static fn (array $item): bool => $item['item'] === self::RULE_NAME));

        $this->assertCount(2, $mine);
        $this->assertSame(['rules', 'rules'], array_column($mine, 'key'));
        $this->assertSame([false, false], array_column($mine, 'reapply'));
        $this->assertNotEmpty($mine[0]['link']);
        $this->assertTrue($rule->getFromDB($ruleId));
        $this->assertSame(0, (int) $rule->fields['is_active']);
    }

    public function testAdoptUpdatesOnlyTheMatchingTier(): void
    {
        $config = Config::getConfig();
        $saved = (string) $config->fields['sla_tiers'];
        try {
            $this->assertFalse(BlueprintDrift::adopt($config, 'sla:ttr:9:12'));
            $this->assertFalse(BlueprintDrift::adopt($config, 'sla_tiers:ttr:5:12'));
            $this->assertTrue(BlueprintDrift::adopt($config, 'sla:ttr:5:77'));

            $tiers = Config::getConfig()->getSlaTiers();
            $this->assertSame(77, $tiers[5]['ttr_hours']);
        } finally {
            $config->update(['id' => $config->getID(), 'sla_tiers' => $saved]);
        }
    }

    public function testCheckIsNeverAutoFixed(): void
    {
        $check = new BlueprintDriftCheck();

        $this->assertSame('blueprint_drift', $check->getKey());
        $this->assertFalse($check->canFix());
    }

    /**
     * SLM « SLA standard » écarté le temps du test (renommé puis remis) : l'instance de test est
     * partagée. Absent, il est signalé seul ; présent, chaque niveau est comparé aux paliers :
     * délai conforme ignoré, délai modifié proposé à l'adoption, niveau ajouté à la main signalé
     * sans réapplication, niveaux manquants signalés.
     */
    public function testSlaDriftComparesEachAgreementWithTheTiers(): void
    {
        global $DB;

        $config = $this->buildConfig();
        $config->fields['calendar_enabled'] = 0;
        $config->fields['sla_enabled'] = 1;
        $config->fields['ola_enabled'] = 0;
        $config->fields['sla_tiers'] = json_encode(['5' => ['tto_hours' => 3, 'ttr_hours' => 24]]);
        $config->fields['audit_drift_objects'] = json_encode(['sla']);
        $expected = SlaBuilder::expectedAgreements($config);
        [$tto] = array_values(array_filter($expected, static fn (array $e): bool => $e[4] === 5 && $e[1] === SLM::TTO));
        [$ttr] = array_values(array_filter($expected, static fn (array $e): bool => $e[4] === 5 && $e[1] === SLM::TTR));

        $shared = new SLM();
        $sharedId = Lookup::loadFirst($shared, ['name' => SlaBuilder::SLM_NAME]) ? (int) $shared->getID() : 0;
        if ($sharedId > 0) {
            $DB->update(SLM::getTable(), ['name' => SlaBuilder::SLM_NAME . ' (PHPUnit)'], ['id' => $sharedId]);
        }
        $slmId = 0;
        try {
            $drift = BlueprintDrift::detect($config);
            $this->assertSame(
                [['sla', BlueprintDrift::REMOVED, SlaBuilder::SLM_NAME]],
                array_map(static fn (array $i): array => [$i['key'], $i['change'], $i['item']], $drift)
            );

            $slmId = (int) (new SLM())->add([
                'name'         => SlaBuilder::SLM_NAME,
                'entities_id'  => 0,
                'is_recursive' => 1,
                'calendars_id' => 0,
            ]);
            $this->assertGreaterThan(0, $slmId);
            $agreement = static fn (string $name, int $type, int $number, string $unit): int => (int) (new SLA())->add([
                'name'            => $name,
                'slms_id'         => $slmId,
                'entities_id'     => 0,
                'is_recursive'    => 1,
                'type'            => $type,
                'number_time'     => $number,
                'definition_time' => $unit,
            ]);
            $agreement($tto[2], SLM::TTO, 3, 'hour');
            $agreement($ttr[2], SLM::TTR, 2, 'day');
            $agreement('PHPUnit niveau ajouté à la main', SLM::TTO, 30, 'minute');

            $byName = array_column(BlueprintDrift::detect($config), null, 'item');
            $this->assertArrayNotHasKey($tto[2], $byName, 'délai conforme');
            $this->assertSame(BlueprintDrift::MODIFIED, $byName[$ttr[2]]['change']);
            $this->assertSame('sla:ttr:5:48', $byName[$ttr[2]]['adopt'], 'deux jours = 48 heures');
            $this->assertNotEmpty($byName[$ttr[2]]['link']);
            $this->assertSame(BlueprintDrift::ADDED, $byName['PHPUnit niveau ajouté à la main']['change']);
            $this->assertFalse($byName['PHPUnit niveau ajouté à la main']['reapply']);
            $this->assertNull($byName['PHPUnit niveau ajouté à la main']['adopt']);
            $removed = array_filter($byName, static fn (array $i): bool => $i['change'] === BlueprintDrift::REMOVED);
            $this->assertCount(count($expected) - 2, $removed, 'les autres niveaux attendus manquent');
        } finally {
            if ($slmId > 0) {
                foreach ((new SLA())->find(['slms_id' => $slmId]) as $row) {
                    (new SLA())->delete(['id' => $row['id']], true);
                }
                (new SLM())->delete(['id' => $slmId], true);
            }
            if ($sharedId > 0) {
                $DB->update(SLM::getTable(), ['name' => SlaBuilder::SLM_NAME], ['id' => $sharedId]);
            }
        }
    }

    /**
     * Statut choisi dans l'assistant puis supprimé ou renommé à la main : signalé comme retiré ;
     * présent : rien à signaler. Le statut partagé éventuel est renommé le temps du test.
     */
    public function testMissingSelectedStateIsReported(): void
    {
        global $DB;

        $name = StateBuilder::getStateNames()[0];
        $config = $this->buildConfig();
        $config->fields['calendar_enabled'] = 0;
        $config->fields['state_enabled'] = 1;
        $config->fields['state_names'] = json_encode([$name, 'PHPUnit statut inconnu']);
        $config->fields['audit_drift_objects'] = json_encode(['states']);
        $this->assertSame([$name], $config->getStateNames(), 'nom inconnu ignoré');

        $state = new State();
        $createdId = 0;
        if (!Lookup::loadFirst($state, ['name' => $name])) {
            $createdId = (int) $state->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
            $this->assertTrue($state->getFromDB($createdId));
        }
        $stateId = (int) $state->getID();
        try {
            $this->assertSame([], BlueprintDrift::detect($config));

            $DB->update(State::getTable(), ['name' => $name . ' (PHPUnit)'], ['id' => $stateId]);
            $drift = BlueprintDrift::detect($config);
            $this->assertSame(
                [['states', BlueprintDrift::REMOVED, $name, $name]],
                array_map(static fn (array $i): array => [$i['key'], $i['change'], $i['item'], $i['expected']], $drift)
            );
        } finally {
            $DB->update(State::getTable(), ['name' => $name], ['id' => $stateId]);
            if ($createdId > 0) {
                $state->delete(['id' => $createdId], true);
            }
        }
    }

    /**
     * Contrôle d'audit sur la configuration enregistrée : un écart donne un seul constat, avec le
     * lien vers la liste des écarts ; sans écart, aucun constat. Configuration remise à la fin.
     */
    public function testCheckReportsTheDriftOfTheSavedConfiguration(): void
    {
        global $DB;

        $name = StateBuilder::getStateNames()[0];
        $config = Config::getConfig();
        $fields = ['state_enabled', 'state_names', 'audit_drift_objects'];
        $saved = array_intersect_key($config->fields, array_flip($fields));
        $state = new State();
        $createdId = 0;
        if (!Lookup::loadFirst($state, ['name' => $name])) {
            $createdId = (int) $state->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
            $this->assertTrue($state->getFromDB($createdId));
        }
        $stateId = (int) $state->getID();
        $historyId = 0;
        try {
            // Écrit tel quel (le formulaire attend des listes, pas du JSON) et relu par le contrôle.
            $DB->update(Config::getTable(), [
                'state_enabled'       => 1,
                'state_names'         => json_encode([$name]),
                'audit_drift_objects' => json_encode(['states']),
            ], ['id' => $config->getID()]);
            $this->assertSame(['states'], Config::getConfig()->getDriftObjects());
            // Le contrôle ne compare qu'après une première application du Blueprint (historique).
            if (!BlueprintDrift::wasApplied()) {
                $DB->insert(ConfigHistory::getTable(), [
                    'is_manual'     => 0,
                    'label'         => 'PHPUnit Blueprint appliqué',
                    'snapshot'      => '{}',
                    'date_creation' => '2026-12-01 10:00:00',
                ]);
                $historyId = (int) $DB->insertId();
            }
            $this->assertCount(0, (new BlueprintDriftCheck())->analyze(), 'statut présent : aucun écart');

            $DB->update(State::getTable(), ['name' => $name . ' (PHPUnit)'], ['id' => $stateId]);
            $findings = (new BlueprintDriftCheck())->analyze();
            $this->assertCount(1, $findings);
            foreach ($findings as $finding) {
                $this->assertSame('blueprint_drift', $finding->checkKey);
                $this->assertStringContainsString('1', $finding->description);
                $this->assertCount(1, $finding->links);
                $this->assertStringContainsString('audit.php#blueprint-drift', implode('', $finding->links));
            }
        } finally {
            $DB->update(State::getTable(), ['name' => $name], ['id' => $stateId]);
            if ($createdId > 0) {
                $state->delete(['id' => $createdId], true);
            }
            $DB->update(Config::getTable(), $saved, ['id' => $config->getID()]);
            if ($historyId > 0) {
                $DB->delete(ConfigHistory::getTable(), ['id' => $historyId]);
            }
        }
    }
}
