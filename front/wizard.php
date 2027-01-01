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

use GlpiPlugin\Configurationglpiauto\AssetsignSetupBuilder;
use GlpiPlugin\Configurationglpiauto\AssetsignTriggerBuilder;
use GlpiPlugin\Configurationglpiauto\AssetTypeBuilder;
use GlpiPlugin\Configurationglpiauto\AuditRequestFormBuilder;
use GlpiPlugin\Configurationglpiauto\BrandingBuilder;
use GlpiPlugin\Configurationglpiauto\BreakRoomFormBuilder;
use GlpiPlugin\Configurationglpiauto\BuildingAssetBuilder;
use GlpiPlugin\Configurationglpiauto\CalendarBuilder;
use GlpiPlugin\Configurationglpiauto\CategoryBuilder;
use GlpiPlugin\Configurationglpiauto\CertificateTypeBuilder;
use GlpiPlugin\Configurationglpiauto\ChangeManagementBuilder;
use GlpiPlugin\Configurationglpiauto\ChangeProblemTemplateBuilder;
use GlpiPlugin\Configurationglpiauto\CleanlinessRequestFormBuilder;
use GlpiPlugin\Configurationglpiauto\Compat\ReAuth;
use GlpiPlugin\Configurationglpiauto\ComputerTypeDictionaryBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigHistory;
use GlpiPlugin\Configurationglpiauto\ConfigurationProfile;
use GlpiPlugin\Configurationglpiauto\ContractReviewFormBuilder;
use GlpiPlugin\Configurationglpiauto\CountryHolidayBuilder;
use GlpiPlugin\Configurationglpiauto\DashboardBuilder;
use GlpiPlugin\Configurationglpiauto\DeliveryTrackingFormBuilder;
use GlpiPlugin\Configurationglpiauto\DeploymentRights;
use GlpiPlugin\Configurationglpiauto\DockerInventorySetup;
use GlpiPlugin\Configurationglpiauto\DocumentManagementBuilder;
use GlpiPlugin\Configurationglpiauto\EntityAddressBuilder;
use GlpiPlugin\Configurationglpiauto\EntityBuilder;
use GlpiPlugin\Configurationglpiauto\EntityInventoryRuleBuilder;
use GlpiPlugin\Configurationglpiauto\EventSupportFormBuilder;
use GlpiPlugin\Configurationglpiauto\FaqBuilder;
use GlpiPlugin\Configurationglpiauto\FieldUnicityBuilder;
use GlpiPlugin\Configurationglpiauto\FireSafetyAssetBuilder;
use GlpiPlugin\Configurationglpiauto\FollowupLibraryBuilder;
use GlpiPlugin\Configurationglpiauto\FuelCardFormBuilder;
use GlpiPlugin\Configurationglpiauto\FurnitureRequestFormBuilder;
use GlpiPlugin\Configurationglpiauto\GeneralSettingsBuilder;
use GlpiPlugin\Configurationglpiauto\GrcmanagerCisoGroupBuilder;
use GlpiPlugin\Configurationglpiauto\GrcmanagerManagerGroups;
use GlpiPlugin\Configurationglpiauto\GrcmanagerPeriodicReviewBuilder;
use GlpiPlugin\Configurationglpiauto\GrcmanagerRiskCatalogBuilder;
use GlpiPlugin\Configurationglpiauto\HelpdeskFormBuilder;
use GlpiPlugin\Configurationglpiauto\InstrumentCalibrationFormBuilder;
use GlpiPlugin\Configurationglpiauto\KnowbaseCategoryBuilder;
use GlpiPlugin\Configurationglpiauto\LeaveRequestFormBuilder;
use GlpiPlugin\Configurationglpiauto\LineOperatorBuilder;
use GlpiPlugin\Configurationglpiauto\LocationBuilder;
use GlpiPlugin\Configurationglpiauto\MailCollectorBuilder;
use GlpiPlugin\Configurationglpiauto\MailPrintingFormBuilder;
use GlpiPlugin\Configurationglpiauto\ManufacturerBuilder;
use GlpiPlugin\Configurationglpiauto\ManufacturerDictionaryBuilder;
use GlpiPlugin\Configurationglpiauto\MarketplaceBuilder;
use GlpiPlugin\Configurationglpiauto\MeetingRoomFormBuilder;
use GlpiPlugin\Configurationglpiauto\NonConformityFormBuilder;
use GlpiPlugin\Configurationglpiauto\NotificationBrandingBuilder;
use GlpiPlugin\Configurationglpiauto\OfficeSuppliesFormBuilder;
use GlpiPlugin\Configurationglpiauto\OperatingSystemDictionaryBuilder;
use GlpiPlugin\Configurationglpiauto\PaletteBuilder;
use GlpiPlugin\Configurationglpiauto\PhysicalSecurityAssetBuilder;
use GlpiPlugin\Configurationglpiauto\PlanningEventBuilder;
use GlpiPlugin\Configurationglpiauto\PreventiveMaintenanceFormBuilder;
use GlpiPlugin\Configurationglpiauto\PrinterDictionaryBuilder;
use GlpiPlugin\Configurationglpiauto\ProjectTaskTemplateBuilder;
use GlpiPlugin\Configurationglpiauto\ProjectTaxonomyBuilder;
use GlpiPlugin\Configurationglpiauto\ProjectTemplateBuilder;
use GlpiPlugin\Configurationglpiauto\RecurringTicketLibraryBuilder;
use GlpiPlugin\Configurationglpiauto\RecyclingRequestFormBuilder;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialBlueprint;
use GlpiPlugin\Configurationglpiauto\Referential\ReferentialSets;
use GlpiPlugin\Configurationglpiauto\RemoteWorkFormBuilder;
use GlpiPlugin\Configurationglpiauto\RequestFormLibraryBuilder;
use GlpiPlugin\Configurationglpiauto\RequestTypeTranslationBuilder;
use GlpiPlugin\Configurationglpiauto\RSSFeedBuilder;
use GlpiPlugin\Configurationglpiauto\RuleRightBuilder;
use GlpiPlugin\Configurationglpiauto\SatisfactionSurveyBuilder;
use GlpiPlugin\Configurationglpiauto\ServerAssetBuilder;
use GlpiPlugin\Configurationglpiauto\ServiceCatalogBuilder;
use GlpiPlugin\Configurationglpiauto\SlaBuilder;
use GlpiPlugin\Configurationglpiauto\SmtpBuilder;
use GlpiPlugin\Configurationglpiauto\SocialMediaPostFormBuilder;
use GlpiPlugin\Configurationglpiauto\SoftwareCategoryBuilder;
use GlpiPlugin\Configurationglpiauto\SoftwareDictionaryBuilder;
use GlpiPlugin\Configurationglpiauto\SoftwareLicenseTypeBuilder;
use GlpiPlugin\Configurationglpiauto\SolutionLibraryBuilder;
use GlpiPlugin\Configurationglpiauto\StateBuilder;
use GlpiPlugin\Configurationglpiauto\SupportTierBuilder;
use GlpiPlugin\Configurationglpiauto\TagBuilder;
use GlpiPlugin\Configurationglpiauto\TaskCategoryBuilder;
use GlpiPlugin\Configurationglpiauto\TaskTemplateBuilder;
use GlpiPlugin\Configurationglpiauto\TicketTemplateBuilder;
use GlpiPlugin\Configurationglpiauto\TwoFactorBuilder;
use GlpiPlugin\Configurationglpiauto\UserCategoryBuilder;
use GlpiPlugin\Configurationglpiauto\ValidationRoutingBuilder;
use GlpiPlugin\Configurationglpiauto\ValidationTemplateBuilder;
use GlpiPlugin\Configurationglpiauto\VehicleAssetBuilder;
use GlpiPlugin\Configurationglpiauto\VehicleIncidentFormBuilder;
use GlpiPlugin\Configurationglpiauto\VehicleMaintenanceFormBuilder;
use GlpiPlugin\Configurationglpiauto\VideoSurveillanceFormBuilder;
use GlpiPlugin\Configurationglpiauto\VipBuilder;
use GlpiPlugin\Configurationglpiauto\WaitReasonBuilder;
use GlpiPlugin\Configurationglpiauto\WebhookTemplateBuilder;
use GlpiPlugin\Configurationglpiauto\WebsiteUpdateFormBuilder;
use GlpiPlugin\Configurationglpiauto\WizardResult;

// Les pages front sont incluses depuis une méthode du routeur GLPI : $CFG_GLPI n'y est
// visible qu'après une déclaration globale explicite.
global $CFG_GLPI;

/**
 * Validates an uploaded entity logo and returns it as a `data:` URI, or null if missing/invalid.
 * `getimagesize()` reads the actual image header rather than trusting the browser-supplied MIME
 * type. SVG is deliberately not in the allow-list: it can carry an embedded `<script>`, and while
 * that wouldn't execute rendered as a CSS `background-image`, excluding it removes the question
 * entirely rather than relying on that distinction being reliable across browsers.
 *
 * @param array{error?: int, size?: int, tmp_name?: string} $file One entry of $_FILES.
 */
function buildEntityLogoDataUri(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    // 1 MB cap: this ends up base64-encoded (~33% larger) inside custom_css_code, a plain text
    // field: keeps the entity row (and every page load that renders this CSS) reasonably sized.
    if (($file['size'] ?? 0) > 1_000_000 || ($file['tmp_name'] ?? '') === '') {
        return null;
    }

    $info = @getimagesize($file['tmp_name']);
    $allowedMimes = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
    if ($info === false || !in_array($info['mime'], $allowedMimes, true)) {
        return null;
    }

    $data = file_get_contents($file['tmp_name']);
    if ($data === false) {
        return null;
    }

    return 'data:' . $info['mime'] . ';base64,' . base64_encode($data);
}

/**
 * Validates a GPS coordinate/altitude typed or auto-filled on the Lieux step (`ajax/geocode.php`
 * normally fills latitude/longitude from Nominatim, but the fields stay plain editable text
 * inputs, so a hand-typed or pasted value is just as possible; altitude is always manual, no
 * geocoding service returns elevation): same "trust nothing free-text" reasoning already applied
 * to `branding_primary_color`/`native_palette`/`location_geocoding_endpoint`. No digit-count cap
 * before the decimal point: latitude/longitude never exceed 3 digits by definition, but altitude
 * routinely does (a 2000m mountain site is a 4-digit value): the `$max` range check is what
 * actually bounds each field, not the string shape. Returns '' (silently dropped by the caller)
 * rather than throwing: same "never block finishing the wizard over an optional field" posture as
 * everywhere else in this file.
 */
