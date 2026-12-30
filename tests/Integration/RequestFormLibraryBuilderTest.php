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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use CommonITILActor;
use Computer;
use Glpi\Asset\AssetDefinition;
use Glpi\Asset\AssetDefinitionManager;
use Glpi\Form\AnswersHandler\AnswersHandler;
use Glpi\Form\Category as FormCategory;
use Glpi\Form\Condition\ValueOperator;
use Glpi\Form\Destination\CommonITILField\AssigneeField;
use Glpi\Form\Destination\CommonITILField\AssigneeFieldConfig;
use Glpi\Form\Destination\CommonITILField\ITILActorFieldStrategy;
use Glpi\Form\Destination\FormDestination;
use Glpi\Form\Destination\FormDestinationTicket;
use Glpi\Form\EndUserInputNameProvider;
use Glpi\Form\Form;
use Glpi\Form\FormTranslation;
use Glpi\Form\Question;
use Glpi\Form\QuestionType\QuestionTypeUserDevice;
use Glpi\Form\Section;
use GlpiPlugin\Configurationglpiauto\CategoryBuilder;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\Data\BranchFormCatalog;
use GlpiPlugin\Configurationglpiauto\ManagedForm;
use GlpiPlugin\Configurationglpiauto\PhysicalSecurityAssetBuilder;
use GlpiPlugin\Configurationglpiauto\RequestFormLibraryBuilder;
use Item_Ticket;
use ITILCategory;
use Location;
use PHPUnit\Framework\TestCase;
use Session;
use Ticket;
use Ticket_User;
use TicketValidation;
use User;

/**
 * Issues #346 et #320 : les formulaires décrits par `RequestFormLibraryBuilder` sont créés, et
 * chacun produit réellement un ticket (catégorie, type, titre calculé) quand on le soumet avec ses
 * seules réponses obligatoires. Les questions et sections conditionnelles ne sont exigées que
 * lorsqu'elles sont affichées ; l'urgence, le lieu, l'appareil, les observateurs, l'approbation et
 * la catégorie du ticket viennent des réponses. Relancer la construction met à jour un formulaire
 * intact et laisse tel quel un formulaire retouché. Indépendant de la langue : les libellés
 * viennent des définitions, jamais de chaînes écrites ici.
 */
final class RequestFormLibraryBuilderTest extends TestCase
{
    /** @var int[] */
    private array $ticketIdsToDelete = [];

    /** @var array<int, array{0: string, 1: int}> */
    private array $itemsToDelete = [];

    /** @var string[] */
    private array $tmpFiles = [];

    /**
     * Supprime un actif personnalisé et ce que GLPI en garde en mémoire : sans cela, un test suivant
     * qui recrée le même actif ne retrouve pas sa classe (voir FireSafetyAssetBuilderTest).
     */
    private static function deleteAssetDefinition(int $id): void
    {
        global $CFG_GLPI;

        $definition = new AssetDefinition();
        if ($definition->getFromDB($id)) {
            $classes = [
                $definition->getAssetClassName(),
                $definition->getAssetTypeClassName(),
                $definition->getAssetModelClassName(),
            ];
            $definition->delete(['id' => $id], true);
            $keys = [
                'asset_types', 'assignable_types', 'location_types', 'state_types', 'ticket_types',
                'unicity_types', 'dictionnary_types',
            ];
            foreach ($keys as $key) {
                $CFG_GLPI[$key] = array_values(array_diff($CFG_GLPI[$key], $classes));
            }
        }
        AssetDefinitionManager::getInstance()->clearDefinitionsCache();
        AssetDefinitionManager::getInstance()->bootDefinitions();
    }

    protected function tearDown(): void
    {
        foreach ($this->ticketIdsToDelete as $id) {
            (new Ticket())->delete(['id' => $id], true);
        }
        foreach ($this->itemsToDelete as [$itemtype, $id]) {
            if ($itemtype === AssetDefinition::class) {
                self::deleteAssetDefinition($id);
                continue;
            }
            (new $itemtype())->delete(['id' => $id], true);
        }
        foreach (RequestFormLibraryBuilder::getDefinitions() as $key => $definition) {
            $form = new Form();
            while ($form->getFromDBByCrit(['name' => $definition['name']])) {
                $form->delete(['id' => $form->getID()], true);
            }
            ManagedForm::forget(RequestFormLibraryBuilder::managedKey($key));
        }
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
        // Seules les clés posées par uploadedFile() : $_POST doit rester un tableau pour les tests
        // suivants (Request::createFromGlobals()).
        foreach (array_keys($_POST) as $key) {
            if (str_starts_with((string) $key, '_prefix_')) {
                unset($_POST[$key]);
            }
        }
    }

    /**
     * Branches du catalogue utilisées par les définitions.
     *
     * @return list<string>
     */
    private static function branches(): array
    {
        return array_values(array_unique(array_map(
            RequestFormLibraryBuilder::branchKey(...),
            array_values(RequestFormLibraryBuilder::getDefinitions())
        )));
    }

    private function buildConfig(): Config
    {
        $config = new Config();
        $config->fields = array_merge(Config::getDefaults(), [
            'category_branches' => json_encode(self::branches()),
            'service_catalog_enabled' => 1,
        ]);

        return $config;
    }

    private function builder(): RequestFormLibraryBuilder
    {
        $config = $this->buildConfig();
        (new CategoryBuilder())->build($config);
        $builder = new RequestFormLibraryBuilder();
        $builder->build($config);

        return $builder;
    }

    private function build(): int
    {
        $config = $this->buildConfig();
        (new CategoryBuilder())->build($config);

        return (new RequestFormLibraryBuilder())->build($config);
    }

    private function form(string $key): Form
    {
        $name = RequestFormLibraryBuilder::getDefinitions()[$key]['name'];
        $form = new Form();
        $this->assertTrue($form->getFromDBByCrit(['name' => $name]), "Le formulaire « $name » doit exister.");

        return $form;
    }

