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

/**
 * Donnees du test de controle d'acces de bout en bout (tests/security/access-matrix.sh), lance
 * par la CI dans une instance GLPI jetable : un profil « delegue » qui detient tous les droits de
 * ce plugin mais aucun droit natif GLPI privilegie (config, entity, regles...) : le cas exact de
 * la delegation que Profile.php documente.
 *
 * Usage (en www-data, depuis la racine GLPI) :
 *   php plugins/configurationglpiauto/tests/security/setup.php           cree le profil et le compte
 *   php plugins/configurationglpiauto/tests/security/setup.php snapshot  instantane des objets natifs
 *   php plugins/configurationglpiauto/tests/security/setup.php xss       charge XSS dans chaque champ
 *   php plugins/configurationglpiauto/tests/security/setup.php uploads   nombre de profils
 *   php plugins/configurationglpiauto/tests/security/setup.php blueprint fichier Blueprint piege
 *   php plugins/configurationglpiauto/tests/security/setup.php fleet     type d'actif Vehicule (controle des restes)
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
Session::start();
if (!(new Auth())->login('glpi', 'glpi', false)) {
    fwrite(STDERR, "Connexion glpi/glpi impossible\n");
    exit(1);
}

global $DB;

// Version majeure de GLPI, lue par les scripts : GLPI 12 protège les formulaires autrement (origine de
// la requête) et redemande le mot de passe avant de toucher aux groupes.
$glpiMajor = (int) GLPI_VERSION;

if (($argv[1] ?? '') === 'fleet') {
    // Type d'actif Vehicule : son champ « type_carburant » pointe vers une classe de ce plugin, et le
    // controle commun des restes doit le voir retire a la desinstallation.
    $config = new \GlpiPlugin\Configurationglpiauto\Config();
    $config->fields = array_merge(\GlpiPlugin\Configurationglpiauto\Config::getDefaults(), [
        'category_branches' => json_encode(['flotte']),
    ]);
    (new \GlpiPlugin\Configurationglpiauto\VehicleAssetBuilder())->build($config);
    exit(0);
}

if (($argv[1] ?? '') === 'xss') {
    // Charge piegee dans chaque champ texte libre (configuration, arborescence d'entites, type de
    // carburant, point d'historique, blueprint) : tests/security/xss-check.sh verifie qu'aucune
    // page ne la restitue telle quelle. Affiche les ids des objets pieges en JSON.
    $canary = "<svg/onload=alert('xss-canary')>";
    $config = \GlpiPlugin\Configurationglpiauto\Config::getConfig();
    $DB->update(\GlpiPlugin\Configurationglpiauto\Config::getTable(), [
        'calendar_name'              => $canary,
        'ldap_rights_group_template' => $canary,
        // #467 : correspondance de fin de support, réaffichée dans la page de configuration
        // (onglet Fin de support, #495).
        'audit_eol_enabled'          => 1,
        'audit_eol_mapping'          => $canary . ' = windows',
        // #614 : contrôle personnalisé non respecté (balises retirées à la lecture, le reste est affiché).
        'audit_custom_checks'        => json_encode([[
            'id' => 'c0ffee00', 'name' => 'Regle ' . $canary, 'description' => $canary, 'recommendation' => $canary,
            'enabled' => 1, 'source' => 'config', 'config' => 'password_min_length',
            'operator' => 'min', 'threshold' => 9999, 'severity' => 'warning',
        ]]),
        'entity_tree'                => json_encode([['name' => $canary, 'children' => [['name' => $canary, 'children' => []]]]]),
    ], ['id' => $config->getID()]);
    $config->getFromDB($config->getID());
    $blueprint = \GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer::export(
        $config->fields,
        $canary,
        PLUGIN_CONFIGURATIONGLPIAUTO_VERSION
    );
    // #468 : une application simulée affiche les écarts de l'audit (calendrier piégé absent).
    \GlpiPlugin\Configurationglpiauto\ConfigHistory::captureAutomatic($config);
    $profileItem = new \GlpiPlugin\Configurationglpiauto\ConfigurationProfile();
    $ids = [
        'profile'  => (int) $profileItem->add([
            'name' => $canary, 'description' => $canary, 'comment' => $canary, 'type' => 'custom',
            'snapshot' => json_encode($blueprint),
        ]),
        'history'  => \GlpiPlugin\Configurationglpiauto\ConfigHistory::captureManual($config, $canary),
        'fueltype' => (int) (new \GlpiPlugin\Configurationglpiauto\FuelType())->add(['name' => $canary, 'comment' => $canary]),
    ];
    // #349 : carte et parcours guidé, charge dans le nom d'une branche, d'un article et de chaque texte.
    \Config::setConfigurationValues('plugin:configurationglpiauto', ['knowledge_map' => 1, 'knowledge_guides' => 1]);
    if (\GlpiPlugin\Configurationglpiauto\Compat\GlpiVersion::isAtLeast12()) {
        $branch = (int) (new KnowbaseItem())->add(['name' => $canary, 'answer' => 'essai']);
        $article = (int) (new KnowbaseItem())->add(['name' => $canary, 'answer' => 'essai', '_parents' => [$branch]]);
    } else {
        $branch = (int) getItemForItemtype('KnowbaseItemCategory')->add(['name' => $canary, 'entities_id' => 0, 'is_recursive' => 1]);
        $article = (int) (new KnowbaseItem())->add(['name' => $canary, 'answer' => 'essai', '_categories' => [$branch]]);
    }
    $steps = new \GlpiPlugin\Configurationglpiauto\Knowledge\GuideTree();
    $steps->add(0, ['text' => $canary]);
    $steps->add(1, ['answer' => $canary, 'kind' => 'article', 'items_id' => $article]);
    $steps->add(1, ['answer' => $canary, 'kind' => 'message', 'text' => $canary]);
    $ids['guide'] = (int) (new \GlpiPlugin\Configurationglpiauto\Knowledge\Guide())->add([
        'name' => $canary, 'description' => $canary, 'entities_id' => 0, 'is_recursive' => 1,
        'audience' => 'all', 'is_published' => 1, 'steps' => $steps->encode(),
    ]);
    // #473 : brouillon d'espace de service, charge dans chaque texte modifiable.
    $content = \GlpiPlugin\Configurationglpiauto\Space\SpaceContent::defaults('hr', 'fr_FR');
    $content['group']['name'] = $canary;
    $content['categories']['root']['name'] = $canary;
    $content['articles']['leave'] = ['include' => true, 'name' => $canary, 'text' => $canary];
    $content['forms']['leave'] = ['include' => true, 'name' => $canary, 'description' => $canary];
    $content['collector'] = ['include' => true, 'address' => $canary, 'server' => $canary];
    $ids['space'] = (int) (new \GlpiPlugin\Configurationglpiauto\Space\ServiceSpace())->add(
        \GlpiPlugin\Configurationglpiauto\Space\ServiceSpace::draftInput('hr', 'fr_FR', 0, true, $content)
    );
    // #337 : défi d'équipe au nom piégé, relu dans les réglages.
    $ids['challenge'] = (int) (new \GlpiPlugin\Configurationglpiauto\Team\Challenge())->add([
        'name' => $canary, 'entities_id' => 0, 'indicator' => 'lasting', 'target' => 90,
        'begin_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', time() + 30 * DAY_TIMESTAMP),
    ]);
    // #609 : règle créée par un import (préfixe et valeur piégés), relue depuis l'historique.
    $rows = \GlpiPlugin\Configurationglpiauto\RuleImport\RuleTableParser::parse(
        "critere;valeur;profil\nmemberof;" . $canary . ";Self-Service\n",
        'right',
        \GlpiPlugin\Configurationglpiauto\RuleImport\RuleImportLabels::criteria('right')
    )['rows'];
    $ids['rule_import'] = \GlpiPlugin\Configurationglpiauto\RuleImport\RuleImporter::import(
        'right',
        $rows,
        \GlpiPlugin\Configurationglpiauto\RuleImport\RuleImporter::options(0, true, $canary, false),
        false
    )['journal'];
    // #608 : matériel créé par un import (nom et modèle piégés), relu depuis l'historique.
    $rows = \GlpiPlugin\Configurationglpiauto\AssetImport\AssetTableParser::parse(
        "nom;modele\n" . $canary . ';' . $canary . "\n",
        'generic',
        'dmy'
    )['rows'];
    $ids['asset_import'] = \GlpiPlugin\Configurationglpiauto\AssetImport\AssetImporter::import(
        $rows,
        \GlpiPlugin\Configurationglpiauto\AssetImport\AssetImporter::options(0, true, 'Computer', [])
    )['journal'];
    // #616 : catégorie masquée depuis l'audit (nom piégé), relue depuis l'historique.
    $category = (int) (new ITILCategory())->add(['name' => $canary . ' 616', 'entities_id' => 0, 'is_recursive' => 1, 'is_incident' => 1]);
    $DB->update('glpi_itilcategories', ['date_creation' => '2015-01-01 00:00:00'], ['id' => $category]);
    $oldTicket = (int) (new Ticket())->add(['name' => 'Ancien', 'content' => 'Ancien', 'entities_id' => 0]);
    $DB->update('glpi_tickets', ['date_creation' => '2015-01-01 00:00:00'], ['id' => $oldTicket]);
    $DB->update('glpi_entities', ['autopurge_delay' => Entity::CONFIG_NEVER], ['id' => 0]);
    Session::changeActiveEntities('all');
    $ids['hidden_items'] = \GlpiPlugin\Configurationglpiauto\Audit\Unused\HiddenConfiguration::hide('unused_categories', [$category])['journal'];
    echo json_encode($ids + ['glpi_major' => $glpiMajor]), "\n";
    exit(0);
}

if (($argv[1] ?? '') === 'uploads') {
    // Etat observe par tests/security/upload-check.sh : profils (blueprints importes), taille du
    // contenu stocke pour le dernier, service de geocodage configure.
    $table = \GlpiPlugin\Configurationglpiauto\ConfigurationProfile::getTable();
    $latest = $DB->request(['SELECT' => ['snapshot'], 'FROM' => $table, 'ORDER' => 'id DESC', 'LIMIT' => 1])->current();
    echo json_encode([
        'glpi_major' => $glpiMajor,
        'profiles' => countElementsInTable($table),
        'latest'   => strlen((string) ($latest['snapshot'] ?? '')),
        'endpoint' => (string) \GlpiPlugin\Configurationglpiauto\Config::getConfig()->fields['location_geocoding_endpoint'],
    ]), "\n";
    exit(0);
}

if (($argv[1] ?? '') === 'blueprint') {
    // Fichier Blueprint piege televerse par tests/security/upload-check.sh : charges XSS sous les
    // noms de colonnes et dans le nom, champs propres a l'instance, service de geocodage interne.
    $config = \GlpiPlugin\Configurationglpiauto\Config::getConfig();
    $blueprint = \GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer::export(
        $config->fields,
        "<svg/onload=alert('xss-canary')>",
        PLUGIN_CONFIGURATIONGLPIAUTO_VERSION
    );
    $blueprint['config']['calendar_days'] = '0;alert(document.cookie)//';
    $blueprint['config']['calendar_day_hours'] = '1;alert(1)//';
    $blueprint['config']['location_geocoding_endpoint'] = 'http://169.254.169.254';
    $blueprint['config']['id'] = 999999;
    echo json_encode($blueprint), "\n";
    exit(0);
}

if (($argv[1] ?? '') === 'snapshot') {
    // Ce que l'assistant ne doit jamais ecrire sans le droit natif correspondant.
    $snapshot = [];
    foreach ($DB->request(['SELECT' => ['sub_type'], 'COUNT' => 'n', 'FROM' => 'glpi_rules', 'GROUPBY' => 'sub_type']) as $row) {
        $snapshot['rules:' . $row['sub_type']] = (int) $row['n'];
    }
    $snapshot['fieldunicities'] = countElementsInTable('glpi_fieldunicities');
    $snapshot['entities'] = countElementsInTable('glpi_entities');
    $snapshot['assetdefinitions'] = countElementsInTable('glpi_assets_assetdefinitions');
    $snapshot['slms'] = countElementsInTable('glpi_slms');
    $snapshot['slas'] = countElementsInTable('glpi_slas') + countElementsInTable('glpi_olas');
    $snapshot['calendars'] = countElementsInTable('glpi_calendars');
    $snapshot['vlans'] = countElementsInTable('glpi_vlans');
    $snapshot['ipnetworks'] = countElementsInTable('glpi_ipnetworks');
    // Issue #429 : collecteurs de courriels (droit natif config).
    $snapshot['mailcollectors'] = countElementsInTable('glpi_mailcollectors');
    $snapshot['core:palette'] = (string) (\Config::getConfigurationValues('core', ['palette'])['palette'] ?? '');
    if ($DB->tableExists('glpi_plugin_assetsign_configs')) {
        foreach ($DB->request(['FROM' => 'glpi_plugin_assetsign_configs', 'WHERE' => ['entities_id' => 0]]) as $row) {
            $snapshot['assetsign:handover_states'] = (string) $row['handover_states'];
        }
    }
    ksort($snapshot);
    echo json_encode($snapshot), "\n";
    exit(0);
}

$account = static function (string $login, string $profileName, array $rights) use ($DB): int {
    $profile = new Profile();
    if (!$profile->getFromDBByCrit(['name' => $profileName])) {
        $profile->add(['name' => $profileName, 'interface' => 'central']);
    }
    $profileId = (int) $profile->getID();
    ProfileRight::updateProfileRights($profileId, $rights);

    $user = new User();
    if (!$user->getFromDBbyName($login)) {
        $user->add([
            'name' => $login, 'password' => 'Secrev#2026', 'password2' => 'Secrev#2026',
            'entities_id' => 0, '_profiles_id' => 0,
        ]);
    }
    $userId = (int) $user->getID();
    $DB->delete('glpi_profiles_users', ['users_id' => $userId]);
    $DB->insert('glpi_profiles_users', [
        'users_id' => $userId, 'profiles_id' => $profileId, 'entities_id' => 0,
        'is_recursive' => 1, 'is_dynamic' => 0, 'is_default_profile' => 1,
    ]);
    $DB->update('glpi_users', ['profiles_id' => $profileId], ['id' => $userId]);

    return $userId;
};

$noNativeRight = [
    'config' => 0, 'entity' => 0, 'rule_ldap' => 0, 'rule_ticket' => 0, 'rule_import' => 0,
    'rule_dictionnary_dropdown' => 0, 'rule_dictionnary_software' => 0,
    'rule_dictionnary_printer' => 0, 'rule_softwarecategories' => 0, 'slm' => 0, 'calendar' => 0,
    'rule_mailcollector' => 0,
];
// Délégué : tous les droits de ce plugin, aucun droit natif privilégié.
$account('securite-delegue', 'Securite - delegue assistant', [
    'plugin_configurationglpiauto_config'  => ALLSTANDARDRIGHT,
    'plugin_configurationglpiauto_profile' => ALLSTANDARDRIGHT,
] + $noNativeRight);
// Sans droit : aucun droit sur ce plugin, chaque page doit lui être refusée.
$account('securite-sans-droit', 'Securite - sans droit assistant', [
    'plugin_configurationglpiauto_config'  => 0,
    'plugin_configurationglpiauto_profile' => 0,
] + $noNativeRight);

// Service de géocodage pointé vers une adresse interne : le proxy doit refuser de l'appeler (SSRF).
$config = \GlpiPlugin\Configurationglpiauto\Config::getConfig();
$DB->update(
    \GlpiPlugin\Configurationglpiauto\Config::getTable(),
    ['location_geocoding_endpoint' => 'https://127.0.0.1'],
    ['id' => $config->getID()]
);
$config->getFromDB($config->getID());

// Blueprint piégé : charges XSS sous les noms de COLONNES (contournement de prepareInput() de la
// 1.3.0). Restauré via front/history_restore.php, il doit être neutralisé.
$blueprint = \GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer::export(
    $config->fields,
    'Blueprint securite',
    PLUGIN_CONFIGURATIONGLPIAUTO_VERSION
);
$blueprint['config']['calendar_days'] = '0;alert(document.cookie)//';
$blueprint['config']['calendar_day_hours'] = '1;alert(1)//';
$profileItem = new \GlpiPlugin\Configurationglpiauto\ConfigurationProfile();
$ids = [
    'profile' => (int) $profileItem->add([
        'name' => 'Blueprint securite', 'type' => 'custom', 'snapshot' => json_encode($blueprint),
    ]),
    'history' => \GlpiPlugin\Configurationglpiauto\ConfigHistory::captureManual($config, 'Point securite'),
    'fueltype' => (int) (new \GlpiPlugin\Configurationglpiauto\FuelType())->add(['name' => 'Carburant securite']),
];
// #349 : carte et parcours guidés activés, un parcours publié pour tous.
\Config::setConfigurationValues('plugin:configurationglpiauto', ['knowledge_map' => 1, 'knowledge_guides' => 1]);
$steps = new \GlpiPlugin\Configurationglpiauto\Knowledge\GuideTree();
$steps->add(0, ['text' => 'Question']);
$steps->add(1, ['answer' => 'Oui', 'kind' => 'message', 'text' => 'Fin']);
$ids['guide'] = (int) (new \GlpiPlugin\Configurationglpiauto\Knowledge\Guide())->add([
    'name' => 'Parcours securite', 'entities_id' => 0, 'is_recursive' => 1,
    'audience' => 'all', 'is_published' => 1, 'steps' => $steps->encode(),
]);
// #473 : brouillon d'espace de service avec un collecteur, dans l'entité racine.
$content = \GlpiPlugin\Configurationglpiauto\Space\SpaceContent::defaults('hr', 'fr_FR');
$content['collector'] = ['include' => true, 'address' => 'rh@exemple.test', 'server' => 'imap.exemple.test'];
$ids['space'] = (int) (new \GlpiPlugin\Configurationglpiauto\Space\ServiceSpace())->add(
    \GlpiPlugin\Configurationglpiauto\Space\ServiceSpace::draftInput('hr', 'fr_FR', 0, true, $content)
);
// #337 : défi d'équipe, sans groupe : visible des seules personnes qui règlent le plugin.
$ids['challenge'] = (int) (new \GlpiPlugin\Configurationglpiauto\Team\Challenge())->add([
    'name' => 'Defi securite', 'entities_id' => 0, 'indicator' => 'lasting', 'target' => 90,
    'begin_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', time() + 30 * DAY_TIMESTAMP),
]);

echo json_encode($ids + ['glpi_major' => $glpiMajor]), "\n";
