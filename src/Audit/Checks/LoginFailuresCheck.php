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

use GlpiPlugin\Configurationglpiauto\Audit\AuditCheckInterface;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\ParkAudit;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\LoginProtection\FailureLog;
use GlpiPlugin\Configurationglpiauto\LoginProtection\LoginProtection;
use User;

/**
 * Issue #579 : essais de connexion échoués. Lit le journal des événements du cœur (aucun compteur
 * propre au plugin) et signale : un niveau de journalisation qui ne garde pas les échecs, la
 * protection contre les essais répétés désactivée, les identifiants qui ont cumulé des échecs ces
 * derniers jours et ceux qui sont bloqués en ce moment. Jamais corrigé d'un clic : activer la
 * protection et choisir ses réglages reste une décision de l'administrateur.
 */
final class LoginFailuresCheck implements AuditCheckInterface
{
    public const KEY = 'login_failures';

    /** Période examinée pour les échecs récents. */
    public const RECENT_DAYS = 7;

    /** Identifiants nommés au plus dans un constat (les plus visés). */
    private const MAX_LISTED = 10;

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getDomain(): string
    {
        return __('Connexions', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        $settings = LoginProtection::settings();
        $settingsLink = [__('Réglages de la protection des connexions', 'configurationglpiauto') => ConfigSettings::url(ConfigSettings::TAB_LOGIN)];
        $findings = [];

        if (!FailureLog::isLogged()) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_CRITICAL,
                __('Les échecs de connexion ne sont pas journalisés', 'configurationglpiauto'),
                __('Le niveau de journalisation de GLPI est trop bas pour garder les échecs de connexion : des essais de mot de passe à répétition passent inaperçus, et la protection ne peut pas les compter.', 'configurationglpiauto'),
                __('Choisissez au moins le niveau 3 dans Configuration > Générale, onglet Système, « Niveau de journalisation ».', 'configurationglpiauto')
            );
        }

        if ($settings['login_protection_enabled'] !== 1) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                __('La protection contre les essais de connexion répétés est désactivée', 'configurationglpiauto'),
                __('La page de connexion de GLPI n\'a aucune limite d\'essais : un compte peut être attaqué par essais successifs de mots de passe sans jamais être bloqué.', 'configurationglpiauto'),
                __('Activez la protection dans la page de configuration du plugin, onglet Connexions, après avoir choisi le seuil, la fenêtre et la durée du blocage.', 'configurationglpiauto'),
                $settingsLink
            );
        }

        $recent = LoginProtection::recentFailures(time() - self::RECENT_DAYS * 86400);
        if ($recent !== []) {
            $count = count($recent);
            $targeted = array_filter($recent, static fn (array $account): bool => $account['count'] >= $settings['login_protection_threshold']);
            $findings[] = $this->finding(
                $targeted !== [] ? AuditFinding::SEVERITY_WARNING : AuditFinding::SEVERITY_INFO,
                sprintf(
                    _n(
                        '%1$d identifiant a cumulé des échecs de connexion ces %2$d derniers jours',
                        '%1$d identifiants ont cumulé des échecs de connexion ces %2$d derniers jours',
                        $count,
                        'configurationglpiauto'
                    ),
                    $count,
                    self::RECENT_DAYS
                ),
                $this->accountsText($recent),
                __('Vérifiez avec chaque personne qu\'il s\'agit bien d\'oublis. Un identifiant essayé depuis de nombreuses adresses, ou un identifiant qui n\'existe pas, signale des essais de mot de passe : activez la protection, et la double authentification pour les comptes visés.', 'configurationglpiauto'),
                $this->accountLinks($recent)
            );
        }

        $blocked = LoginProtection::blockedAccounts();
        if ($blocked !== []) {
            $count = count($blocked);
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_INFO,
                sprintf(
                    _n('%d identifiant est bloqué en ce moment', '%d identifiants sont bloqués en ce moment', $count, 'configurationglpiauto'),
                    $count
                ),
                ParkAudit::summarize(array_column(array_slice($blocked, 0, self::MAX_LISTED), 'login')),
                __('Le blocage cesse seul à la fin de sa durée. Si la personne s\'est seulement trompée, débloquez l\'identifiant depuis l\'onglet Connexions ou depuis sa fiche.', 'configurationglpiauto'),
                $settingsLink
            );
        }

        return $findings;
    }

    /**
     * @param list<array{login: string, count: int, last: int, ip: string, ips: int, users_id: int}> $accounts
     */
    private function accountsText(array $accounts): string
    {
        $labels = [];
        foreach (array_slice($accounts, 0, self::MAX_LISTED) as $account) {
            $labels[] = sprintf(
                _n(
                    '%1$s : %2$d échec depuis %3$d adresse IP',
                    '%1$s : %2$d échecs depuis %3$d adresse(s) IP',
                    $account['count'],
                    'configurationglpiauto'
                ),
                $account['login'],
                $account['count'],
                $account['ips']
            ) . ($account['users_id'] > 0 ? '' : ' ' . __('(identifiant inconnu de GLPI)', 'configurationglpiauto'));
        }

        return ParkAudit::summarize($labels);
    }

    /**
     * @param list<array{login: string, count: int, last: int, ip: string, ips: int, users_id: int}> $accounts
     * @return array<string, string>
     */
    private function accountLinks(array $accounts): array
    {
        $links = [];
        foreach (array_slice($accounts, 0, self::MAX_LISTED) as $account) {
            if ($account['users_id'] > 0) {
                $links[$account['login']] = User::getFormURLWithID($account['users_id']);
            }
        }

        return $links;
    }

    /**
     * @param array<string, string> $links
     */
    private function finding(string $severity, string $title, string $description, string $recommendation, array $links = []): AuditFinding
    {
        return new AuditFinding(
            checkKey: self::KEY,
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