function sanitizeCoordinate(string $value, float $max): string
{
    $value = trim($value);
    if ($value === '' || !preg_match('/^-?\d+(\.\d+)?$/', $value) || abs((float) $value) > $max) {
        return '';
    }

    return $value;
}

/**
 * Collects every `location_<field>_<path>` field the "Lieux" step's JS may have submitted, for
 * *any* node of the entity tree (not just the top-level ones) - `<path>` is the node's own
 * root-to-node child-index chain joined by `-` (e.g. `"1-0"`), the same encoding
 * `LocationBuilder::buildNode()` computes while walking `Config::getEntityTree()`, so a path here
 * always lines up with the exact node it was typed against. Scans `$_POST` directly rather than
 * looping over a known list of paths: unlike `entity_color_N`/`entity_logo_N` (always exactly one
 * entry per top-level node), nothing on this side knows in advance which paths exist deeper in the
 * tree: only the wizard's own JS, which only ever renders inputs for nodes an admin has actually
 * expanded.
 *
 * @return array<int|string, array<string, string>> Path => non-empty fields only (a node with
 *         nothing filled in has no entry at all, matching `LocationBuilder`'s "no data, no
 *         Location" rule). A root-level path ("0") is a plain numeric-string key, which PHP
 *         normalizes to an int array key on access: hence `int|string`, not just `string`.
 */
function collectLocationDataFromPost(): array
{
    $textFields = ['address', 'postcode', 'town', 'state', 'country', 'building', 'room', 'code', 'alias', 'comment'];
    $coordinateFields = ['latitude' => 90.0, 'longitude' => 180.0, 'altitude' => 10_000.0];

    $byPath = [];
    foreach ($_POST as $key => $value) {
        foreach ($textFields as $field) {
            $prefix = 'location_' . $field . '_';
            if (str_starts_with($key, $prefix)) {
                $sanitized = trim((string) $value);
                if ($sanitized !== '') {
                    $byPath[substr($key, strlen($prefix))][$field] = $sanitized;
                }
                continue 2;
            }
        }
        foreach ($coordinateFields as $field => $max) {
            $prefix = 'location_' . $field . '_';
            if (str_starts_with($key, $prefix)) {
                $sanitized = sanitizeCoordinate((string) $value, $max);
                if ($sanitized !== '') {
                    $byPath[substr($key, strlen($prefix))][$field] = $sanitized;
                }
            }
        }
    }

    return $byPath;
}

/**
 * Collects every `entity_comms_<field>_<path>` field - `Entity`'s own `phonenumber`/`fax`/
 * `website`/`email`, fields `Location` has no equivalent of, so they can't be folded into
 * `collectLocationDataFromPost()`'s reused address data. Same path-based scan, only rendered by
 * the wizard's JS when `entity_native_address_enabled` is checked.
 *
 * @return array<string, array{phonenumber?: string, fax?: string, website?: string, email?: string}>
 */
function collectEntityCommsFromPost(): array
{
    $byPath = [];
    foreach (['phonenumber', 'fax', 'website', 'email'] as $field) {
        $prefix = 'entity_comms_' . $field . '_';
        foreach ($_POST as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                $sanitized = trim((string) $value);
                if ($sanitized !== '') {
                    $byPath[substr($key, strlen($prefix))][$field] = $sanitized;
                }
            }
        }
    }

    return $byPath;
}

/**
 * Collects every `location_children_<path>` hidden field the "Lieux" step's JS may have submitted
 * - one JSON blob per entity path, holding whatever purely manual sub-locations (building/floor/
 * room, no entity of their own) the admin freely added/removed via that path's own tree editor.
 * Unlike `collectLocationDataFromPost()` (fixed, statically-known field set per path), this tree's
 * *shape* is entirely admin-driven, so it's serialized as JSON client-side rather than a a growing
 * set of flat named inputs: same reasoning `_entity_structure_fields.html.twig` already uses for
 * `entity_tree_json`.
 *
 * Recursively re-sanitizes every node server-side rather than trusting the submitted JSON shape:
 * unknown keys dropped, coordinates range-checked via `sanitizeCoordinate()`, a node with no name
 * kept (its `name` becomes '', `LocationBuilder` itself skips nameless nodes) so a malformed/
 * tampered blob never crashes the wizard, only silently produces fewer locations.
 *
 * @return array<string, array<int, array{name: string, fields: array<string, string>, children: array}>>
 */
/**
 * Issue #307 : plages IP et tag d'agent saisis pour chaque entité (`entity_inventory_ip_<path>`,
 * `entity_inventory_tag_<path>`, même encodage de chemin que les autres champs par entité).
 * Seules les plages IPv4 CIDR valides sont gardées.
 *
 * @return array<int|string, array{ranges: list<string>, tag: string}>
 */
function collectEntityInventoryFromPost(): array
{
    $byPath = [];
    foreach ($_POST as $key => $value) {
        if (str_starts_with((string) $key, 'entity_inventory_ip_')) {
            $path = substr((string) $key, strlen('entity_inventory_ip_'));
            $byPath[$path]['ranges'] = EntityInventoryRuleBuilder::parseRanges((string) $value);
        } elseif (str_starts_with((string) $key, 'entity_inventory_tag_')) {
            $path = substr((string) $key, strlen('entity_inventory_tag_'));
            $byPath[$path]['tag'] = trim((string) $value);
        }
    }

    return array_map(static fn (array $data): array => ['ranges' => $data['ranges'] ?? [], 'tag' => $data['tag'] ?? ''], $byPath);
}

function collectLocationChildrenFromPost(): array
{
    $textFields = ['address', 'postcode', 'town', 'state', 'country', 'building', 'room', 'code', 'alias', 'comment'];
    $coordinateFields = ['latitude' => 90.0, 'longitude' => 180.0, 'altitude' => 10_000.0];

    $sanitizeNode = function (array $node) use (&$sanitizeNode, $textFields, $coordinateFields): array {
        $fields = is_array($node['fields'] ?? null) ? $node['fields'] : [];
        $sanitizedFields = [];
        foreach ($textFields as $field) {
            $value = trim((string) ($fields[$field] ?? ''));
            if ($value !== '') {
                $sanitizedFields[$field] = $value;
            }
        }
        foreach ($coordinateFields as $field => $max) {
            $value = sanitizeCoordinate((string) ($fields[$field] ?? ''), $max);
            if ($value !== '') {
                $sanitizedFields[$field] = $value;
            }
        }

        $children = is_array($node['children'] ?? null) ? $node['children'] : [];

        return [
            'name' => trim((string) ($node['name'] ?? '')),
            'fields' => $sanitizedFields,
            'children' => array_values(array_map($sanitizeNode, array_filter($children, 'is_array'))),
        ];
    };

    $byPath = [];
    foreach ($_POST as $key => $value) {
        $prefix = 'location_children_';
        if (!str_starts_with($key, $prefix) || !is_string($value)) {
            continue;
        }
        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            continue;
        }
        $byPath[substr($key, strlen($prefix))] = array_values(array_map($sanitizeNode, array_filter($decoded, 'is_array')));
    }

    return $byPath;
}

/**
 * Read-only environment checks specific to what *this wizard* is about to do: GLPI's own
 * installer already validated its own PHP/MySQL version requirements before this plugin could
 * even run, so re-checking those would be pointless duplication. Scoped instead to the two things
 * this plugin's own file-writing features need and that genuinely vary by hosting environment
 * (confirmed the hard way this session: a permissions slip on `GLPI_CACHE_DIR` after an
 * out-of-band `rm -rf` produced a site-wide 500, not a wizard-specific failure). Informational
 * only: never blocks continuing, matches every other "starting point, not a decision" toggle in
 * this wizard.
 *
 * @return array<int, array{label: string, ok: bool, hint: string}>
 */
function checkEnvironmentPrerequisites(): array
{
    return [
        [
            'label' => __('Dossier des palettes personnalisées inscriptible', 'configurationglpiauto'),
            'ok' => is_dir(GLPI_THEMES_DIR) && is_writable(GLPI_THEMES_DIR),
            'hint' => sprintf(__('nécessaire à la palette personnalisée (étape 17) : vérifiez les droits sur %s', 'configurationglpiauto'), GLPI_THEMES_DIR),
        ],
        [
            'label' => __('Dossier de cache GLPI inscriptible', 'configurationglpiauto'),
            'ok' => is_dir(GLPI_CACHE_DIR) && is_writable(GLPI_CACHE_DIR),
            'hint' => sprintf(__('nécessaire au bon fonctionnement général de GLPI : vérifiez les droits sur %s', 'configurationglpiauto'), GLPI_CACHE_DIR),
        ],
        [
            'label' => __('Extension GD ou Imagick disponible', 'configurationglpiauto'),
            'ok' => extension_loaded('gd') || extension_loaded('imagick'),
            'hint' => __('utile pour valider les logos uploadés (étape 17) : ni l\'une ni l\'autre n\'est chargée', 'configurationglpiauto'),
        ],
    ];
}

/**
 * Mode Dry Run amélioré (issue #115), volet "validation pré-déploiement" : ce sont les 4 mêmes
 * vérifications `Session::haveRight()` déjà faites plus bas dans le bloc `finish` (POST) pour
 * décider quelles fonctionnalités exécuter : dupliquées ici (peu coûteuses, sans effet de bord)
 * plutôt que refactorées, pour ne jamais toucher ce chemin d'écriture déjà en production. Sans
 * cet avertissement, un opérateur dont le droit propre à ce plugin est délégué (voir Profile.php)
 * mais qui ne détient pas le droit natif GLPI correspondant remplit tout l'assistant sans jamais
 * savoir qu'une fonctionnalité entière sera silencieusement ignorée à l'étape "finish" - le
 * message de fin de course ne distingue pas "0 parce que non coché" de "0 parce que droit
 * manquant". Même forme/esprit que checkEnvironmentPrerequisites() ci-dessus : informationnel,
 * jamais bloquant.
 *
 * @return array<int, array{label: string, ok: bool, hint: string}>
 */
