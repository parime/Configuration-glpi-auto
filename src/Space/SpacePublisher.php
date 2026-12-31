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

namespace GlpiPlugin\Configurationglpiauto\Space;

use CommonDBTM;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Form\Form;
use GlpiPlugin\Configurationglpiauto\Compat\ReAuth;
use GlpiPlugin\Configurationglpiauto\KnowbaseCategoryBuilder;
use GlpiPlugin\Configurationglpiauto\Lookup;
use GlpiPlugin\Configurationglpiauto\MailCollectorBuilder;
use GlpiPlugin\Configurationglpiauto\RequestFormLibraryBuilder;
use Group;
use ITILCategory;
use KnowbaseItem;
use MailCollector;
use Rule;
use RuleMailCollector;
use RuleTicket;
use Session;

/**
 * Issue #473 : aperçu et publication d'un espace de service. Les deux suivent le même chemin
 * (`run()`), l'aperçu sans rien écrire : ce qui est annoncé est ce qui est fait.
 *
 * Règles : un objet n'est jamais modifié. Ce que l'espace a déjà créé, ou un objet du même nom
 * visible depuis l'entité, est laissé tel quel et sert aux éléments qui en dépendent. Chaque
 * création passe par le droit natif du type dans l'entité (`can(-1, CREATE)`).
 */
final class SpacePublisher
{
    /** Sera créé (aperçu) ou vient de l'être (publication). */
    public const CREATE = 'create';

    /** Déjà créé par cet espace. */
    public const DONE = 'done';

    /** Un objet du même nom existe : laissé tel quel. */
    public const EXISTS = 'exists';

    public const REFUSED = 'refused';

    /** @var array<string, int> clé => identifiant dans GLPI, 0 si l'élément reste à créer (aperçu) */
    private array $ids = [];

    private readonly int $entitiesId;

    private readonly bool $recursive;

    /** @param array<string, mixed> $space champs d'un ServiceSpace, enregistré ou non */
    public function __construct(private readonly array $space)
    {
        $this->entitiesId = (int) $space['entities_id'];
        $this->recursive = !empty($space['is_recursive']) && Session::haveRecursiveAccessToEntity($this->entitiesId);
    }

    /**
     * Ce que ferait une publication maintenant.
     *
     * @return list<array<string, mixed>>
     */
    public function preview(): array
    {
        return $this->run(false);
    }

    /**
     * Empreinte de l'aperçu montré : la publication est refusée si le brouillon ou GLPI a changé.
     *
     * @param list<array<string, mixed>> $steps
     */
    public function fingerprint(array $steps): string
    {
        return hash('sha256', (string) json_encode([
            $this->space['id'] ?? 0,
            $this->space['content'],
            $this->entitiesId,
            $this->recursive,
            array_map(static fn (array $step): array => [$step['key'], $step['status'], $step['reason'], $step['id']], $steps),
        ]));
    }

    /**
     * Demande la confirmation du mot de passe que GLPI 12 exige pour certains types, sinon leur
     * création serait refusée comme un droit manquant.
     *
     * @param list<array<string, mixed>> $steps
     */
    public static function confirmIdentity(array $steps): void
    {
        if ((array_column($steps, 'status', 'key')['group'] ?? '') === self::CREATE) {
            ReAuth::confirmFor(Group::class);
        }
    }

