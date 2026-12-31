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
use Glpi\Form\Condition\ConditionData;
use Glpi\Form\Condition\CreationStrategy;
use Glpi\Form\Condition\LogicOperator;
use Glpi\Form\Condition\Type as ConditionType;
use Glpi\Form\Condition\ValidationStrategy;
use Glpi\Form\Condition\ValueOperator;
use Glpi\Form\Condition\VisibilityStrategy;
use Glpi\Form\Destination\CommonITILField\AssigneeField;
use Glpi\Form\Destination\CommonITILField\AssigneeFieldConfig;
use Glpi\Form\Destination\CommonITILField\AssociatedItemsField;
use Glpi\Form\Destination\CommonITILField\AssociatedItemsFieldConfig;
use Glpi\Form\Destination\CommonITILField\AssociatedItemsFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ContentField;
use Glpi\Form\Destination\CommonITILField\EntityField;
use Glpi\Form\Destination\CommonITILField\EntityFieldConfig;
use Glpi\Form\Destination\CommonITILField\EntityFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ITILActorFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ITILCategoryField;
use Glpi\Form\Destination\CommonITILField\ITILCategoryFieldConfig;
use Glpi\Form\Destination\CommonITILField\ITILCategoryFieldStrategy;
use Glpi\Form\Destination\CommonITILField\LocationField;
use Glpi\Form\Destination\CommonITILField\LocationFieldConfig;
use Glpi\Form\Destination\CommonITILField\LocationFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ObserverField;
use Glpi\Form\Destination\CommonITILField\ObserverFieldConfig;
use Glpi\Form\Destination\CommonITILField\RequestTypeField;
use Glpi\Form\Destination\CommonITILField\RequestTypeFieldConfig;
use Glpi\Form\Destination\CommonITILField\RequestTypeFieldStrategy;
use Glpi\Form\Destination\CommonITILField\SimpleValueConfig;
use Glpi\Form\Destination\CommonITILField\TitleField;
use Glpi\Form\Destination\CommonITILField\UrgencyField;
use Glpi\Form\Destination\CommonITILField\UrgencyFieldConfig;
use Glpi\Form\Destination\CommonITILField\UrgencyFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ValidationField;
use Glpi\Form\Destination\CommonITILField\ValidationFieldConfig;
use Glpi\Form\Destination\CommonITILField\ValidationFieldStrategy;
use Glpi\Form\Destination\CommonITILField\ValidationFieldStrategyConfig;
use Glpi\Form\Destination\FormDestination;
use Glpi\Form\Destination\FormDestinationTicket;
use Glpi\Form\Form;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeCheckbox;
use Glpi\Form\QuestionType\QuestionTypeDateTime;
use Glpi\Form\QuestionType\QuestionTypeDateTimeExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeDropdown;
use Glpi\Form\QuestionType\QuestionTypeDropdownExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeEmail;
use Glpi\Form\QuestionType\QuestionTypeFile;
use Glpi\Form\QuestionType\QuestionTypeItem;
use Glpi\Form\QuestionType\QuestionTypeItemDropdown;
use Glpi\Form\QuestionType\QuestionTypeItemDropdownExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeItemExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeLongText;
use Glpi\Form\QuestionType\QuestionTypeNumber;
use Glpi\Form\QuestionType\QuestionTypeRadio;
use Glpi\Form\QuestionType\QuestionTypeSelectableExtraDataConfig;
use Glpi\Form\QuestionType\QuestionTypeShortText;
use Glpi\Form\QuestionType\QuestionTypeUrgency;
use Glpi\Form\QuestionType\QuestionTypeUserDevice;
use Glpi\Form\QuestionType\QuestionTypeUserDevicesConfig;
use Glpi\Form\Section;
use Glpi\Form\Tag\AnswerTagProvider;
use Glpi\Form\Tag\FormTagProvider;
use GlpiPlugin\Configurationglpiauto\Data\RequestFormLibraryCatalog;
use Group;
use Location;
use Ramsey\Uuid\Uuid;
use Ticket;
use User;

