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

/**
 * Formule d'appel commune aux gabarits de suivi (`FollowupLibraryBuilder`) et de solution
 * (`SolutionLibraryBuilder`), autrefois recopiée dans chacun (#529).
 *
 * Préfixe Twig (`Glpi\ContentTemplates\TemplateManager` de GLPI, en bac à sable, disponible sur
 * `ITILFollowupTemplate`/`SolutionTemplate`/`TaskTemplate` depuis 10.0 : voir
 * `AbstractITILChildTemplate::getRenderedContent()`) qui donne un vrai « Bonjour <nom>, » quand le
 * ticket, le changement ou le problème a au moins un demandeur, et « Bonjour, » sinon. `itemtype`
 * choisit la bonne racine : ces gabarits sont partagés entre Ticket, Change et Problem, qui
 * exposent leurs données sous une racine différente (`ticket`/`change`/`problem`). `.fullname`
 * (`User::getFriendlyName()`) plutôt que `.firstname` : retombe sur l'identifiant quand prénom et
 * nom ne sont pas renseignés (le compte `glpi` d'origine n'a ni l'un ni l'autre).
 *
 * Seul le mot d'accueil change d'une langue à l'autre : le reste est de la syntaxe Twig. Les
 * traductions du contenu sont des lignes `DropdownTranslation` sur le champ `content`, lues par
 * `AbstractITILChildTemplate::getRenderedContent()` avant le rendu Twig.
 */
final class TemplateGreeting
{
    private const REQUESTERS = "{% set requesters = itemtype == 'Change' ? change.requesters.users : (itemtype == 'Problem' ? problem.requesters.users : ticket.requesters.users) %}{% if requesters|length > 0 %}";

    public const FR = self::REQUESTERS . 'Bonjour {{ requesters|first.fullname }},{% else %}Bonjour,{% endif %}';

    public const EN = self::REQUESTERS . 'Hello {{ requesters|first.fullname }},{% else %}Hello,{% endif %}';

    public const DE = self::REQUESTERS . 'Hallo {{ requesters|first.fullname }},{% else %}Hallo,{% endif %}';

    public const IT = self::REQUESTERS . 'Buongiorno {{ requesters|first.fullname }},{% else %}Buongiorno,{% endif %}';

    public const ES = self::REQUESTERS . 'Hola {{ requesters|first.fullname }},{% else %}Hola,{% endif %}';

    public const PT = self::REQUESTERS . 'Olá {{ requesters|first.fullname }},{% else %}Olá,{% endif %}';
}
