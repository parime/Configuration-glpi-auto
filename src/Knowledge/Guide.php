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

use GlpiPlugin\Configurationglpiauto\Compat\Base\GuideBase;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use KnowbaseItem;
use Session;

/**
 * Issue #349 : parcours guidé par questions et réponses, qui mène à un article, à un formulaire de GLPI ou
 * à un message. Aucun objet de GLPI n'est modifié : le parcours ne garde que des identifiants.
 *
 * Droits, ceux de la base de connaissances :
 *  - préparer et publier : droit « administrer la base de connaissances », dans l'entité du parcours ;
 *  - suivre : lire la base ou la FAQ, parcours publié, entité du parcours, et public choisi.
 * Les articles et formulaires proposés à la fin gardent leurs propres droits (GuideTarget).
 */
class Guide extends GuideBase
{
    /** Droit natif de GLPI sur la base de connaissances. */
    public const RIGHTNAME = 'knowbase';

    public const TABLE = 'glpi_plugin_configurationglpiauto_guides';

    /** Public : techniciens (interface standard), ou tout le monde. */
    public const AUDIENCE_CENTRAL = 'central';
    public const AUDIENCE_ALL = 'all';

    public static function getTable($classname = null)
    {
        return self::TABLE;
    }

    public static function getTypeName($nb = 0): string
    {
        return _n('Parcours guidé', 'Parcours guidés', $nb, 'configurationglpiauto');
    }

    public static function getIcon(): string
    {
        return 'ti ti-route';
    }

    public static function getSearchURL($full = true)
    {
        return KnowledgePage::url(KnowledgePage::GUIDES);
    }

    public static function getFormURL($full = true)
    {
        return FrontUrl::get('guide.form.php');
    }

    public function isEntityAssign()
    {
        return true;
    }

    public function maybeRecursive()
    {
        return true;
    }

    /** Peut préparer des parcours (droit natif, interface standard, fonction activée). */
    public static function isManager(): bool
    {
        return KnowledgeSettings::get()['guides']
            && Session::getCurrentInterface() === 'central'
            && (bool) Session::haveRight(self::RIGHTNAME, KnowbaseItem::KNOWBASEADMIN);
    }

    public static function canView(): bool
    {
        return KnowledgeSettings::get()['guides'] && KnowledgeMap::canRead();
    }

    public static function canCreate(): bool
    {
        return self::isManager();
    }

    public static function canUpdate(): bool
    {
        return self::isManager();
    }

    public static function canDelete(): bool
    {
        return self::isManager();
    }

    public static function canPurge(): bool
    {
        return self::isManager();
    }

    public function canViewItem(): bool
    {
        if (!parent::canViewItem()) {
            return false;
        }

        return self::isManager() || (
            !empty($this->fields['is_published'])
            && ($this->fields['audience'] === self::AUDIENCE_ALL || Session::getCurrentInterface() === 'central')
        );
    }

    public function getTree(): GuideTree
    {
        return GuideTree::decode($this->fields['steps'] ?? null);
    }

    /**
     * Valeurs d'un formulaire rendues sûres (nom, présentation, public).
     *
     * @param array<string, mixed> $post
     * @return array{name: string, description: string, audience: string, is_recursive: int}
     */
    public static function headerInput(array $post): array
    {
        $text = static fn (string $key, int $max): string => mb_substr(
            is_scalar($post[$key] ?? null) ? trim((string) $post[$key]) : '',
            0,
            $max
        );

        return [
            'name'         => $text('name', 150),
            'description'  => $text('description', 500),
            'audience'     => ($post['audience'] ?? '') === self::AUDIENCE_ALL ? self::AUDIENCE_ALL : self::AUDIENCE_CENTRAL,
            'is_recursive' => empty($post['is_recursive']) ? 0 : 1,
        ];
    }

    /**
     * Enregistre l'arbre. Un parcours publié auquel il manque quelque chose redevient un brouillon : personne
     * ne doit arriver à une question sans réponse. Renvoie false dans ce cas.
     */
    public function saveTree(GuideTree $tree): bool
    {
        $published = !empty($this->fields['is_published']);
        $keep = $published && $tree->isComplete();
        $this->update(['id' => $this->getID(), 'steps' => $tree->encode(), 'is_published' => $keep ? 1 : 0]);

        return $keep === $published;
    }

    /**
     * Parcours que la personne connectée peut ouvrir, par ordre alphabétique. Les brouillons n'y sont que
     * pour qui peut les préparer.
     *
     * @return list<array<string, mixed>>
     */
    public static function visible(): array
    {
        if (!self::canView()) {
            return [];
        }
        $guides = [];
        $where = getEntitiesRestrictCriteria(self::TABLE, '', '', true);
        if (!self::isManager()) {
            $where['is_published'] = 1;
        }
        foreach ((new self())->find($where, ['name', 'id']) as $row) {
            $guide = new self();
            if (!$guide->can((int) $row['id'], READ)) {
                continue;
            }
            $guides[] = [
                'id'          => (int) $row['id'],
                'name'        => (string) $row['name'],
                'description' => (string) $row['description'],
                'published'   => !empty($row['is_published']),
                'audience'    => (string) $row['audience'],
                'steps'       => $guide->getTree()->count(),
                'url'         => FrontUrl::get('guide.php') . '?id=' . (int) $row['id'],
                'edit_url'    => $guide->can((int) $row['id'], UPDATE) ? self::getFormURL() . '?id=' . (int) $row['id'] : null,
            ];
        }

        return $guides;
    }
}
