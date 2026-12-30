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

namespace GlpiPlugin\Configurationglpiauto\Audit\Health;

use CronTask;
use CronTaskLog;
use GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureRules;
use GlpiPlugin\Configurationglpiauto\Audit\ParkAudit;
use GlpiPlugin\Configurationglpiauto\Config;
use Session;

/**
 * Issue #605 : santé des actions automatiques. Lecture seule, sauf la réactivation demandée d'une
 * action indispensable (reenable()). Le texte des journaux n'est jamais lu : les échecs sont comptés.
 *
 * Références dans le cœur (GLPI 11 et 12) : CronTask::getNeedToRun() (plage horaire, fréquence),
 * CronTask::launch() (journal « erreur » quand une action lève une exception), CronTask::end() et,
 * sous GLPI 12, error_count, next_run et les états « erreur » et « interrompue ».
 *
 * @phpstan-import-type Task from HealthRules
 * @phpstan-import-type Row from HealthReport
 * @phpstan-type State array{tasks: list<Task>, essential: list<string>}
 */
final class CronHealth
{
    /** @return list<Task> */
    public static function tasks(): array
    {
        global $DB;

        $failures = [];
        foreach (
            $DB->request([
                'SELECT'  => ['crontasks_id', 'COUNT' => 'id AS total'],
                'FROM'    => CronTaskLog::getTable(),
                'WHERE'   => [
                    'state' => CronTaskLog::STATE_ERROR,
                    'date'  => ['>=', date('Y-m-d H:i:s', time() - HealthRules::RECENT_DAYS * 86400)],
                ],
                'GROUPBY' => 'crontasks_id',
            ]) as $row
        ) {
            $failures[(int) $row['crontasks_id']] = (int) $row['total'];
        }

        $time = static function (mixed $date): ?int {
            $value = $date === null ? false : strtotime((string) $date);

            return $value === false ? null : $value;
        };
        $tasks = [];
        foreach ($DB->request(['FROM' => CronTask::getTable(), 'ORDER' => ['itemtype', 'name']]) as $row) {
            $id = (int) $row['id'];
            $tasks[] = [
                'id'        => $id,
                'itemtype'  => (string) $row['itemtype'],
                'name'      => (string) $row['name'],
                'frequency' => (int) $row['frequency'],
                'state'     => (int) $row['state'],
                'mode'      => (int) $row['mode'],
                'allowmode' => (int) $row['allowmode'],
                'hourmin'   => (int) $row['hourmin'],
                'hourmax'   => (int) $row['hourmax'],
                'lastrun'   => $time($row['lastrun']),
                'next_run'  => $time($row['next_run'] ?? null),
                'created'   => $time($row['date_creation']),
                'failures'  => $failures[$id] ?? 0,
                'param'     => (int) $row['param'],
            ];
        }

        return $tasks;
    }

    /**
     * Actions indispensables qui ont quelque chose à faire sur cette instance : sans collecteur, sans
     * niveau d'escalade ou sans notifications par e-mail, leur arrêt n'est pas un défaut.
     *
     * @return list<string>
     */
    public static function essential(): array
    {
        $inapplicable = [];
        if (!QueueHealth::isActive()) {
            $inapplicable[] = 'QueuedNotification::queuednotification';
        }
        foreach (
            [
                'MailCollector::mailgate'    => ['glpi_mailcollectors', ['is_active' => 1]],
                'SlaLevel_Ticket::slaticket' => ['glpi_slalevels', ['is_active' => 1]],
                'OlaLevel_Ticket::olaticket' => ['glpi_olalevels', ['is_active' => 1]],
            ] as $key => [$table, $where]
        ) {
            if (countElementsInTable($table, $where) === 0) {
                $inapplicable[] = $key;
            }
        }
        $essential = HealthRules::essential(Config::getConfig()->fields['audit_cron_essential'] ?? null);

        return array_values(array_diff($essential, $inapplicable));
    }

    public static function lateFactor(): int
    {
        return HealthRules::bounded(Config::getConfig()->fields['audit_cron_late_factor'] ?? null, HealthRules::DEFAULT_LATE_FACTOR, HealthRules::MAX_LATE_FACTOR);
    }

    public static function stuckHours(): int
    {
        return HealthRules::bounded(Config::getConfig()->fields['audit_cron_stuck_hours'] ?? null, HealthRules::DEFAULT_STUCK_HOURS, HealthRules::MAX_HOURS);
    }

