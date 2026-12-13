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

namespace GlpiPlugin\Configurationglpiauto;

use Glpi\Asset\AssetDefinition;
use Glpi\Asset\CustomFieldDefinition;

/**
 * Socle commun des types d'actifs personnalisés créés par l'assistant (véhicule, serveur, local,
 * sécurité incendie, sécurité physique), avec la gestion native des actifs personnalisés de
 * GLPI 11 (Glpi\Asset\AssetDefinition).
 *
 * Déroulé : si l'option est retenue, la définition est créée une seule fois (capacités, champs
 * personnalisés, droits complets pour les seuls profils Super-Admin et Admin), puis, à chaque
 * passage, les types de l'actif sont complétés et l'actif est proposé à tous les profils dans la
 * liste des éléments associables à un ticket (helpdesk_item_type).
 *
 * Les sous-classes déclarent leurs constantes et leur condition d'activation. L'appelant
 * (front/wizard.php) ne lance ces builders qu'avec le droit de modifier la configuration de GLPI :
 * une définition d'actif est un objet de configuration globale.
 */
abstract class AbstractAssetBuilder
{
    /** Nom système de la définition, recherché pour l'idempotence : à redéfinir. */
    protected const SYSTEM_NAME = '';

    /** Libellé de la définition : à redéfinir. */
    protected const LABEL = '';

    /** Commentaire enregistré sur la définition : à redéfinir. */
    protected const COMMENT = '';

    /**
     * Capacités natives activées (classes Glpi\Asset\Capacity\...).
     *
     * @var array<int, string>
     */
    protected const CAPACITIES = [];

    /**
     * Champs personnalisés : system_name, label, type, et facultativement itemtype et
     * field_options.
     *
     * @var array<int, array<string, mixed>>
     */
    protected const FIELDS = [];

    /**
     * Valeurs de la liste native « Type » de l'actif.
     *
     * @var array<int, string>
     */
    protected const TYPES = [];

    /**
     * Icônes facultatives des types, indexées par nom de type.
     *
     * @var array<string, string>
     */
    protected const TYPE_ICONS = [];

    /** Seuls ces profils reçoivent les droits complets sur le nouvel actif. */
    private const DEFAULT_RIGHTS_PROFILES = ['Super-Admin', 'Admin'];

    /** Vrai si l'option correspondante est retenue dans l'assistant. */
    abstract protected function isEnabled(Config $config): bool;

    /** Vrai si les types doivent être préfixés de leur icône. */
    protected function withTypeIcons(Config $config): bool
    {
        return false;
    }

    /** Données préalables à la définition (par exemple une liste déroulante d'un champ). */
    protected function seedPrerequisites(): void
    {
    }

    /**
     * @return int 1 si la définition vient d'être créée, 0 sinon
     */
    public function build(Config $config): int
    {
        if (!$this->isEnabled($config)) {
            return 0;
        }

        $this->seedPrerequisites();

        $definition = new AssetDefinition();
        $isNew = !Lookup::loadFirst($definition, ['system_name' => static::SYSTEM_NAME]);

        if ($isNew) {
            $capacities = array_map(static fn (string $class): array => ['name' => $class], static::CAPACITIES);

            $definitionId = (int) $definition->add([
                'system_name' => static::SYSTEM_NAME,
                'label' => static::LABEL,
                'is_active' => 1,
                'capacities' => $capacities,
                'profiles' => $this->getDefaultProfileRights(),
                'comment' => static::COMMENT,
            ]);
            $definition->getFromDB($definitionId);

            foreach (static::FIELDS as $field) {
                $input = [
                    'assets_assetdefinitions_id' => $definitionId,
                    'system_name' => $field['system_name'],
                    'label' => $field['label'],
                    'type' => $field['type'],
                ];
                if (isset($field['itemtype'])) {
                    $input['itemtype'] = $field['itemtype'];
                }
                if (isset($field['field_options'])) {
                    $input['field_options'] = $field['field_options'];
                }
                (new CustomFieldDefinition())->add($input);
            }
        }

        // Que la définition soit nouvelle ou non : une mise à jour du plugin qui ajoute un type
        // doit aussi profiter à une instance configurée avec une version antérieure.
        $this->seedTypes($definition, $this->withTypeIcons($config));

        // Sans cette synchronisation, un formulaire dont une question « Objet GLPI » pointe sur cet
        // actif n'associe rien au ticket créé, sans aucune erreur (voir getAllProfileIds()).
        $this->syncHelpdeskItemTypeProfiles($definition);

        return $isNew ? 1 : 0;
    }

