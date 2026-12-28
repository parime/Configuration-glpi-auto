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

use GlpiPlugin\Configurationglpiauto\Install\Backup;
use GlpiPlugin\Configurationglpiauto\Install\BackupException;
use GlpiPlugin\Configurationglpiauto\Install\Installer;

/*
 * Issue #572 : sauvegarde des données avant toute migration et avant la désinstallation (composant
 * commun « Sauvegarde » du modèle de plugin, src/Install/Backup.php) : si elle échoue, rien n'est
 * modifié.
 */

function plugin_configurationglpiauto_install(): bool
{
    // Copie des données avant migration (mise à jour seulement : rien à copier à la première
    // installation). Une copie déjà prise pour cette version, avant une migration en échec, est gardée.
    // Son en-tête porte la version des données (enregistrée ci-dessous à la fin de l'installation)
    // et la version cible.
    $backup = Backup::forPlugin();
    try {
        $backup->beforeMigration();
    } catch (BackupException $e) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __(
                'La sauvegarde avant la mise à jour a échoué, la mise à jour n\'a donc pas été lancée : %s',
                'configurationglpiauto'
            ),
            $e->getMessage(),
        )), false, ERROR);

        return false;
    }

    $migration = new Migration(PLUGIN_CONFIGURATIONGLPIAUTO_VERSION);
    if (!(new Installer())->install($migration)) {
        return false;
    }

    // Données désormais dans la version du code : la prochaine copie d'avant migration la portera.
    $backup->recordDataVersion();

    return true;
}

function plugin_configurationglpiauto_uninstall(): bool
{
    // Export complet avant suppression, restaurable par plugins:configurationglpiauto:backup:restore.
    // Le cœur ignore la valeur renvoyée par cette fonction : en cas d'échec, l'exception interrompt
    // la désinstallation avant toute suppression (le plugin reste installé).
    $backup = Backup::forPlugin();
    try {
        $name = $backup->create(Backup::REASON_UNINSTALL);
    } catch (BackupException $e) {
        $message = sprintf(
            __('La sauvegarde des données a échoué, rien n\'a donc été supprimé : %s', 'configurationglpiauto'),
            $e->getMessage(),
        );
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
        // Le cœur a déjà retiré les tâches automatiques du plugin avant de l'appeler : elles sont
        // réenregistrées (réglages par défaut), le plugin restant installé.
        Installer::registerCronTasks();

        throw new BackupException($message, 0, $e);
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('Données du plugin sauvegardées dans %s avant la désinstallation.', 'configurationglpiauto'),
        $backup->directory . '/' . $name,
    )), false, INFO);

    $backup->forgetDataVersion();
    $migration = new Migration(PLUGIN_CONFIGURATIONGLPIAUTO_VERSION);

    return (new Installer())->uninstall($migration);
}

/**
 * Issue #495 : intitulés propres au plugin, listés dans Configuration > Intitulés (types de
 * carburant des véhicules).
 *
 * @return array<class-string, string>
 */
function plugin_configurationglpiauto_getDropdown(): array
{
    if (!Plugin::isPluginActive('configurationglpiauto')) {
        return [];
    }

    return [\GlpiPlugin\Configurationglpiauto\FuelType::class => \GlpiPlugin\Configurationglpiauto\FuelType::getTypeName(2)];
}
