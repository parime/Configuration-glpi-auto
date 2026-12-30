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

namespace GlpiPlugin\Configurationglpiauto\Audit\Framework;

/**
 * Issue #615 : noms des référentiels et intitulés des mesures citées par les contrôles livrés. Ces
 * intitulés sont rédigés par le projet, pour aider à se repérer : ils ne remplacent pas le texte
 * officiel et n'en sont pas une copie.
 */
final class FrameworkLabels
{
    /** @return array<string, string> */
    public static function frameworks(): array
    {
        return [
            AuditReferences::ISO   => __('ISO/IEC 27001:2022, annexe A', 'configurationglpiauto'),
            AuditReferences::CIS   => 'CIS Controls v8.1',
            AuditReferences::ANSSI => __('Guide d\'hygiène informatique de l\'ANSSI', 'configurationglpiauto'),
        ];
    }

    /** Intitulé rédigé par le projet ; vide pour une mesure citée seulement par un contrôle personnalisé. */
    public static function measure(string $framework, string $number): string
    {
        $labels = [
            AuditReferences::ISO => [
                '5.9'  => __('Tenir l\'inventaire du matériel et des données', 'configurationglpiauto'),
                '5.17' => __('Protéger les mots de passe et les jetons', 'configurationglpiauto'),
                '5.18' => __('Donner, revoir et retirer les droits', 'configurationglpiauto'),
                '8.2'  => __('Limiter les comptes à privilèges', 'configurationglpiauto'),
                '8.5'  => __('Vérifier solidement l\'identité à la connexion', 'configurationglpiauto'),
                '8.7'  => __('Bloquer les programmes malveillants', 'configurationglpiauto'),
                '8.8'  => __('Corriger les failles connues', 'configurationglpiauto'),
                '8.9'  => __('Maîtriser les réglages des systèmes', 'configurationglpiauto'),
                '8.15' => __('Garder les traces d\'activité', 'configurationglpiauto'),
                '8.16' => __('Repérer les comportements anormaux', 'configurationglpiauto'),
                '8.31' => __('Isoler les essais de la production', 'configurationglpiauto'),
            ],
            AuditReferences::CIS => [
                '1.1'  => __('Tenir l\'inventaire détaillé du matériel', 'configurationglpiauto'),
                '2.1'  => __('Tenir l\'inventaire des logiciels', 'configurationglpiauto'),
                '2.2'  => __('N\'utiliser que des logiciels encore maintenus', 'configurationglpiauto'),
                '3.10' => __('Chiffrer les échanges sensibles', 'configurationglpiauto'),
                '4.1'  => __('Suivre une configuration de référence sûre', 'configurationglpiauto'),
                '4.7'  => __('Neutraliser les comptes livrés par défaut', 'configurationglpiauto'),
                '5.1'  => __('Tenir et revoir la liste des comptes', 'configurationglpiauto'),
                '5.2'  => __('Exiger des mots de passe solides et différents', 'configurationglpiauto'),
                '5.3'  => __('Fermer les comptes qui ne servent plus', 'configurationglpiauto'),
                '5.5'  => __('Tenir et revoir la liste des comptes de service', 'configurationglpiauto'),
                '6.5'  => __('Double authentification des administrateurs', 'configurationglpiauto'),
                '7.4'  => __('Mettre à jour les applications', 'configurationglpiauto'),
                '8.10' => __('Garder les journaux assez longtemps', 'configurationglpiauto'),
                '8.11' => __('Relire les journaux', 'configurationglpiauto'),
                '10.1' => __('Installer un antivirus', 'configurationglpiauto'),
                '10.2' => __('Mettre à jour l\'antivirus automatiquement', 'configurationglpiauto'),
                '12.4' => __('Tenir à jour la description du réseau', 'configurationglpiauto'),
                '16.7' => __('Durcir les serveurs des applications', 'configurationglpiauto'),
                '16.8' => __('Séparer production et essais', 'configurationglpiauto'),
            ],
            AuditReferences::ANSSI => [
                '4'  => __('Connaître les serveurs sensibles et le schéma du réseau', 'configurationglpiauto'),
                '5'  => __('Tenir la liste des comptes privilégiés', 'configurationglpiauto'),
                '10' => __('Fixer des règles de mots de passe et les vérifier', 'configurationglpiauto'),
                '12' => __('Changer les mots de passe livrés par défaut', 'configurationglpiauto'),
                '13' => __('Préférer une authentification forte', 'configurationglpiauto'),
                '21' => __('Choisir des protocoles réseau sûrs', 'configurationglpiauto'),
                '34' => __('Organiser les mises à jour', 'configurationglpiauto'),
                '35' => __('Prévoir la fin de support des logiciels', 'configurationglpiauto'),
                '36' => __('Activer et régler les journaux importants', 'configurationglpiauto'),
            ],
        ];

        return $labels[$framework][$number] ?? '';
    }
}
