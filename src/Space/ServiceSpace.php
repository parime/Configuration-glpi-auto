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

use GlpiPlugin\Configurationglpiauto\Compat\Base\ServiceSpaceBase;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use GlpiPlugin\Configurationglpiauto\Profile;
use Session;

/**
 * Issue #473 : espace d'un service (ressources humaines, services généraux, juridique) préparé en
 * brouillon. La ligne ne contient que le brouillon et la trace de ce qui a été créé
 * (`published` : clé de l'élément => type et identifiant) ; les objets vivent dans GLPI.
 *
 * Droits : ceux des profils et Blueprints, dans l'entité de l'espace (contrôle natif `can()`).
 */
class ServiceSpace extends ServiceSpaceBase
{
    public const RIGHTNAME = Profile::RIGHT_PROFILE;

    public const TABLE = 'glpi_plugin_configurationglpiauto_spaces';

    public const DRAFT = 'draft';

    /** Publié, mais un élément retenu manque encore (droit absent, collecteur à compléter...). */
    public const PARTIAL = 'partial';

    public const PUBLISHED = 'published';

    public static function getTable($classname = null)
    {
        return self::TABLE;
    }

    public static function getTypeName($nb = 0): string
    {
        return _n('Espace de service', 'Espaces de service', $nb, 'configurationglpiauto');
    }

    public static function getIcon(): string
    {
        return 'ti ti-layout-grid-add';
    }

    public static function getSearchURL($full = true)
    {
        return FrontUrl::get('space.php');
    }

    public static function getFormURL($full = true)
    {
        return FrontUrl::get('space.form.php');
    }

    public function isEntityAssign()
    {
        return true;
    }

    public function maybeRecursive()
    {
        return true;
    }

    /**
     * Champs d'un nouveau brouillon.
     *
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    public static function draftInput(string $service, string $language, int $entitiesId, bool $recursive, array $content): array
    {
        return [
            'name'         => SpaceCatalog::get($service, $language)['name'],
            'service'      => $service,
            'language'     => $language,
            'entities_id'  => $entitiesId,
            'is_recursive' => $recursive ? 1 : 0,
            'content'      => self::encode($content),
            'published'    => '{}',
            'status'       => self::DRAFT,
            'users_id'     => (int) Session::getLoginUserID(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function encode(array $data): string
    {
        return (string) json_encode((object) $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Ce que cet espace a créé : clé de l'élément => type et identifiant.
     *
     * @return array<string, array{itemtype: string, id: int}>
     */
    public function getCreated(): array
    {
        $created = json_decode((string) ($this->fields['published'] ?? ''), true);

        return is_array($created) ? $created : [];
    }

    /**
     * Éléments créés et toujours présents dans GLPI : leurs textes se modifient là-bas.
     *
     * @return list<string>
     */
    public function getLockedKeys(): array
    {
        return array_keys(array_filter($this->getCreated(), static fn (array $tracked): bool => SpacePublisher::load($tracked) !== null));
    }

    /**
     * Espaces des entités actives, les plus récents d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function visible(): array
    {
        $rows = [];
        foreach ((new self())->find(getEntitiesRestrictCriteria(self::TABLE, '', '', true), ['date_mod DESC', 'id DESC'], 200) as $row) {
            $space = new self();
            if ($space->can((int) $row['id'], READ) && SpaceCatalog::exists((string) $row['service'], (string) $row['language'])) {
                $rows[] = $space->fields;
            }
        }

        return $rows;
    }

    /** @return array<string, array{0: string, 1: string}> état => [libellé, classes du badge] */
    public static function statuses(): array
    {
        return [
            self::DRAFT     => [__('Brouillon', 'configurationglpiauto'), 'bg-secondary-subtle text-secondary-emphasis'],
            self::PARTIAL   => [__('Publié en partie', 'configurationglpiauto'), 'bg-orange-subtle text-orange-emphasis'],
            self::PUBLISHED => [__('Publié', 'configurationglpiauto'), 'bg-green-subtle text-green-emphasis'],
        ];
    }
}
