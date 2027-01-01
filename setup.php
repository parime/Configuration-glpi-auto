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

use Glpi\Plugin\Hooks;
use GlpiPlugin\Configurationglpiauto\Antivirus\DocumentScanner;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\DropdownUnicity;
use GlpiPlugin\Configurationglpiauto\FuelType;
use GlpiPlugin\Configurationglpiauto\InstanceEnvironment;
use GlpiPlugin\Configurationglpiauto\Knowledge\KnowledgePage;
use GlpiPlugin\Configurationglpiauto\LoginGuard\LoginGuardListener;
use GlpiPlugin\Configurationglpiauto\Team\BadgeShare;
use GlpiPlugin\Configurationglpiauto\Team\Challenge;
use GlpiPlugin\Configurationglpiauto\Workday\WorkdayTab;

// Hard runtime requirement: GLPI does not autoload plugin src/ classes on its own.
// `composer install --no-dev` must be run after cloning, and any release package must bundle
// vendor/ - same constraint documented on the sibling glpi-vulnerability-manager plugin.
// Sans vendor/ (archive incomplète, clone sans `composer install --no-dev`), le plugin refuse de
// s'installer avec un message (check_prerequisites) au lieu d'une erreur fatale à chaque page.
if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

define('PLUGIN_CONFIGURATIONGLPIAUTO_VERSION', '1.64.0');
define('PLUGIN_CONFIGURATIONGLPIAUTO_MIN_GLPI', '11.0.0');
// GLPI 11 and 12 from a single code base (see src/Compat/).
define('PLUGIN_CONFIGURATIONGLPIAUTO_MAX_GLPI', '12.99.99');
define('PLUGIN_CONFIGURATIONGLPIAUTO_MIN_PHP', '8.2.0');

/**
 * Called by GLPI on every page load once the plugin is active. Registers hooks.
 */
function plugin_init_configurationglpiauto(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['configurationglpiauto'] = true;

    if (!Plugin::isPluginActive('configurationglpiauto')) {
        return;
    }

    // Format attendu par le coeur GLPI : une liste plate de classes par categorie (pas
    // ['types'=>[...],'icon'=>...]) : meme piege deja documente sur remise-glpi.
    //
    // Categorie 'config' (menu natif "Configuration" de GLPI), pas 'admin' : ce CRUD ne gere que
    // les modeles de profil de configuration propres au plugin (donnees utilisees par l'etape 1
    // de l'assistant), rien qui touche Utilisateurs/Groupes/Entites/Regles : le classer dans
    // "Administration" melangeait un ecran propre au plugin avec les reglages natifs de GLPI.
    // Retour utilisateur direct sur ce placement, corrige ici.
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['configurationglpiauto'] = [
        'config' => [ConfigurationProfile::class],
    ];

    // Icone "Configurer" sur la ligne du plugin dans Configuration > Plugins : la page des reglages
    // du plugin, en onglets (issue #495). L'usage (assistant, audit, profils, historique...) a sa
    // propre entree de menu ci-dessus, Configuration > Configuration GLPI Auto.
    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['configurationglpiauto'] = 'front/config.php';

    // parime/glpi-plugin-template#10 (charte section 8) : classes bg-X-subtle / text-X-emphasis des
    // couleurs nommées de Tabler (green, blue...), absentes de GLPI et de Tabler : sans cette feuille,
    // les badges verts et bleus de la page d'audit s'affichent sans fond.
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['configurationglpiauto'] = ['css/configurationglpiauto.css'];
    // Issue #581 : style du bandeau d'environnement et de son aperçu sur la page du plugin (quelques
    // lignes, sans effet tant qu'aucun bandeau n'est affiché).
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['configurationglpiauto'][] = InstanceEnvironment::CSS_FILE;
    // Contraste des textes (palettes sombres comprises), tableaux défilants au clavier : sur les seules
    // pages du plugin.
    if (str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/configurationglpiauto/front/')) {
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['configurationglpiauto'][] = 'css/plugin-screens.css';
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['configurationglpiauto'][] = 'js/scroll-tables.js';
        // Saisie rendue quand GLPI refuse un formulaire du plugin.
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['configurationglpiauto'][] = 'js/form-draft.js';
    }

    Plugin::registerClass(ConfigurationProfile::class);
    // Onglet des profils GLPI : attribuer les droits du plugin depuis l'interface.
    Plugin::registerClass(\GlpiPlugin\Configurationglpiauto\Profile::class, ['addtabon' => ['Profile']]);
    // Issue #285 : `notificationtemplates_types` rend la ligne de configuration porteuse de la
    // notification « Rapport d'audit périodique » (voir NotificationTargetConfig).
    Plugin::registerClass(Config::class, ['notificationtemplates_types' => true]);
    Plugin::registerClass(FuelType::class);
    // Issue #348 : onglet « Ma journée » de l'accueil de GLPI (désactivé par défaut, WorkdaySettings).
    Plugin::registerClass(WorkdayTab::class, ['addtabon' => ['Central']]);
    // Issue #349 : carte de la base de connaissances et parcours guidés (désactivés par défaut).
    KnowledgePage::register();
    Plugin::registerClass(ConfigHistory::class);

    // Issue #298 : pas de fabricant, modele, type ou systeme d'exploitation en double (l'option
    // de l'assistant est lue au moment de l'ajout, voir DropdownUnicity).
    // Issue #580 : analyse antivirus facultative (désactivée par défaut) des documents, avant que
    // GLPI ne copie le fichier dans files/ (voir DocumentScanner).
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['configurationglpiauto'] = DropdownUnicity::hooks('preItemAdd')
        + DocumentScanner::hooks('preItemAdd');
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['configurationglpiauto'] = DropdownUnicity::hooks('preItemUpdate')
        + DocumentScanner::hooks('preItemUpdate');

    // Issue #337 : défis d'un groupe ou d'une entité supprimés, accord de partage d'un compte supprimé.
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['configurationglpiauto'] = [
        'Group'  => [Challenge::class, 'ownerPurged'],
        'Entity' => [Challenge::class, 'ownerPurged'],
        'User'   => [BadgeShare::class, 'userPurged'],
    ];

    // Issue #579 : protection facultative contre les essais répétés de mot de passe (désactivée par
    // défaut). Ne s'accroche qu'à l'envoi des formulaires de connexion et de mot de passe oublié.
    LoginGuardListener::register();

    // Issue #581 : bandeau de l'environnement (recette, préproduction...) en haut de chaque page.
    // Rien n'est ajouté en production, l'environnement par défaut.
    InstanceEnvironment::register();
}