    /**
     * @return array<string, Question> clé de définition => question, retrouvée par sa position
     */
    private function questions(Form $form, array $definition): array
    {
        $questions = [];
        foreach (RequestFormLibraryBuilder::getSections($definition) as $rank => $sectionDefinition) {
            $section = new Section();
            $this->assertTrue($section->getFromDBByCrit(['forms_forms_id' => $form->getID(), 'rank' => $rank]));
            foreach ($sectionDefinition['questions'] as $verticalRank => $question) {
                $item = new Question();
                $this->assertTrue($item->getFromDBByCrit(['forms_sections_id' => $section->getID(), 'vertical_rank' => $verticalRank]));
                $questions[$question['key']] = $item;
            }
        }

        return $questions;
    }

    /**
     * @return array<string, array<string, mixed>> clé => définition de question
     */
    private static function questionDefinitions(array $definition): array
    {
        $all = [];
        foreach (RequestFormLibraryBuilder::getSections($definition) as $section) {
            foreach ($section['questions'] as $question) {
                $all[$question['key']] = $question;
            }
        }

        return $all;
    }

    /**
     * Visibilité calculée comme le formulaire, à partir des valeurs choisies (null : sans réponse).
     *
     * @param array<string, mixed> $chosen
     */
    private static function isVisible(array $definition, array $chosen): bool
    {
        $rules = RequestFormLibraryBuilder::conditionRules($definition);
        if ($rules === []) {
            return true;
        }
        foreach ($rules as [$target, $operator, $value]) {
            $answer = $chosen[$target] ?? null;
            $match = match ($operator) {
                ValueOperator::EQUALS => $answer !== null && (string) $answer === (string) $value,
                ValueOperator::NOT_EQUALS => (string) $answer !== (string) $value,
                ValueOperator::CONTAINS => is_array($answer) && array_diff($value, $answer) === [],
                ValueOperator::NOT_CONTAINS => !is_array($answer) || array_diff($value, $answer) !== [],
                ValueOperator::GREATER_THAN_OR_EQUALS => $answer !== null && (int) $answer >= (int) $value,
                default => false,
            };
            if ($match) {
                return true;
            }
        }

        return false;
    }

    /**
     * Réponse valide pour une question, au format posté par le formulaire.
     */
    private function answer(array $question, Question $item): mixed
    {
        return match ($question['type']) {
            'radio', 'checkbox' => [(string) ($question['default'] ?? array_key_first($question['options']))],
            'date' => '2026-12-01',
            'user' => ItemAnswer::of(User::class, 2),
            'file' => [$this->uploadedFile($item)],
            'urgency' => (string) ($question['default'] ?? 3),
            'number' => (string) ($question['default'] ?? 2),
            'email' => 'expediteur@example.com',
            default => self::textAnswer($question),
        };
    }

    /**
     * Texte qui passe la validation native de la question : assez long, en deux mots, avec un
     * chiffre ; sans espace si le motif l'exige (adresse, identifiant).
     */
    private static function textAnswer(array $question): string
    {
        $answer = 'Réponse de test PHPUnit 42';
        [$kind, $rule] = $question['validate'] ?? [null, null];
        if ($kind === 'regex' && !preg_match($rule, $answer)) {
            $answer = 'reponse.phpunit42';
        }

        return $answer;
    }

    /**
     * Fichier déposé dans GLPI_TMP_DIR comme le ferait le téléversement du formulaire.
     */
    private function uploadedFile(Question $item): string
    {
        $prefix = uniqid('', true) . '_';
        $name = $prefix . 'phpunit.csv';
        $path = GLPI_TMP_DIR . '/' . $name;
        file_put_contents($path, "article;quantite\nA1;3\n");
        $this->tmpFiles[] = $path;
        $_POST['_prefix_' . $item->getEndUserInputName()] = $prefix;

        return $name;
    }

    /**
     * Réponses obligatoires des questions affichées, conditions évaluées comme le formulaire ; les
     * valeurs imposées (clé => réponse brute) remplacent celles par défaut.
     *
     * @param array<string, mixed> $forced
     * @return array<string, mixed> réponses brutes postées
     */
    private function mandatoryAnswers(array $definition, array $questions, array $forced = []): array
    {
        $raw = [];
        $chosen = [];
        foreach (RequestFormLibraryBuilder::getSections($definition) as $section) {
            if (!self::isVisible($section, $chosen)) {
                continue;
            }
            foreach ($section['questions'] as $question) {
                if (!self::isVisible($question, $chosen)) {
                    continue;
                }
                $key = $question['key'];
                if (array_key_exists($key, $forced)) {
                    $value = $forced[$key];
                } elseif (!empty($question['mandatory'])) {
                    $value = $this->answer($question, $questions[$key]);
                } else {
                    continue;
                }
                $raw[$questions[$key]->getEndUserInputName()] = $value;
                $chosen[$key] = match ($question['type']) {
                    'radio' => $value[0],
                    'checkbox' => $value,
                    'urgency' => $value,
                    default => true,
                };
            }
        }

        return $raw;
    }

    /**
     * @param array<string, mixed> $rawAnswers
     */
    private function submit(Form $form, array $rawAnswers, bool $expectValid = true): ?Ticket
    {
        $answers = (new EndUserInputNameProvider())->getAnswers($rawAnswers);
        $handler = AnswersHandler::getInstance();
        $validation = $handler->validateAnswers($form, $answers);
        if (!$expectValid) {
            $this->assertFalse($validation->isValid(), 'La soumission aurait dû être refusée.');
            return null;
        }
        $this->assertTrue($validation->isValid(), 'Soumission refusée : ' . json_encode($validation->getErrors()));
        $created = array_values(array_filter(
            $handler->saveAnswers($form, $answers, users_id: 2)->getCreatedItems(),
            static fn($item) => $item instanceof Ticket
        ));
        $this->assertCount(1, $created, 'Une soumission doit créer exactement un ticket.');
        $this->ticketIdsToDelete[] = (int) $created[0]->getID();

        return $created[0];
    }

    private function categoryId(array $path, string $branchKey = 'it'): int
    {
        $root = array_column(CategoryBuilder::getCategoriesPreview(), 'name', 'key')[$branchKey];
        $category = new ITILCategory();
        $this->assertTrue(
            $category->getFromDBByCrit(['completename' => implode(' > ', array_merge([$root], $path))]),
            'Catégorie introuvable : ' . implode(' > ', $path)
        );

        return (int) $category->getID();
    }