    /**
     * Aperçu affiché dans l'assistant avant la création.
     *
     * @return array{types: array<int, string>, fields: array<int, mixed>}
     */
    public static function getPreview(): array
    {
        return [
            'types' => static::TYPES,
            'fields' => array_column(static::FIELDS, 'label'),
        ];
    }

    /**
     * Complète la liste native « Type » de l'actif. Cette liste partage la table
     * glpi_assets_assettypes entre toutes les définitions (distinguées par
     * assets_assetdefinitions_id) : l'icône est donc écrite dans le nom, pas dans une traduction
     * (DropdownTranslation), qui casse la recherche de GLPI sur cette table. Un type est retrouvé
     * avec ou sans icône, pour que l'activation ou la désactivation des icônes ne crée pas de
     * doublon.
     */
    private function seedTypes(AssetDefinition $definition, bool $withIcons): void
    {
        $itemtype = $definition->getAssetTypeClassName();
        $definitionId = (int) $definition->getID();

        foreach (static::TYPES as $name) {
            $iconVariant = !empty(static::TYPE_ICONS[$name]) ? trim(static::TYPE_ICONS[$name] . ' ' . $name) : $name;
            $displayName = $withIcons ? $iconVariant : $name;

            $item = new $itemtype();
            $crit = ['assets_assetdefinitions_id' => $definitionId, 'name' => [$name, $iconVariant]];
            if (!Lookup::loadFirst($item, $crit)) {
                $item->add(['assets_assetdefinitions_id' => $definitionId, 'name' => $displayName]);
            } elseif ($item->fields['name'] !== $displayName) {
                $item->update(['id' => $item->getID(), 'name' => $displayName]);
            }
        }
    }

    /**
     * helpdesk_item_type (glpi_profiles) détermine les types d'objets qu'un demandeur peut associer
     * à un ticket, et donc ce que AssociatedItemsFieldStrategy accepte pour une réponse « Objet
     * GLPI ». Le formulaire d'administration des définitions d'actifs de GLPI a une case par profil
     * pour cela (_profiles_extra[helpdesk_item_type]) ; une création par programme la saute. Tous
     * les profils sont concernés, y compris le profil Self-Service, public des formulaires du
     * catalogue. Ce réglage ne donne aucun droit sur l'actif lui-même.
     *
     * @return int[]
     */
    private function getAllProfileIds(): array
    {
        global $DB;

        $ids = [];
        foreach ($DB->request(['FROM' => 'glpi_profiles', 'FIELDS' => ['id']]) as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    private function syncHelpdeskItemTypeProfiles(AssetDefinition $definition): void
    {
        if ($this->isHelpdeskItemTypeAlreadySynced($definition)) {
            return;
        }

        $definition->update([
            'id' => $definition->getID(),
            '_profiles_extra' => ['helpdesk_item_type' => $this->getAllProfileIds()],
        ]);
    }

    /**
     * Chaque AssetDefinition::update() fait resynchroniser par le cœur la visibilité des listes
     * déroulantes (DropdownVisibility) sans contrôle de doublon : des milliers de lignes en double
     * après plusieurs passages de l'assistant. La mise à jour n'est donc faite que si un profil
     * n'a pas encore l'actif dans sa liste.
     */
    private function isHelpdeskItemTypeAlreadySynced(AssetDefinition $definition): bool
    {
        global $DB;

        $customObjectClass = $definition->getCustomObjectClassName();
        foreach ($DB->request(['FROM' => 'glpi_profiles', 'FIELDS' => ['id', 'helpdesk_item_type']]) as $row) {
            if (!in_array($customObjectClass, importArrayFromDB($row['helpdesk_item_type']), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Droits complets (ALLSTANDARDRIGHT) pour les seuls profils Super-Admin et Admin : les autres
     * profils n'en reçoivent aucun, à accorder ensuite par l'administrateur.
     *
     * @return array<int, int>
     */
    private function getDefaultProfileRights(): array
    {
        global $DB;

        $rights = [];
        $it = $DB->request(['FROM' => 'glpi_profiles', 'WHERE' => ['name' => self::DEFAULT_RIGHTS_PROFILES]]);
        foreach ($it as $row) {
            $rights[(int) $row['id']] = ALLSTANDARDRIGHT;
        }

        return $rights;
    }
}
