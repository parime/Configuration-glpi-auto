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

namespace GlpiPlugin\Configurationglpiauto\LoginProtection;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\FrontUrl;
use User;

/**
 * Issue #579 : onglet « Essais de connexion » de la fiche d'un utilisateur, réservé aux
 * administrateurs (droit de modifier la configuration de GLPI et ce plugin) : échecs récents, blocage en cours et
 * déblocage manuel.
 */
class UserTab extends \CommonGLPI
{
    public static function getTypeName($nb = 0): string
    {
        return __('Essais de connexion', 'configurationglpiauto');
    }

    public function getTabNameForItem(\CommonGLPI $item, $withtemplate = 0)
    {
        return $item instanceof User && !$item->isNewItem() && LoginProtection::canManage()
            ? self::createTabEntry(self::getTypeName(), 0, null, 'ti ti-lock-access')
            : '';
    }

    public static function displayTabContentForItem(\CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans appeler getTabNameForItem().
        if (!$item instanceof User || !LoginProtection::canManage()) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@configurationglpiauto/login_protection_user.html.twig', self::view((string) $item->fields['name']));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function view(string $login): array
    {
        $settings = LoginProtection::settings();
        $state = LoginProtection::state($login);
        $enabled = $settings['login_protection_enabled'] === 1;
        $excluded = LoginProtection::isExcluded($login, $settings);

        return [
            'login'       => $login,
            'enabled'     => $enabled,
            'excluded'    => $excluded,
            'logged'      => FailureLog::isLogged(),
            'failures'    => $state['failures'],
            'threshold'   => $settings['login_protection_threshold'],
            'window'      => $settings['login_protection_window'],
            'until'       => $enabled && !$excluded && $state['until'] !== null ? (string) \Html::convDateTime(date('Y-m-d H:i:s', $state['until'])) : null,
            'action'      => FrontUrl::get('loginprotection.php'),
            'settings_url' => ConfigSettings::url(ConfigSettings::TAB_LOGIN),
        ];
    }
}