    private function otherUserId(): int
    {
        $user = new User();
        $this->assertTrue($user->getFromDBbyName('tech'), 'Utilisateur « tech » attendu (installation GLPI par défaut).');

        return (int) $user->getID();
    }

    private function isObserver(Ticket $ticket, int $userId): bool
    {
        return countElementsInTable(Ticket_User::getTable(), [
            'tickets_id' => $ticket->getID(),
            'users_id' => $userId,
            'type' => CommonITILActor::OBSERVER,
        ]) === 1;
    }

    /**
     * Poste attribué à l'utilisateur connecté : la question « User devices » n'accepte que ses
     * appareils (glpi-project/glpi#26846). GLPI garde la liste de ces appareils pour la requête ;
     * un test en crée en cours de processus, la liste est donc oubliée comme le fait le cœur entre
     * ses tests (GLPI 11.0.12 n'a pas cette liste).
     */
    private function addComputer(): int
    {
        $id = (int) (new Computer())->add([
            'name' => 'PHPUnit poste 320',
            'entities_id' => 0,
            'users_id' => (int) Session::getLoginUserID(),
        ]);
        $this->itemsToDelete[] = [Computer::class, $id];
        self::callIfExists(QuestionTypeUserDevice::class, 'resetSelectableDevicesKeysCache');

        return $id;
    }

    /**
     * Appelle une méthode statique que seules certaines versions de GLPI déclarent.
     */
    private static function callIfExists(string $class, string $method): void
    {
        if (method_exists($class, $method)) {
            $class::$method();
        }
    }

    public function testEveryFormIsCreatedOnceAndRebuildingKeepsThem(): void
    {
        $total = count(RequestFormLibraryBuilder::getDefinitions());
        $this->assertSame(45, $total);
        $this->assertSame($total, $this->build());
        $builder = $this->builder();
        $this->assertSame(
            array_fill_keys(array_keys(RequestFormLibraryBuilder::getDefinitions()), ManagedForm::UNCHANGED),
            $builder->getStatuses(),
            'Reconstruire sans changement ne touche à rien.'
        );
        foreach (RequestFormLibraryBuilder::getFormNames() as $name) {
            $this->assertSame(1, countElementsInTable(Form::getTable(), ['name' => $name]), "Un seul « $name ».");
        }

        foreach (RequestFormLibraryBuilder::getDefinitions() as $key => $definition) {
            $form = $this->form($key);
            // Texte de présentation dans le catalogue.
            $this->assertNotSame('', trim(strip_tags((string) $form->fields['description'])), $definition['name']);
            // Les demandes d'application métier ont leur sous-rubrique sous « IT & SI ».
            $rubric = new FormCategory();
            $rubric->getFromDB((int) $form->fields['forms_categories_id']);
            $business = $definition['path'][0] === 'Application métier';
            $this->assertSame($business, str_ends_with($rubric->fields['name'], 'Application métier'), $definition['name']);
            $this->assertSame($business, (int) $rubric->fields['forms_categories_id'] > 0, $definition['name']);
            $this->assertSame(
                count(RequestFormLibraryBuilder::getSections($definition)),
                countElementsInTable(Section::getTable(), ['forms_forms_id' => $form->getID()]),
                $definition['name']
            );
        }
    }

    public function testEachFormCreatesATicketInItsCategoryWithItsMandatoryAnswersOnly(): void
    {
        $this->build();
        foreach (RequestFormLibraryBuilder::getDefinitions() as $key => $definition) {
            $form = $this->form($key);
            $questions = $this->questions($form, $definition);
            $raw = $this->mandatoryAnswers($definition, $questions);
            $ticket = $this->submit($form, $raw);

            $path = $definition['path'];
            if (isset($definition['routes'])) {
                $routeQuestion = self::questionDefinitions($definition)[$definition['routes']['question']];
                $path = $definition['routes']['paths'][(string) array_key_first($routeQuestion['options'])];
            }
            $this->assertSame(
                $this->categoryId($path, RequestFormLibraryBuilder::branchKey($definition)),
                (int) $ticket->fields['itilcategories_id'],
                $definition['name']
            );
            $this->assertSame(
                $definition['request_type'] === 'incident' ? Ticket::INCIDENT_TYPE : Ticket::DEMAND_TYPE,
                (int) $ticket->fields['type'],
                $definition['name']
            );
            $this->assertStringStartsWith($definition['name'] . ' - ', $ticket->fields['name'], 'Titre calculé.');

            $validations = countElementsInTable(TicketValidation::getTable(), [
                'tickets_id' => $ticket->getID(),
                'items_id_target' => 2,
            ]);
            $this->assertSame(isset($definition['approval']) ? 1 : 0, $validations, 'Approbation : ' . $definition['name']);
        }
    }

    public function testAConditionalQuestionIsRequiredOnlyWhenShown(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['locked_account'];
        $form = $this->form('locked_account');
        $questions = $this->questions($form, $definition);
        $other = $questions['other']->getEndUserInputName();

        $this->submit($form, $this->mandatoryAnswers($definition, $questions, ['account' => ['1']]));
        $raw = $this->mandatoryAnswers($definition, $questions, ['account' => ['4']]);
        unset($raw[$other]);
        $this->submit($form, $raw, false);
        $ticket = $this->submit($form, [$other => 'Logiciel de paie'] + $raw);
        $this->assertStringContainsString('Autre', $ticket->fields['name']);
    }

