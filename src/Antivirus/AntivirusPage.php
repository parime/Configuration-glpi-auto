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

namespace GlpiPlugin\Configurationglpiauto\Antivirus;

use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use Html;
use Session;

/**
 * Issue #580 : onglet « Antivirus » de la page du plugin (réglages, test de la connexion, journal).
 * Droits vérifiés par ConfigSettings::handle() avant save().
 */
final class AntivirusPage
{
    /**
     * @param array<string, mixed> $post
     */
    public static function isPost(array $post): bool
    {
        return isset($post['save_antivirus']) || isset($post['antivirus_test']);
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function save(array $post): void
    {
        if (isset($post['antivirus_test'])) {
            self::test(AntivirusSettings::get());

            return;
        }

        $address = (string) ($post['antivirus_address'] ?? '');
        if (AntivirusSettings::normalizeAddress($address) === null) {
            Session::addMessageAfterRedirect(
                __('Adresse du démon clamd invalide : écrivez par exemple tcp://127.0.0.1:3310 ou unix:///run/clamav/clamd.ctl. Réglages non enregistrés.', 'configurationglpiauto'),
                false,
                ERROR
            );

            return;
        }
        $settings = AntivirusSettings::store([
            'antivirus_enabled'  => empty($post['antivirus_enabled']) ? 0 : 1,
            'antivirus_address'  => $address,
            'antivirus_timeout'  => $post['antivirus_timeout'] ?? AntivirusSettings::DEFAULT_TIMEOUT,
            'antivirus_on_error' => (string) ($post['antivirus_on_error'] ?? AntivirusSettings::ON_ERROR_ACCEPT),
            'antivirus_notify'   => empty($post['antivirus_notify']) ? 0 : 1,
        ]);
        Session::addMessageAfterRedirect($settings['enabled']
            ? __('Analyse antivirus des documents activée.', 'configurationglpiauto')
            : __('Réglages de l\'analyse antivirus enregistrés (analyse désactivée).', 'configurationglpiauto'));
        if ($settings['enabled']) {
            // Prévenir tout de suite si le démon ne répond pas, plutôt qu'au premier dépôt.
            self::test($settings);
        }
    }

    /**
     * Teste la connexion au démon et la détection, avec le fichier de test EICAR.
     *
     * @param array{address: string, timeout: int} $settings
     */
    private static function test(array $settings): void
    {
        $status = EngineStatus::probe($settings, true);
        if (!$status['reachable']) {
            Session::addMessageAfterRedirect(
                htmlescape(sprintf(
                    __('Le démon clamd ne répond pas à l\'adresse %1$s (%2$s). Vérifiez qu\'il est démarré et que l\'adresse est la bonne.', 'configurationglpiauto'),
                    $settings['address'],
                    $status['error']
                )),
                false,
                ERROR
            );

            return;
        }
        $eicar = $status['eicar'];
        if ($eicar instanceof ScanResult && $eicar->isInfected()) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Connexion réussie : %1$s, base de signatures %2$s. Le fichier de test EICAR est bien détecté (%3$s).', 'configurationglpiauto'),
                'ClamAV ' . $status['engine'],
                self::databaseLabel($status['database'], $status['date']),
                $eicar->signature
            )));

            return;
        }
        Session::addMessageAfterRedirect(
            htmlescape(sprintf(
                __('Le démon clamd répond (%1$s), mais le fichier de test EICAR n\'a pas été détecté (%2$s) : vérifiez que la base de signatures est chargée.', 'configurationglpiauto'),
                'ClamAV ' . $status['engine'],
                $eicar instanceof ScanResult ? ($eicar->detail !== '' ? $eicar->detail : $eicar->status) : ''
            )),
            false,
            WARNING
        );
    }

    public static function databaseLabel(int $database, ?int $date): string
    {
        if ($database === 0) {
            return __('non chargée', 'configurationglpiauto');
        }

        return $date === null
            ? (string) $database
            : sprintf(__('%1$d du %2$s', 'configurationglpiauto'), $database, Html::convDateTime(date('Y-m-d H:i:s', $date)));
    }

    /**
     * Onglet « Antivirus » de la page du plugin : réglages et état du journal, sans son détail (le
     * journal est un écran d'usage, front/antivirus.php).
     *
     * @return array<string, mixed>
     */
    public static function view(): array
    {
        $last = AntivirusLog::latest(1);

        return [
            'installed' => AntivirusLog::isInstalled(),
            'settings'  => AntivirusSettings::get(),
            'timeout'   => ['min' => AntivirusSettings::MIN_TIMEOUT, 'max' => AntivirusSettings::MAX_TIMEOUT],
            'summary'   => [
                'refused' => AntivirusLog::refusedSince(date('Y-m-d H:i:s', time() - 30 * 86400)),
                'last'    => $last === [] ? null : (string) Html::convDateTime((string) $last[0]['date_creation']),
            ],
            'log_url'   => FrontUrl::get('antivirus.php'),
        ];
    }

    /**
     * Journal des refus et des analyses impossibles (front/antivirus.php).
     *
     * @return array<string, mixed>
     */
    public static function logView(int $limit = 100): array
    {
        $rows = [];
        foreach (AntivirusLog::latest($limit) as $row) {
            $itemtype = (string) $row['itemtype'];
            $item = $itemtype !== '' && (int) $row['items_id'] > 0 ? getItemForItemtype($itemtype) : false;
            $rows[] = [
                'date'      => (string) Html::convDateTime((string) $row['date_creation']),
                'filename'  => (string) $row['filename'],
                'outcome'   => (string) $row['outcome'],
                'accepted'  => (bool) $row['accepted'],
                'signature' => (string) $row['signature'],
                'detail'    => (string) $row['detail'],
                'user'      => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                'item'      => $item instanceof \CommonDBTM ? sprintf('%s %d', $item::getTypeName(1), (int) $row['items_id']) : '',
                'item_url'  => $item instanceof \CommonDBTM ? $item::getFormURLWithID((int) $row['items_id']) : null,
            ];
        }

        return [
            'enabled'      => AntivirusSettings::get()['enabled'],
            'rows'         => $rows,
            'keep_days'    => AntivirusLog::KEEP_DAYS,
            'log_file'     => 'files/_log/configurationglpiauto-antivirus.log',
            'audit_url'    => FrontUrl::get('audit.php'),
            'settings_url' => ConfigSettings::canView() ? ConfigSettings::url(ConfigSettings::TAB_ANTIVIRUS) : null,
        ];
    }
}
