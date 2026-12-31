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

namespace GlpiPlugin\Configurationglpiauto\Install;

use Html;
use Session;
use Toolbox;

/**
 * Issue #572 : onglet « Sauvegardes » de la page du plugin, en lecture seule. Il dit ce que contient
 * une sauvegarde, quand elle est faite, où elle est rangée, et liste les fichiers présents avec leur
 * contrôle d'intégrité. Ni téléchargement ni restauration depuis le navigateur : comme dans le
 * composant commun (parime/glpi-plugin-template#41), les fichiers ne sont jamais servis par une page
 * et la restauration reste une commande console du serveur.
 *
 * La liste des fichiers couvre toute l'instance (toutes les entités) : elle n'est montrée qu'à un
 * profil qui a le droit de modifier la configuration de GLPI depuis l'entité racine.
 */
final class BackupPage
{
    /** Au-delà, la signature n'est pas recalculée à chaque affichage (fichier lu en entier). */
    private const VERIFY_MAX_BYTES = 20 * 1024 * 1024;

    private const DOC_URL = 'https://github.com/parime/Configuration-glpi-auto/blob/main/README.md#sauvegarde-des-donn%C3%A9es-du-plugin';

    /**
     * Valeurs affichées par templates/_backup_settings.html.twig.
     *
     * @return array<string, mixed>
     */
    public static function view(?Backup $backup = null): array
    {
        $backup ??= Backup::forPlugin();
        $canList = self::canList();

        return [
            // Chemin complet du serveur pour qui peut lister les fichiers, sinon l'emplacement par défaut.
            'directory' => $canList ? $backup->directory : 'files/_plugins/configurationglpiauto/backups',
            'tables'    => self::tables($backup),
            'config'    => $backup->configContexts === []
                ? 0
                : countElementsInTable('glpi_configs', ['context' => $backup->configContexts]),
            'rights'    => $backup->rights === []
                ? 0
                : countElementsInTable('glpi_profilerights', ['name' => $backup->rights]),
            'can_list'  => $canList,
            'backups'   => $canList ? self::files($backup) : [],
            'commands'  => [
                'list'     => 'php bin/console plugins:configurationglpiauto:backup:list',
                'create'   => 'php bin/console plugins:configurationglpiauto:backup:create',
                'restore'  => 'php bin/console plugins:configurationglpiauto:backup:restore <fichier>',
                'apply'    => 'php bin/console plugins:configurationglpiauto:backup:restore <fichier> --apply',
                'rollback' => 'php bin/console plugins:configurationglpiauto:backup:rollback',
            ],
            'doc_url'   => self::DOC_URL,
        ];
    }

    /** Droit de modifier la configuration de GLPI, depuis l'entité racine (fichiers de toute l'instance). */
    public static function canList(): bool
    {
        return (bool) Session::haveRight('config', UPDATE) && Session::haveAccessToEntity(0);
    }

    /**
     * Libellé du motif d'une sauvegarde (raison écrite dans son en-tête). Une copie d'avant mise à
     * jour est dite « avant la mise à jour vers <version cible> » ; la version de ses données est
     * affichée à part (#46).
     */
    public static function reasonLabel(string $reason, string $target = ''): string
    {
        if ($reason === Backup::REASON_PRE_UPDATE && $target !== '') {
            return sprintf(__('Avant la mise à jour vers %s', 'configurationglpiauto'), $target);
        }

        return match ($reason) {
            Backup::REASON_UNINSTALL   => __('Avant la désinstallation', 'configurationglpiauto'),
            Backup::REASON_PRE_UPDATE  => __('Avant une mise à jour', 'configurationglpiauto'),
            Backup::REASON_PRE_RESTORE => __('Avant une restauration', 'configurationglpiauto'),
            Backup::REASON_MANUAL      => __('À la demande', 'configurationglpiauto'),
            default                    => __('Inconnu', 'configurationglpiauto'),
        };
    }