function checkDeploymentRights(): array
{
    return DeploymentRights::check();
}

Session::checkRight(Config::$rightname, READ);

// Issue #687 : groupes des responsables de GRC Manager, créés par le bouton de leur étape et jamais par
// « Terminer ». GRC Manager contrôle les droits et les doublons de chaque groupe.
if (isset($_POST['create_manager_groups'])) {
    Session::checkRight(Config::$rightname, UPDATE);
    $managerGroups = (array) ($_POST['manager_groups'] ?? []);
    if (GrcmanagerManagerGroups::hasSelection($managerGroups)) {
        // GLPI 12 : mot de passe à confirmer, puis GLPI rejoue cet envoi.
        GrcmanagerManagerGroups::checkReAuthentication();
    }
    GrcmanagerManagerGroups::createFromForm($managerGroups);

    Html::redirect(GrcmanagerManagerGroups::stepUrl());
}

if (isset($_POST['finish'])) {
    Session::checkRight(Config::$rightname, UPDATE);

    // This plugin's own right is deliberately delegatable to a non-super-admin profile (see
    // Profile.php), but several of the GLPI objects the wizard writes are core-privileged
    // (creating entities, LDAP right-assignment rules, instance-wide config): gated here on
    // the matching native GLPI right in addition to the check above, so a delegated operator
    // without that specific core right gets that one feature silently skipped (see the
    // corresponding falsy-count message below) rather than the wizard granting it anyway.
    $canCreateEntity = Session::haveRight('entity', CREATE);
    $canUpdateEntity = Session::haveRight('entity', UPDATE);
    $canManageLdapRules = Session::haveRight('rule_ldap', UPDATE);
    $canUpdateCoreConfig = Session::haveRight('config', UPDATE);
    // Same principle, for every other kind of native GLPI rule the wizard creates: each rule
    // family has its own core right (RuleTicket::$rightname, RuleImportEntity::$rightname, the
    // dictionaries'...), and an active rule applies instance-wide to every future ticket or
    // inventory: never something this plugin's own right alone should be able to create.
    $canManageTicketRules = Session::haveRight('rule_ticket', UPDATE);
    // Issue #472 : règle native d'approbation des changements (RuleChange::$rightname).
    $canManageChangeRules = Session::haveRight('rule_change', UPDATE);
    $canManageImportRules = Session::haveRight('rule_import', UPDATE);
    $canManageDropdownDictionaries = Session::haveRight('rule_dictionnary_dropdown', UPDATE);
    $canManageSoftwareDictionary = Session::haveRight('rule_dictionnary_software', UPDATE);
    $canManagePrinterDictionary = Session::haveRight('rule_dictionnary_printer', UPDATE);
    $canManageSoftwareCategoryRules = Session::haveRight('rule_softwarecategories', UPDATE);
    // assetsign-glpi's own configuration right (its Profile::RIGHT_CONFIG): AssetsignTriggerBuilder
    // writes that plugin's configuration table directly, bypassing its own controllers.
    $canUpdateAssetsignConfig = Session::haveRight('plugin_assetsign_config', UPDATE);
    // Issue #339 : le groupe RSSI de GRC Manager est l'audience des documents d'audit et des copies
    // de quiz ; le désigner exige le même droit que la page de configuration de GRC Manager.
    $canUpdateGrcmanagerConfig = Session::haveRight('plugin_grcmanager', UPDATE);
    // Niveaux de service (SLM, SLA, OLA et leurs niveaux d'escalade) et calendriers : objets
    // natifs appliqués à tous les tickets de l'instance, chacun avec son droit GLPI (SLM::$rightname,
    // Calendar::$rightname) : jamais sur le seul droit délégable de ce plugin.
    $canManageSlm = Session::haveRight('slm', CREATE);
    $canManageCalendars = Session::haveRight('calendar', CREATE);
    // Issue #429 : collecteurs de courriels (MailCollector::$rightname = 'config') et règles des
    // collecteurs (RuleMailCollector::$rightname = 'rule_mailcollector').
    $canManageMailCollectorRules = Session::haveRight('rule_mailcollector', UPDATE);

    // Mots de passe des boîtes : lus ici, avant que Config ne normalise la liste (qui les retire),
    // et transmis seulement à GLPI, qui les chiffre : jamais enregistrés par le plugin.
    $mailCollectorPasswords = [];
    foreach ((array) ($_POST['mail_collectors'] ?? []) as $mailboxRow) {
        if (is_array($mailboxRow) && trim((string) ($mailboxRow['passwd'] ?? '')) !== '') {
            $mailCollectorPasswords[mb_strtolower(trim((string) ($mailboxRow['address'] ?? '')))] = (string) $mailboxRow['passwd'];
        }
    }

    $config = Config::getConfig();
    // Issue #595 : référentiels du Blueprint, seulement si la case de front/deploy.php est cochée.
    // GLPI 12 demande de confirmer le mot de passe avant de créer un groupe : avant toute écriture.
    $referentialSets = empty($_POST['deploy_referentials']) ? [] : ReferentialSets::sanitize($config->fields[ReferentialSets::FIELD] ?? []);
    if (in_array('group', array_column($referentialSets, 'type'), true)) {
        ReAuth::confirmFor(Group::class);
    }
    // Issue #687 : quand GRC Manager donne la liste de ses responsables, l'assistant ne montre plus
    // l'option « groupe RSSI » ; seul un Blueprint déployé, qui l'annonce dans son récapitulatif, la porte.
    $cisoGroupRequested = !GrcmanagerManagerGroups::isAvailable() || !empty($_POST['grcmanager_ciso_group_enabled']);
    if ($cisoGroupRequested && GrcmanagerManagerGroups::isCisoMissing()) {
        GrcmanagerManagerGroups::checkReAuthentication();
    }
    // Fonctionnalité de Rollback (issue #114) : capture l'état COURANT (avant écrasement) comme
    // point d'historique automatique : voir ConfigHistory::captureAutomatic().
    ConfigHistory::captureAutomatic($config);
    $config->update($_POST + ['id' => $config->getID()]);

    $created = $canCreateEntity ? (new EntityBuilder())->build($config) : [];
    $entityIds = EntityBuilder::topEntityIds($created) ?: [0];
    // Never write branding/address data to an entity outside the operator's own accessible
    // scope, even one this same request just legitimately created.
    $entityIds = array_values(array_filter($entityIds, static fn (int $id): bool => Session::haveAccessToEntity($id)));

    // One pass over the top-level nodes (= MSP clients), pairing each EntityBuilder result with
    // its matching entity_tree node (same order/index) to check for a per-client calendar/SLA
    // override (Config::sanitizeTree()'s `settings.calendar`/`settings.sla`). No override on a
    // node → falls back to the plugin-wide shared calendar/SLA, built once and reused (lazy) -
    // same net effect as before this existed. Mono-entité/empty tree ($created empty) has no tree
    // node to pair with, so it always uses the shared path against the root entity, unchanged.
    $tree = $config->getEntityTree();
    $calendarBuilder = new CalendarBuilder();
    $slaBuilder = new SlaBuilder();

    // Collected here (rather than after this loop, where it used to live) so the calendar-building
    // loop below can already tell, per top-level path, whether a country was explicitly typed -
    // see the "Fork a country-specific calendar" block inside that loop.
    $locationDataByPath = !empty($config->fields['locations_enabled']) ? collectLocationDataFromPost() : [];

    // Built once, shared by every client unless overridden below: a client's own
    // settings.escalation only ever changes whether/how escalation applies, never the group
    // identities themselves (see SupportTierBuilder's docblock on that scope choice).
    $tierGroupIds = (new SupportTierBuilder())->build($config) ?: null;

    // Built eagerly (not lazily on first use) so every client that falls back to the shared
    // calendar/SLA gets the *same* pairing regardless of which order clients are processed in -
    // build() is idempotent and a cheap no-op when calendar_enabled/sla_enabled is off.
    // Issue #322 : mise à jour explicite (case « Mettre à jour les SLA existants », jamais
    // enregistrée) des SLM/SLA déjà créés, qui sinon ne sont jamais modifiés ; exige le droit de
    // modification des niveaux de service.
    $slaBuilder->setUpdateExisting(!empty($_POST['sla_update_existing']) && Session::haveRight('slm', UPDATE));
    $sharedCalendarId = $canManageCalendars ? $calendarBuilder->build($config) : null;
    $sharedSlaIds = !$canManageSlm ? null : $slaBuilder->build(
        $config,
        $sharedCalendarId,
        $tierGroupIds,
        !empty($config->fields['escalation_auto_n1_n2']),
        !empty($config->fields['escalation_auto_n2_n3'])
    );

    $calendarMap = [];
    $slaMap = [];
    $entityIdToTierGroupIds = [];
    $perClientCount = 0;
    $countryCalendarForkCount = 0;

    foreach (($created ?: [['name' => '', 'entities_id' => 0]]) as $i => $result) {
        $calendarOverride = $tree[$i]['settings']['calendar'] ?? null;
        $slaOverride = $tree[$i]['settings']['sla'] ?? null;
        $escalationOverride = $tree[$i]['settings']['escalation'] ?? null;
        if ($calendarOverride !== null || $slaOverride !== null || $escalationOverride !== null) {
            $perClientCount++;
        }

        $calendarId = $calendarOverride !== null
            ? ($canManageCalendars ? $calendarBuilder->buildFromOverride($result['name'], $calendarOverride) : null)
            : $sharedCalendarId;

        // One calendar *per country* (not per site) whenever this top-level entity's own Location
        // has an explicitly typed country: real bug reported by the user: a shared calendar used
        // by every entity meant a German site's public holidays landed on the exact same calendar
        // object as the French sites', invisibly mixed in together, and re-checking the wrong
        // (GLPI-native "Default") calendar made it look like nothing had been created at all. Named
        // by country alone ("Horaires - <Pays>"), not "<site> - <Pays>": every site sharing the same
        // country reuses the *same* calendar object (buildFromOverride() is idempotent by name), on
        // explicit user request ("je veux un calendrier par pays") rather than one calendar per
        // site with the country just appended to its name. Whichever site is processed first for a
        // given country determines that shared calendar's hours: same "first submission wins,
        // idempotent on name" convention this class already uses for the plugin-wide shared
        // calendar, not a new inconsistency.
        $explicitCountry = trim((string) ($locationDataByPath[$i]['country'] ?? ''));
        if ($canManageCalendars && $calendarId !== null && $explicitCountry !== '') {
            $baseSettings = $calendarOverride ?? [
                'enabled' => true,
                'days' => $config->getCalendarDays(),
                'begin' => (string) ($config->fields['calendar_begin'] ?? '08:00'),
                'end' => (string) ($config->fields['calendar_end'] ?? '18:00'),
                'dayHours' => $config->getCalendarDayHours(),
                'lunchBreakEnabled' => !empty($config->fields['calendar_lunch_break_enabled']),
                'lunchBegin' => (string) ($config->fields['calendar_lunch_begin'] ?? '12:00'),
                'lunchEnd' => (string) ($config->fields['calendar_lunch_end'] ?? '13:00'),
            ];
            $countryCalendarId = $calendarBuilder->buildFromOverride($explicitCountry, $baseSettings);
            if ($countryCalendarId !== null) {
                $calendarId = $countryCalendarId;
                $countryCalendarForkCount++;
            }
        }

        if ($calendarId !== null) {
            $calendarMap[$result['entities_id']] = $calendarId;
        }

        // A client override can only ever narrow escalation (opt this client out, or change which
        // hops are automatic): it never invents tier groups of its own, see SupportTierBuilder.
        $clientTierGroupIds = $escalationOverride !== null && empty($escalationOverride['enabled']) ? null : $tierGroupIds;
        $clientAutoN1N2 = $escalationOverride !== null ? !empty($escalationOverride['auto_n1_n2']) : !empty($config->fields['escalation_auto_n1_n2']);
        $clientAutoN2N3 = $escalationOverride !== null ? !empty($escalationOverride['auto_n2_n3']) : !empty($config->fields['escalation_auto_n2_n3']);
        $entityIdToTierGroupIds[$result['entities_id']] = $clientTierGroupIds;

        $slaIds = !$canManageSlm ? null : ($slaOverride !== null
            ? $slaBuilder->buildFromOverride(
                $result['name'],
                $slaOverride,
                $calendarId,
                !empty($config->fields['sla_escalation_enabled']),
                (int) ($config->fields['sla_escalation_threshold_percent'] ?? 75),
                $clientTierGroupIds,
                $clientAutoN1N2,
                $clientAutoN2N3
            )
            : $sharedSlaIds);
        if ($slaIds !== null) {
            $slaMap[$result['entities_id']] = $slaIds;
        }
    }

    // Assigning a calendar writes glpi_entities.calendars_id (native 'entity' UPDATE, within the
    // operator's own scope); assigning SLAs creates RuleTicket rows (native 'rule_ticket').
    $assignableCalendarMap = $canUpdateEntity
        ? array_filter($calendarMap, static fn (int $entityId): bool => Session::haveAccessToEntity($entityId), ARRAY_FILTER_USE_KEY)
        : [];
    if (!$canManageTicketRules) {
        $slaMap = [];
    }
    if ($assignableCalendarMap !== []) {
        $calendarBuilder->assignMap($assignableCalendarMap);
    }
    if ($slaMap !== []) {
        $slaBuilder->assignMap($slaMap, $tierGroupIds, $entityIdToTierGroupIds);
    }

    $olaBuilt = false;
    foreach ($slaMap as $slaIdsByPriority) {
        foreach ($slaIdsByPriority as $ids) {
            if ($ids['ola_tto'] !== null) {
                $olaBuilt = true;
                break 2;
            }
        }
    }

    $categoriesCreated = (new CategoryBuilder())->build($config);
    // Runs right after CategoryBuilder: triggered by the same "Flotte Automobile" branch checkbox,
    // no dedicated toggle of its own. These five create custom asset types (Glpi\Asset\AssetDefinition,
    // whose $rightname is the native 'config' right): a new instance-wide itemtype, its profile
    // rights and core's default inventory import rules for it: never on this plugin's right alone.
    $vehicleAssetCreated = $canUpdateCoreConfig ? (new VehicleAssetBuilder())->build($config) : 0;
    $serverAssetCreated = $canUpdateCoreConfig ? (new ServerAssetBuilder())->build($config) : 0;
    $buildingAssetCreated = $canUpdateCoreConfig ? (new BuildingAssetBuilder())->build($config) : 0;
    // Unlike the three builders above, each also needs its own dedicated toggle checked (not just
    // the branch): see FireSafetyAssetBuilder/PhysicalSecurityAssetBuilder docblocks for why.
    $fireSafetyAssetCreated = $canUpdateCoreConfig ? (new FireSafetyAssetBuilder())->build($config) : 0;
    $physicalSecurityAssetCreated = $canUpdateCoreConfig ? (new PhysicalSecurityAssetBuilder())->build($config) : 0;
    $servicesCreated = (new ServiceCatalogBuilder())->build($config);
    // Issue #207 : the 6 SERVICES entries flagged 'smart' in ServiceCatalogBuilder are built here
    // instead, each by its own dedicated builder, with real question fields, a computed ticket
    // title and/or conditional questions where that genuinely adds value, see ServiceCatalogBuilder's own docblock for the full
    // triage. Gated the same way the plain entry they replace was (service_catalog_enabled + the
    // branch checkbox), no extra toggle of their own.
    // Issue #320 : « Demande de licence logicielle » et « Demande d'accès VPN » sont passés dans
    // RequestFormLibraryBuilder (plus bas), avec les formulaires IT & SI et les formulaires conditionnels des autres domaines
    // (badge d'accès, mouvements de personnel, mission à l'étranger...).
    $leaveRequestFormCreated = (new LeaveRequestFormBuilder())->build($config);
    $meetingRoomFormCreated = (new MeetingRoomFormBuilder())->build($config);
    // Issue #207 generalized to the rest of the catalog (42 more SERVICES entries, now also
    // flagged 'smart'), per explicit maintainer request: the six-service wave above was judged too
    // conservative, so every remaining service got the same real per-service design pass (own
    // dedicated builder, typed/conditional questions where they add value, computed title), leaving
    // only 2 of the original ~50 services deliberately plain (see ServiceCatalogBuilder's docblock
    // for why those two specifically). Looped + counted here rather than one variable/message per
    // builder like the six above: at 42 builders, a message per service would flood the wizard's
    // summary panel: the aggregate count below is more useful to read at a glance.
    // Issue #320 : les formulaires IT & SI de cette vague (logiciels, comptes, réseau, poste de
    // travail, messagerie) sont désormais décrits dans RequestFormLibraryBuilder, ci-dessous.
    $catalogSmartFormBuilders = [
        new FurnitureRequestFormBuilder(),
        new CleanlinessRequestFormBuilder(),
        new VehicleMaintenanceFormBuilder(),
        new VehicleIncidentFormBuilder(),
        new FuelCardFormBuilder(),
        new RemoteWorkFormBuilder(),
        new DeliveryTrackingFormBuilder(),
        new VideoSurveillanceFormBuilder(),
        new OfficeSuppliesFormBuilder(),
        new BreakRoomFormBuilder(),
        new RecyclingRequestFormBuilder(),
        new ContractReviewFormBuilder(),
        new MailPrintingFormBuilder(),
        new WebsiteUpdateFormBuilder(),
        new SocialMediaPostFormBuilder(),
        new EventSupportFormBuilder(),
        new NonConformityFormBuilder(),
        new AuditRequestFormBuilder(),
        new PreventiveMaintenanceFormBuilder(),
        new InstrumentCalibrationFormBuilder(),
    ];
    $catalogSmartFormsUpgraded = 0;
    foreach ($catalogSmartFormBuilders as $catalogSmartFormBuilder) {
        if ($catalogSmartFormBuilder->build($config)) {
            $catalogSmartFormsUpgraded++;
        }
    }
    // Issues #346 et #320 : formulaires décrits par des données (support infrastructure,
    // application métier, logiciels, comptes, réseau, poste de travail, messagerie), mêmes
    // conditions que les builders ci-dessus, mis à jour à la relance sans doublon.
    $catalogSmartFormsUpgraded += (new RequestFormLibraryBuilder())->build($config);
    $statesCreated = (new StateBuilder())->build($config);
    // Issue #283 : après StateBuilder, qui crée les statuts auxquels les déclencheurs renvoient.
    $assetsignTriggersSet = $canUpdateAssetsignConfig ? (new AssetsignTriggerBuilder())->build($config) : 0;
    $waitReasonsCreated = (new WaitReasonBuilder())->build($config);
    $ruleRightBuilder = new RuleRightBuilder();
    $ldapRulesCreated = $canManageLdapRules ? $ruleRightBuilder->build($config) : 0;
    $ldapFunctionRulesCreated = $canManageLdapRules ? $ruleRightBuilder->buildFunctionRights($config->getLdapFunctionRights()) : 0;
    $taskCategoriesCreated = (new TaskCategoryBuilder())->build($config);
    // Runs after TaskCategoryBuilder: resolves task categories by name lookup.
    $taskTemplatesCreated = (new TaskTemplateBuilder())->build($config);
    $solutionTemplatesCreated = (new SolutionLibraryBuilder())->build($config);
    $followupTemplatesCreated = (new FollowupLibraryBuilder())->build($config);
    $validationTemplatesCreated = (new ValidationTemplateBuilder())->build($config);
    // Runs after EntityBuilder: LocationBuilder resolves entities by name lookup to scope each
    // location it actually creates. $locationDataByPath itself was already collected further above
    // (needed earlier, by the calendar-building loop's per-country fork).
    $locationChildrenByPath = !empty($config->fields['locations_enabled']) ? collectLocationChildrenFromPost() : [];
    $locationsCreated = (new LocationBuilder())->build($config, $locationDataByPath, $locationChildrenByPath);
    // Scans only the top-level Location panels' own country field, not child locations' (bâtiment/
    // étage/salle very rarely differ from their parent's country). Keys preserved (not
    // array_column(), which would re-index 0..n and lose the path): CountryHolidayBuilder needs
    // the path to resolve each country to the right calendar below.
    $countryByPath = array_filter(array_map(static fn (array $d) => $d['country'] ?? null, $locationDataByPath));
    // Every top-level client/site with no country typed for its own path (locations disabled
    // entirely, or the field just left blank) defaults to France: same "automatic per-country
    // closures" request that removed the old calendar_holidays_enabled checkbox (see
    // CountryHolidayBuilder's docblock): the common case (no address ever entered) should still
    // get French public holidays out of the box, not none at all just because Locations wasn't
    // used. A path that *did* type a real (even if unrecognized) country is left alone: an admin
    // who explicitly said "Germany" never gets silently defaulted back to France.
    $topLevelCount = $created !== [] ? count($created) : 1;
    for ($i = 0; $i < $topLevelCount; $i++) {
        $path = (string) $i;
        if (!isset($countryByPath[$path])) {
            $countryByPath[$path] = 'France';
        }
    }
    // Each path's calendar is its top-level ancestor's (a path is root-to-node indices joined by
    // "-", e.g. "1-0" - see LocationBuilder's own docblock); sub-entities inherit their calendar
    // from that ancestor (Entity::CONFIG_PARENT), so resolving down to it is enough regardless of
    // how deep the location itself is nested. $created is empty in mono-entité/no-tree mode, same
    // fallback to entity 0 as the calendar-building loop above.
    $calendarIdByPath = [];
    foreach (array_keys($countryByPath) as $path) {
        $topEntityId = $created[(int) explode('-', $path, 2)[0]]['entities_id'] ?? 0;
        if (isset($calendarMap[$topEntityId])) {
            $calendarIdByPath[$path] = $calendarMap[$topEntityId];
        }
    }
    $countryHolidaysCreated = (new CountryHolidayBuilder())->build($config, $countryByPath, $calendarIdByPath);
    $satisfactionSurveyCreated = (new SatisfactionSurveyBuilder())->build($config);
    $vipGroupCreated = (new VipBuilder())->build($config);
    $grcmanagerCisoGroupSet = $canUpdateGrcmanagerConfig && $cisoGroupRequested ? (new GrcmanagerCisoGroupBuilder())->build($config) : 0;
    // Après le groupe RSSI, à qui les revues sont attribuées.
    $grcmanagerReviewsActivated = (new GrcmanagerPeriodicReviewBuilder())->build($config);
    // Droit de création du registre des risques vérifié par le builder.
    $grcmanagerRisksImported = (new GrcmanagerRiskCatalogBuilder())->build($config);
    $assetsignSettingsSet = $canUpdateAssetsignConfig ? (new AssetsignSetupBuilder())->build($config) : 0;
    $tagsCreated = (new TagBuilder())->build($config);
    $validationRoutingCreated = $canManageTicketRules ? (new ValidationRoutingBuilder())->build($config) : 0;
    // Reuses $locationDataByPath (same physical address, no reason to type it twice) plus its own
    // phonenumber/fax/website/email fields, with no Location equivalent.
    $entityCommsByPath = !empty($config->fields['entity_native_address_enabled']) ? collectEntityCommsFromPost() : [];
    $entityAddressesApplied = $canUpdateEntity ? (new EntityAddressBuilder())->build($config, $locationDataByPath, $entityCommsByPath) : 0;
    $entityInventoryRulesCreated = $canManageImportRules ? (new EntityInventoryRuleBuilder())->build($config, collectEntityInventoryFromPost()) : 0;
    $userCategoriesCreated = (new UserCategoryBuilder())->build($config);
    // FieldUnicity::$rightname is the native 'config' right (instance-wide uniqueness rules).
    $fieldUnicityRulesCreated = $canUpdateCoreConfig ? (new FieldUnicityBuilder())->build($config) : 0;
    $rssFeedsCreated = (new RSSFeedBuilder())->build($config);
    // Issue #471 : Webhook::$rightname est le droit natif 'config' (création = modification).
    $webhookTemplatesCreated = $canUpdateCoreConfig ? (new WebhookTemplateBuilder())->build($config) : 0;
    // Never stored in $config (our own table has no field-level encryption): read straight from
    // POST, forwarded directly to GLPI core's own encrypted config store.
    $marketplaceRegistrationSaved = $canUpdateCoreConfig ? (new MarketplaceBuilder())->build((string) ($_POST['glpi_network_registration_key'] ?? '')) : 0;
    $manufacturersCreated = (new ManufacturerBuilder())->build($config);
    $manufacturerDictionaryCreated = $canManageDropdownDictionaries ? (new ManufacturerDictionaryBuilder())->build($config) : 0;
    $softwareDictionary = new SoftwareDictionaryBuilder();
    $softwareDictionaryCreated = $canManageSoftwareDictionary ? $softwareDictionary->build($config) : 0;
    $softwareCategoriesCreated = $canManageSoftwareCategoryRules
        ? (new SoftwareCategoryBuilder())->build($config, SoftwareDictionaryBuilder::getRegexByLabel(), $softwareDictionary->getRuleIds())
        : 0;
    $osDictionaryCreated = $canManageDropdownDictionaries ? (new OperatingSystemDictionaryBuilder())->build($config) : 0;
    $printerDictionaryCreated = $canManagePrinterDictionary ? (new PrinterDictionaryBuilder())->build($config) : 0;
    $lineOperatorsCreated = (new LineOperatorBuilder())->build($config);
    $assetTypesCreated = (new AssetTypeBuilder())->build($config);
    $computerTypeDictionaryCreated = $canManageDropdownDictionaries ? (new ComputerTypeDictionaryBuilder())->build($config) : 0;
    $softwareLicenseTypesCreated = (new SoftwareLicenseTypeBuilder())->build($config);
    $certificateTypesCreated = (new CertificateTypeBuilder())->build($config);
    $recurringTicketLibraryCreated = (new RecurringTicketLibraryBuilder())->build($config);
    $kbCategoriesCreated = (new KnowbaseCategoryBuilder())->build($config);
    $faqArticlesCreated = (new FaqBuilder())->build($config);
    $documentManagementCreated = (new DocumentManagementBuilder())->build($config);
    $planningEventsCreated = (new PlanningEventBuilder())->build($config);
    $projectTaxonomyCreated = (new ProjectTaxonomyBuilder())->build($config);
    // Runs after ProjectTaxonomyBuilder: resolves project task types by name lookup.
    $projectTaskTemplatesCreated = (new ProjectTaskTemplateBuilder())->build($config);
    // Runs after ProjectTaxonomyBuilder: resolves project/task types by name lookup.
    $projectTemplatesCreated = (new ProjectTemplateBuilder())->build($config);
    $requestTypeTranslationsCreated = (new RequestTypeTranslationBuilder())->build($config);

    // The login screen (no active session yet) falls back to the *root* entity's custom CSS
    // (confirmed in GLPI core: Glpi\Application\View\Extension\FrontEndAssetsExtension::customCss()
    // reads $_SESSION['glpiactive_entity'] when set, entity 0 otherwise): so without this, the
    // color chosen here would never reach the login page in any multi-entity mode, since
    // $entityIds only lists the top-level *client* entities there, never entity 0 itself. Only
    // added outside MSP mode: an MSP's unauthenticated login page has no single "the" client color
    // to show, leaking one client's branding there would be wrong, not just incomplete.
    $colorEntityIds = $entityIds;
    if ($config->fields['entity_mode'] !== Config::MODE_MULTI_MSP && !in_array(0, $colorEntityIds, true) && Session::haveAccessToEntity(0)) {
        $colorEntityIds[] = 0;
    }

    $brandingBuilder = new BrandingBuilder();
    $perClientColorsCreated = 0;
    $brandingApplied = false;
    // Writes glpi_entities.custom_css_code/mailing_signature: native GLPI 'entity' UPDATE right,
    // not just this plugin's own, gates all of it (see the $canUpdateEntity comment above).
    if ($canUpdateEntity) {
        // Per-client color only makes sense once there's more than one top-level entity to actually
        // differentiate ($entityIds === [0] in mono-entité/empty-tree, same guard EntityLogos already
        // relies on implicitly through its own per-node panel loop). The root entity (login-page
        // fallback, added to $colorEntityIds above outside MSP mode) is deliberately never part of
        // $entityIds itself, so it keeps the *shared* color below regardless of this toggle: an
        // unauthenticated login page has no single "the" client color to show any more than it did
        // before this feature existed.
        if (!empty($config->fields['branding_per_client_enabled']) && $entityIds !== [0]) {
            $entityIdToColor = [];
            foreach ($entityIds as $i => $entityId) {
                $color = (string) ($_POST['entity_color_' . $i] ?? '');
                if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                    $entityIdToColor[$entityId] = $color;
                }
            }
            $perClientColorsCreated = $brandingBuilder->applyPerClientColors($entityIdToColor);

            $sharedOnlyIds = array_diff($colorEntityIds, $entityIds);
            $brandingApplied = $sharedOnlyIds !== [] && $brandingBuilder->apply($config, $sharedOnlyIds);
        } else {
            $brandingApplied = $brandingBuilder->apply($config, $colorEntityIds);
        }
    }

    $logosCreated = 0;
    $entityIdToLogoDataUri = [];
    if ($canUpdateEntity) {
        if (!empty($config->fields['entity_logos_enabled'])) {
            foreach ($entityIds as $i => $entityId) {
                $dataUri = buildEntityLogoDataUri((array) ($_FILES['entity_logo_' . $i] ?? []));
                if ($dataUri !== null) {
                    $entityIdToLogoDataUri[$entityId] = $dataUri;
                }
            }
            $logosCreated = $brandingBuilder->applyLogos($entityIdToLogoDataUri);
        } else {
            // Active undo, same bug class as BrandingBuilder::apply()'s own fix: unchecking "Ajouter un
            // logo par entité" must remove a logo block a previous run already wrote, not just stop
            // re-writing it.
            $brandingBuilder->removeLogos($entityIds);
        }
    }

    // Reuses whatever color/logo were already collected above for the UI: root entity's own logo
    // if one was uploaded (matches the login-page fallback logic just above), the shared primary
    // color (not a per-client one: GLPI notification templates aren't entity-scoped the way
    // custom_css_code is, one shared set of branded templates for the whole instance).
    // Rewrites 23 native ticket notification templates instance-wide and writes GLPI core config
    // (palette/general settings): native 'config' UPDATE right, not just this plugin's own.
    $notificationBrandingCreated = $canUpdateCoreConfig ? (new NotificationBrandingBuilder())->apply(
        $config,
        (string) ($config->fields['branding_primary_color'] ?? '#206bc4'),
        $entityIdToLogoDataUri[0] ?? null,
    ) : 0;

    $paletteApplied = $canUpdateCoreConfig && (new PaletteBuilder())->apply($config);

    $generalSettingsApplied = $canUpdateCoreConfig && (new GeneralSettingsBuilder())->apply($config);
    // Issue #464 : obligation de double authentification sur les profils choisis : droit natif de
    // modification des profils, jamais le seul droit délégable de ce plugin.
    $twofaProfilesUpdated = Session::haveRight('profile', UPDATE) ? (new TwoFactorBuilder())->apply($config) : 0;
    // Configuration SMTP avancée (issue #121) : écrit directement dans la configuration native
    // GLPI ($_POST, jamais $config->fields) : voir la docblock de SmtpBuilder pour la raison
    // (jamais faire transiter un mot de passe par Config/BlueprintSerializer/ConfigHistory).
    $smtpApplied = $canUpdateCoreConfig && (new SmtpBuilder())->build($_POST);
    // Issue #429 : réception des tickets par e-mail, après les entités, catégories et groupes que
    // ses règles retrouvent par leur nom.
    $mailCollectorBuilder = new MailCollectorBuilder();
    $mailCollectorResult = $canUpdateCoreConfig
        ? $mailCollectorBuilder->build($config, $mailCollectorPasswords, $canManageMailCollectorRules, $canManageTicketRules)
        : ['created' => 0, 'updated' => 0, 'activated' => 0, 'rules' => 0];
    unset($mailCollectorPasswords);
    // Guide ITIL complet (issue #124) : crée un tableau de bord GLPI natif (objet partagé "core"),
    // même droit que les autres réglages transverses ci-dessus.
    $dashboardApplied = $canUpdateCoreConfig && !empty($config->fields['dashboard_enabled']) && (new DashboardBuilder())->build();
    $ticketTemplatesApplied = (new TicketTemplateBuilder())->apply($config);
    $helpdeskFormApplied = (new HelpdeskFormBuilder())->apply($config);
    $changeProblemTemplatesApplied = (new ChangeProblemTemplateBuilder())->apply($config);
    // Issue #472 : groupe CAB, catégories et modèles de changement, règle d'approbation native.
    $changeManagementResult = $canManageChangeRules
        ? (new ChangeManagementBuilder())->build($config)
        : ['group' => 0, 'categories' => 0, 'templates' => 0, 'rule' => 0];

    // Après les autres étapes : un élément qu'elles ont créé est complété, pas recréé.
    $referentialsDeployed = ReferentialBlueprint::deploy($referentialSets);

    $messages = [];
    $messages[] = empty($created)
        ? __('Aucune entité à créer (mode mono-entité, ou arborescence vide).', 'configurationglpiauto')
        : sprintf(__('Structure créée : %s.', 'configurationglpiauto'), EntityBuilder::describe($created));
    if ($assignableCalendarMap !== []) {
        $messages[] = __('Calendrier créé et assigné.', 'configurationglpiauto');
    }
    if ($countryCalendarForkCount > 0) {
        $messages[] = sprintf(
            __('%d site(s) rattaché(s) à un calendrier dédié à leur pays (partagé entre sites du même pays).', 'configurationglpiauto'),
            $countryCalendarForkCount
        );
    }
    if ($slaMap !== []) {
        $messages[] = __('SLA créés et assignés.', 'configurationglpiauto');
    }
    if ($olaBuilt) {
        $messages[] = __('OLA (engagements internes) créés et assignés.', 'configurationglpiauto');
    }
    if ($tierGroupIds !== null) {
        $messages[] = __('Groupes de support N1/N2/N3 créés, escalade automatique configurée.', 'configurationglpiauto');
    }
    if ($perClientCount > 0) {
        $messages[] = sprintf(__('%d client(s) avec des réglages personnalisés.', 'configurationglpiauto'), $perClientCount);
    }
    if ($categoriesCreated > 0) {
        $messages[] = sprintf(__('%d catégories de tickets créées.', 'configurationglpiauto'), $categoriesCreated);
    }
    if ($vehicleAssetCreated > 0) {
        $messages[] = __('Actif personnalisé "Véhicule" créé (branche Flotte Automobile).', 'configurationglpiauto');
    }
    if ($serverAssetCreated > 0) {
        $messages[] = __('Actif personnalisé "Serveur" créé (branche IT & SI).', 'configurationglpiauto');
    }
    if ($buildingAssetCreated > 0) {
        $messages[] = __('Actif personnalisé "Local" créé (branche Bâtiment).', 'configurationglpiauto');
    }
    if ($fireSafetyAssetCreated > 0) {
        $messages[] = __('Actif personnalisé "Sécurité incendie & premiers secours" créé (branche Bâtiment).', 'configurationglpiauto');
    }
    if ($physicalSecurityAssetCreated > 0) {
        $messages[] = __('Actif personnalisé "Sécurité physique" créé (branche Sécurité & Protection des Personnes).', 'configurationglpiauto');
    }
    if ($servicesCreated > 0) {
        $messages[] = sprintf(__('%d services créés dans le catalogue.', 'configurationglpiauto'), $servicesCreated);
    }
    if ($leaveRequestFormCreated) {
        $messages[] = __('Service "Demande de congé ou absence" enrichi (question conditionnelle, titre de ticket calculé automatiquement).', 'configurationglpiauto');
    }
    if ($meetingRoomFormCreated) {
        $messages[] = __('Service "Réservation ou problème d\'équipement de salle de réunion" enrichi (question conditionnelle).', 'configurationglpiauto');
    }
    if ($catalogSmartFormsUpgraded > 0) {
        $messages[] = sprintf(__('%d autres services du catalogue enrichis avec des questions ciblées et un titre de ticket calculé automatiquement.', 'configurationglpiauto'), $catalogSmartFormsUpgraded);
    }
    if ($statesCreated !== []) {
        $messages[] = sprintf(__('%d statuts d\'éléments créés.', 'configurationglpiauto'), count($statesCreated));
    }
    if ($waitReasonsCreated > 0) {
        $messages[] = sprintf(__('%d raisons d\'attente créées.', 'configurationglpiauto'), $waitReasonsCreated);
    }
    if ($brandingApplied) {
        $messages[] = __('Personnalisation graphique appliquée.', 'configurationglpiauto');
    }
    if ($logosCreated > 0) {
        $messages[] = sprintf(__('%d logo(s) d\'entité appliqué(s).', 'configurationglpiauto'), $logosCreated);
    }
    $skippedLogoCount = count($brandingBuilder->getSkippedLogoEntityIds());
    if ($skippedLogoCount > 0) {
        $messages[] = sprintf(
            __('%d logo(s) trop volumineux pour être appliqué(s) : utilisez un fichier plus léger (idéalement sous 40 Ko) ou configurez-le manuellement depuis Configuration > Entités > onglet Général.', 'configurationglpiauto'),
            $skippedLogoCount,
        );
    }
    if ($perClientColorsCreated > 0) {
        $messages[] = sprintf(__('%d couleur(s) par client/site appliquée(s).', 'configurationglpiauto'), $perClientColorsCreated);
    }
    if ($notificationBrandingCreated > 0) {
        $messages[] = sprintf(__('%d modèle(s) de notification personnalisés.', 'configurationglpiauto'), $notificationBrandingCreated);
    }
    if ($paletteApplied) {
        $messages[] = !empty($config->fields['custom_palette_enabled'])
            ? __('Palette GLPI personnalisée créée et définie par défaut.', 'configurationglpiauto')
            : __('Palette GLPI native définie par défaut.', 'configurationglpiauto');
    }
    if ($generalSettingsApplied) {
        $messages[] = __('Réglages généraux GLPI appliqués.', 'configurationglpiauto');
    }
    if ($twofaProfilesUpdated > 0) {
        $messages[] = sprintf(
            _n(
                'Double authentification imposée à %d profil : chaque membre la configurera à sa prochaine connexion.',
                'Double authentification imposée à %d profils : chaque membre la configurera à sa prochaine connexion.',
                $twofaProfilesUpdated,
                'configurationglpiauto'
            ),
            $twofaProfilesUpdated
        );
    }
    if ($smtpApplied) {
        $messages[] = __('Configuration SMTP appliquée. Testez l\'envoi depuis Configuration > Notifications.', 'configurationglpiauto');
    }
    if ($mailCollectorResult['created'] + $mailCollectorResult['updated'] > 0) {
        $messages[] = sprintf(
            __('Réception par e-mail : %1$d collecteur(s) créé(s), %2$d mis à jour, %3$d activé(s), %4$d règle(s) créée(s) ou mise(s) à jour. Testez la connexion depuis Configuration > Collecteurs.', 'configurationglpiauto'),
            $mailCollectorResult['created'],
            $mailCollectorResult['updated'],
            $mailCollectorResult['activated'],
            $mailCollectorResult['rules']
        );
    } elseif ($mailCollectorResult['rules'] > 0) {
        $messages[] = sprintf(__('Réception par e-mail : %d règle(s) créée(s) ou mise(s) à jour.', 'configurationglpiauto'), $mailCollectorResult['rules']);
    }
    if ($mailCollectorBuilder->getUnresolved() !== []) {
        $messages[] = sprintf(
            __('Réception par e-mail : introuvable(s) dans GLPI, donc ignoré(s) : %s.', 'configurationglpiauto'),
            implode(', ', $mailCollectorBuilder->getUnresolved())
        );
    }
    if ($dashboardApplied) {
        $messages[] = __('Tableau de bord ITIL créé (Tableaux de bord > Tableau de bord ITIL).', 'configurationglpiauto');
    }
    if ($ticketTemplatesApplied) {
        $messages[] = __('Modèles de tickets créés et assignés aux profils.', 'configurationglpiauto');
    }
    if ($helpdeskFormApplied) {
        $messages[] = __('Champs masqués sur les formulaires de création en libre-service.', 'configurationglpiauto');
    }
    if ($ldapRulesCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de droits LDAP créées.', 'configurationglpiauto'), $ldapRulesCreated);
    }
    if ($ldapFunctionRulesCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de droits par fonction créées.', 'configurationglpiauto'), $ldapFunctionRulesCreated);
    }
    if ($taskCategoriesCreated > 0) {
        $messages[] = sprintf(__('%d catégories de tâches créées.', 'configurationglpiauto'), $taskCategoriesCreated);
    }
    if ($taskTemplatesCreated > 0) {
        $messages[] = sprintf(__('%d gabarits de tâche créés.', 'configurationglpiauto'), $taskTemplatesCreated);
    }
    if ($solutionTemplatesCreated > 0) {
        $messages[] = sprintf(__('%d gabarits de solution créés.', 'configurationglpiauto'), $solutionTemplatesCreated);
    }
    if ($followupTemplatesCreated > 0) {
        $messages[] = sprintf(__('%d gabarits de suivis créés.', 'configurationglpiauto'), $followupTemplatesCreated);
    }
    if ($validationTemplatesCreated > 0) {
        $messages[] = sprintf(__('%d gabarits de validation créés.', 'configurationglpiauto'), $validationTemplatesCreated);
    }
    if ($changeProblemTemplatesApplied) {
        $messages[] = __('Modèles de changement et de problème créés et assignés aux profils.', 'configurationglpiauto');
    }
    if (array_sum($changeManagementResult) > 0) {
        $messages[] = sprintf(
            __('Gestion des changements prête (%d élément(s) créé(s) : groupe CAB, catégories, modèles et règle d\'approbation). Ajoutez les membres du CAB dans Administration > Groupes.', 'configurationglpiauto'),
            array_sum($changeManagementResult)
        );
    }
    if ($locationsCreated > 0) {
        $messages[] = sprintf(__('%d lieux créés.', 'configurationglpiauto'), $locationsCreated);
    }
    if ($manufacturersCreated > 0) {
        $messages[] = sprintf(__('%d fabricants créés.', 'configurationglpiauto'), $manufacturersCreated);
    }
    if ($manufacturerDictionaryCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de dictionnaire fabricant créées.', 'configurationglpiauto'), $manufacturerDictionaryCreated);
    }
    if ($softwareDictionaryCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de dictionnaire des logiciels créées.', 'configurationglpiauto'), $softwareDictionaryCreated);
    }
    if ($entityInventoryRulesCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de rattachement à l\'entité (plage IP, tag) créées ou complétées.', 'configurationglpiauto'), $entityInventoryRulesCreated);
    }
    if ($softwareCategoriesCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de catégorie de logiciels créées.', 'configurationglpiauto'), $softwareCategoriesCreated);
    }
    if ($osDictionaryCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de dictionnaire des systèmes d\'exploitation créées.', 'configurationglpiauto'), $osDictionaryCreated);
    }
    if ($printerDictionaryCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) pour ignorer les imprimantes virtuelles créées.', 'configurationglpiauto'), $printerDictionaryCreated);
    }
    if ($computerTypeDictionaryCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) de dictionnaire des types d\'ordinateur créées.', 'configurationglpiauto'), $computerTypeDictionaryCreated);
    }
    if ($lineOperatorsCreated > 0) {
        $messages[] = sprintf(__('%d opérateurs téléphoniques créés.', 'configurationglpiauto'), $lineOperatorsCreated);
    }
    if ($assetTypesCreated > 0) {
        $messages[] = sprintf(__('%d types de matériel créés.', 'configurationglpiauto'), $assetTypesCreated);
    }
    if ($softwareLicenseTypesCreated > 0) {
        $messages[] = sprintf(__('%d types de licence logicielle créés.', 'configurationglpiauto'), $softwareLicenseTypesCreated);
    }
    if ($certificateTypesCreated > 0) {
        $messages[] = sprintf(__('%d types de certificat créés.', 'configurationglpiauto'), $certificateTypesCreated);
    }
    if ($recurringTicketLibraryCreated > 0) {
        $messages[] = sprintf(__('%d modèles de tickets récurrents créés.', 'configurationglpiauto'), $recurringTicketLibraryCreated);
    }
    if ($kbCategoriesCreated > 0) {
        $messages[] = sprintf(__('%d catégories de base de connaissances créées.', 'configurationglpiauto'), $kbCategoriesCreated);
    }
    if ($faqArticlesCreated > 0) {
        $messages[] = sprintf(__('%d articles de FAQ créés.', 'configurationglpiauto'), $faqArticlesCreated);
    }
    if ($documentManagementCreated > 0) {
        $messages[] = sprintf(__('%d rubriques de documents/criticités créées.', 'configurationglpiauto'), $documentManagementCreated);
    }
    if ($planningEventsCreated > 0) {
        $messages[] = sprintf(__('%d catégories/gabarits d\'évènements de planning créés.', 'configurationglpiauto'), $planningEventsCreated);
    }
    if ($projectTaxonomyCreated > 0) {
        $messages[] = sprintf(__('%d types de projet/tâche de projet/statuts de projet créés.', 'configurationglpiauto'), $projectTaxonomyCreated);
    }
    if ($projectTaskTemplatesCreated > 0) {
        $messages[] = sprintf(__('%d gabarits de tâches de projets créés.', 'configurationglpiauto'), $projectTaskTemplatesCreated);
    }
    if ($projectTemplatesCreated > 0) {
        $messages[] = sprintf(__('%d modèle(s) de projet créés, structure de tâches incluse.', 'configurationglpiauto'), $projectTemplatesCreated);
    }
    if ($requestTypeTranslationsCreated > 0) {
        $messages[] = sprintf(__('%d source(s) de demande traduites.', 'configurationglpiauto'), $requestTypeTranslationsCreated);
    }
    if ($entityAddressesApplied > 0) {
        $messages[] = sprintf(__('%d fiche(s) d\'entité complétées avec leur adresse.', 'configurationglpiauto'), $entityAddressesApplied);
    }
    if ($countryHolidaysCreated > 0) {
        $messages[] = sprintf(__('%d jour(s) férié(s) créés et rattachés au(x) calendrier(s) concerné(s).', 'configurationglpiauto'), $countryHolidaysCreated);
    }
    if ($assetsignTriggersSet > 0) {
        $messages[] = sprintf(__('%d déclencheur(s) assetsign relié(s) aux statuts d\'éléments.', 'configurationglpiauto'), $assetsignTriggersSet);
    }
    if ($satisfactionSurveyCreated > 0) {
        $messages[] = __('Enquête de satisfaction créée (plugin More satisfaction).', 'configurationglpiauto');
    }
    if ($vipGroupCreated > 0) {
        $messages[] = __('Groupe "VIP" créé et activé (plugin VIP).', 'configurationglpiauto');
    }
    if ($grcmanagerCisoGroupSet > 0) {
        $messages[] = __('Groupe "RSSI" créé et déclaré dans GRC Manager.', 'configurationglpiauto');
    }
    if ($assetsignSettingsSet > 0) {
        $messages[] = sprintf(
            __('%d réglage(s) d\'assetsign renseigné(s) (entreprise, lien de la charte).', 'configurationglpiauto'),
            $assetsignSettingsSet
        );
    }
    if ($grcmanagerReviewsActivated > 0) {
        $messages[] = sprintf(
            __('%d revue(s) périodique(s) activée(s) dans GRC Manager (tickets récurrents).', 'configurationglpiauto'),
            $grcmanagerReviewsActivated
        );
    }
    if ($grcmanagerRisksImported > 0) {
        $messages[] = sprintf(
            __('%d risque(s) type(s) ajouté(s) au registre de GRC Manager, à évaluer.', 'configurationglpiauto'),
            $grcmanagerRisksImported
        );
    }
    if ($tagsCreated > 0) {
        $messages[] = sprintf(__('%d tag(s) créé(s) (plugin Tag).', 'configurationglpiauto'), $tagsCreated);
    }
    if ($validationRoutingCreated > 0) {
        $messages[] = __('Règle de validation automatique (supérieur hiérarchique) créée.', 'configurationglpiauto');
    }
    if ($referentialSets !== []) {
        $messages[] = sprintf(
            __('Référentiels : %1$d créé(s), %2$d complété(s), %3$d déjà à jour.', 'configurationglpiauto'),
            $referentialsDeployed['created'],
            $referentialsDeployed['updated'],
            $referentialsDeployed['unchanged']
        );
        array_push($messages, ...array_slice($referentialsDeployed['errors'], 0, 10));
    }
    if ($userCategoriesCreated > 0) {
        $messages[] = sprintf(__('%d catégories d\'utilisateur créées.', 'configurationglpiauto'), $userCategoriesCreated);
    }
    if ($fieldUnicityRulesCreated > 0) {
        $messages[] = sprintf(__('%d règle(s) d\'unicité de numéro de série créées.', 'configurationglpiauto'), $fieldUnicityRulesCreated);
    }
    if ($rssFeedsCreated > 0) {
        $messages[] = sprintf(__('%d flux RSS ajouté(s).', 'configurationglpiauto'), $rssFeedsCreated);
    }
    if ($webhookTemplatesCreated > 0) {
        $messages[] = sprintf(
            __('%d modèle(s) de webhook prêt(s), désactivé(s) : renseignez leur adresse dans Configuration > Webhooks avant de les activer.', 'configurationglpiauto'),
            $webhookTemplatesCreated
        );
    }
    if ($marketplaceRegistrationSaved > 0) {
        $messages[] = __('Clé d\'enregistrement GLPI Network enregistrée.', 'configurationglpiauto');
    }
    // Des dizaines de lignes : la page de retour les garde à l'écran, la notification l'annonce.
    WizardResult::store($messages);
    Session::addMessageAfterRedirect(__('Configuration appliquée : le détail est affiché en haut de cette page.', 'configurationglpiauto'));

    Html::redirect(ConfigurationProfile::getSearchURL());
}