    /** Nom d'une action tel que GLPI la décrit, suivi de son nom technique. */
    public static function taskLabel(int $id, string $name): string
    {
        $description = (new CronTask())->getDescription($id);

        return $description === $name || $description === '' ? $name : sprintf('%s (%s)', $description, $name);
    }

    /**
     * Noms et liens des actions que la personne connectée peut lire ; les autres sont comptées. Sans
     * session (tâche planifiée, console), toutes sont nommées.
     *
     * @param list<Task> $tasks
     * @return array{text: string, links: array<string, string>}
     */
    public static function named(array $tasks, bool $withLastRun = false): array
    {
        $links = [];
        $texts = [];
        foreach ($tasks as $task) {
            if (count($links) >= ParkAudit::LISTED) {
                break;
            }
            if (Session::getLoginUserID() !== false && !(new CronTask())->can($task['id'], READ)) {
                continue;
            }
            $label = self::taskLabel($task['id'], $task['name']);
            $links[$label] = CronTask::getFormURLWithID($task['id']);
            $texts[] = $withLastRun && $task['lastrun'] !== null
                ? sprintf(__('%1$s, dernière exécution le %2$s', 'configurationglpiauto'), $label, \Html::convDateTime(date('Y-m-d H:i:s', $task['lastrun'])))
                : $label;
        }
        $text = implode(' ; ', $texts);
        if (count($tasks) > count($links)) {
            $text = trim($text . ' ' . sprintf(__('… et %d autre(s)', 'configurationglpiauto'), count($tasks) - count($links)));
        }

        return ['text' => $text, 'links' => $links];
    }

    /**
     * @param list<Task> $tasks
     * @return Row
     */
    private static function taskRow(string $key, string $status, array $tasks, string $title, string $description, string $advice, bool $withLastRun = false): array
    {
        if ($tasks === []) {
            return HealthReport::row($key, ExposureRules::STATUS_OK);
        }
        $named = self::named($tasks, $withLastRun);

        return HealthReport::row($key, $status, [
            'value'       => $named['text'],
            'title'       => $title,
            'description' => sprintf(__('Actions : %s.', 'configurationglpiauto'), $named['text']) . ' ' . $description,
            'advice'      => $advice,
            'links'       => $named['links'],
        ]);
    }