    /**
     * Signalement d'un e-mail suspect : la section dédiée et ses questions n'apparaissent que pour
     * ce cas, une urgence haute exige l'impact, l'urgence choisie passe au ticket, et la catégorie
     * suit ce qui est signalé.
     */
    public function testSecurityReportFollowsTheAnswers(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['security_incident'];
        $form = $this->form('security_incident');
        $questions = $this->questions($form, $definition);

        // Lien cliqué : « mot de passe saisi ? » devient obligatoire.
        $base = ['kind' => ['1'], 'clicked' => ['2']];
        $raw = $this->mandatoryAnswers($definition, $questions, $base);
        unset($raw[$questions['password']->getEndUserInputName()]);
        $this->submit($form, $raw, false);

        // Urgence très haute : « qui est touché ? » devient obligatoire.
        $raw = $this->mandatoryAnswers($definition, $questions, $base + ['urgency' => '5']);
        unset($raw[$questions['impact']->getEndUserInputName()]);
        $this->submit($form, $raw, false);

        $ticket = $this->submit($form, $this->mandatoryAnswers($definition, $questions, $base + ['urgency' => '5']));
        $this->assertSame(5, (int) $ticket->fields['urgency'], "L'urgence choisie passe au ticket.");
        $this->assertSame($this->categoryId(['Sécurité SI', 'Phishing & Mails suspects']), (int) $ticket->fields['itilcategories_id']);

        // Appareil perdu : autre catégorie, section e-mail masquée (ses questions obligatoires ne
        // sont pas exigées), l'appareil choisi est associé au ticket.
        $computerId = $this->addComputer();
        $raw = $this->mandatoryAnswers($definition, $questions, [
            'kind' => ['5'],
            'device' => Computer::class . '_' . $computerId,
        ]);
        $this->assertArrayNotHasKey($questions['clicked']->getEndUserInputName(), $raw);
        $this->assertArrayHasKey($questions['lost']->getEndUserInputName(), $raw);
        $ticket = $this->submit($form, $raw);
        $this->assertSame($this->categoryId(['Sécurité SI', 'Fuite de données']), (int) $ticket->fields['itilcategories_id']);
        $this->assertSame(3, (int) $ticket->fields['urgency'], 'Urgence moyenne par défaut.');
        $this->assertTrue(
            (new Item_Ticket())->getFromDBByCrit(['tickets_id' => $ticket->getID(), 'itemtype' => Computer::class, 'items_id' => $computerId]),
            "L'appareil choisi est associé au ticket."
        );

        // Une destination par catégorie possible, créée seulement pour l'option choisie.
        $this->assertSame(
            count($definition['routes']['paths']),
            countElementsInTable(FormDestination::getTable(), ['forms_forms_id' => $form->getID()])
        );
    }

    /**
     * Arrivée : le matériel coché fait apparaître ses précisions, le responsable devient
     * observateur et le site devient le lieu du ticket.
     */
    public function testArrivalAsksOnlyForTheCheckedEquipment(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['arrival'];
        $form = $this->form('arrival');
        $questions = $this->questions($form, $definition);
        $managerId = $this->otherUserId();
        $locationId = (int) (new Location())->add(['name' => 'PHPUnit site 320', 'entities_id' => 0, 'is_recursive' => 1]);
        $this->itemsToDelete[] = [Location::class, $locationId];

        // Portable et téléphone cochés : le type de téléphone est exigé.
        $forced = ['equipment' => ['1', '4'], 'manager' => ItemAnswer::of(User::class, $managerId)];
        $raw = $this->mandatoryAnswers($definition, $questions, $forced);
        $this->assertArrayHasKey($questions['laptop']->getEndUserInputName(), $raw);
        unset($raw[$questions['phone']->getEndUserInputName()]);
        $this->submit($form, $raw, false);

        // Aucun matériel : ni modèle de portable ni téléphone demandés.
        $raw = $this->mandatoryAnswers($definition, $questions, ['equipment' => ['7']] + $forced);
        $this->assertArrayNotHasKey($questions['laptop']->getEndUserInputName(), $raw);
        $this->submit($form, $raw);

        $raw = $this->mandatoryAnswers($definition, $questions, $forced + ['site' => ItemAnswer::of(Location::class, $locationId)]);
        $ticket = $this->submit($form, $raw);
        $this->assertTrue($this->isObserver($ticket, $managerId), 'Le responsable suit le ticket.');
        $this->assertSame($locationId, (int) $ticket->fields['locations_id'], 'Le site devient le lieu du ticket.');

        // CDD : la date de fin est exigée.
        $raw = $this->mandatoryAnswers($definition, $questions, $forced + ['contract' => ['2']]);
        unset($raw[$questions['end']->getEndUserInputName()]);
        $this->submit($form, $raw, false);
    }

    /**
     * Départ : une mutation masque la section du matériel, une redirection de la messagerie exige
     * le collègue qui la reprend.
     */
    public function testDepartureSectionsFollowTheAnswers(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['departure'];
        $form = $this->form('departure');
        $questions = $this->questions($form, $definition);
        $managerId = $this->otherUserId();

        $raw = $this->mandatoryAnswers($definition, $questions, ['reason' => ['4'], 'manager' => ItemAnswer::of(User::class, $managerId)]);
        $this->assertArrayNotHasKey($questions['equipment']->getEndUserInputName(), $raw);
        $this->assertArrayHasKey($questions['destination']->getEndUserInputName(), $raw);
        $ticket = $this->submit($form, $raw);
        $this->assertTrue($this->isObserver($ticket, $managerId), 'Le responsable suit le ticket.');

        $raw = $this->mandatoryAnswers($definition, $questions, ['mailbox' => ['2']]);
        unset($raw[$questions['mail_delegate']->getEndUserInputName()]);
        $this->submit($form, $raw, false);

        $raw = $this->mandatoryAnswers($definition, $questions, ['equipment' => ['7']]);
        unset($raw[$questions['other_equipment']->getEndUserInputName()]);
        $this->submit($form, $raw, false);
    }

    /**
     * Accès à une application : approbation par le responsable désigné, collègue bénéficiaire en
     * observateur, justification renforcée pour un accès d'administration.
     */
    public function testApplicationAccessIsApprovedByTheManager(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['application_access'];
        $form = $this->form('application_access');
        $questions = $this->questions($form, $definition);
        $otherId = $this->otherUserId();

        $raw = $this->mandatoryAnswers($definition, $questions, [
            'beneficiary' => ['2'],
            'colleague' => ItemAnswer::of(User::class, $otherId),
            'manager' => ItemAnswer::of(User::class, $otherId),
        ]);
        $ticket = $this->submit($form, $raw);
        $this->assertTrue($this->isObserver($ticket, $otherId), 'Le collègue bénéficiaire suit le ticket.');
        $this->assertSame(1, countElementsInTable(TicketValidation::getTable(), [
            'tickets_id' => $ticket->getID(),
            'items_id_target' => $otherId,
        ]), 'Approbation au nom du responsable.');

        $raw = $this->mandatoryAnswers($definition, $questions, ['profile' => ['4']]);
        unset($raw[$questions['admin_reason']->getEndUserInputName()]);
        $this->submit($form, $raw, false);
    }

