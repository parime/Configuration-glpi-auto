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

use Dropdown;
use Entity;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use Html;

/**
 * Issue #473 : données des gabarits de l'espace de service (liste, brouillon, confirmation).
 */
final class SpaceView
{
    /**
     * Page des espaces : préparation d'un nouvel espace et espaces existants.
     *
     * @return array<string, mixed>
     */
    public static function index(bool $canCreate, string $sessionLanguage): array
    {
        $services = [];
        foreach (SpaceCatalog::SERVICES as $service => $icon) {
            $services[$service] = ['name' => self::serviceName($service), 'icon' => $icon];
        }

        return [
            'form_url'        => FrontUrl::get('space.form.php'),
            'can_create'      => $canCreate,
            'services'        => $services,
            'languages'       => SpaceCatalog::LANGUAGES,
            'language'        => SpaceCatalog::defaultLanguage($sessionLanguage),
            'statuses'        => ServiceSpace::statuses(),
            'spaces'          => array_map(static fn (array $space): array => $space + [
                'entity' => Dropdown::getDropdownName(Entity::getTable(), (int) $space['entities_id']),
                'date'   => Html::convDateTime($space['date_mod']),
                'icon'   => SpaceCatalog::SERVICES[$space['service']],
            ], ServiceSpace::visible()),
            'entity_dropdown' => $canCreate ? Entity::dropdown([
                'name'    => 'entities_id',
                'value'   => $_SESSION['glpiactive_entity'],
                'entity'  => $_SESSION['glpiactiveentities'],
                'display' => false,
                'comments' => false,
            ]) : '',
        ];
    }

    public static function serviceName(string $service): string
    {
        return match ($service) {
            'hr'         => __('Ressources humaines', 'configurationglpiauto'),
            'facilities' => __('Services généraux', 'configurationglpiauto'),
            default      => __('Juridique', 'configurationglpiauto'),
        };
    }

    /**
     * Brouillon : chaque élément du catalogue, retenu ou non, avec ce que ferait une publication.
     *
     * @param array<string, mixed> $space
     * @return array<string, mixed>
     */
    public static function form(array $space, bool $canEdit, bool $canPurge): array
    {
        $steps = (new SpacePublisher($space))->preview();
        $byKey = array_column($steps, null, 'key');
        $catalog = SpaceCatalog::get($space['service'], $space['language']);
        $content = SpaceContent::decode($space['service'], $space['language'], (string) $space['content']);

        $item = static function (string $key, string $input, array $fields) use ($byKey, $canEdit): array {
            $step = $byKey[$key] ?? null;

            return ['key' => $key, 'input' => $input, 'step' => $step === null ? null : self::labelled($step),
                'locked' => !$canEdit || ($step !== null && $step['status'] === SpacePublisher::DONE)] + $fields;
        };
        $sections = [
            'group'     => [$item('group', 'content[group]', $content['group'])],
            'category'  => [],
            'form'      => [],
            'article'   => [$item('knowbase', 'content[knowbase]', $content['knowbase'])],
            'collector' => [$item('collector', 'content[collector]', $content['collector'] + [
                'rules' => self::labelledAll(array_values(array_intersect_key($byKey, ['rule:entity' => 1, 'rule:ticket' => 1]))),
            ])],
        ];
        foreach ($catalog['categories'] as $category) {
            $sections['category'][] = $item('category:' . $category['key'], 'content[categories][' . $category['key'] . ']', $content['categories'][$category['key']]);
        }
        foreach ($catalog['forms'] as $form) {
            $sections['form'][] = $item('form:' . $form['key'], 'content[forms][' . $form['key'] . ']', $content['forms'][$form['key']]
                + ['questions' => $form['questions']]);
        }
        foreach ($catalog['articles'] as $article) {
            $sections['article'][] = $item('article:' . $article['key'], 'content[articles][' . $article['key'] . ']', $content['articles'][$article['key']]);
        }

        return self::common($space) + [
            'can_edit'      => $canEdit,
            'can_purge'     => $canPurge,
            'sections'      => $sections,
            'counts'        => self::counts($steps),
            'has_created'   => json_decode((string) $space['published'], true) !== [],
            'group_url'     => $byKey['group']['url'] ?? null,
            'collector_url' => $byKey['collector']['url'] ?? null,
        ];
    }

    /**
     * Confirmation avant publication, ou compte rendu après ($result).
     *
     * @param array<string, mixed> $space
     * @return array<string, mixed>
     */
    public static function confirmation(array $space, bool $outdated = false): array
    {
        $publisher = new SpacePublisher($space);
        $steps = $publisher->preview();

        return self::common($space) + [
            'steps'       => self::labelledAll($steps),
            'counts'      => self::counts($steps),
            'fingerprint' => $publisher->fingerprint($steps),
            'outdated'    => $outdated,
        ];
    }

    /**
     * @param array<string, mixed> $space
     * @return array<string, mixed>
     */
    private static function common(array $space): array
    {
        return [
            'action'       => FrontUrl::get('space.form.php'),
            'list_url'     => FrontUrl::get('space.php'),
            'space'        => $space,
            'service_name' => self::serviceName($space['service']),
            'service_icon' => SpaceCatalog::SERVICES[$space['service']],
            'entity_name'  => Dropdown::getDropdownName(Entity::getTable(), (int) $space['entities_id']),
            'language'     => SpaceCatalog::LANGUAGES[$space['language']],
            'statuses'     => ServiceSpace::statuses(),
            'kinds'        => SpacePublisher::kinds(),
        ];
    }

    /**
     * @param list<array<string, mixed>> $steps
     * @return list<array<string, mixed>>
     */
    public static function labelledAll(array $steps): array
    {
        return array_map(self::labelled(...), $steps);
    }

    /**
     * @param array<string, mixed> $step
     * @return array<string, mixed>
     */
    private static function labelled(array $step): array
    {
        if ($step['kind'] === 'rule') {
            $step['name'] = $step['key'] === 'rule:entity'
                ? __('Ranger les courriels reçus dans l\'entité de l\'espace', 'configurationglpiauto')
                : __('Attribuer les courriels reçus au groupe et à la catégorie de l\'espace', 'configurationglpiauto');
        }

        return ['message' => SpacePublisher::reasonLabel($step['reason'])] + $step;
    }

    /**
     * @param list<array<string, mixed>> $steps
     * @return array{create: int, left: int, refused: int}
     */
    public static function counts(array $steps): array
    {
        $statuses = array_count_values(array_column($steps, 'status'));

        return [
            'create'  => $statuses[SpacePublisher::CREATE] ?? 0,
            'left'    => ($statuses[SpacePublisher::DONE] ?? 0) + ($statuses[SpacePublisher::EXISTS] ?? 0),
            'refused' => $statuses[SpacePublisher::REFUSED] ?? 0,
        ];
    }
}