/**
 * Plugin metadata displayed in GLPI's plugin list.
 */
function plugin_version_configurationglpiauto(): array
{
    return [
        'name'         => 'Configuration GLPI Auto',
        'version'      => PLUGIN_CONFIGURATIONGLPIAUTO_VERSION,
        'author'       => 'Vincent GUILLOTTE',
        'license'      => 'GPL-3.0-or-later',
        'homepage'     => 'https://github.com/parime/Configuration-glpi-auto',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_CONFIGURATIONGLPIAUTO_MIN_GLPI,
                'max' => PLUGIN_CONFIGURATIONGLPIAUTO_MAX_GLPI,
            ],
            'php' => [
                'min' => PLUGIN_CONFIGURATIONGLPIAUTO_MIN_PHP,
            ],
        ],
    ];
}

/**
 * Checked by GLPI before allowing activation. Must not assume GLPI's own autoloading has run for
 * plugin classes yet, hence the explicit require above.
 */
function plugin_configurationglpiauto_check_prerequisites(): bool
{
    if (!is_readable(__DIR__ . '/vendor/autoload.php')) {
        echo 'Dépendances manquantes : exécutez « composer install --no-dev » dans le dossier du plugin.';
        return false;
    }

    if (version_compare(PHP_VERSION, PLUGIN_CONFIGURATIONGLPIAUTO_MIN_PHP, '<')) {
        echo sprintf('Cette version du plugin nécessite PHP %s minimum.', PLUGIN_CONFIGURATIONGLPIAUTO_MIN_PHP);
        return false;
    }

    if (defined('GLPI_VERSION') && version_compare(GLPI_VERSION, PLUGIN_CONFIGURATIONGLPIAUTO_MIN_GLPI, '<')) {
        echo sprintf('Cette version du plugin nécessite GLPI %s minimum.', PLUGIN_CONFIGURATIONGLPIAUTO_MIN_GLPI);
        return false;
    }

    return true;
}

/**
 * Checked by GLPI to verify the plugin's own configuration is valid (none required yet).
 */
function plugin_configurationglpiauto_check_config(bool $verbose = false): bool
{
    return true;
}