/**
 * Issue #346 : formulaires du catalogue de services tirés de catégories de demandes récurrentes
 * (support infrastructure et application métier), décrits par des données plutôt que par autant de
 * builders copiés les uns des autres (issue #320 : les treize builders IT & SI qui restaient ont
 * rejoint ce moteur, voir `Data\RequestFormLibraryCatalog::workplaceDefinitions()`). Questions typées, questions conditionnelles
 * (`VISIBLE_IF` sur la clé d'une option), titre de ticket calculé (`FormTagProvider` +
 * `AnswerTagProvider`), catégorie ITIL, type de demande.
 *
 * Certains formulaires demandent une **approbation** avant exécution : le demandeur désigne la
 * personne qui valide (question « Utilisateur »), et le ticket naît avec une approbation à son nom
 * (`ValidationField`, stratégie `SPECIFIC_ANSWERS`). Rien n'est exécuté sans elle : c'est la trace
 * attendue en gestion des changements (A.8.32).
 *
 * Issue #320 (formulaires plus complets et plus conditionnels), mêmes mécanismes natifs de GLPI 11 et
 * 12, sans couche de compatibilité (API identique dans les deux versions) :
 * - plusieurs **sections**, elles-mêmes conditionnelles (`Section` porte les mêmes conditions de
 *   visibilité que les questions) ;
 * - conditions « vaut l'une de ces options » (plusieurs `ConditionData` reliées par `OR`), « la case
 *   est cochée » (`CONTAINS` sur une question à cases), « urgence au moins haute »
 *   (`GREATER_THAN_OR_EQUALS` sur une question Urgence) ;
 * - questions Urgence, Lieu (liste des lieux), Appareil de l'utilisateur, Adresse e-mail ;
 * - destination calculée depuis les réponses : urgence, lieu, éléments associés (l'appareil choisi),
 *   observateurs (le responsable désigné), et **catégorie selon la réponse** (`routes` : une
 *   destination par option, créée seulement si l'option est choisie, `CreationStrategy::CREATED_IF`) ;
 * - texte de présentation de chaque formulaire dans le catalogue (`description`).
 *
 * Les définitions portent leur branche (`branch`, IT & SI par défaut) : les formulaires conditionnels
 * des autres domaines sont dans `Data\BranchFormCatalog`.
 *
 * Mêmes conditions que les autres formulaires du catalogue : `service_catalog_enabled` et la
 * branche cochée ; une catégorie introuvable (branche décochée, catégorie renommée) saute le
 * formulaire au lieu de le créer sans catégorie. Relancer l'assistant met à jour un formulaire dont
 * la définition a changé, sauf s'il a été retouché dans GLPI (voir `ManagedForm`).
 */
class RequestFormLibraryBuilder
{
    /** Branche d'une définition qui n'en nomme pas. */
    private const DEFAULT_BRANCH = 'it';

    /** Catégorie ITIL (sous IT & SI) et sous-rubrique du catalogue des demandes d'application métier. */
    private const BUSINESS_APPLICATION = 'Application métier';

    private const BUSINESS_ILLUSTRATION = 'factory';

    /** Préfixe des clés de `ManagedForm` propres à ce builder. */
    private const MANAGED_PREFIX = 'library:';

    /**
     * Un formulaire créé par une version antérieure au suivi `ManagedForm` est repris si son
     * `date_mod` ne dépasse pas sa `date_creation` de plus de cette durée (secondes) : l'éditeur de
     * formulaires de GLPI passe toujours par `Form::update()`, qui force `date_mod`, alors que la
     * construction par le plugin ne touche qu'aux sections, questions et destinations.
     */
    private const LEGACY_UNTOUCHED_WINDOW = 60;

    /**
     * Champs de destination que le plugin a pu écrire avant le suivi. L'onglet « Destinations » de
     * GLPI enregistre toujours tous les champs (demandeur, attribution, entité...) sans toucher à la
     * date du formulaire : un autre champ présent révèle une retouche.
     */
    private const PLUGIN_DESTINATION_FIELDS = [
        TitleField::class,
        ITILCategoryField::class,
        RequestTypeField::class,
        ObserverField::class,
        AssociatedItemsField::class,
        ValidationField::class,
        UrgencyField::class,
        LocationField::class,
    ];

    /** @var array<string, string> clé de définition => statut `ManagedForm::*` du dernier build() */
    private array $statuses = [];