    /**
     * Droits administrateur : le poste choisi est associé au ticket ; une demande temporaire exige
     * sa date de fin.
     */
    public function testAdminRightsLinkTheWorkstation(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['admin_rights'];
        $form = $this->form('admin_rights');
        $questions = $this->questions($form, $definition);
        $computerId = $this->addComputer();

        $ticket = $this->submit($form, $this->mandatoryAnswers($definition, $questions, ['device' => Computer::class . '_' . $computerId]));
        $this->assertTrue(
            (new Item_Ticket())->getFromDBByCrit(['tickets_id' => $ticket->getID(), 'itemtype' => Computer::class, 'items_id' => $computerId]),
            'Le poste choisi est associé au ticket.'
        );

        $raw = $this->mandatoryAnswers($definition, $questions, ['duration' => ['2']]);
        unset($raw[$questions['end']->getEndUserInputName()]);
        $this->submit($form, $raw, false);

        // Un serveur : son nom est exigé, le poste n'est plus demandé.
        $raw = $this->mandatoryAnswers($definition, $questions, ['scope' => ['2']]);
        $this->assertArrayHasKey($questions['target']->getEndUserInputName(), $raw);
    }

    /**
     * Validations natives « Valide si... » : une justification trop courte, un nom sans prénom ou
     * une référence sans chiffre sont refusés avec le message de GLPI ; une réponse correcte passe.
     */
    public function testAnswersAreCheckedBeforeTheTicketIsCreated(): void
    {
        $this->build();
        $cases = [
            ['shared_folder', 'reason', 'Urgent'],
            ['arrival', 'person', 'Dupont'],
            ['data_correction', 'record', 'Commande client'],
        ];
        foreach ($cases as [$key, $questionKey, $invalid]) {
            $definition = RequestFormLibraryBuilder::getDefinitions()[$key];
            $form = $this->form($key);
            $questions = $this->questions($form, $definition);
            $this->assertSame('valid_if', $questions[$questionKey]->fields['validation_strategy'], "$key.$questionKey");

            $this->submit($form, $this->mandatoryAnswers($definition, $questions, [$questionKey => $invalid]), false);
            $this->submit($form, $this->mandatoryAnswers($definition, $questions));
        }
    }

    /**
     * Formulaires d'incident : l'urgence choisie passe au ticket et, au moins haute, « qui est
     * touché ? » devient obligatoire.
     */
    public function testIncidentFormsAskForTheImpactOfAnUrgentRequest(): void
    {
        $this->build();
        foreach (['locked_account', 'label_printing', 'interface_error'] as $key) {
            $definition = RequestFormLibraryBuilder::getDefinitions()[$key];
            $form = $this->form($key);
            $questions = $this->questions($form, $definition);

            $raw = $this->mandatoryAnswers($definition, $questions);
            $this->assertArrayNotHasKey($questions['reach']->getEndUserInputName(), $raw, "$key : urgence moyenne.");
            $this->assertSame(3, (int) $this->submit($form, $raw)->fields['urgency'], $key);

            $raw = $this->mandatoryAnswers($definition, $questions, ['urgency' => '4']);
            $this->assertArrayHasKey($questions['reach']->getEndUserInputName(), $raw, "$key : urgence haute.");
            $ticket = $this->submit($form, $raw);
            $this->assertSame(4, (int) $ticket->fields['urgency'], $key);
            unset($raw[$questions['reach']->getEndUserInputName()]);
            $this->submit($form, $raw, false);
        }
    }

    /**
     * Portable : le poste remplacé est associé au ticket et le responsable approuve ; un premier
     * équipement n'exige ni poste ni motif de remplacement ; un poste performant exige sa raison.
     */
    public function testLaptopReplacementLinksTheCurrentWorkstation(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['laptop'];
        $form = $this->form('laptop');
        $questions = $this->questions($form, $definition);
        $computerId = $this->addComputer();
        $managerId = $this->otherUserId();

        $raw = $this->mandatoryAnswers($definition, $questions, [
            'motive' => ['2'],
            'current' => Computer::class . '_' . $computerId,
            'manager' => ItemAnswer::of(User::class, $managerId),
        ]);
        $this->assertArrayHasKey($questions['why']->getEndUserInputName(), $raw);
        $ticket = $this->submit($form, $raw);
        $this->assertTrue(
            (new Item_Ticket())->getFromDBByCrit(['tickets_id' => $ticket->getID(), 'itemtype' => Computer::class, 'items_id' => $computerId]),
            'Le poste remplacé est associé au ticket.'
        );
        $this->assertSame(1, countElementsInTable(TicketValidation::getTable(), [
            'tickets_id' => $ticket->getID(),
            'items_id_target' => $managerId,
        ]), 'Approbation au nom du responsable.');

        $raw = $this->mandatoryAnswers($definition, $questions, ['motive' => ['1']]);
        $this->assertArrayNotHasKey($questions['current']->getEndUserInputName(), $raw);
        $ticket = $this->submit($form, $raw);
        $this->assertFalse(
            (new Item_Ticket())->getFromDBByCrit(['tickets_id' => $ticket->getID(), 'itemtype' => Computer::class]),
            'Aucun appareil associé pour un premier équipement.'
        );

        $raw = $this->mandatoryAnswers($definition, $questions, ['model' => ['2']]);
        unset($raw[$questions['performance_reason']->getEndUserInputName()]);
        $this->submit($form, $raw, false);
    }