    /**
     * Une ligne par contrôle, dans l'ordre d'affichage.
     *
     * @return list<Row>
     */
    public static function rows(): array
    {
        $now = time();
        $tasks = self::tasks();
        $keys = self::essential();
        $essential = array_values(array_filter($tasks, static fn (array $t): bool => in_array(HealthRules::taskKey($t['itemtype'], $t['name']), $keys, true)));
        $factor = self::lateFactor();
        $hours = self::stuckHours();
        $cliAdvice = __('Vérifiez que le cron du serveur lance « front/cron.php » ou « bin/console task:run » chaque minute, puis lisez l\'historique de l\'action.', 'configurationglpiauto');

        $disabled = array_values(array_filter($essential, static fn (array $t): bool => $t['state'] === HealthRules::STATE_DISABLED));
        $never = array_values(array_filter($essential, static fn (array $t): bool => HealthRules::isNeverRun($t, $factor, $now)));
        $late = array_values(array_filter($essential, static fn (array $t): bool => HealthRules::isLate($t, $factor, $now)));
        $stuck = array_values(array_filter($tasks, static fn (array $t): bool => HealthRules::isStuck($t, $hours, $now)));
        $failing = array_values(array_filter($tasks, HealthRules::isFailing(...)));
        $web = array_values(array_filter($essential, HealthRules::isWebMode(...)));
        $stopped = array_filter($failing, static fn (array $t): bool => in_array($t['state'], [HealthRules::STATE_ERROR, HealthRules::STATE_ABORTED], true));

        return [
            self::taskRow(
                'cron_disabled',
                ExposureRules::STATUS_WARNING,
                $disabled,
                sprintf(_n('%d action automatique indispensable est désactivée', '%d actions automatiques indispensables sont désactivées', count($disabled), 'configurationglpiauto'), count($disabled)),
                __('Ce qu\'elles font (envoi, collecte, escalade, clôture, purge) n\'a plus lieu.', 'configurationglpiauto'),
                __('Réactivez-les, ou retirez-les de la liste des actions indispensables dans les réglages du plugin si l\'arrêt est voulu.', 'configurationglpiauto')
            ),
            self::taskRow(
                'cron_never_run',
                ExposureRules::STATUS_WARNING,
                $never,
                sprintf(_n('%d action automatique indispensable n\'a jamais été lancée', '%d actions automatiques indispensables n\'ont jamais été lancées', count($never), 'configurationglpiauto'), count($never)),
                __('Elles sont planifiées, mais rien ne les a encore exécutées.', 'configurationglpiauto'),
                $cliAdvice
            ),
            $factor === 0 ? HealthReport::row('cron_late', HealthRules::STATUS_NOT_APPLICABLE) : self::taskRow(
                'cron_late',
                ExposureRules::STATUS_WARNING,
                $late,
                sprintf(_n('%d action automatique indispensable est en retard', '%d actions automatiques indispensables sont en retard', count($late), 'configurationglpiauto'), count($late)),
                sprintf(__('Retard de plus de %d fois leur fréquence, plage horaire et mode de lancement compris.', 'configurationglpiauto'), $factor),
                $cliAdvice,
                true
            ),
            $hours === 0 ? HealthReport::row('cron_stuck', HealthRules::STATUS_NOT_APPLICABLE) : self::taskRow(
                'cron_stuck',
                ExposureRules::STATUS_WARNING,
                $stuck,
                sprintf(_n('%1$d action automatique est « en cours » depuis plus de %2$d h', '%1$d actions automatiques sont « en cours » depuis plus de %2$d h', count($stuck), 'configurationglpiauto'), count($stuck), $hours),
                __('Une exécution s\'est sans doute arrêtée sans prévenir : l\'action ne sera plus lancée.', 'configurationglpiauto'),
                __('Sur la fiche de l\'action, remettez-la à l\'état « Planifiée », puis cherchez la cause dans les journaux du serveur.', 'configurationglpiauto'),
                true
            ),
            self::taskRow(
                'cron_failures',
                $stopped === [] ? ExposureRules::STATUS_WARNING : ExposureRules::STATUS_CRITICAL,
                $failing,
                sprintf(_n('%d action automatique est en échec', '%d actions automatiques sont en échec', count($failing), 'configurationglpiauto'), count($failing)),
                sprintf(__('Erreur dans les %d derniers jours, ou action que GLPI ne relance plus.', 'configurationglpiauto'), HealthRules::RECENT_DAYS),
                __('Ouvrez l\'historique de l\'action et le journal « php-errors » du serveur ; une fois la cause réglée, remettez l\'action à l\'état « Planifiée » si besoin.', 'configurationglpiauto')
            ),
            self::taskRow(
                'cron_mode',
                ExposureRules::STATUS_WARNING,
                $web,
                sprintf(_n('%d action indispensable dépend des visites dans GLPI (mode GLPI)', '%d actions indispensables dépendent des visites dans GLPI (mode GLPI)', count($web), 'configurationglpiauto'), count($web)),
                __('Sans visiteur, elle n\'est pas lancée : la nuit et le week-end, les envois et les escalades attendent.', 'configurationglpiauto'),
                __('Configurez le cron du serveur (voir la documentation de GLPI), puis passez le mode d\'exécution de ces actions à « CLI » sur leur fiche.', 'configurationglpiauto')
            ),
        ];
    }

    /**
     * Actions indispensables désactivées que la personne connectée peut réactiver.
     *
     * @return array<int, string>
     */
    public static function reenableable(): array
    {
        // Arrêt voulu et justifié : aucun bouton.
        if (isset(HealthReport::exceptions()['cron_disabled'])) {
            return [];
        }
        $keys = self::essential();
        $result = [];
        foreach (self::tasks() as $task) {
            if (
                $task['state'] === HealthRules::STATE_DISABLED
                && in_array(HealthRules::taskKey($task['itemtype'], $task['name']), $keys, true)
                && (new CronTask())->can($task['id'], UPDATE)
            ) {
                $result[$task['id']] = self::taskLabel($task['id'], $task['name']);
            }
        }

        return $result;
    }

    /**
     * Remet à l'état « Planifiée » une action indispensable encore désactivée au moment de l'action.
     * Le droit de modifier la configuration est vérifié par l'appelant, celui sur l'action ici.
     */
    public static function reenable(int $id): bool
    {
        return isset(self::reenableable()[$id])
            && (new CronTask())->update(['id' => $id, 'state' => CronTask::STATE_WAITING]);
    }

    /**
     * Actions connues, pour choisir les indispensables dans les réglages.
     *
     * @return array<string, string> clé « type::nom » => libellé
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::tasks() as $task) {
            $choices[HealthRules::taskKey($task['itemtype'], $task['name'])] = self::taskLabel($task['id'], $task['name']);
        }
        asort($choices, SORT_NATURAL | SORT_FLAG_CASE);

        return $choices;
    }
}
