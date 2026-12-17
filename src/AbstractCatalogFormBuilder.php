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
use Glpi\Form\Category as FormCategory;
use Glpi\Form\Destination\CommonITILField\AssociatedItemsFieldConfig;
use Glpi\Form\Destination\CommonITILField\AssociatedItemsFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ContentField;
use Glpi\Form\Destination\CommonITILField\ITILActorFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ITILCategoryField;
use Glpi\Form\Destination\CommonITILField\ITILCategoryFieldConfig;
use Glpi\Form\Destination\CommonITILField\ITILCategoryFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ObserverFieldConfig;
use Glpi\Form\Destination\CommonITILField\RequestTypeFieldConfig;
use Glpi\Form\Destination\CommonITILField\RequestTypeFieldStrategy;
use Glpi\Form\Destination\CommonITILField\SimpleValueConfig;
use Glpi\Form\Destination\CommonITILField\TitleField;
use Glpi\Form\Destination\FormDestination;
use Glpi\Form\Destination\FormDestinationTicket;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeDateTimeExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeItem;
use Glpi\Form\QuestionType\QuestionTypeItemExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeSelectableExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeShortText;
use Glpi\Form\Section;
use Glpi\Form\Tag\AnswerTagProvider;
use Glpi\Form\Tag\FormTagProvider;

/**
 * Socle commun des formulaires « intelligents » du catalogue de services (issues #207 et #208) :
 * un formulaire par service, avec de vraies questions typées et un titre de ticket calculé.
 *
 * Chaque sous-classe ne décrit que ce qui lui est propre : ses constantes (nom du formulaire,
 * branche du catalogue, chemin de la catégorie ITIL sous cette branche, illustration), ses questions
 * et la configuration de sa destination ticket. Le déroulé commun est ici : conditions d'activation
 * (catalogue de services activé et branche cochée dans l'assistant), résolution de la catégorie ITIL
 * créée par `CategoryBuilder`, catégorie de formulaire partagée avec `ServiceCatalogBuilder`
 * (« <icône> <nom de la branche> »), création idempotente du formulaire (jamais recréé ni modifié
 * s'il existe déjà sous ce nom dans cette catégorie).
 *
 * Les aides `addQuestion()`, `saveTicketDestination()` et suivantes reproduisent à l'identique les
 * enregistrements que chaque builder écrivait lui-même auparavant. Elles ne font qu'appeler l'API
 * native des formulaires de GLPI (Question::add(), objets de configuration des champs de
 * destination, fournisseurs de balises) : le cœur n'expose pas d'équivalent réutilisable (ses
 * propres aides, dans Glpi\Helpdesk\DefaultDataManager, sont privées). L'import JSON natif
 * (Glpi\Form\Export\Serializer\FormSerializer) remplacerait le code par des données opaques,
 * sans les libellés traduisibles : c'est le rôle du moteur de RequestFormLibraryBuilder (#320).
 */
abstract class AbstractCatalogFormBuilder
{
    /** Nom du formulaire, recherché tel quel pour l'idempotence : à redéfinir. */
    protected const FORM_NAME = '';

    /** Clé de la branche du catalogue (voir `CategoryBuilder::getCategoriesPreview()`) : à redéfinir. */
    protected const BRANCH_KEY = '';

    /**
     * Chemin de la catégorie ITIL sous la catégorie racine de la branche : à redéfinir.
     *
     * @var array<int, string>
     */
    protected const CATEGORY_PATH = [];

    /** Illustration native de GLPI affichée sur la tuile du formulaire : à redéfinir. */
    protected const ILLUSTRATION = '';

    // Nom système du type d'actif de VehicleAssetBuilder::SYSTEM_NAME.
    private const VEHICLE_ASSET_SYSTEM_NAME = 'Vehicule';

    /**
     * @return bool vrai si le formulaire a été créé ou existait déjà
     */
    public function build(Config $config): bool
    {
        if (empty($config->fields['service_catalog_enabled'])) {
            return false;
        }

        if (!in_array(static::BRANCH_KEY, $config->getCategoryBranches(), true)) {
            return false;
        }

        $branchLookup = [];
        foreach (CategoryBuilder::getCategoriesPreview() as $branch) {
            $branchLookup[$branch['key']] = $branch;
        }
        $branch = $branchLookup[static::BRANCH_KEY] ?? null;
        if ($branch === null) {
            return false;
        }

        $itilCategoryId = CategoryBuilder::findItilCategoryId($branch['name'], static::CATEGORY_PATH);
        if ($itilCategoryId === null) {
            return false;
        }

        $formCategoryId = $this->getOrCreateFormCategory($branch);

        return $this->getOrCreateForm($config, $formCategoryId, $itilCategoryId);
    }

    /**
     * Ajoute les questions du formulaire dans sa première section.
     *
     * @return array|null questions utilisées par la destination (indexées par nom), null en cas d'échec
     */
    abstract protected function addQuestions(Form $form, Config $config): ?array;