    /**
     * VPN : un accès temporaire exige sa date de fin, un accès pour un collègue le met en
     * observateur, un accès pour un prestataire exige son adresse e-mail.
     */
    public function testVpnAccessFollowsTheBeneficiaryAndTheDuration(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['vpn_access'];
        $form = $this->form('vpn_access');
        $questions = $this->questions($form, $definition);
        $colleagueId = $this->otherUserId();

        $raw = $this->mandatoryAnswers($definition, $questions, ['duration' => ['1']]);
        unset($raw[$questions['end']->getEndUserInputName()]);
        $this->submit($form, $raw, false);

        $raw = $this->mandatoryAnswers($definition, $questions, ['duration' => ['2']]);
        $this->assertArrayNotHasKey($questions['end']->getEndUserInputName(), $raw);
        $this->submit($form, $raw);

        $raw = $this->mandatoryAnswers($definition, $questions, ['beneficiary' => ['2'], 'colleague' => ItemAnswer::of(User::class, $colleagueId)]);
        $this->assertTrue($this->isObserver($this->submit($form, $raw), $colleagueId), 'Le collègue bénéficiaire suit le ticket.');

        $raw = $this->mandatoryAnswers($definition, $questions, ['beneficiary' => ['3']]);
        $this->assertArrayHasKey($questions['external_email']->getEndUserInputName(), $raw);
        unset($raw[$questions['external_email']->getEndUserInputName()]);
        $this->submit($form, $raw, false);
    }

    /**
     * Réinitialisation de mot de passe : incident, compte choisi dans GLPI, numéro de téléphone
     * contrôlé, raison exigée pour un mot de passe peut-être compromis.
     */
    public function testPasswordResetIsAnIncidentAboutARealAccount(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['password_reset'];
        $form = $this->form('password_reset');
        $questions = $this->questions($form, $definition);

        $ticket = $this->submit($form, $this->mandatoryAnswers($definition, $questions, ['phone' => '06 12 34 56 78']));
        $this->assertSame(Ticket::INCIDENT_TYPE, (int) $ticket->fields['type']);
        $this->assertStringContainsString('glpi', $ticket->fields['name'], 'Le compte choisi figure dans le titre.');

        $this->submit($form, $this->mandatoryAnswers($definition, $questions, ['phone' => 'poste du bureau']), false);

        $raw = $this->mandatoryAnswers($definition, $questions, ['motive' => ['4']]);
        $this->assertArrayHasKey($questions['compromise']->getEndUserInputName(), $raw);
        unset($raw[$questions['compromise']->getEndUserInputName()]);
        $this->submit($form, $raw, false);
    }

    /**
     * Licence logicielle : le nombre de licences est au moins 1 (validation native sur un nombre),
     * et un renouvellement exige la date d'expiration. GLPI ne contrôle pas une réponse « 0 »
     * (tenue pour vide, `empty()` dans `AnswersHandler::validateAnswers()`) : la règle est éprouvée
     * avec une valeur négative.
     */
    public function testSoftwareLicenseQuantityIsAtLeastOne(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['software_license'];
        $form = $this->form('software_license');
        $questions = $this->questions($form, $definition);

        $this->assertSame('valid_if', $questions['quantity']->fields['validation_strategy']);
        $this->submit($form, $this->mandatoryAnswers($definition, $questions, ['quantity' => '-1']), false);
        $ticket = $this->submit($form, $this->mandatoryAnswers($definition, $questions, ['quantity' => '3']));
        $this->assertStringEndsWith(' - 3', $ticket->fields['name'], 'Le nombre de licences figure dans le titre.');

        $raw = $this->mandatoryAnswers($definition, $questions, ['kind' => ['3']]);
        unset($raw[$questions['expiry']->getEndUserInputName()]);
        $this->submit($form, $raw, false);
    }

    /**
     * Wifi : un visiteur exige ses dates, un équipement sa description et son adresse MAC bien
     * formée (facultative : vide, elle n'est pas contrôlée), le site choisi devient le lieu.
     */
    public function testWifiAccessChecksTheMacAddressWhenGiven(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['wifi_access'];
        $form = $this->form('wifi_access');
        $questions = $this->questions($form, $definition);
        $locationId = (int) (new Location())->add(['name' => 'PHPUnit site wifi 320', 'entities_id' => 0, 'is_recursive' => 1]);
        $this->itemsToDelete[] = [Location::class, $locationId];

        $raw = $this->mandatoryAnswers($definition, $questions, ['kind' => ['2']]);
        $this->assertArrayHasKey($questions['visitors']->getEndUserInputName(), $raw);
        unset($raw[$questions['end']->getEndUserInputName()]);
        $this->submit($form, $raw, false);

        $equipment = ['kind' => ['3'], 'site' => ItemAnswer::of(Location::class, $locationId)];
        $this->submit($form, $this->mandatoryAnswers($definition, $questions, $equipment + ['mac' => 'pas une adresse']), false);
        $ticket = $this->submit($form, $this->mandatoryAnswers($definition, $questions, $equipment + ['mac' => 'A1:B2:C3:D4:E5:F6']));
        $this->assertSame($locationId, (int) $ticket->fields['locations_id'], 'Le site devient le lieu du ticket.');
        $this->submit($form, $this->mandatoryAnswers($definition, $questions, $equipment));
    }