    /**
     * Crée ce qui manque, si l'aperçu confirmé est encore exact.
     *
     * @return list<array<string, mixed>>|null null si l'aperçu n'est plus à jour ou si une autre
     *         publication de cet espace est en cours : rien n'a été écrit
     */
    public function publish(string $fingerprint): ?array
    {
        global $DB;

        $lock = 'cga_space_' . (int) $this->space['id'];
        if (!$DB->getLock($lock)) {
            return null;
        }
        try {
            if (!hash_equals($this->fingerprint($this->preview()), $fingerprint)) {
                return null;
            }
            $steps = $this->run(true);
            $present = count(array_filter($steps, static fn (array $step): bool => $step['status'] !== self::REFUSED));
            $status = match (true) {
                $present === 0             => ServiceSpace::DRAFT,
                $present === count($steps) => ServiceSpace::PUBLISHED,
                default                    => ServiceSpace::PARTIAL,
            };
            (new ServiceSpace())->update(['id' => (int) $this->space['id'], 'status' => $status]
                + ($present > 0 ? ['date_publication' => $_SESSION['glpi_currenttime']] : []));

            return $steps;
        } finally {
            $DB->releaseLock($lock);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function run(bool $write): array
    {
        $this->ids = [];
        $steps = [];
        $created = json_decode((string) $this->space['published'], true) ?: [];
        $content = SpaceContent::decode($this->space['service'], $this->space['language'], (string) $this->space['content']);
        $names = [];
        foreach (SpaceContent::pieces($this->space['service'], $this->space['language'], $content) as $piece) {
            $names[$piece['key']] = $piece['name'];
            $step = $piece + ['id' => 0, 'reason' => '', 'url' => null, 'parent_name' => $names[$piece['parent'] ?? ''] ?? null];
            $missing = array_diff($piece['requires'], array_keys($this->ids));
            $tracked = $created[$piece['key']] ?? null;

            if ($tracked !== null && ($item = self::load($tracked)) !== null) {
                $step['status'] = self::DONE;
            } elseif (($item = $this->findExisting($piece, (int) ($created['collector']['id'] ?? 0))) !== null) {
                $step['status'] = self::EXISTS;
            } elseif ($missing !== []) {
                $step['status'] = self::REFUSED;
                $step['reason'] = 'depends:' . $names[reset($missing)];
            } elseif (($reason = $this->refusal($piece, $write)) !== '') {
                $step['status'] = self::REFUSED;
                $step['reason'] = $reason;
            } else {
                $step['status'] = self::CREATE;
                if ($write) {
                    $item = $this->create($piece);
                    if ($item === null) {
                        $step['status'] = self::REFUSED;
                        $step['reason'] = 'core';
                    } else {
                        $created[$piece['key']] = ['itemtype' => $item::class, 'id' => (int) $item->getID()];
                        $this->track($created);
                    }
                }
            }

            if ($step['status'] !== self::REFUSED) {
                $step['id'] = $item === null ? 0 : (int) $item->getID();
                $this->ids[$piece['key']] = $step['id'];
                $step['url'] = $item !== null && ReAuth::canRead($item, $step['id']) ? $item::getFormURLWithID($step['id']) : null;
                if ($item !== null && $item->maybeDeleted() && !empty($item->fields['is_deleted'])) {
                    $step['reason'] = 'trash';
                } elseif ($item instanceof Group && empty($item->fields['is_assign'])) {
                    $step['reason'] = 'not_assignable';
                } elseif ($piece['kind'] === 'rule' && $item instanceof MailCollector) {
                    $step['reason'] = 'routing';
                }
            }
            $steps[] = $step;
        }

        return $steps;
    }

    /**
     * Objet créé par une publication précédente, corbeille comprise ; null s'il a été supprimé.
     *
     * @param array{itemtype: string, id: int} $tracked
     */
    private static function load(array $tracked): ?CommonDBTM
    {
        $item = getItemForItemtype($tracked['itemtype']);

        return $item instanceof CommonDBTM && $item->getFromDB($tracked['id']) ? $item : null;
    }

    /**
     * Note la création aussitôt : une interruption ne fait pas perdre la trace de l'objet.
     *
     * @param array<string, array{itemtype: string, id: int}> $created
     */
    private function track(array $created): void
    {
        global $DB;

        $DB->update(ServiceSpace::TABLE, ['published' => ServiceSpace::encode($created)], ['id' => (int) $this->space['id']]);
    }

    /**
     * Objet du même nom, visible depuis l'entité de l'espace.
     *
     * @param array<string, mixed> $piece
     */
    private function findExisting(array $piece, int $ownCollectorId): ?CommonDBTM
    {
        if ($piece['kind'] === 'rule') {
            return $this->findRule($piece['key'], $ownCollectorId);
        }
        $parentId = $this->ids[$piece['parent'] ?? ''] ?? 0;
        // Sous une catégorie absente ou encore à créer, rien ne peut exister.
        if ($piece['kind'] === 'category' && isset($piece['parent']) && $parentId === 0) {
            return null;
        }
        if ($piece['kind'] === 'knowbase') {
            return KnowbaseCategoryBuilder::findRubric($piece['name'], $this->entitiesId);
        }

        [$item, $criteria] = match ($piece['kind']) {
            'group'    => [new Group(), ['groups_id' => 0]],
            'category' => [new ITILCategory(), ['itilcategories_id' => $parentId]],
            'article'  => [new KnowbaseItem(), []],
            'form'     => [new Form(), ['is_deleted' => 0]],
            default    => [new MailCollector(), []],
        };
        if ($piece['name'] === '') {
            return null;
        }
        $criteria['name'] = $piece['name'];
        if ($piece['kind'] !== 'collector') {
            $criteria[] = getEntitiesRestrictCriteria($item::getTable(), '', $this->entitiesId, true);
        }

        return Lookup::loadFirst($item, $criteria) ? $item : null;
    }

    /**
     * Règle déjà posée pour le collecteur. Un collecteur qui existait avant l'espace est rendu à
     * sa place : son routage est celui de l'administrateur, aucune règle n'y est ajoutée.
     */
    private function findRule(string $key, int $ownCollectorId): ?CommonDBTM
    {
        $collectorId = $this->ids['collector'] ?? 0;
        if ($collectorId === 0) {
            return null;
        }
        $rule = new Rule();
        $uuid = MailCollectorBuilder::UUID_PREFIX . substr($key, strlen('rule:')) . '-' . $collectorId;
        if (Lookup::loadFirst($rule, ['uuid' => $uuid])) {
            return $rule;
        }
        $collector = new MailCollector();

        return $collectorId !== $ownCollectorId && $collector->getFromDB($collectorId) ? $collector : null;
    }

    /**
     * Raison pour laquelle l'élément ne peut pas être créé, ou chaîne vide.
     *
     * @param array<string, mixed> $piece
     */
    private function refusal(array $piece, bool $write): string
    {
        if ($piece['kind'] === 'collector' && $piece['mailbox'] === null) {
            return 'mailbox';
        }
        // Sans ce droit, GLPI créerait l'article hors de la FAQ, invisible des demandeurs.
        if ($piece['kind'] === 'article' && !Session::haveRight(KnowbaseItem::$rightname, KnowbaseItem::PUBLISHFAQ)) {
            return 'faq';
        }
        $input = $this->input($piece);
        if ($piece['kind'] === 'article' && ($this->ids['knowbase'] ?? 1) === 0) {
            // Aperçu : la rubrique n'existe pas encore, seul le droit de créer l'article est contrôlé.
            unset($input['_parents'], $input['_categories']);
        }
        $item = $this->emptyItem($piece);
        $allowed = $write ? $item->can(-1, CREATE, $input) : ReAuth::canCreate($item, $input);

        return $allowed ? '' : 'right';
    }

    /** @param array<string, mixed> $piece */
    private function emptyItem(array $piece): CommonDBTM
    {
        return match ($piece['kind']) {
            'group'     => new Group(),
            'category'  => new ITILCategory(),
            'knowbase'  => KnowbaseCategoryBuilder::emptyRubric(),
            'article'   => new KnowbaseItem(),
            'form'      => new Form(),
            'collector' => new MailCollector(),
            default     => $piece['key'] === 'rule:entity' ? new RuleMailCollector() : new RuleTicket(),
        };
    }

    /**
     * Champs de l'objet natif, dans l'entité de l'espace.
     *
     * @param array<string, mixed> $piece
     * @return array<string, mixed>
     */
    private function input(array $piece): array
    {
        $scope = ['name' => $piece['name'], 'entities_id' => $this->entitiesId, 'is_recursive' => $this->recursive ? 1 : 0];
        $visibility = ['_visibility' => ['_type' => 'Entity'] + $scope];
        $parentId = $this->ids[$piece['parent'] ?? ''] ?? 0;

        return match ($piece['kind']) {
            'group'    => $scope + ['comment' => $piece['comment'], 'groups_id' => 0, 'is_assign' => 1, 'is_task' => 1,
                'is_notify' => 1, 'is_watcher' => 1, 'is_requester' => 0, 'is_itemgroup' => 0, 'is_usergroup' => 0, 'is_manager' => 0],
            'category' => $scope + ['itilcategories_id' => $parentId, 'groups_id' => $this->ids['group'] ?? 0,
                'is_incident' => 1, 'is_request' => 1, 'is_problem' => 1, 'is_change' => 1,
                // Comme à l'assistant : le demandeur choisit un grand thème, pas une sous-catégorie.
                'is_helpdeskvisible' => $parentId === 0 ? 1 : 0],
            'knowbase' => $scope + KnowbaseCategoryBuilder::rubricFields() + $visibility,
            'article'  => $scope + ['answer' => self::answer($piece['text']), 'is_faq' => 1] + $visibility
                + ($parentId > 0 ? KnowbaseCategoryBuilder::articleLink($parentId) : []),
            'form'     => $scope + ['forms_categories_id' => 0, 'is_active' => 1, 'illustration' => $piece['illustration']],
            default    => $scope,
        };
    }

    /** Texte simple de l'article, mis en forme par le gabarit (paragraphes et listes, tout échappé). */
    public static function answer(string $text): string
    {
        return trim(TemplateRenderer::getInstance()->render('@configurationglpiauto/spaces/_article.html.twig', [
            'blocks' => SpaceContent::blocks($text),
        ]));
    }

    /** @param array<string, mixed> $piece */
    private function create(array $piece): ?CommonDBTM
    {
        $item = $this->emptyItem($piece);
        $input = $this->input($piece);
        $groupId = $this->ids['group'] ?? 0;
        $parentId = $this->ids[$piece['parent'] ?? ''] ?? 0;
        $id = match ($piece['key']) {
            'collector'   => (new MailCollectorBuilder())->ensureCollector($piece['mailbox'])[0],
            'rule:entity' => (new MailCollectorBuilder())->createEntityRule($this->ids['collector'], $piece['name'], $this->entitiesId),
            'rule:ticket' => (new MailCollectorBuilder())->createTicketRule($this->ids['collector'], $piece['name'], $parentId, $groupId, [
                'entities_id' => $this->entitiesId, 'is_recursive' => $input['is_recursive'],
            ]),
            default       => $piece['kind'] === 'form'
                ? (new RequestFormLibraryBuilder())->createForm(
                    SpaceCatalog::formDefinition($this->space['service'], $this->space['language'], $piece['form'], $piece['name'], $piece['description'])
                        + ['assign_group' => $groupId, 'entity_from_form' => true],
                    $input,
                    $parentId
                )
                : (int) $item->add($input),
        };

        return $id > 0 && $item->getFromDB($id) ? $item : null;
    }

    /** Explication lisible d'une raison donnée par run(). */
    public static function reasonLabel(string $reason): string
    {
        [$code, $detail] = array_pad(explode(':', $reason, 2), 2, '');

        return match ($code) {
            ''               => '',
            'depends'        => sprintf(__('Dépend de « %s », qui ne peut pas être créé.', 'configurationglpiauto'), $detail),
            'mailbox'        => __('Indiquez une adresse et un serveur de messagerie valides.', 'configurationglpiauto'),
            'faq'            => __('Il vous manque le droit GLPI de publier dans la FAQ.', 'configurationglpiauto'),
            'right'          => __('Il vous manque le droit GLPI de créer cet objet dans cette entité.', 'configurationglpiauto'),
            'trash'          => __('Il est dans la corbeille de GLPI : restaurez-le là-bas pour l\'utiliser.', 'configurationglpiauto'),
            'not_assignable' => __('Ce groupe ne peut pas recevoir de tickets : cochez « Attribué à » sur sa fiche.', 'configurationglpiauto'),
            'routing'        => __('Ce collecteur existait déjà : ses règles ne sont pas modifiées.', 'configurationglpiauto'),
            default          => __('GLPI a refusé la création.', 'configurationglpiauto'),
        };
    }

    /** @return array<string, array{0: string, 1: string}> type d'élément => [libellé, icône] */
    public static function kinds(): array
    {
        return [
            'group'     => [__('Groupe', 'configurationglpiauto'), 'ti ti-users-group'],
            'category'  => [__('Catégorie de tickets', 'configurationglpiauto'), 'ti ti-category'],
            'knowbase'  => [__('Rubrique de la base de connaissances', 'configurationglpiauto'), 'ti ti-folder'],
            'article'   => [__('Article de la FAQ', 'configurationglpiauto'), 'ti ti-article'],
            'form'      => [__('Formulaire', 'configurationglpiauto'), 'ti ti-forms'],
            'collector' => [__('Collecteur de courriels', 'configurationglpiauto'), 'ti ti-mail'],
            'rule'      => [__('Règle du collecteur', 'configurationglpiauto'), 'ti ti-route'],
        ];
    }
}
