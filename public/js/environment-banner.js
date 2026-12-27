/*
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

/*
 * Issue #581 : bandeau de l'environnement (recette, préproduction...). Chargé seulement hors
 * production (voir src/InstanceEnvironment.php) ; lit la balise meta posée par le plugin et écrit
 * le bandeau en haut de la page, en texte seul (textContent, jamais de HTML), et préfixe le titre
 * de l'onglet du navigateur avec le nom de l'environnement.
 */
(function () {
    'use strict';

    var KNOWN = ['staging', 'testing', 'development', 'custom'];

    function show() {
        var meta = document.querySelector('meta[name="cga-instance-environment"]');
        if (!meta || document.getElementById('cga-environment-banner')) {
            return;
        }
        var environment = meta.getAttribute('data-environment') || 'custom';
        if (KNOWN.indexOf(environment) === -1) {
            environment = 'custom';
        }
        var label = meta.getAttribute('data-label') || '';
        var text = meta.getAttribute('content') || '';

        var banner = document.createElement('div');
        banner.id = 'cga-environment-banner';
        banner.className = 'cga-env-banner cga-env-banner--' + environment;
        banner.setAttribute('role', 'note');
        banner.setAttribute('aria-label', label);

        var icon = document.createElement('i');
        icon.className = 'ti ti-alert-triangle cga-env-banner__icon';
        icon.setAttribute('aria-hidden', 'true');
        banner.appendChild(icon);

        var name = document.createElement('strong');
        name.className = 'cga-env-banner__name';
        name.textContent = label;
        banner.appendChild(name);

        if (text !== '') {
            var message = document.createElement('span');
            message.className = 'cga-env-banner__text';
            message.textContent = text;
            banner.appendChild(message);
        }

        var target = document.querySelector('.page-wrapper') || document.body;
        target.insertBefore(banner, target.firstChild);

        var prefix = '[' + label + '] ';
        if (label !== '' && document.title.indexOf(prefix) !== 0) {
            document.title = prefix + document.title;
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', show);
    } else {
        show();
    }
}());
