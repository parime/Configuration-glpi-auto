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

use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusLog;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusPage;
use GlpiPlugin\Configurationglpiauto\Antivirus\AntivirusSettings;
use GlpiPlugin\Configurationglpiauto\Antivirus\EngineStatus;
use GlpiPlugin\Configurationglpiauto\Audit\AuditCheckInterface;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;

/**
 * Issue #580 : état de l'analyse antivirus des documents déposés. Désactivée : constat
 * d'information. Activée : le démon clamd doit répondre, et sa base de signatures dater de moins de
 * EngineStatus::STALE_DAYS jours. Jamais corrigé automatiquement.
 */
final class AntivirusCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'antivirus';
    }

    public function getDomain(): string
    {
        return __('Documents', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        $settings = AntivirusSettings::get();
        $link = [__('Analyse antivirus', 'configurationglpiauto') => ConfigSettings::url(ConfigSettings::TAB_ANTIVIRUS)];

        if (!$settings['enabled']) {
            return [$this->finding(
                AuditFinding::SEVERITY_INFO,
                __('Les documents déposés ne sont pas analysés par un antivirus', 'configurationglpiauto'),
                __('GLPI contrôle l\'extension et la taille des fichiers déposés, pas leur contenu : une pièce jointe piégée envoyée par un ticket ou un courriel est stockée et ouverte telle quelle par les techniciens.', 'configurationglpiauto'),
                __('Installez ClamAV (gratuit) sur le serveur, puis activez l\'analyse dans la page du plugin, onglet « Antivirus ».', 'configurationglpiauto'),
                $link
            )];
        }

        // Délai court : l'audit ne doit pas attendre longtemps un démon arrêté.
        $status = EngineStatus::probe(['address' => $settings['address'], 'timeout' => min($settings['timeout'], 5)]);
        if (!$status['reachable']) {
            return [$this->finding(
                AuditFinding::SEVERITY_CRITICAL,
                __('L\'analyse antivirus est activée, mais le démon clamd ne répond pas', 'configurationglpiauto'),
                sprintf(
                    $settings['on_error'] === AntivirusSettings::ON_ERROR_REFUSE
                        ? __('Adresse : %1$s (%2$s). Tous les documents déposés sont refusés tant que le démon ne répond pas.', 'configurationglpiauto')
                        : __('Adresse : %1$s (%2$s). Les documents déposés sont acceptés sans être analysés tant que le démon ne répond pas.', 'configurationglpiauto'),
                    $settings['address'],
                    $status['error']
                ),
                __('Démarrez le démon clamd (service clamav-daemon) ou corrigez son adresse dans l\'onglet « Antivirus », puis cliquez sur « Tester la connexion ».', 'configurationglpiauto'),
                $link
            )];
        }

        $findings = [];
        if (EngineStatus::isStale($status['date'], time())) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                sprintf(__('La base de signatures de l\'antivirus date de plus de %d jours', 'configurationglpiauto'), EngineStatus::STALE_DAYS),
                sprintf(
                    __('ClamAV %1$s, base de signatures %2$s : les menaces récentes ne sont pas reconnues.', 'configurationglpiauto'),
                    $status['engine'],
                    AntivirusPage::databaseLabel($status['database'], $status['date'])
                ),
                __('Vérifiez que le service de mise à jour freshclam tourne sur le serveur de l\'antivirus et qu\'il peut joindre les miroirs de ClamAV.', 'configurationglpiauto'),
                $link
            );
        }
        $refused = AntivirusLog::refusedSince(date('Y-m-d H:i:s', time() - 30 * 86400));
        if ($refused > 0) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_INFO,
                sprintf(_n('%d document refusé par l\'antivirus en 30 jours', '%d documents refusés par l\'antivirus en 30 jours', $refused, 'configurationglpiauto'), $refused),
                __('Le journal antivirus indique pour chacun le fichier, la signature détectée, le compte et l\'élément visé.', 'configurationglpiauto'),
                __('Pour un fichier infecté, prévenez la personne concernée et faites vérifier son poste.', 'configurationglpiauto'),
                [__('Journal antivirus', 'configurationglpiauto') => \GlpiPlugin\Configurationglpiauto\FrontUrl::get('antivirus.php')]
            );
        }

        return $findings;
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
            fixable: false,
            links: $links
        );
    }

    public function canFix(): bool
    {
        return false;
    }

    public function fix(): void
    {
        throw new \LogicException(self::class . ' cannot be auto-fixed.');
    }
}
