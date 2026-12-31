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

use Glpi\Form\Form;
use KnowbaseItem;
use Session;

/**
 * Issue #349 : actions du formulaire d'un parcours guidé (front/guide.form.php). Chacune renvoie l'adresse
 * où revenir. Le droit de modifier le parcours est déjà vérifié par la page ; celui de le créer dans une
 * entité, et celui de lire l'article ou le formulaire proposé, le sont ici.
 */
final class GuideEditor
{
    /**
     * @param array<string, mixed> $post
     */
    public static function create(array $post): string
    {
        $tree = new GuideTree();
        $tree->add(0, ['text' => $post['text'] ?? '']);
        $input = Guide::headerInput($post) + [
            'entities_id'  => (int) ($post['entities_id'] ?? $_SESSION['glpiactive_entity'] ?? 0),
            'steps'        => $tree->encode(),
            'is_published' => 0,
        ];
        if ($input['name'] === '' || ($tree->root()['text'] ?? '') === '') {
            self::message(__('Indiquez un titre et une première question.', 'configurationglpiauto'), ERROR);

            return Guide::getFormURL();
        }
        $guide = new Guide();
        $guide->check(-1, CREATE, $input);
        $id = (int) $guide->add($input);
        self::message(__('Parcours créé en brouillon. Ajoutez maintenant les réponses possibles à la première question.', 'configurationglpiauto'));

        return self::url($id, 'parent', 1);
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function handle(Guide $guide, array $post): string
    {
        $id = (int) $guide->getID();
        $step = (int) ($post['step'] ?? 0);

        return match (true) {
            isset($post['save_header']) => self::saveHeader($guide, $post),
            isset($post['publish'])     => self::publish($guide),
            isset($post['unpublish'])   => self::unpublish($guide),
            isset($post['purge'])       => self::purge($guide),
            isset($post['add_step'])    => self::saveStep($guide, 0, (int) ($post['parent'] ?? 0), $post),
            isset($post['save_step'])   => self::saveStep($guide, $step, 0, $post),
            isset($post['delete_step']) => self::deleteStep($guide, $step),
            isset($post['up_step'])     => self::moveStep($guide, $step),
            default                     => self::url($id),
        };
    }

    private static function url(int $id, string $key = '', int $value = 0): string
    {
        return Guide::getFormURL() . '?id=' . $id . ($key === '' ? '' : '&' . $key . '=' . $value);
    }

    private static function message(string $text, int $type = INFO): void
    {
        Session::addMessageAfterRedirect(htmlescape($text), false, $type);
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function saveHeader(Guide $guide, array $post): string
    {
        $input = Guide::headerInput($post);
        if ($input['name'] === '') {
            self::message(__('Indiquez un titre.', 'configurationglpiauto'), ERROR);
        } else {
            $guide->update(['id' => $guide->getID()] + $input);
            self::message(__('Présentation du parcours enregistrée.', 'configurationglpiauto'));
        }

        return self::url((int) $guide->getID());
    }

    private static function publish(Guide $guide): string
    {
        if (!$guide->getTree()->isComplete()) {
            self::message(__('Ce parcours n\'est pas encore complet : corrigez d\'abord les étapes signalées.', 'configurationglpiauto'), ERROR);
        } else {
            $guide->update(['id' => $guide->getID(), 'is_published' => 1]);
            self::message($guide->fields['audience'] === Guide::AUDIENCE_ALL
                ? __('Parcours publié : visible de tous, interface simplifiée comprise.', 'configurationglpiauto')
                : __('Parcours publié : visible dans l\'interface standard seulement.', 'configurationglpiauto'));
        }

        return self::url((int) $guide->getID());
    }

    private static function unpublish(Guide $guide): string
    {
        $guide->update(['id' => $guide->getID(), 'is_published' => 0]);
        self::message(__('Parcours remis en brouillon : il n\'est plus proposé.', 'configurationglpiauto'));

        return self::url((int) $guide->getID());
    }

    private static function purge(Guide $guide): string
    {
        $guide->check($guide->getID(), PURGE);
        $guide->delete(['id' => $guide->getID()], true);
        self::message(__('Parcours supprimé. Les articles et les formulaires qu\'il proposait sont conservés.', 'configurationglpiauto'));

        return KnowledgePage::url(KnowledgePage::GUIDES);
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function saveStep(Guide $guide, int $step, int $parent, array $post): string
    {
        $id = (int) $guide->getID();
        $back = $step > 0 ? self::url($id, 'step', $step) : self::url($id, 'parent', $parent);
        $kind = (string) ($post['kind'] ?? GuideTree::QUESTION);
        $post['items_id'] = match ($kind) {
            GuideTree::ARTICLE => (int) ($post['articles_id'] ?? 0),
            GuideTree::FORM    => (int) ($post['forms_id'] ?? 0),
            default            => 0,
        };
        $tree = $guide->getTree();
        $previous = $tree->get($step);
        $changed = $previous === null || $previous['kind'] !== $kind || $previous['items_id'] !== $post['items_id'];
        if ($changed && $post['items_id'] > 0 && !self::canPropose($kind, $post['items_id'])) {
            self::message(__('Cet article ou ce formulaire n\'existe pas, ou vous ne pouvez pas le lire.', 'configurationglpiauto'), ERROR);

            return $back;
        }
        $done = $step > 0 ? $tree->update($step, $post) : $tree->add($parent, $post);
        if ($done === false || $done === null) {
            self::message($step > 0
                ? __('Une question qui a déjà des réponses reste une question : supprimez d\'abord ses réponses.', 'configurationglpiauto')
                : sprintf(__('Réponse refusée : un parcours compte %d étapes au plus, et seule une question reçoit des réponses.', 'configurationglpiauto'), GuideTree::MAX_STEPS), ERROR);

            return $back;
        }
        self::saveTree($guide, $tree, __('Étape enregistrée.', 'configurationglpiauto'));
        // Après une nouvelle question : ses réponses. Après une fin : la réponse suivante de la même question.
        if ($step === 0) {
            return self::url($id, 'parent', $kind === GuideTree::QUESTION ? (int) $done : $parent);
        }

        return self::url($id);
    }

    private static function deleteStep(Guide $guide, int $step): string
    {
        $tree = $guide->getTree();
        if ($tree->delete($step)) {
            self::saveTree($guide, $tree, __('Réponse supprimée, avec tout ce qui la suivait.', 'configurationglpiauto'));
        } else {
            self::message(__('La première question ne se supprime pas : modifiez-la, ou supprimez le parcours.', 'configurationglpiauto'), ERROR);
        }

        return self::url((int) $guide->getID());
    }

    private static function moveStep(Guide $guide, int $step): string
    {
        $tree = $guide->getTree();
        if ($tree->moveUp($step)) {
            self::saveTree($guide, $tree, __('Ordre des réponses enregistré.', 'configurationglpiauto'));
        }

        return self::url((int) $guide->getID());
    }

    private static function saveTree(Guide $guide, GuideTree $tree, string $message): void
    {
        $stillPublished = $guide->saveTree($tree);
        self::message($message);
        if (!$stillPublished) {
            self::message(__('Le parcours n\'est plus complet : il est repassé en brouillon jusqu\'à sa prochaine publication.', 'configurationglpiauto'), WARNING);
        }
    }

    private static function canPropose(string $kind, int $target): bool
    {
        if ($kind === GuideTree::ARTICLE) {
            return (new KnowbaseItem())->can($target, READ);
        }
        $form = new Form();

        return $form->getFromDB($target)
            && Session::haveAccessToEntity((int) $form->fields['entities_id'], (bool) $form->fields['is_recursive']);
    }
}
