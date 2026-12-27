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

use CommonDBTM;
use Document;
use GlpiPlugin\Configurationglpiauto\Config;
use NotificationEvent;
use Session;
use Toolbox;

/**
 * Issue #580 : analyse antivirus d'un document avant son enregistrement dans GLPI.
 *
 * Point d'accroche : les crochets pre_item_add et pre_item_update de Document. GLPI 11 et 12 les
 * appellent dans CommonDBTM::add() et update() AVANT prepareInputForAdd() / prepareInputForUpdate(),
 * qui copient le fichier de files/_tmp (champ « _filename », téléversement par le navigateur) ou de
 * files/_uploads (champ « upload_file ») vers files/ : le fichier est donc analysé à l'endroit où
 * il attend, avant d'être stocké. Tous les dépôts passent par là : formulaire Document, pièces jointes
 * des tickets, suivis et tâches (CommonDBTM::addFiles()), collecteur de courriels (qui crée les
 * documents par addFiles()), formulaires, API. Mettre $item->input à false annule l'ajout.
 */
final class DocumentScanner
{
    /** Événement de notification « document refusé par l'antivirus » (voir NotificationTargetConfig). */
    public const EVENT = 'antivirus_refused';

    /**
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function hooks(string $method): array
    {
        return [Document::class => [self::class, $method]];
    }

    public static function preItemAdd(CommonDBTM $item): void
    {
        self::guard($item);
    }

    public static function preItemUpdate(CommonDBTM $item): void
    {
        self::guard($item);
    }

    /**
     * Fichier en attente d'enregistrement dans les données envoyées à Document::add()/update(), ou
     * null s'il n'y en a pas (document de type lien, modification sans nouveau fichier). Mêmes règles
     * que Document::moveDocument() : un nom contenant un séparateur de dossier est ignoré (GLPI le
     * refuse aussi).
     *
     * @param array<string, mixed> $input
     * @return null|array{path: string, name: string}
     */
    public static function pendingFile(array $input, string $tmpDir, string $uploadDir): ?array
    {
        $file = null;
        $dir = $tmpDir;
        if (!empty($input['_filename']) && is_array($input['_filename'])) {
            $file = reset($input['_filename']);
        } elseif (!empty($input['upload_file']) && is_string($input['upload_file'])) {
            $file = $input['upload_file'];
            $dir = $uploadDir;
        }
        if (!is_string($file) || $file === '' || str_contains($file, '/') || str_contains($file, '\\')) {
            return null;
        }
        $prefix = isset($input['_prefix_filename']) && is_array($input['_prefix_filename']) ? reset($input['_prefix_filename']) : '';
        $name = is_string($prefix) && $prefix !== '' ? str_replace($prefix, '', $file) : $file;

        return ['path' => rtrim($dir, '/') . '/' . $file, 'name' => $name !== '' ? $name : $file];
    }

    /**
     * Élément auquel le document est rattaché à sa création, s'il est connu.
     *
     * @param array<string, mixed> $input
     * @return array{itemtype: string, items_id: int}
     */
    public static function target(array $input): array
    {
        if (!empty($input['itemtype']) && is_string($input['itemtype']) && (int) ($input['items_id'] ?? 0) > 0) {
            return ['itemtype' => $input['itemtype'], 'items_id' => (int) $input['items_id']];
        }
        if ((int) ($input['tickets_id'] ?? 0) > 0) {
            return ['itemtype' => \Ticket::class, 'items_id' => (int) $input['tickets_id']];
        }

        return ['itemtype' => '', 'items_id' => 0];
    }

    private static function guard(CommonDBTM $item): void
    {
        if (!$item instanceof Document || !is_array($item->input)) {
            return;
        }
        $settings = AntivirusSettings::get();
        if (!$settings['enabled']) {
            return;
        }
        $pending = self::pendingFile($item->input, GLPI_TMP_DIR, GLPI_UPLOAD_DIR);
        if ($pending === null || !is_file($pending['path'])) {
            return;
        }

        $result = AntivirusSettings::client($settings)->scanFile($pending['path']);
        if ($result->isClean()) {
            return;
        }
        $accepted = AntivirusSettings::accepts($result, $settings['on_error']);
        $context = ['filename' => $pending['name'], 'users_id' => (int) Session::getLoginUserID()] + self::target($item->input);
        AntivirusLog::record($result, $accepted, $context);
        Toolbox::logInFile('configurationglpiauto-antivirus', sprintf(
            "%s %s %s (%s) user=%d %s#%d\n",
            $accepted ? 'ACCEPTED' : 'REFUSED',
            $result->status,
            $pending['name'],
            $result->isInfected() ? $result->signature : $result->detail,
            $context['users_id'],
            $context['itemtype'],
            $context['items_id']
        ));

        if ($accepted) {
            return;
        }
        if ($result->isInfected()) {
            // Le fichier infecté ne reste pas dans le dossier temporaire de GLPI.
            @unlink($pending['path']); // nosemgrep: php.lang.security.unlink-use.unlink-use
        }
        Session::addMessageAfterRedirect(htmlescape(self::refusalMessage($result, $pending['name'])), false, ERROR);
        $item->input = false;

        if ($settings['notify']) {
            NotificationEvent::raiseEvent(self::EVENT, Config::getConfig(), [
                'antivirus' => $context + ['status' => $result->status, 'signature' => $result->signature, 'detail' => $result->detail],
            ]);
        }
    }

    public static function refusalMessage(ScanResult $result, string $filename): string
    {
        if ($result->isInfected()) {
            return sprintf(
                __('Le fichier « %1$s » a été refusé : l\'antivirus y a détecté « %2$s ». Il n\'a pas été enregistré dans GLPI. Supprimez-le de votre poste et prévenez votre service informatique.', 'configurationglpiauto'),
                $filename,
                $result->signature
            );
        }

        return sprintf(
            __('Le fichier « %s » n\'a pas été enregistré : l\'analyse antivirus est impossible pour le moment. Réessayez plus tard ; si le problème continue, prévenez votre service informatique.', 'configurationglpiauto'),
            $filename
        );
    }
}
