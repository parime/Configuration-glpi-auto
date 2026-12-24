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

namespace GlpiPlugin\Configurationglpiauto\Audit\Checks;

use Closure;
use Config as CoreConfig;
use CronTask;
use CronTaskLog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditCheckInterface;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\SoftwareVersions;
use GlpiPlugin\Configurationglpiauto\Config;
use Plugin;

/**
 * Issue #582 : versions de GLPI et des plugins en retard, d'après les seules données locales du
 * cœur, sans aucun appel réseau propre à ce plugin :
 * - GLPI : valeur `found_new_version` enregistrée par la tâche native `checkupdate`, et état de
 *   cette tâche (désactivée, jamais lancée, en échec, ou qui ne tourne plus) ;
 * - plugins : colonne `highest_available_version` remplie par la place de marché native, quand
 *   elle est configurée ; plugins installés mais désactivés, mise à jour non terminée, et
 *   compatibilité déclarée par chaque plugin (setup.php) avec la version de GLPI en place.
 *
 * La gravité monte quand l'écart atteint le seuil réglé (en versions publiées, compté au plus bas) ;
 * les données locales ne disent pas si une version corrige une faille, ce n'est donc jamais supposé.
 * Aucune correction automatique : le plugin ne lance jamais de mise à jour.
 */
final class SoftwareVersionsCheck implements AuditCheckInterface
{
    public const KEY = 'software_versions';

    public const UPDATE_DOC_URL = 'https://glpi-install.readthedocs.io/en/latest/update.html';

    private const MARKETPLACE_CRON_ITEMTYPE = 'Glpi\\Marketplace\\Controller';

    /** Plugins installés (actif, à configurer, désactivé, mise à jour à terminer). */
    private const INSTALLED_STATES = [Plugin::ACTIVATED, Plugin::TOBECONFIGURED, Plugin::NOTACTIVATED, Plugin::NOTUPDATED];

    /** @var Closure(string): array<string, mixed> */
    private Closure $pluginInfo;