    /** Couleur du badge de motif (charte commune, _badge.html.twig). */
    public static function reasonKind(string $reason): string
    {
        return match ($reason) {
            Backup::REASON_UNINSTALL   => 'warning',
            Backup::REASON_PRE_UPDATE  => 'info',
            Backup::REASON_PRE_RESTORE => 'neutral',
            default                    => 'ok',
        };
    }

    /**
     * Tables sauvegardées, avec ce qu'elles contiennent et leur nombre de lignes actuel.
     *
     * @return list<array{table: string, label: string, rows: int|null}>
     */
    private static function tables(Backup $backup): array
    {
        global $DB;

        $labels = self::tableLabels();
        $tables = [];
        foreach ($backup->tables as $table) {
            $tables[] = [
                'table' => $table,
                'label' => $labels[$table] ?? $table,
                'rows'  => $DB->tableExists($table, false) ? countElementsInTable($table) : null,
            ];
        }

        return $tables;
    }

    /** @return array<string, string> */
    private static function tableLabels(): array
    {
        $prefix = 'glpi_plugin_configurationglpiauto_';

        return [
            $prefix . 'configs'           => __('Réglages de l\'assistant et du plugin', 'configurationglpiauto'),
            $prefix . 'profiles'          => __('Modèles de profil de configuration (Blueprints)', 'configurationglpiauto'),
            $prefix . 'history'           => __('Historique des configurations et points de sauvegarde', 'configurationglpiauto'),
            $prefix . 'fueltypes'         => __('Types de carburant des véhicules', 'configurationglpiauto'),
            $prefix . 'jiraimports'       => __('Tickets importés de Jira (correspondance des clés)', 'configurationglpiauto'),
            $prefix . 'csvimportprofiles' => __('Correspondances d\'import CSV', 'configurationglpiauto'),
            $prefix . 'eolcaches'         => __('Dates de fin de support téléchargées', 'configurationglpiauto'),
            $prefix . 'managedforms'      => __('Formulaires du catalogue créés par le plugin', 'configurationglpiauto'),
            $prefix . 'auditruns'         => __('Historique des audits', 'configurationglpiauto'),
            $prefix . 'loginattempts'     => __('Essais de connexion notés', 'configurationglpiauto'),
            $prefix . 'loginblocks'       => __('Comptes et adresses bloqués', 'configurationglpiauto'),
            $prefix . 'guides'            => __('Parcours guidés', 'configurationglpiauto'),
            $prefix . 'spaces'            => __('Espaces de service (brouillons et publications)', 'configurationglpiauto'),
            $prefix . 'challenges'        => __('Défis d\'équipe et leurs résultats', 'configurationglpiauto'),
            $prefix . 'badgeshares'       => __('Personnes qui montrent leurs badges à leur équipe', 'configurationglpiauto'),
            $prefix . 'antiviruslogs'     => __('Journal antivirus', 'configurationglpiauto'),
        ];
    }

    /**
     * Sauvegardes présentes, la plus récente d'abord, avec leur contrôle d'intégrité (signature
     * HMAC par la clé de l'instance, comme avant une restauration).
     *
     * @return list<array<string, mixed>>
     */
    private static function files(Backup $backup): array
    {
        $files = [];
        foreach ($backup->list() as $file) {
            $integrity = 'unchecked';
            if ($file['size'] <= self::VERIFY_MAX_BYTES) {
                try {
                    BackupFile::verify($backup->path($file['name']), $backup->signingKey());
                    $integrity = 'ok';
                } catch (BackupException) {
                    $integrity = 'invalid';
                }
            }
            $time = strtotime($file['created']);
            $files[] = [
                'name'         => $file['name'],
                'reason_label' => self::reasonLabel($file['reason'], $file['target']),
                'reason_kind'  => self::reasonKind($file['reason']),
                // Version des données (Backup::versions()) : vide si inconnue, copie d'avant mise à
                // jour écrite avant son enregistrement par exemple.
                'version'      => $file['version'],
                'created'      => $time === false ? $file['created'] : Html::convDateTime(date('Y-m-d H:i:s', $time)),
                'size'         => Toolbox::getSize($file['size']),
                'integrity'    => $integrity,
            ];
        }

        return $files;
    }
}