    /**
     * Clé => définition de chaque formulaire : données seules, dans
     * `Data\RequestFormLibraryCatalog` (#529), avec la description du format. Une question sur un
     * type d'actif absent de cette instance est retirée ; elle s'ajoute à la relance si le type est
     * créé plus tard.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function definitions(): array
    {
        return array_map(self::resolveAssets(...), RequestFormLibraryCatalog::definitions());
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private static function resolveAssets(array $definition): array
    {
        foreach ($definition['questions'] ?? [] as $rank => $question) {
            if ($question['type'] !== 'asset') {
                continue;
            }
            $asset = new AssetDefinition();
            if (Lookup::loadFirst($asset, ['system_name' => $question['asset'], 'is_active' => 1])) {
                $definition['questions'][$rank]['itemtype'] = $asset->getAssetClassName();
                continue;
            }
            unset($definition['questions'][$rank]);
            $definition['items'] = array_values(array_diff($definition['items'], [$question['key']]));
        }
        if (isset($definition['questions'])) {
            $definition['questions'] = array_values($definition['questions']);
        }

        return $definition;
    }

    /**
     * @return int Nombre de formulaires créés, mis à jour ou déjà présents.
     */
    public function build(Config $config): int
    {
        $this->statuses = [];
        if (empty($config->fields['service_catalog_enabled'])) {
            return 0;
        }
        $selected = $config->getCategoryBranches();
        $branches = [];
        foreach (CategoryBuilder::getCategoriesPreview() as $branch) {
            if (in_array($branch['key'], $selected, true)) {
                $branches[$branch['key']] = $branch;
            }
        }

        foreach (self::definitions() as $key => $definition) {
            $branch = $branches[self::branchKey($definition)] ?? null;
            if ($branch === null) {
                continue;
            }
            $itilCategoryId = CategoryBuilder::findItilCategoryId($branch['name'], $definition['path']);
            if ($itilCategoryId === null) {
                continue;
            }
            $routes = [];
            foreach ($definition['routes']['paths'] ?? [] as $option => $path) {
                $routes[(string) $option] = CategoryBuilder::findItilCategoryId($branch['name'], $path) ?? $itilCategoryId;
            }
            $status = $this->syncForm($key, $definition, $this->rubricId($branch, $definition), $itilCategoryId, $routes);
            if ($status !== null) {
                $this->statuses[$key] = $status;
            }
        }

        return count($this->statuses);
    }

    /**
     * @param array<string, mixed> $definition
     */
    public static function branchKey(array $definition): string
    {
        return $definition['branch'] ?? self::DEFAULT_BRANCH;
    }

    /**
     * Rubrique du catalogue. Les demandes propres aux applications métier ont leur sous-rubrique :
     * sans elle, la rubrique IT & SI passait à près de 30 formulaires sur plusieurs pages.
     *
     * @param array<string, mixed> $branch
     * @param array<string, mixed> $definition
     */
    private function rubricId(array $branch, array $definition): int
    {
        $rubricId = $this->getOrCreateFormCategory($branch['icon'] . ' ' . $branch['name'], 0, '');
        if ($definition['path'][0] !== self::BUSINESS_APPLICATION) {
            return $rubricId;
        }

        return $this->getOrCreateFormCategory('🏭 ' . self::BUSINESS_APPLICATION, $rubricId, self::BUSINESS_ILLUSTRATION);
    }

    /**
     * @return array<string, string> clé de définition => `ManagedForm::CREATED`, `UPDATED`,
     *         `ADOPTED`, `UNCHANGED` ou `KEPT`, pour le dernier appel à build().
     */
    public function getStatuses(): array
    {
        return $this->statuses;
    }