    /**
     * @param (Closure(string): array<string, mixed>)|null $pluginInfo informations du setup.php d'un
     *        plugin (par défaut celles que lit la page native des plugins)
     */
    public function __construct(?Closure $pluginInfo = null, private readonly ?int $now = null)
    {
        $this->pluginInfo = $pluginInfo ?? static fn (string $directory): array => (new Plugin())->getInformationsFromDirectory($directory, false);
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getDomain(): string
    {
        return __('Mises à jour', 'configurationglpiauto');
    }

    public static function threshold(): int
    {
        return SoftwareVersions::threshold(Config::getConfig()->fields['audit_versions_gap'] ?? SoftwareVersions::DEFAULT_GAP);
    }

    public function analyze(): array
    {
        $threshold = self::threshold();
        if ($threshold === 0) {
            return [];
        }

        return array_merge($this->glpiFindings($threshold), $this->pluginFindings($threshold));
    }

    public function canFix(): bool
    {
        return false;
    }

    public function fix(): void
    {
    }

    /**
     * @return list<AuditFinding>
     */
    private function glpiFindings(int $threshold): array
    {
        $findings = [];
        $known    = (string) (CoreConfig::getConfigurationValues('core', ['found_new_version'])['found_new_version'] ?? '');
        if (SoftwareVersions::isOutdated(GLPI_VERSION, $known)) {
            $gap = SoftwareVersions::gap(GLPI_VERSION, $known);
            $findings[] = $this->finding(
                $gap >= $threshold ? AuditFinding::SEVERITY_CRITICAL : AuditFinding::SEVERITY_WARNING,
                sprintf(__('GLPI %1$s est installé, la version %2$s est disponible', 'configurationglpiauto'), SoftwareVersions::normalize(GLPI_VERSION), $known),
                sprintf(
                    _n(
                        'D\'après la dernière vérification native de GLPI, au moins %d version a été publiée depuis la version installée. Les nouvelles versions corrigent souvent des failles de sécurité.',
                        'D\'après la dernière vérification native de GLPI, au moins %d versions ont été publiées depuis la version installée. Les nouvelles versions corrigent souvent des failles de sécurité.',
                        $gap,
                        'configurationglpiauto'
                    ),
                    $gap
                ),
                __('Sauvegardez la base de données et les fichiers de GLPI avant tout, puis suivez la documentation de mise à jour de GLPI. Ce plugin ne lance aucune mise à jour.', 'configurationglpiauto'),
                [__('Documentation de mise à jour de GLPI', 'configurationglpiauto') => self::UPDATE_DOC_URL]
            );
        }

        $task = new CronTask();
        $row  = $task->getFromDBbyName('CronTask', 'checkupdate') ? $task->fields : null;
        $state = SoftwareVersions::taskState(
            $row,
            $row === null ? null : $this->lastLog((int) $row['id']),
            $this->now ?? time(),
            self::coreFormats(['You have the latest available version', 'A new version is available: %s.']),
            self::coreFormats([
                'Connection failed. If you use a proxy, please configure it. (%s)',
                'Failed to connect to the proxy server (%s)',
                'No data available on the website',
                'URL "%s" is not considered safe and cannot be fetched from GLPI server.',
            ])
        );
        if ($state !== SoftwareVersions::TASK_OK) {
            $findings[] = $this->taskFinding($state, $row);
        }

        return $findings;
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function taskFinding(string $state, ?array $row): AuditFinding
    {
        $title = match ($state) {
            SoftwareVersions::TASK_MISSING   => __('La vérification des nouvelles versions de GLPI est introuvable', 'configurationglpiauto'),
            SoftwareVersions::TASK_DISABLED  => __('La vérification des nouvelles versions de GLPI est désactivée', 'configurationglpiauto'),
            SoftwareVersions::TASK_NEVER_RUN => __('La vérification des nouvelles versions de GLPI n\'a jamais tourné', 'configurationglpiauto'),
            SoftwareVersions::TASK_STALE     => __('La vérification des nouvelles versions de GLPI ne tourne plus', 'configurationglpiauto'),
            default                          => __('La dernière vérification des nouvelles versions de GLPI a échoué', 'configurationglpiauto'),
        };
        $recommendation = match ($state) {
            SoftwareVersions::TASK_STALE  => __('Les actions automatiques ne semblent plus s\'exécuter : vérifiez la tâche planifiée du serveur (cron) ou le mode d\'exécution de l\'action « checkupdate » dans Configuration > Actions automatiques.', 'configurationglpiauto'),
            SoftwareVersions::TASK_FAILED => __('Vérifiez que le serveur GLPI peut joindre Internet, et le proxy dans Configuration > Générale > Proxy, puis relancez l\'action « checkupdate » depuis Configuration > Actions automatiques.', 'configurationglpiauto'),
            default                       => __('Activez l\'action automatique « checkupdate » dans Configuration > Actions automatiques : GLPI vérifie alors lui-même chaque semaine si une nouvelle version est publiée.', 'configurationglpiauto'),
        };

        return $this->finding(
            AuditFinding::SEVERITY_WARNING,
            $title,
            __('Sans cette vérification native de GLPI, l\'audit ne peut pas savoir si la version installée est en retard, ni signaler une version qui corrige des failles.', 'configurationglpiauto'),
            $recommendation,
            $row === null ? [] : [__('Action automatique « checkupdate »', 'configurationglpiauto') => CronTask::getFormURLWithID((int) $row['id'])]
        );
    }

    /**
     * @return array<string, mixed>|null dernière exécution (ou erreur) du journal de la tâche
     */
    private function lastLog(int $taskId): ?array
    {
        $rows = (new CronTaskLog())->find(
            ['crontasks_id' => $taskId, 'state' => [CronTaskLog::STATE_RUN, CronTaskLog::STATE_ERROR]],
            ['id DESC'],
            1
        );

        return $rows === [] ? null : reset($rows);
    }

    /**
     * Messages du cœur en anglais (journal écrit depuis la ligne de commande) et dans la langue
     * courante (journal écrit pendant une session).
     *
     * @param list<string> $formats
     * @return list<string>
     */
    private static function coreFormats(array $formats): array
    {
        $all = $formats;
        foreach ($formats as $format) {
            $all[] = __($format);
        }

        return array_values(array_unique($all));
    }

    /**
     * @return list<AuditFinding>
     */
    private function pluginFindings(int $threshold): array
    {
        global $CFG_GLPI;

        $plugins = (new Plugin())->find(['state' => self::INSTALLED_STATES], ['name ASC']);
        $findings = [];

        // Seule la présence d'une clé est testée : sa valeur n'est jamais lue ni affichée.
        $marketplaceConfigured = !empty($CFG_GLPI['glpinetwork_registration_key']);
        if (!$marketplaceConfigured) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_INFO,
                __('Versions des plugins non vérifiées : place de marché de GLPI non configurée', 'configurationglpiauto'),
                __('La place de marché native de GLPI connaît la dernière version de chaque plugin, mais elle demande une clé d\'enregistrement GLPI Network. Sans elle, l\'audit ne peut pas comparer les versions des plugins.', 'configurationglpiauto'),
                __('Si votre organisation le souhaite, enregistrez la clé dans Configuration > Générale > GLPI Network. Sinon, comparez vous-même les versions sur la page des plugins.', 'configurationglpiauto'),
                [__('Page des plugins', 'configurationglpiauto') => Plugin::getSearchURL()]
            );
        }
        if ($marketplaceConfigured && !$this->marketplaceFetched($plugins)) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_INFO,
                __('Versions des plugins non vérifiées : la place de marché n\'a pas encore récupéré son catalogue', 'configurationglpiauto'),
                __('La place de marché de GLPI est configurée mais aucune version disponible n\'est encore connue pour les plugins installés.', 'configurationglpiauto'),
                __('Vérifiez que l\'action automatique « checkAllUpdates » est active dans Configuration > Actions automatiques, ou ouvrez l\'onglet Place de marché de la page des plugins.', 'configurationglpiauto'),
                [__('Page des plugins', 'configurationglpiauto') => Plugin::getSearchURL()]
            );
        }

        $outdated = ['critical' => [], 'warning' => []];
        foreach ($plugins as $plugin) {
            $known = (string) ($plugin['highest_available_version'] ?? '');
            if (!SoftwareVersions::isOutdated((string) $plugin['version'], $known)) {
                continue;
            }
            $level = SoftwareVersions::gap((string) $plugin['version'], $known) >= $threshold ? 'critical' : 'warning';
            $outdated[$level][] = sprintf(__('%1$s (installé : %2$s, disponible : %3$s)', 'configurationglpiauto'), self::name($plugin), $plugin['version'], $known);
        }
        foreach ($outdated as $level => $lines) {
            if ($lines !== []) {
                $findings[] = $this->outdatedPluginsFinding($level === 'critical' ? AuditFinding::SEVERITY_CRITICAL : AuditFinding::SEVERITY_WARNING, $lines, $threshold);
            }
        }

        return array_merge($findings, $this->pluginStateFindings($plugins));
    }

    /**
     * @param list<string> $lines
     */
    private function outdatedPluginsFinding(string $severity, array $lines, int $threshold): AuditFinding
    {
        $count = count($lines);
        $description = $severity === AuditFinding::SEVERITY_CRITICAL
            ? sprintf(__('Retard d\'au moins %1$d versions publiées, d\'après la place de marché de GLPI : %2$s.', 'configurationglpiauto'), $threshold, implode(', ', $lines))
            : sprintf(__('D\'après la place de marché de GLPI : %s.', 'configurationglpiauto'), implode(', ', $lines));

        return $this->finding(
            $severity,
            sprintf(_n('%d plugin a une version plus récente', '%d plugins ont une version plus récente', $count, 'configurationglpiauto'), $count),
            $description,
            __('Sauvegardez la base de données avant tout, puis mettez à jour depuis la page des plugins (onglet Place de marché) en lisant les notes de version de chaque plugin. Ce plugin ne lance aucune mise à jour.', 'configurationglpiauto'),
            [__('Page des plugins', 'configurationglpiauto') => Plugin::getSearchURL()]
        );
    }

    /**
     * @param array<int, array<string, mixed>> $plugins
     * @return list<AuditFinding>
     */
    private function pluginStateFindings(array $plugins): array
    {
        $disabled = [];
        $notUpdated = [];
        $incompatible = [];
        foreach ($plugins as $plugin) {
            $state = (int) $plugin['state'];
            if ($state === Plugin::NOTUPDATED) {
                $notUpdated[] = self::name($plugin);
            }
            if (!in_array($state, [Plugin::NOTUPDATED, Plugin::ACTIVATED], true)) {
                $disabled[] = self::name($plugin);
            }
            $info = ($this->pluginInfo)((string) $plugin['directory']);
            if (SoftwareVersions::isCompatible(GLPI_VERSION, (array) ($info['requirements'] ?? [])) === false) {
                $incompatible[] = self::name($plugin);
            }
        }

        $findings = [];
        $link = [__('Page des plugins', 'configurationglpiauto') => Plugin::getSearchURL()];
        if ($incompatible !== []) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                sprintf(_n('%d plugin n\'est pas prévu pour cette version de GLPI', '%d plugins ne sont pas prévus pour cette version de GLPI', count($incompatible), 'configurationglpiauto'), count($incompatible)),
                sprintf(__('Ces plugins déclarent ne pas fonctionner avec la version installée de GLPI (%1$s) : %2$s. Un plugin qui n\'est plus maintenu ne reçoit plus de correctif de sécurité.', 'configurationglpiauto'), SoftwareVersions::normalize(GLPI_VERSION), implode(', ', $incompatible)),
                __('Cherchez une version compatible sur la page des plugins ; à défaut, désinstallez le plugin s\'il n\'est plus utilisé, après une sauvegarde de la base.', 'configurationglpiauto'),
                $link
            );
        }
        if ($notUpdated !== []) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                sprintf(_n('%d plugin attend la fin de sa mise à jour', '%d plugins attendent la fin de leur mise à jour', count($notUpdated), 'configurationglpiauto'), count($notUpdated)),
                sprintf(__('Les fichiers de ces plugins ont été remplacés par une nouvelle version, mais leur mise à jour n\'a pas été lancée dans GLPI : ils restent désactivés (%s).', 'configurationglpiauto'), implode(', ', $notUpdated)),
                __('Sauvegardez la base de données, puis cliquez sur « Mettre à jour » puis « Activer » pour chacun sur la page des plugins.', 'configurationglpiauto'),
                $link
            );
        }
        if ($disabled !== []) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_INFO,
                sprintf(_n('%d plugin installé mais désactivé', '%d plugins installés mais désactivés', count($disabled), 'configurationglpiauto'), count($disabled)),
                sprintf(__('Leurs fichiers et leurs données restent sur le serveur sans être utilisés : %s.', 'configurationglpiauto'), implode(', ', $disabled)),
                __('Réactivez les plugins utiles et désinstallez les autres depuis la page des plugins, après une sauvegarde de la base.', 'configurationglpiauto'),
                $link
            );
        }

        return $findings;
    }

    /**
     * @param array<int, array<string, mixed>> $plugins
     */
    private function marketplaceFetched(array $plugins): bool
    {
        foreach ($plugins as $plugin) {
            if (trim((string) ($plugin['highest_available_version'] ?? '')) !== '') {
                return true;
            }
        }
        $task = new CronTask();

        return $task->getFromDBbyName(self::MARKETPLACE_CRON_ITEMTYPE, 'checkAllUpdates') && !empty($task->fields['lastrun']);
    }

    /**
     * @param array<string, mixed> $plugin
     */
    private static function name(array $plugin): string
    {
        $name = trim((string) ($plugin['name'] ?? ''));

        return $name !== '' ? $name : (string) $plugin['directory'];
    }

    /**
     * @param array<string, string> $links
     */
    private function finding(string $severity, string $title, string $description, string $recommendation, array $links = []): AuditFinding
    {
        return new AuditFinding(
            checkKey: $this->getKey(),
            domain: $this->getDomain(),
            severity: $severity,
            title: $title,
            description: $description,
            recommendation: $recommendation,
            links: $links
        );
    }
}