    /**
     * Configure la destination ticket créée par GLPI avec le formulaire.
     *
     * @param array $questions questions renvoyées par addQuestions()
     */
    abstract protected function configureDestination(Form $form, int $itilCategoryId, array $questions): void;

    /**
     * Même catégorie de formulaires (« <icône> <nom de la branche> ») que celle de
     * `ServiceCatalogBuilder`, retrouvée par son nom : le premier builder qui passe la crée, les
     * autres la réutilisent.
     */
    private function getOrCreateFormCategory(array $branch): int
    {
        $item = new FormCategory();
        $name = $branch['icon'] . ' ' . $branch['name'];
        if (!Lookup::loadFirst($item, ['name' => $name, 'forms_categories_id' => 0])) {
            $id = $item->add([
                'name' => $name,
                'forms_categories_id' => 0,
                'illustration' => '',
            ]);
            $item->getFromDB($id);
        }

        return (int) $item->getID();
    }

    private function getOrCreateForm(Config $config, int $formCategoryId, int $itilCategoryId): bool
    {
        $form = new Form();
        if (Lookup::loadFirst($form, ['name' => static::FORM_NAME, 'forms_categories_id' => $formCategoryId])) {
            return true;
        }

        $formId = $form->add([
            'name' => static::FORM_NAME,
            'forms_categories_id' => $formCategoryId,
            'entities_id' => 0,
            'is_recursive' => 1,
            'is_active' => 1,
            'illustration' => static::ILLUSTRATION,
        ]);
        if (!$formId) {
            return false;
        }
        $form->getFromDB($formId);

        $questions = $this->addQuestions($form, $config);
        if ($questions === null) {
            return false;
        }

        $this->configureDestination($form, $itilCategoryId, $questions);

        return true;
    }

    /**
     * Renomme « Votre demande » la première section, créée par `Form::add()` (post_addItem), plutôt
     * que d'en créer une seconde : toutes les questions s'adressent au demandeur.
     *
     * @return int|null identifiant de la section, null si elle est introuvable
     */
    protected static function renameRequestSection(Form $form): ?int
    {
        $section = new Section();
        if (!Lookup::loadFirst($section, ['forms_forms_id' => $form->getID()])) {
            return null;
        }
        $section->update([
            'id' => $section->getID(),
            'name' => __('Votre demande', 'configurationglpiauto'),
        ]);

        return (int) $section->getID();
    }

    /**
     * Crée une question dans la section. L'identifiant de la question créée (getID()) reste à
     * vérifier par l'appelant.
     *
     * @param string $type classe du type de question GLPI (Glpi\Form\QuestionType\...)
     * @param array<string, mixed> $fields champs supplémentaires (extra_data, conditions...)
     */
    protected static function addQuestion(
        int $sectionId,
        string $name,
        string $type,
        bool $mandatory,
        int $rank,
        array $fields = [],
    ): Question {
        $question = new Question();
        $question->add([
            'forms_sections_id' => $sectionId,
            'name' => $name,
            'type' => $type,
            'is_mandatory' => $mandatory ? 1 : 0,
            'vertical_rank' => $rank,
        ] + $fields);

        return $question;
    }

    /**
     * Dernière question des formulaires du catalogue : « Précisions complémentaires », texte libre
     * facultatif qui remplace le champ Description générique (#529 : autrefois recopiée dans
     * chaque builder).
     */
    protected static function addPrecisionsQuestion(int $sectionId, int $rank): Question
    {
        return self::addQuestion($sectionId, __('Précisions complémentaires', 'configurationglpiauto'), QuestionTypeLongText::class, false, $rank);
    }

    /** Vrai si chacune des questions a bien été créée (identifiant non nul). */
    protected static function allCreated(Question ...$questions): bool
    {
        foreach ($questions as $question) {
            if (!$question->getID()) {
                return false;
            }
        }

        return true;
    }

    /**
     * extra_data d'une question à choix (liste, cases, boutons radio).
     *
     * @param array<int|string, string> $options libellés indexés par valeur
     */
    protected static function selectableExtraData(array $options): string
    {
        return json_encode((new QuestionTypeSelectableExtraDataConfig(
            options: $options,
        ))->jsonSerialize());
    }

    /** extra_data d'une question « date » (sans heure, sans date du jour par défaut). */
    protected static function dateExtraData(): string
    {
        return json_encode((new QuestionTypeDateTimeExtraDataConfig(
            is_default_value_current_time: false,
            is_date_enabled: true,
            is_time_enabled: false,
        ))->jsonSerialize());
    }

    /**
     * extra_data d'une question « Objet GLPI » sur un type d'objet, sans restriction d'arborescence.
     */
    protected static function itemExtraData(string $itemtype): string
    {
        return json_encode((new QuestionTypeItemExtraDataConfig(
            itemtype: $itemtype,
            root_items_id: 0,
            subtree_depth: 0,
            selectable_tree_root: false,
        ))->jsonSerialize());
    }