    /**
     * Relancer l'assistant après une évolution de la définition : un formulaire intact est mis à
     * jour sur place (même identifiant, pas de doublon), un formulaire retouché dans GLPI est laissé
     * tel quel, un formulaire d'une version antérieure au suivi est repris s'il n'a jamais été
     * enregistré dans l'éditeur, un formulaire supprimé est recréé.
     */
    public function testRebuildUpdatesUntouchedFormsAndKeepsModifiedOnes(): void
    {
        global $DB;

        $this->build();
        $table = ManagedForm::TABLE;
        $outdated = static function (string $key) use ($DB, $table): void {
            $DB->update($table, ['definition_hash' => 'ancienne'], ['form_key' => RequestFormLibraryBuilder::managedKey($key)]);
        };

        // Intact : mis à jour sur place.
        $untouched = $this->form('data_restore');
        $oldQuestionIds = array_column((new Question())->find(['forms_sections_id' => array_column((new Section())->find(['forms_forms_id' => $untouched->getID()]), 'id')]), 'id');
        $outdated('data_restore');

        // Retouché par un administrateur : une question renommée.
        $modified = $this->form('arrival');
        $definition = RequestFormLibraryBuilder::getDefinitions()['arrival'];
        $job = $this->questions($modified, $definition)['job'];
        $job->update(['id' => $job->getID(), 'name' => 'Intitulé du poste (modifié)']);
        $outdated('arrival');

        // Créé par une version antérieure au suivi et enregistré depuis dans l'éditeur de GLPI
        // (date_mod postérieure) : laissé tel quel.
        ManagedForm::forget(RequestFormLibraryBuilder::managedKey('locked_account'));
        $edited = $this->form('locked_account');
        $DB->update(Form::getTable(), ['date_mod' => date('Y-m-d H:i:s', strtotime($edited->fields['date_creation']) + 3600)], ['id' => $edited->getID()]);

        // Créé par une version antérieure au suivi, jamais enregistré dans l'éditeur : repris.
        ManagedForm::forget(RequestFormLibraryBuilder::managedKey('laptop'));
        $legacy = $this->form('laptop');

        // Supprimé par un administrateur : recréé.
        $deleted = $this->form('admin_rights');
        $deleted->delete(['id' => $deleted->getID()], true);

        $statuses = $this->builder()->getStatuses();
        $this->assertSame(ManagedForm::UPDATED, $statuses['data_restore']);
        $this->assertSame(ManagedForm::KEPT, $statuses['arrival']);
        $this->assertSame(ManagedForm::KEPT, $statuses['locked_account']);
        $this->assertSame(ManagedForm::ADOPTED, $statuses['laptop']);
        $this->assertSame((int) $legacy->getID(), (int) $this->form('laptop')->getID(), 'Repris sur place, sans doublon.');
        $this->assertNotNull(ManagedForm::find(RequestFormLibraryBuilder::managedKey('laptop')), 'Suivi désormais.');
        $this->assertNull(ManagedForm::find(RequestFormLibraryBuilder::managedKey('locked_account')));
        $this->assertSame(ManagedForm::CREATED, $statuses['admin_rights']);
        $this->assertSame(ManagedForm::UNCHANGED, $statuses['departure']);

        $this->assertSame((int) $untouched->getID(), (int) $this->form('data_restore')->getID(), 'Mis à jour sur place.');
        $newQuestionIds = array_column((new Question())->find(['forms_sections_id' => array_column((new Section())->find(['forms_forms_id' => $untouched->getID()]), 'id')]), 'id');
        $this->assertSame([], array_intersect($oldQuestionIds, $newQuestionIds), 'Questions reconstruites.');
        $this->assertSame(1, countElementsInTable(FormDestination::getTable(), ['forms_forms_id' => $untouched->getID()]), 'Une seule destination.');

        $job->getFromDB($job->getID());
        $this->assertSame('Intitulé du poste (modifié)', $job->fields['name'], 'La retouche est conservée.');
        foreach (RequestFormLibraryBuilder::getFormNames() as $name) {
            $this->assertSame(1, countElementsInTable(Form::getTable(), ['name' => $name]), "Un seul « $name ».");
        }

        // Le formulaire mis à jour fonctionne toujours.
        $restore = RequestFormLibraryBuilder::getDefinitions()['data_restore'];
        $form = $this->form('data_restore');
        $ticket = $this->submit($form, $this->mandatoryAnswers($restore, $this->questions($form, $restore), ['urgency' => '4']));
        $this->assertSame(4, (int) $ticket->fields['urgency']);
    }

    /**
     * Formulaires des autres domaines que IT & SI : chaque réponse possible à une question à choix
     * ouvre son propre parcours, et chaque parcours donne un ticket avec ses seules réponses
     * obligatoires.
     */
    public function testEveryChoiceOfTheBranchFormsLeadsToATicket(): void
    {
        $this->build();
        foreach (BranchFormCatalog::definitions() as $key => $ignored) {
            $definition = RequestFormLibraryBuilder::getDefinitions()[$key];
            $form = $this->form($key);
            $questions = $this->questions($form, $definition);
            $all = self::questionDefinitions($definition);
            foreach ($all as $questionKey => $question) {
                if (!in_array($question['type'], ['radio', 'checkbox'], true)) {
                    continue;
                }
                foreach (array_keys($question['options']) as $option) {
                    $forced = self::leadingTo($question, $all) + [$questionKey => [(string) $option]];
                    foreach (RequestFormLibraryBuilder::getSections($definition) as $section) {
                        if (in_array($question, $section['questions'], true)) {
                            $forced += self::leadingTo($section, $all);
                        }
                    }
                    $raw = $this->mandatoryAnswers($definition, $questions, $forced);
                    $this->assertArrayHasKey($questions[$questionKey]->getEndUserInputName(), $raw, "$key / $questionKey : question atteignable.");
                    $this->submit($form, $raw);
                }
            }
        }
    }

    /**
     * Réponses qui affichent une question ou une section, conditions en chaîne comprises.
     *
     * @param array<string, mixed> $definition
     * @param array<string, array<string, mixed>> $all
     * @return array<string, mixed>
     */
    private static function leadingTo(array $definition, array $all): array
    {
        $rules = RequestFormLibraryBuilder::conditionRules($definition);
        if ($rules === []) {
            return [];
        }
        [$target, $operator, $value] = $rules[0];
        $answer = match ($operator) {
            ValueOperator::EQUALS => [(string) $value],
            ValueOperator::NOT_EQUALS => [(string) current(array_diff(array_keys($all[$target]['options']), [$value]))],
            ValueOperator::CONTAINS => $value,
            default => (string) $value,
        };

        return [$target => $answer] + self::leadingTo($all[$target], $all);
    }

    public function testStaffMovementAsksOnlyWhatTheMovementNeeds(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['staff_movement'];
        $form = $this->form('staff_movement');
        $questions = $this->questions($form, $definition);
        $name = static fn(string $key): string => $questions[$key]->getEndUserInputName();
        $manager = ['manager' => ItemAnswer::of(User::class, $this->otherUserId())];

        // Départ : ni poste, ni contrat, ni destination ; le responsable est observateur.
        $departure = $this->mandatoryAnswers($definition, $questions, ['type' => ['2']] + $manager);
        $this->assertArrayNotHasKey($name('job'), $departure);
        $this->assertArrayNotHasKey($name('contract'), $departure);
        $ticket = $this->submit($form, $departure);
        $this->assertTrue($this->isObserver($ticket, $this->otherUserId()));

        // Arrivée en CDD : la date de fin de contrat est exigée.
        $arrival = $this->mandatoryAnswers($definition, $questions, ['type' => ['1'], 'contract' => ['2']]);
        $this->submit($form, $arrival);
        unset($arrival[$name('contract_end')]);
        $this->submit($form, $arrival, false);
    }