    /**
     * @return list<string> Noms des formulaires, pour l'aperçu de l'assistant et les tests.
     */
    public static function getFormNames(): array
    {
        return array_values(array_map(static fn (array $form): string => $form['name'], self::definitions()));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function getDefinitions(): array
    {
        return self::definitions();
    }

    /**
     * Sections d'une définition, sous une seule forme : un formulaire décrit par `questions` a une
     * seule section « Votre demande ».
     *
     * @return list<array<string, mixed>>
     */
    public static function getSections(array $definition): array
    {
        return $definition['sections'] ?? [[
            'name' => __('Votre demande', 'configurationglpiauto'),
            'questions' => $definition['questions'],
        ]];
    }

    public static function managedKey(string $key): string
    {
        return self::MANAGED_PREFIX . $key;
    }

    private function getOrCreateFormCategory(string $name, int $parentId, string $illustration): int
    {
        $item = new FormCategory();
        if (!Lookup::loadFirst($item, ['name' => $name, 'forms_categories_id' => $parentId])) {
            $id = $item->add(['name' => $name, 'forms_categories_id' => $parentId, 'illustration' => $illustration]);
            $item->getFromDB($id);
        }

        return (int) $item->getID();
    }

    /**
     * Crée le formulaire, le met à jour si sa définition a changé et que personne ne l'a retouché,
     * ou le laisse tel quel.
     *
     * @param array<string, int> $routes option => catégorie ITIL
     * @return string|null statut `ManagedForm::*`, null en cas d'échec
     */
    private function syncForm(string $key, array $definition, int $formCategoryId, int $itilCategoryId, array $routes): ?string
    {
        $managedKey = self::managedKey($key);
        $definitionHash = ManagedForm::definitionHash($definition + ['_category' => $itilCategoryId, '_routes' => $routes]);
        $managed = ManagedForm::find($managedKey);

        $form = new Form();
        if ($managed !== null && $form->getFromDB($managed['forms_forms_id'])) {
            if (!empty($form->fields['is_deleted'])) {
                // Mis à la corbeille par un administrateur : ni recréé, ni modifié.
                return ManagedForm::KEPT;
            }
            if ($managed['definition_hash'] === $definitionHash) {
                return ManagedForm::UNCHANGED;
            }
            if (ManagedForm::structureHash((int) $form->getID()) !== $managed['structure_hash']
                || ManagedForm::hasTranslations((int) $form->getID())
            ) {
                return ManagedForm::KEPT;
            }
            if (!$this->fillForm($form, $definition, $itilCategoryId, $routes)) {
                return null;
            }
            ManagedForm::record($managedKey, (int) $form->getID(), $definitionHash);

            return ManagedForm::UPDATED;
        }

        if (Lookup::loadFirst($form, ['name' => $definition['name'], 'forms_categories_id' => $formCategoryId])) {
            // Créé par une version antérieure au suivi (ou à la main). Jamais enregistré dans
            // l'éditeur de GLPI : repris et suivi désormais ; sinon rien ne dit ce qui a été adapté.
            if (!empty($form->fields['is_deleted'])
                || !self::neverEditedInGlpi($form)
                || !self::destinationUntouched((int) $form->getID())
                || ManagedForm::hasTranslations((int) $form->getID())
            ) {
                return ManagedForm::KEPT;
            }
            if (!$this->fillForm($form, $definition, $itilCategoryId, $routes)) {
                return null;
            }
            ManagedForm::record($managedKey, (int) $form->getID(), $definitionHash);

            return ManagedForm::ADOPTED;
        }

        $formId = $form->add([
            'name' => $definition['name'],
            'forms_categories_id' => $formCategoryId,
            'entities_id' => 0,
            'is_recursive' => 1,
            'is_active' => 1,
            'illustration' => $definition['illustration']
                ?? ServiceCatalogBuilder::BRANCH_ILLUSTRATIONS[self::branchKey($definition)] ?? '',
        ]);
        if (!$formId) {
            return null;
        }
        $form->getFromDB($formId);
        if (!$this->fillForm($form, $definition, $itilCategoryId, $routes)) {
            return null;
        }
        ManagedForm::record($managedKey, (int) $formId, $definitionHash);

        return ManagedForm::CREATED;
    }

    /**
     * Issue #473 : crée un formulaire hors de l'assistant (espace d'un service), sans jamais en
     * modifier un autre. Un formulaire resté incomplet est supprimé.
     *
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $input champs du formulaire (nom, entité, illustration...)
     * @param int $itilCategoryId catégorie des tickets, 0 pour n'en imposer aucune
     * @return int identifiant, 0 en cas d'échec
     */
    public function createForm(array $definition, array $input, int $itilCategoryId): int
    {
        $form = new Form();
        $formId = (int) $form->add($input);
        if ($formId <= 0) {
            return 0;
        }
        $form->getFromDB($formId);
        if (!$this->fillForm($form, $definition, $itilCategoryId, [])) {
            $form->delete(['id' => $formId], true);

            return 0;
        }

        return $formId;
    }

    /**
     * Vrai si le formulaire n'a jamais été enregistré dans l'éditeur de GLPI depuis sa création
     * (voir `LEGACY_UNTOUCHED_WINDOW`).
     */
    private static function neverEditedInGlpi(Form $form): bool
    {
        $created = strtotime((string) $form->fields['date_creation']);
        $modified = strtotime((string) $form->fields['date_mod']);
        if ($created === false || $modified === false) {
            return false;
        }

        return $modified - $created <= self::LEGACY_UNTOUCHED_WINDOW;
    }

    /**
     * Vrai si le formulaire a toujours la seule destination, sans condition, que le plugin lui a
     * donnée (voir `PLUGIN_DESTINATION_FIELDS`).
     */
    private static function destinationUntouched(int $formId): bool
    {
        $destinations = array_values((new FormDestination())->find(['forms_forms_id' => $formId]));
        if (count($destinations) !== 1 || !in_array($destinations[0]['conditions'], ['', '[]'], true)) {
            return false;
        }
        $config = json_decode((string) $destinations[0]['config'], true);
        $known = [ContentField::getAutoConfigKey()];
        foreach (self::PLUGIN_DESTINATION_FIELDS as $field) {
            $known[] = $field::getKey();
        }

        return is_array($config) && array_diff(array_keys($config), $known) === [];
    }

    /**
     * (Re)construit le contenu du formulaire : texte de présentation, sections, questions et
     * destinations. Les sections et destinations existantes (celles que `Form::add()` crée d'office,
     * ou celles d'une version précédente de la définition) sont supprimées d'abord ; la rubrique, les
     * droits d'accès et l'état actif du formulaire sont conservés.
     *
     * @param array<string, int> $routes
     */
    private function fillForm(Form $form, array $definition, int $itilCategoryId, array $routes): bool
    {
        $formId = (int) $form->getID();
        $form->update([
            'id' => $formId,
            'name' => $definition['name'],
            'description' => $definition['description'] ?? '',
        ]);
        foreach ((new Section())->find(['forms_forms_id' => $formId]) as $row) {
            (new Section())->delete(['id' => $row['id']], true);
        }
        foreach ((new FormDestination())->find(['forms_forms_id' => $formId]) as $row) {
            (new FormDestination())->delete(['id' => $row['id']], true);
        }

        $questions = $this->addSections($formId, self::getSections($definition));
        if ($questions === null) {
            return false;
        }

        return $this->addDestinations($formId, $form, $definition, $itilCategoryId, $routes, $questions);
    }

    /**
     * @param list<array<string, mixed>> $sections
     * @return array<string, Question>|null
     */
    private function addSections(int $formId, array $sections): ?array
    {
        $questions = [];
        foreach ($sections as $rank => $sectionDefinition) {
            $input = [
                'forms_forms_id' => $formId,
                'name' => $sectionDefinition['name'],
                'description' => $sectionDefinition['help'] ?? '',
                'rank' => $rank,
            ];
            $conditions = self::conditions($sectionDefinition, $questions);
            if ($conditions === null) {
                return null;
            }
            if ($conditions !== []) {
                $input['visibility_strategy'] = VisibilityStrategy::VISIBLE_IF->value;
                $input['conditions'] = json_encode($conditions);
            }
            $section = new Section();
            if (!$section->add($input)) {
                return null;
            }

            foreach ($sectionDefinition['questions'] as $verticalRank => $definition) {
                $question = $this->addQuestion((int) $section->getID(), $verticalRank, $definition, $questions);
                if ($question === null) {
                    return null;
                }
                $questions[$definition['key']] = $question;
            }
        }

        return $questions;
    }

    /**
     * @param array<string, Question> $previous questions déjà créées (cibles des conditions)
     */
    private function addQuestion(int $sectionId, int $rank, array $definition, array $previous): ?Question
    {
        $input = [
            'forms_sections_id' => $sectionId,
            'name' => $definition['label'],
            'type' => self::questionType($definition['type']),
            'is_mandatory' => !empty($definition['mandatory']) ? 1 : 0,
            'vertical_rank' => $rank,
        ];
        if (isset($definition['help'])) {
            $input['description'] = $definition['help'];
        }
        if (isset($definition['default'])) {
            $input['default_value'] = (string) $definition['default'];
        }
        $extraData = self::extraData($definition);
        if ($extraData !== null) {
            $input['extra_data'] = json_encode($extraData);
        }
        $conditions = self::conditions($definition, $previous);
        if ($conditions === null) {
            return null;
        }
        if ($conditions !== []) {
            $input['visibility_strategy'] = VisibilityStrategy::VISIBLE_IF->value;
            $input['conditions'] = json_encode($conditions);
        }
        if (isset($definition['validate'])) {
            // La condition de validation vise la question elle-même : son identifiant est fixé ici.
            $input['uuid'] = Uuid::uuid4()->toString();
            $input['validation_strategy'] = ValidationStrategy::VALID_IF->value;
            $input['validation_conditions'] = json_encode([self::validationCondition($input['uuid'], $definition['validate'])]);
        }

        $question = new Question();
        if (!$question->add($input)) {
            return null;
        }
        $question->getFromDB($question->getID());

        return $question;
    }

    /**
     * Règle de validation d'une réponse (mécanisme natif « Valide si... » de GLPI, message d'erreur
     * natif) : `['min_length', n]`, `['regex', motif]` ou `['at_least', n]` (nombre). GLPI ne
     * contrôle pas une réponse vide d'une question facultative, ni un nombre « 0 » (tenu pour vide).
     *
     * @param array{0: string, 1: int|string} $rule
     * @return array<string, mixed>
     */
    public static function validationCondition(string $questionUuid, array $rule): array
    {
        [$kind, $value] = $rule;

        return (new ConditionData(
            item_uuid: $questionUuid,
            item_type: ConditionType::QUESTION->value,
            value_operator: match ($kind) {
                'min_length' => ValueOperator::LENGTH_GREATER_THAN_OR_EQUALS->value,
                'regex' => ValueOperator::MATCH_REGEX->value,
                'at_least' => ValueOperator::GREATER_THAN_OR_EQUALS->value,
                default => throw new \LogicException("Règle de validation inconnue : $kind"),
            },
            value: (string) $value,
            logic_operator: null,
        ))->jsonSerialize();
    }

    /**
     * Conditions de visibilité d'une question ou d'une section, au format enregistré par GLPI.
     * Plusieurs options possibles : une condition par option, reliées par OU (seul l'opérateur de la
     * deuxième condition et des suivantes compte, voir `Glpi\Form\Condition\Engine`).
     *
     * @param array<string, Question> $questions
     * @return list<array<string, mixed>>|null liste vide sans condition, null si la question visée
     *         n'existe pas (définition incohérente)
     */
    private static function conditions(array $definition, array $questions): ?array
    {
        $rules = [];
        foreach (self::conditionRules($definition) as [$target, $operator, $value]) {
            $parent = $questions[$target] ?? null;
            if ($parent === null) {
                return null;
            }
            $rules[] = (new ConditionData(
                item_uuid: $parent->fields['uuid'],
                item_type: ConditionType::QUESTION->value,
                value_operator: $operator->value,
                value: $value,
                logic_operator: $rules === [] ? null : LogicOperator::OR->value,
            ))->jsonSerialize();
        }

        return $rules;
    }

    /**
     * Règles de visibilité d'une définition : [clé visée, opérateur, valeur], reliées par OU.
     *
     * @return list<array{0: string, 1: ValueOperator, 2: mixed}>
     */
    public static function conditionRules(array $definition): array
    {
        if (isset($definition['visible_if'])) {
            return [[$definition['visible_if'][0], ValueOperator::EQUALS, $definition['visible_if'][1]]];
        }
        if (isset($definition['visible_if_not'])) {
            return [[$definition['visible_if_not'][0], ValueOperator::NOT_EQUALS, $definition['visible_if_not'][1]]];
        }
        if (isset($definition['visible_if_any'])) {
            [$target, $values] = $definition['visible_if_any'];

            return array_map(static fn (string $value): array => [$target, ValueOperator::EQUALS, $value], $values);
        }
        if (isset($definition['visible_if_contains'])) {
            return [[$definition['visible_if_contains'][0], ValueOperator::CONTAINS, [$definition['visible_if_contains'][1]]]];
        }
        if (isset($definition['visible_if_not_contains'])) {
            return [[$definition['visible_if_not_contains'][0], ValueOperator::NOT_CONTAINS, [$definition['visible_if_not_contains'][1]]]];
        }
        if (isset($definition['visible_if_at_least'])) {
            return [[$definition['visible_if_at_least'][0], ValueOperator::GREATER_THAN_OR_EQUALS, (string) $definition['visible_if_at_least'][1]]];
        }

        return [];
    }

    private static function questionType(string $type): string
    {
        return match ($type) {
            'short' => QuestionTypeShortText::class,
            'long' => QuestionTypeLongText::class,
            'radio' => QuestionTypeRadio::class,
            'checkbox' => QuestionTypeCheckbox::class,
            'dropdown' => QuestionTypeDropdown::class,
            'date' => QuestionTypeDateTime::class,
            'file' => QuestionTypeFile::class,
            'user', 'asset' => QuestionTypeItem::class,
            'urgency' => QuestionTypeUrgency::class,
            'location' => QuestionTypeItemDropdown::class,
            'device' => QuestionTypeUserDevice::class,
            'email' => QuestionTypeEmail::class,
            'number' => QuestionTypeNumber::class,
            default => throw new \LogicException("Type de question inconnu : $type"),
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function extraData(array $definition): ?array
    {
        return match ($definition['type']) {
            'radio', 'checkbox' => (new QuestionTypeSelectableExtraDataConfig(
                options: $definition['options'],
            ))->jsonSerialize(),
            'dropdown' => (new QuestionTypeDropdownExtraDataConfig(
                options: $definition['options'],
            ))->jsonSerialize(),
            'date' => (new QuestionTypeDateTimeExtraDataConfig(
                is_date_enabled: true,
                is_time_enabled: false,
            ))->jsonSerialize(),
            'user' => (new QuestionTypeItemExtraDataConfig(itemtype: User::class))->jsonSerialize(),
            'asset' => (new QuestionTypeItemExtraDataConfig(itemtype: $definition['itemtype']))->jsonSerialize(),
            'location' => (new QuestionTypeItemDropdownExtraDataConfig(itemtype: Location::class))->jsonSerialize(),
            'device' => (new QuestionTypeUserDevicesConfig(is_multiple_devices: false))->jsonSerialize(),
            default => null,
        };
    }

    /**
     * Une destination « Ticket », ou une par option quand la catégorie dépend de la réponse
     * (`routes`) : chacune n'est créée que si son option est choisie, la question étant obligatoire
     * et à choix unique, une soumission crée exactement un ticket.
     *
     * @param array<string, int> $routes
     * @param array<string, Question> $questions
     */
    private function addDestinations(int $formId, Form $form, array $definition, int $itilCategoryId, array $routes, array $questions): bool
    {
        $config = $this->destinationConfig($form, $definition, $questions);
        if ($routes === []) {
            return (bool) (new FormDestination())->add([
                'forms_forms_id' => $formId,
                'itemtype' => FormDestinationTicket::class,
                'name' => Ticket::getTypeName(1),
                'config' => json_encode(self::withCategory($config, $itilCategoryId)),
            ]);
        }

        $routeQuestion = $questions[$definition['routes']['question']] ?? null;
        if ($routeQuestion === null) {
            return false;
        }
        $options = [];
        foreach (self::getSections($definition) as $section) {
            foreach ($section['questions'] as $question) {
                if ($question['key'] === $definition['routes']['question']) {
                    $options = $question['options'];
                }
            }
        }
        foreach ($routes as $option => $categoryId) {
            $condition = (new ConditionData(
                item_uuid: $routeQuestion->fields['uuid'],
                item_type: ConditionType::QUESTION->value,
                value_operator: ValueOperator::EQUALS->value,
                value: (string) $option,
            ))->jsonSerialize();
            $added = (new FormDestination())->add([
                'forms_forms_id' => $formId,
                'itemtype' => FormDestinationTicket::class,
                'name' => Ticket::getTypeName(1) . ' - ' . ($options[$option] ?? $option),
                'config' => json_encode(self::withCategory($config, $categoryId)),
                'creation_strategy' => CreationStrategy::CREATED_IF->value,
                'conditions' => json_encode([$condition]),
            ]);
            if (!$added) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function withCategory(array $config, int $itilCategoryId): array
    {
        if ($itilCategoryId === 0) {
            return $config;
        }
        $config[ITILCategoryField::getKey()] = (new ITILCategoryFieldConfig(
            strategy: ITILCategoryFieldStrategy::SPECIFIC_VALUE,
            specific_itilcategory_id: $itilCategoryId,
        ))->jsonSerialize();

        return $config;
    }

    /**
     * Configuration commune des destinations, hors catégorie.
     *
     * @param array<string, Question> $questions
     * @return array<string, mixed>
     */
    private function destinationConfig(Form $form, array $definition, array $questions): array
    {
        // « <Nom du formulaire> - <réponse> - <réponse> »
        $answerProvider = new AnswerTagProvider();
        $title = (new FormTagProvider())->getTagForForm($form)->html;
        foreach ($definition['title'] as $key) {
            $title .= ' - ' . $answerProvider->getTagForQuestion($questions[$key])->html;
        }

        $config = [
            TitleField::getKey() => (new SimpleValueConfig($title))->jsonSerialize(),
            ContentField::getAutoConfigKey() => 1,
            RequestTypeField::getKey() => (new RequestTypeFieldConfig(
                strategy: RequestTypeFieldStrategy::SPECIFIC_VALUE,
                specific_request_type: $definition['request_type'] === 'incident'
                    ? Ticket::INCIDENT_TYPE
                    : Ticket::DEMAND_TYPE,
            ))->jsonSerialize(),
        ];
        $questionId = static fn (string $key): int => (int) $questions[$key]->getID();
        if (isset($definition['approval'])) {
            $config[ValidationField::getKey()] = (new ValidationFieldConfig([
                new ValidationFieldStrategyConfig(
                    strategy: ValidationFieldStrategy::SPECIFIC_ANSWERS,
                    specific_question_ids: [$questionId($definition['approval'])],
                ),
            ]))->jsonSerialize();
        }
        if (isset($definition['urgency'])) {
            $config[UrgencyField::getKey()] = (new UrgencyFieldConfig(
                strategy: UrgencyFieldStrategy::SPECIFIC_ANSWER,
                specific_question_id: $questionId($definition['urgency']),
            ))->jsonSerialize();
        }
        if (isset($definition['location'])) {
            $config[LocationField::getKey()] = (new LocationFieldConfig(
                strategy: LocationFieldStrategy::SPECIFIC_ANSWER,
                specific_question_id: $questionId($definition['location']),
            ))->jsonSerialize();
        }
        if (!empty($definition['items'])) {
            $config[AssociatedItemsField::getKey()] = (new AssociatedItemsFieldConfig(
                strategies: [AssociatedItemsFieldStrategy::SPECIFIC_ANSWERS],
                specific_question_ids: array_map($questionId, $definition['items']),
            ))->jsonSerialize();
        }
        if (isset($definition['observers'])) {
            $config[ObserverField::getKey()] = (new ObserverFieldConfig(
                strategies: [ITILActorFieldStrategy::SPECIFIC_ANSWERS],
                specific_question_ids: array_map($questionId, $definition['observers']),
            ))->jsonSerialize();
        }

        if (!empty($definition['observer_supervisor'])) {
            $config[ObserverField::getKey()] = (new ObserverFieldConfig(
                strategies: [ITILActorFieldStrategy::FORM_FILLER_SUPERVISOR],
            ))->jsonSerialize();
        }

        if (!empty($definition['assign_group'])) {
            $config[AssigneeField::getKey()] = [
                // Tableau écrit tel quel : GLPI range les acteurs par type, ce que son constructeur ne déclare pas.
                AssigneeFieldConfig::STRATEGIES              => [ITILActorFieldStrategy::SPECIFIC_VALUES->value],
                AssigneeFieldConfig::SPECIFIC_ITILACTORS_IDS => [Group::class => [(int) $definition['assign_group']]],
                AssigneeFieldConfig::SPECIFIC_QUESTION_IDS   => [],
            ];
        }
        if (!empty($definition['entity_from_form'])) {
            $config[EntityField::getKey()] = (new EntityFieldConfig(EntityFieldStrategy::FROM_FORM))->jsonSerialize();
        }

        return $config;
    }
}
