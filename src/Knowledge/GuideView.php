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

namespace GlpiPlugin\Configurationglpiauto\Knowledge;

use Dropdown;
use Entity;
use Glpi\Form\Form;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use Session;

/**
 * Issue #349 : données affichées par les gabarits des parcours guidés (templates/knowledge/).
 */
final class GuideView
{
    /**
     * Une étape d'un parcours, pour la personne qui le suit. Étape inconnue : la première question.
     *
     * @return array<string, mixed>
     */
    public static function follow(Guide $guide, int $stepId): array
    {
        $id = (int) $guide->getID();
        $tree = $guide->getTree();
        $step = $tree->get($stepId) ?? $tree->root();
        $url = FrontUrl::get('guide.php') . '?id=' . $id;
        $path = $step === null ? [] : $tree->path($step['id']);
        $given = [];
        foreach ($path as $index => $current) {
            if ($index > 0) {
                $question = $path[$index - 1];
                $given[] = ['question' => $question['text'], 'answer' => $current['answer'], 'url' => $url . '&step=' . $question['id']];
            }
        }
        $answers = [];
        foreach ($step === null ? [] : $tree->children($step['id']) as $child) {
            $answers[] = ['label' => $child['answer'], 'url' => $url . '&step=' . $child['id']];
        }

        return [
            'guide'       => $guide->fields,
            'step'        => $step,
            'given'       => $given,
            'answers'     => $answers,
            'target'      => $step === null ? null : GuideTarget::resolve($step['kind'], $step['items_id']),
            'has_target'  => in_array($step['kind'] ?? '', [GuideTree::ARTICLE, GuideTree::FORM], true),
            'restart_url' => $url,
            'back_url'    => $given === [] ? null : $given[count($given) - 1]['url'],
            'guides_url'  => KnowledgePage::url(KnowledgePage::GUIDES),
            'request_url' => KnowledgePage::requestUrl(),
            'edit_url'    => $guide->can($id, UPDATE) ? Guide::getFormURL() . '?id=' . $id : null,
        ];
    }

    /**
     * Formulaire d'un nouveau parcours.
     *
     * @return array<string, mixed>
     */
    public static function creation(): array
    {
        return [
            'action'         => Guide::getFormURL(),
            'guides_url'     => KnowledgePage::url(KnowledgePage::GUIDES),
            'guide'          => ['name' => '', 'description' => '', 'audience' => Guide::AUDIENCE_CENTRAL, 'is_recursive' => 1],
            'entities_id'    => (int) ($_SESSION['glpiactive_entity'] ?? 0),
            'multi_entities' => Session::isMultiEntitiesMode(),
            'max_text'       => GuideTree::MAX_TEXT,
        ];
    }

    /**
     * Écran de préparation : arbre à gauche, étape choisie (ou nouvelle réponse) à droite.
     *
     * @return array<string, mixed>
     */
    public static function editor(Guide $guide, int $stepId, int $parentId): array
    {
        $id = (int) $guide->getID();
        $tree = $guide->getTree();
        $problems = $tree->problems();
        $edited = $tree->get($stepId);
        $parent = $edited === null ? $tree->get($parentId) : $tree->get($edited['parent']);
        if ($edited === null && ($parent['kind'] ?? '') !== GuideTree::QUESTION) {
            $parent = null;
        }
        $root = $tree->root();

        return [
            'action'         => Guide::getFormURL(),
            'url'            => Guide::getFormURL() . '?id=' . $id,
            'guides_url'     => KnowledgePage::url(KnowledgePage::GUIDES),
            'preview_url'    => FrontUrl::get('guide.php') . '?id=' . $id,
            'guide'          => $guide->fields,
            'entity'         => Dropdown::getDropdownName(Entity::getTable(), (int) $guide->fields['entities_id']),
            'multi_entities' => Session::isMultiEntitiesMode(),
            'can_purge'      => $guide->can($id, PURGE),
            'root'           => $root === null ? null : self::branch($tree, $root, $problems, true),
            'problems'       => count($problems),
            'complete'       => $tree->isComplete(),
            'edited'         => $edited,
            'edited_size'    => $edited === null ? 0 : $tree->size($edited['id']),
            'has_answers'    => $edited !== null && $tree->children($edited['id']) !== [],
            'parent'         => $parent,
            'kinds'          => self::kinds(),
            'form_class'     => Form::class,
            'max_answer'     => GuideTree::MAX_ANSWER,
            'max_text'       => GuideTree::MAX_TEXT,
        ];
    }

    /**
     * @param array{id: int, parent: int, answer: string, kind: string, text: string, items_id: int} $step
     * @param array<int, string> $problems
     * @return array<string, mixed>
     */
    private static function branch(GuideTree $tree, array $step, array $problems, bool $first): array
    {
        $labels = self::problemLabels();
        $children = [];
        foreach ($tree->children($step['id']) as $index => $child) {
            $children[] = self::branch($tree, $child, $problems, $index === 0);
        }
        $isTarget = in_array($step['kind'], [GuideTree::ARTICLE, GuideTree::FORM], true);
        $target = $isTarget ? GuideTarget::resolve($step['kind'], $step['items_id']) : null;

        return $step + [
            'first'    => $first,
            'problem'  => isset($problems[$step['id']]) ? $labels[$problems[$step['id']]] : null,
            'target'   => $target['name'] ?? null,
            // Choisi, mais supprimé depuis, inactif ou non lisible par la personne qui prépare.
            'closed'   => $isTarget && $target === null && $step['items_id'] > 0,
            'children' => $children,
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> nature => [libellé, icône, aide] */
    public static function kinds(): array
    {
        return [
            GuideTree::QUESTION => [__('Une autre question', 'configurationglpiauto'), 'ti ti-help-circle', __('Pour préciser avant de proposer une solution.', 'configurationglpiauto')],
            GuideTree::ARTICLE  => [__('Un article', 'configurationglpiauto'), 'ti ti-file-text', __('De la base de connaissances ou de la FAQ.', 'configurationglpiauto')],
            GuideTree::FORM     => [__('Un formulaire', 'configurationglpiauto'), 'ti ti-forms', __('Du catalogue de services, pour faire une demande.', 'configurationglpiauto')],
            GuideTree::MESSAGE  => [__('Un message', 'configurationglpiauto'), 'ti ti-message-circle', __('Une consigne courte, par exemple un numéro à appeler.', 'configurationglpiauto')],
        ];
    }

    /** @return array<string, string> */
    private static function problemLabels(): array
    {
        return [
            GuideTree::NO_ANSWER => __('Ajoutez au moins une réponse', 'configurationglpiauto'),
            GuideTree::NO_TARGET => __('Choisissez l\'article ou le formulaire', 'configurationglpiauto'),
            GuideTree::NO_TEXT   => __('Complétez le texte', 'configurationglpiauto'),
        ];
    }
}