Html::header(__('Assistant de configuration', 'configurationglpiauto'), \GlpiPlugin\Configurationglpiauto\FrontUrl::get('wizard.php'), 'config', ConfigurationProfile::class);
\GlpiPlugin\Configurationglpiauto\UsageTabs::display('wizard');

$config = Config::getConfig();
$profiles = (new ConfigurationProfile())->find(['is_active' => 1], ['sort_order ASC']);

$profileDefaults = [];
foreach ($profiles as $key => $profile) {
    $profileDefaults[$profile['id']] = ConfigurationProfile::getSuggestedDefaults($profile['type']);
    $profiles[$key]['name'] = ConfigurationProfile::translateDefaultText((string) $profile['name']);
    $profiles[$key]['description'] = ConfigurationProfile::translateDefaultText((string) ($profile['description'] ?? ''));
}

$priorityLabels = [];
foreach (Config::PRIORITY_LEVELS as $priority) {
    $priorityLabels[$priority] = CommonITILObject::getPriorityName($priority);
}

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@configurationglpiauto/wizard.html.twig', [
    'can_update'       => (bool) Session::haveRight(Config::$rightname, UPDATE),
    'wizard_result'    => WizardResult::take(),
    'audit_url'        => Session::haveRight('config', READ) ? \GlpiPlugin\Configurationglpiauto\FrontUrl::get('audit.php') : null,
    'prereq_checks'    => checkEnvironmentPrerequisites(),
    'rights_preview'   => checkDeploymentRights(),
    'config'           => $config->fields,
    'profiles'         => $profiles,
    'profile_defaults' => $profileDefaults,
    'modes'            => Config::getModes(),
    'max_levels'       => Config::MAX_LEVELS,
    'entity_tree'      => $config->getEntityTree(),
    // Sanitizing accessors, not the raw $config->fields row above: these two are rendered |raw
    // (as bare JS array/object literals) further down, so they must never carry an unvalidated
    // value (see Config::getCalendarDays()/getCalendarDayHours(), which re-decode and re-validate
    // on every read regardless of what's actually stored).
    'calendar_name'    => CalendarBuilder::displayedName($config),
    'calendar_days'    => $config->getCalendarDays(),
    'calendar_day_hours' => $config->getCalendarDayHours(),
    'ldap_function_rights' => $config->getLdapFunctionRights(),
    'sla_tiers'        => $config->getSlaTiers(),
    'ola_tiers'        => $config->getOlaTiers(),
    'priority_levels'  => Config::PRIORITY_LEVELS,
    'priority_labels'  => $priorityLabels,
    'category_branches' => $config->getCategoryBranches(),
    'categories_preview' => CategoryBuilder::getCategoriesPreview(),
    'fire_safety_assets_preview' => FireSafetyAssetBuilder::getPreview(),
    'physical_security_assets_preview' => PhysicalSecurityAssetBuilder::getPreview(),
    'services_preview' => ServiceCatalogBuilder::getServicesPreview(),
    'states_preview'   => StateBuilder::getStatesPreview(),
    'state_names'      => $config->getStateNames(),
    'state_recommended_names' => StateBuilder::RECOMMENDED_NAMES,
    'wait_reasons_preview' => WaitReasonBuilder::getReasonsPreview(),
    'native_profile_names' => Config::NATIVE_PROFILE_NAMES,
    'native_palettes' => array_map(
        static fn (\Glpi\UI\Theme $theme) => ['key' => $theme->getKey(), 'name' => $theme->getName(), 'is_dark' => $theme->isDarkTheme()],
        \Glpi\UI\ThemeManager::getInstance()->getCoreThemes()
    ),
    // Issue #322
    'sla_changes'      => (new SlaBuilder())->previewChanges($config, CalendarBuilder::findShared($config)),
    'can_update_slm'   => Session::haveRight('slm', UPDATE),
    'task_categories_preview' => TaskCategoryBuilder::getCategoriesPreview(),
    'task_templates_preview' => TaskTemplateBuilder::getLibraryPreview(),
    'solution_library_preview' => SolutionLibraryBuilder::getLibraryPreview(),
    'followup_library_preview' => FollowupLibraryBuilder::getLibraryPreview(),
    'validation_templates_preview' => ValidationTemplateBuilder::getLibraryPreview(),
    // Issue #472 : catalogue des changements standard et droit natif sur les règles de changement.
    'change_standard_catalog_preview' => ChangeManagementBuilder::getStandardCatalogPreview(),
    'can_manage_change_rules' => (bool) Session::haveRight('rule_change', UPDATE),
    'manufacturers_preview' => ManufacturerBuilder::getManufacturersPreview(),
    'software_dictionary_preview' => SoftwareDictionaryBuilder::getPreview(),
    'virtual_printers_preview' => PrinterDictionaryBuilder::getPreview(),
    'line_operators_preview' => LineOperatorBuilder::getOperatorsPreview(),
    'asset_types_preview' => AssetTypeBuilder::getTypesPreview(),
    'software_license_types_preview' => SoftwareLicenseTypeBuilder::getTypesPreview(),
    'certificate_types_preview' => CertificateTypeBuilder::getTypesPreview(),
    'recurring_ticket_library_preview' => RecurringTicketLibraryBuilder::getLibraryPreview(),
    'document_management_preview' => DocumentManagementBuilder::getPreview(),
    'planning_events_preview' => PlanningEventBuilder::getPreview(),
    'project_taxonomy_preview' => ProjectTaxonomyBuilder::getPreview(),
    'project_task_templates_preview' => ProjectTaskTemplateBuilder::getLibraryPreview(),
    'project_templates_preview' => ProjectTemplateBuilder::getPreview(),
    'request_type_translations_preview' => RequestTypeTranslationBuilder::getPreview(),
    'user_categories_preview' => UserCategoryBuilder::getCategoriesPreview(),
    'field_unicity_rules_preview' => FieldUnicityBuilder::getRulesPreview(),
    'rss_feeds_preview' => RSSFeedBuilder::getFeedsPreview(),
    'webhook_targets_preview' => WebhookTemplateBuilder::getTargetsPreview(),
    'webhook_scenarios_preview' => WebhookTemplateBuilder::getScenariosPreview(),
    'can_create_webhooks' => Session::haveRight('config', UPDATE),
    'faq_articles_preview' => FaqBuilder::getArticlesPreview(),
    'marketplace_recommended_plugins' => MarketplaceBuilder::getRecommendedPluginsPreview(),
    // Read straight from GLPI core's own encrypted store, matching the native "Enregistrement"
    // page's own behavior: never mirrored into this plugin's own config table (see
    // MarketplaceBuilder). Only ever decrypted for an operator who actually holds the native
    // 'config' UPDATE right (same right the native page itself requires): a holder of just this
    // plugin's own READ right otherwise gets an empty field; leaving it blank on submit is a
    // no-op for MarketplaceBuilder::build(), never wipes an existing key.
    'glpi_network_registration_key' => Session::haveRight('config', UPDATE) ? \GLPINetwork::getRegistrationKey() : '',
    // Configuration SMTP avancée (issue #121) : lu directement depuis la configuration native GLPI
    // déjà chargée globalement, jamais mirroré dans la table Config propre au plugin (même
    // raisonnement que glpi_network_registration_key ci-dessus). Le mot de passe lui-même n'est
    // JAMAIS renvoyé au navigateur : seul un booléen "un mot de passe est déjà enregistré", même
    // convention que l'écran natif GLPI (front/notificationmailingsetting.form.php).
    'smtp_defaults' => Session::haveRight('config', UPDATE) ? [
        'mode' => (int) ($CFG_GLPI['smtp_mode'] ?? MAIL_MAIL),
        'host' => $CFG_GLPI['smtp_host'] ?? '',
        'port' => (int) ($CFG_GLPI['smtp_port'] ?? 25),
        'sender' => $CFG_GLPI['smtp_sender'] ?? '',
        'check_certificate' => !empty($CFG_GLPI['smtp_check_certificate']),
        'username' => $CFG_GLPI['smtp_username'] ?? '',
        'has_existing_password' => !empty($CFG_GLPI['smtp_passwd']),
    ] : null,
    // Issue #429 : boîtes enregistrées (jamais de mot de passe), collecteurs existants pour le
    // test de connexion, et noms proposés pour l'entité, la catégorie et le groupe.
    'mail_collectors' => $config->getMailCollectors(),
    'mail_existing_collectors' => Session::haveRight('config', UPDATE) ? MailCollectorBuilder::getExistingCollectors() : [],
    'mail_suggestions' => MailCollectorBuilder::getSuggestions(),
    'satisfaction_plugin_active' => SatisfactionSurveyBuilder::isThirdPartyPluginActive(),
    // Issue #464 : double authentification native, proposée aux profils de l'interface standard ;
    // sans choix enregistré, Super-Admin, Admin et Technicien sont pré-cochés.
    'twofa_available' => TwoFactorBuilder::isAvailable(),
    'twofa_profiles_preview' => TwoFactorBuilder::getProfilesPreview(),
    'twofa_selected_profiles' => ($config->fields['twofa_profiles'] ?? null) === null
        ? TwoFactorBuilder::RECOMMENDED_PROFILE_NAMES
        : TwoFactorBuilder::normalizeProfileNames($config->fields['twofa_profiles']),
    'vip_plugin_active' => VipBuilder::isThirdPartyPluginActive(),
    'initial_step' => max(1, (int) ($_GET['step'] ?? 1)),
    // Issue #687 : null sans GRC Manager, ou avec une version qui ne donne pas la liste de ses responsables.
    'manager_groups' => GrcmanagerManagerGroups::viewData(),
    'manager_groups_csrf_token' => Session::getNewCSRFToken(true),
    'grcmanager_plugin_active' => GrcmanagerCisoGroupBuilder::isGrcmanagerActive(),
    'grcmanager_risk_catalog_available' => GrcmanagerRiskCatalogBuilder::isAvailable(),
    'grcmanager_ai_risks_available' => GrcmanagerRiskCatalogBuilder::hasAiRisks(),
    'assetsign_setup_available' => AssetsignSetupBuilder::isAvailable(),
    'assetsign_default_company' => AssetsignSetupBuilder::defaultCompanyName($config),
    'tag_plugin_active' => TagBuilder::isThirdPartyPluginActive(),
    'assetsign_plugin_active' => AssetsignTriggerBuilder::isThirdPartyPluginActive(),
    'assetsign_trigger_preview' => AssetsignTriggerBuilder::preview(),
    'assetsign_trigger_fields' => $config->getAssetsignTriggerFields(),
    'assetsign_trigger_labels' => AssetsignTriggerBuilder::labels(),
    'support_tiers_preview' => SupportTierBuilder::getTiersPreview(),
    // Issue #452 : étape « Inventaire Docker », seulement si le plugin est actif. Les connexions
    // sont testées et créées par ajax/dockerinventory_connection.php, jamais par « Terminer ».
    'docker_inventory' => DockerInventorySetup::viewData(),
    'csrf_token'       => Session::getNewCSRFToken(),
]);

Html::footer();