    /**
     * Classe d'un type d'actif personnalisé créé par ce plugin (VehicleAssetBuilder,
     * BuildingAssetBuilder...), retrouvé par son nom système.
     *
     * @return string|null classe de l'actif, null si le type d'actif n'existe pas (option non retenue)
     */
    protected static function resolveAssetItemtype(string $systemName): ?string
    {
        $definition = new AssetDefinition();
        if (!Lookup::loadFirst($definition, ['system_name' => $systemName])) {
            return null;
        }

        return $definition->getAssetClassName();
    }

    /**
     * Question obligatoire « Véhicule concerné », en premier rang : un « Objet GLPI » pointant sur
     * le type d'actif « Vehicule » de VehicleAssetBuilder, ou, si ce type n'existe pas (option
     * non retenue), un texte court pour saisir l'immatriculation.
     */
    protected static function addVehicleQuestion(int $sectionId): Question
    {
        $vehicleItemtype = self::resolveAssetItemtype(self::VEHICLE_ASSET_SYSTEM_NAME);
        if ($vehicleItemtype === null) {
            return self::addQuestion($sectionId, __('Véhicule concerné (immatriculation)', 'configurationglpiauto'), QuestionTypeShortText::class, true, 0);
        }

        return self::addQuestion($sectionId, __('Véhicule concerné', 'configurationglpiauto'), QuestionTypeItem::class, true, 0, [
            'extra_data' => self::itemExtraData($vehicleItemtype),
        ]);
    }

    /**
     * Configuration de champ : le responsable du demandeur (users_id_supervisor, colonne native
     * que ValidationRoutingBuilder utilise aussi) ajouté en observateur, sans question posée.
     *
     * @return array<string, mixed>
     */
    protected static function supervisorAsObserver(): array
    {
        return (new ObserverFieldConfig(
            strategies: [ITILActorFieldStrategy::FORM_FILLER_SUPERVISOR],
        ))->jsonSerialize();
    }

    /** Balise du nom du formulaire, pour un titre de ticket calculé. */
    protected static function formTag(Form $form): string
    {
        return (new FormTagProvider())->getTagForForm($form)->html;
    }

    /** Balise de la réponse à une question, pour un titre de ticket calculé. */
    protected static function answerTag(Question $question): string
    {
        return (new AnswerTagProvider())->getTagForQuestion($question)->html;
    }

    /**
     * Configuration de champ : objets associés au ticket repris de la dernière réponse valide à une
     * question « Objet GLPI ».
     *
     * @return array<string, mixed>
     */
    protected static function lastAnswerAssociatedItems(): array
    {
        return (new AssociatedItemsFieldConfig(
            strategies: [AssociatedItemsFieldStrategy::LAST_VALID_ANSWER],
        ))->jsonSerialize();
    }

    /**
     * Configuration de champ : type de ticket imposé (Ticket::INCIDENT_TYPE ou Ticket::DEMAND_TYPE),
     * sans question posée.
     *
     * @return array<string, mixed>
     */
    protected static function fixedRequestType(int $type): array
    {
        return (new RequestTypeFieldConfig(
            strategy: RequestTypeFieldStrategy::SPECIFIC_VALUE,
            specific_request_type: $type,
        ))->jsonSerialize();
    }

    /**
     * Enregistre la configuration de la destination ticket du formulaire : catégorie ITIL imposée,
     * titre calculé, contenu automatique, puis les champs propres au formulaire. Sans destination
     * ticket (non créée par GLPI), rien n'est fait.
     *
     * @param array<string, mixed> $fields configurations supplémentaires indexées par clé de champ
     */
    protected static function saveTicketDestination(Form $form, int $itilCategoryId, string $title, array $fields = []): void
    {
        $destination = new FormDestination();
        if (!Lookup::loadFirst($destination, ['forms_forms_id' => $form->getID(), 'itemtype' => FormDestinationTicket::class])) {
            return;
        }

        $config = [
            ITILCategoryField::getKey() => (new ITILCategoryFieldConfig(
                strategy: ITILCategoryFieldStrategy::SPECIFIC_VALUE,
                specific_itilcategory_id: $itilCategoryId,
            ))->jsonSerialize(),
            TitleField::getKey() => (new SimpleValueConfig($title))->jsonSerialize(),
            ContentField::getAutoConfigKey() => 1,
        ] + $fields;

        $destination->update([
            'id' => $destination->getID(),
            'config' => json_encode($config),
        ]);
    }

    /**
     * Destination ticket dont le titre est « <nom du formulaire> - <réponse à $question> », le
     * titre calculé le plus courant du catalogue (#529).
     *
     * @param array<string, mixed> $fields configurations supplémentaires indexées par clé de champ
     */
    protected static function saveDestinationTitledBy(Form $form, int $itilCategoryId, Question $question, array $fields = []): void
    {
        self::saveTicketDestination($form, $itilCategoryId, self::formTag($form) . ' - ' . self::answerTag($question), $fields);
    }
}
