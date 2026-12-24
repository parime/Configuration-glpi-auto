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
use GlpiPlugin\Configurationglpiauto\Audit\FailedLogins;
use GlpiPlugin\Configurationglpiauto\Audit\ParkAudit;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardPolicy;
use User;

/**
 * Issue #579 : essais de connexion échoués des 7 derniers jours, lus dans le journal des événements
 * de GLPI. Signale un niveau de journalisation trop bas pour que les échecs soient notés, les
 * comptes les plus visés (critique pour un compte à privilèges), les adresses IP les plus actives,
 * les attaques réparties (un compte essayé depuis de nombreuses adresses) et l'état de la protection
 * facultative du plugin. Jamais corrigé automatiquement.
 */
final class FailedLoginsCheck implements AuditCheckInterface
{
    public function getKey(): string
    {
        return 'failed_logins';
    }

    public function getDomain(): string
    {
        return __('Connexions', 'configurationglpiauto');
    }

    public function analyze(): array
    {
        $state = FailedLogins::collect(time());
        $analysis = $state['analysis'];
        $findings = [];

        if (!$state['logged']) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                __('Les échecs de connexion ne sont pas notés dans le journal', 'configurationglpiauto'),
                sprintf(
                    __('Niveau de journalisation actuel : %1$d. GLPI ne note les connexions, réussies ou échouées, qu\'à partir du niveau %2$d : une attaque par essais successifs passerait inaperçue.', 'configurationglpiauto'),
                    $state['loglevel'],
                    FailedLogins::MIN_LOGLEVEL
                ),
                sprintf(
                    __('Choisissez le niveau %d ou plus dans Configuration > Générale, onglet « Système », réglage « Niveau de journalisation ».', 'configurationglpiauto'),
                    FailedLogins::MIN_LOGLEVEL
                )
            );
        }

        $privileged = array_map(LoginGuardPolicy::normalizeLogin(...), LoginGuard::privilegedLogins());

        if ($analysis['distributed'] !== []) {
            $count = count($analysis['distributed']);
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_CRITICAL,
                sprintf(
                    _n(
                        '%1$d compte essayé depuis %2$d adresses IP ou plus (attaque répartie)',
                        '%1$d comptes essayés depuis %2$d adresses IP ou plus (attaque répartie)',
                        $count,
                        'configurationglpiauto'
                    ),
                    $count,
                    FailedLogins::DISTRIBUTED_IPS
                ),
                ParkAudit::summarize(array_map(
                    static fn (array $a): string => sprintf(__('%1$s : %2$d échecs depuis %3$d adresses', 'configurationglpiauto'), $a['login'], $a['count'], $a['ips']),
                    $analysis['distributed']
                )),
                __('Des essais venus de nombreuses adresses contournent un blocage par adresse IP. Vérifiez que ces comptes ont un mot de passe long et la double authentification, et activez le blocage par compte de la protection du plugin.', 'configurationglpiauto'),
                $this->accountLinks($analysis['distributed'])
            );
        }

        if ($analysis['accounts'] !== []) {
            $count = count($analysis['accounts']);
            $targetedPrivileged = array_filter($analysis['accounts'], static fn (array $a): bool => in_array($a['login'], $privileged, true));
            $findings[] = $this->finding(
                $targetedPrivileged !== [] ? AuditFinding::SEVERITY_CRITICAL : AuditFinding::SEVERITY_WARNING,
                sprintf(
                    _n(
                        '%1$d compte a cumulé au moins %2$d échecs de connexion en %3$d jours',
                        '%1$d comptes ont cumulé au moins %2$d échecs de connexion en %3$d jours',
                        $count,
                        'configurationglpiauto'
                    ),
                    $count,
                    FailedLogins::ACCOUNT_THRESHOLD,
                    FailedLogins::DAYS
                ),
                ParkAudit::summarize(array_map(
                    static fn (array $a): string => sprintf(
                        in_array($a['login'], $privileged, true)
                            ? __('%1$s (compte à privilèges) : %2$d échecs', 'configurationglpiauto')
                            : __('%1$s : %2$d échecs', 'configurationglpiauto'),
                        $a['login'],
                        $a['count']
                    ),
                    $analysis['accounts']
                )),
                __('Vérifiez avec chaque personne si ces échecs viennent d\'elle (mot de passe oublié, ancien mot de passe enregistré sur un appareil). Sinon, changez le mot de passe et activez la double authentification. Un identifiant qui n\'existe pas dans GLPI révèle une recherche de comptes.', 'configurationglpiauto'),
                $this->accountLinks($analysis['accounts'])
            );
        }

        if ($analysis['ips'] !== []) {
            $count = count($analysis['ips']);
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                sprintf(
                    _n(
                        '%1$d adresse IP a cumulé au moins %2$d échecs de connexion en %3$d jours',
                        '%1$d adresses IP ont cumulé au moins %2$d échecs de connexion en %3$d jours',
                        $count,
                        'configurationglpiauto'
                    ),
                    $count,
                    FailedLogins::IP_THRESHOLD,
                    FailedLogins::DAYS
                ),
                ParkAudit::summarize(array_map(
                    static fn (array $a): string => sprintf(__('%1$s : %2$d échecs sur %3$d comptes', 'configurationglpiauto'), $a['ip'], $a['count'], $a['logins']),
                    $analysis['ips']
                )),
                __('Une adresse interne peut être un outil ou un service mal configuré (ancien mot de passe) ; une adresse externe, une attaque. Derrière un proxy inverse, déclarez-le dans la protection du plugin pour lire la vraie adresse.', 'configurationglpiauto')
            );
        }

        $findings = array_merge($findings, $this->protectionFindings($analysis['accounts'] !== [] || $analysis['ips'] !== [] || $analysis['distributed'] !== [], $privileged));

        return $findings;
    }

    /**
     * État de la protection facultative du plugin.
     *
     * @param list<string> $privileged
     * @return list<AuditFinding>
     */
    private function protectionFindings(bool $attacked, array $privileged): array
    {
        if (!LoginGuard::isInstalled()) {
            return [];
        }
        $settings = LoginGuard::settings();
        $link = [__('Protection des connexions', 'configurationglpiauto') => ConfigSettings::url(ConfigSettings::TAB_LOGIN)];

        if (!$settings['enabled']) {
            return [$this->finding(
                $attacked ? AuditFinding::SEVERITY_WARNING : AuditFinding::SEVERITY_INFO,
                __('La protection contre les essais répétés de mot de passe est désactivée', 'configurationglpiauto'),
                __('La page de connexion et le formulaire « mot de passe oublié » de GLPI n\'ont aucune limite d\'essais : un compte peut être essayé sans fin.', 'configurationglpiauto'),
                __('Activez la protection dans la page du plugin, onglet « Connexions » : blocage temporaire d\'un compte ou d\'une adresse après plusieurs échecs, avec un compte de secours exclu du blocage.', 'configurationglpiauto'),
                $link
            )];
        }

        $findings = [];
        if (LoginGuardPolicy::killSwitch()) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                __('La protection des connexions est coupée sur le serveur', 'configurationglpiauto'),
                sprintf(
                    __('La constante %s est déclarée : la protection est activée dans la page du plugin mais ne bloque rien.', 'configurationglpiauto'),
                    LoginGuardPolicy::KILL_SWITCH
                ),
                __('Une fois l\'accès rétabli, demandez à la personne qui gère le serveur de retirer cette constante du fichier config/local_define.php.', 'configurationglpiauto'),
                $link
            );
        }
        if (LoginGuardPolicy::rescueAccounts($settings['excluded'], $privileged) === []) {
            $findings[] = $this->finding(
                AuditFinding::SEVERITY_WARNING,
                __('Aucun compte de secours n\'est exclu du blocage', 'configurationglpiauto'),
                __('Aucun des comptes exclus du blocage n\'est un compte à privilèges actif : une attaque sur les comptes d\'administration pourrait les bloquer tous en même temps.', 'configurationglpiauto'),
                __('Ajoutez un compte d\'administration de secours (mot de passe long, double authentification) aux comptes exclus du blocage.', 'configurationglpiauto'),
                $link
            );
        }

        return $findings;
    }

    /**
     * Lien vers la fiche de chaque compte qui existe dans GLPI.
     *
     * @param list<array{login: string}> $accounts
     * @return array<string, string>
     */
    private function accountLinks(array $accounts): array
    {
        $links = [];
        $user = new User();
        foreach (array_slice($accounts, 0, ParkAudit::LISTED) as $account) {
            if ($user->getFromDBbyName($account['login'])) {
                $links[$account['login']] = User::getFormURLWithID((int) $user->getID());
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