    public function testInvoicePaymentNeedsTheInvoiceAndTheBankCheck(): void
    {
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['invoice'];
        $form = $this->form('invoice');
        $questions = $this->questions($form, $definition);
        $payment = $this->mandatoryAnswers($definition, $questions, ['kind' => ['2']]);
        $this->submit($form, $payment);
        foreach (['bank', 'invoice', 'due'] as $key) {
            $incomplete = $payment;
            unset($incomplete[$questions[$key]->getEndUserInputName()]);
            $this->submit($form, $incomplete, false);
        }
    }

    public function testTheSupervisorOfTheRequesterObservesATrainingRequest(): void
    {
        $this->build();
        $user = new User();
        $user->getFromDB(2);
        $previous = (int) $user->fields['users_id_supervisor'];
        $user->update(['id' => 2, 'users_id_supervisor' => $this->otherUserId()]);
        try {
            $definition = RequestFormLibraryBuilder::getDefinitions()['training'];
            $form = $this->form('training');
            $ticket = $this->submit($form, $this->mandatoryAnswers($definition, $this->questions($form, $definition)));
            $this->assertTrue($this->isObserver($ticket, $this->otherUserId()));
        } finally {
            $user->update(['id' => 2, 'users_id_supervisor' => $previous]);
        }
    }

    public function testOnlyTheSelectedBranchesAreBuilt(): void
    {
        $config = $this->buildConfig();
        $config->fields['category_branches'] = json_encode(['rh']);
        (new CategoryBuilder())->build($config);
        $builder = new RequestFormLibraryBuilder();

        $this->assertSame(3, $builder->build($config));
        $this->assertEqualsCanonicalizing(['staff_movement', 'training', 'mission_abroad'], array_keys($builder->getStatuses()));
        $config->fields['service_catalog_enabled'] = 0;
        $this->assertSame(0, $builder->build($config));
    }

    /**
     * La question « Équipement concerné » n'existe que si le type d'actif existe : elle s'ajoute à
     * la relance suivant sa création, et l'équipement choisi est lié au ticket.
     */
    public function testTheDoorFormOffersTheSecurityAssetsOnceTheyExist(): void
    {
        $exists = countElementsInTable(AssetDefinition::getTable(), ['system_name' => 'SecuritePhysique', 'is_active' => 1]) > 0;
        $this->assertSame($exists, isset(self::questionDefinitions(RequestFormLibraryBuilder::getDefinitions()['door_lock'])['equipment']));
        if (!$exists) {
            $this->build();
            $config = $this->buildConfig();
            $config->fields['physical_security_assets_enabled'] = 1;
            (new PhysicalSecurityAssetBuilder())->build($config);
            $asset = new AssetDefinition();
            $this->assertTrue($asset->getFromDBByCrit(['system_name' => 'SecuritePhysique']));
            $this->itemsToDelete[] = [AssetDefinition::class, (int) $asset->getID()];
            $this->assertSame(ManagedForm::UPDATED, $this->builder()->getStatuses()['door_lock']);
        }
        $this->build();
        $definition = RequestFormLibraryBuilder::getDefinitions()['door_lock'];
        $form = $this->form('door_lock');
        $questions = $this->questions($form, $definition);
        $this->assertArrayHasKey('equipment', $questions);
        $destination = new FormDestination();
        $this->assertTrue($destination->getFromDBByCrit(['forms_forms_id' => $form->getID()]));
        $this->assertStringContainsString('"specific_question_ids":[' . $questions['equipment']->getID() . ']', str_replace(' ', '', $destination->fields['config']));
        $this->submit($form, $this->mandatoryAnswers($definition, $questions));
    }

    /**
     * Un formulaire antérieur au suivi, dont seule la destination ou la traduction a été adaptée :
     * GLPI ne change pas la date du formulaire dans ces deux cas, il est pourtant laissé tel quel.
     */
    public function testAdaptedDestinationsAndTranslationsAreKept(): void
    {
        $this->build();
        $forget = static fn(string $key) => ManagedForm::forget(RequestFormLibraryBuilder::managedKey($key));

        $attributed = $this->form('invoice');
        $destination = new FormDestination();
        $this->assertTrue($destination->getFromDBByCrit(['forms_forms_id' => $attributed->getID()]));
        $config = $destination->getConfig() + [
            AssigneeField::getKey() => (new AssigneeFieldConfig(
                strategies: [ITILActorFieldStrategy::FROM_TEMPLATE],
            ))->jsonSerialize(),
        ];
        $destination->update(['id' => $destination->getID(), 'config' => json_encode($config)]);
        $forget('invoice');

        $second = $this->form('heating');
        (new FormDestination())->add([
            'forms_forms_id' => $second->getID(),
            'itemtype' => FormDestinationTicket::class,
            'name' => 'Second ticket',
        ]);
        $forget('heating');

        $translated = $this->form('training');
        $definition = RequestFormLibraryBuilder::getDefinitions()['training'];
        $question = $this->questions($translated, $definition)['goal'];
        $translation = new FormTranslation();
        $this->assertNotFalse($translation->add([
            'itemtype' => Question::class,
            'items_id' => $question->getID(),
            'key' => Question::TRANSLATION_KEY_NAME,
            'language' => 'en_GB',
            'translations' => ['one' => 'What do you want to learn?'],
        ]));
        $forget('training');

        $forget('water_leak');

        $statuses = $this->builder()->getStatuses();
        $this->assertSame(ManagedForm::KEPT, $statuses['invoice']);
        $this->assertSame(ManagedForm::KEPT, $statuses['heating']);
        $this->assertSame(ManagedForm::KEPT, $statuses['training']);
        $this->assertSame(ManagedForm::ADOPTED, $statuses['water_leak']);
        $this->assertTrue($question->getFromDB($question->getID()), 'La question traduite est conservée.');
        $destination->getFromDB($destination->getID());
        $this->assertArrayHasKey(AssigneeField::getKey(), $destination->getConfig());
    }
}
