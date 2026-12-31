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
 * Tableau plus large que l'écran (320 px, ou 400 % de zoom) : il défile dans son cadre. Sans rien qui
 * prenne le focus à l'intérieur, le clavier ne pouvait pas l'atteindre ; le cadre devient alors un arrêt
 * de tabulation, nommé, que les flèches font défiler (WCAG 2.1.1). Rien ne change quand il ne défile pas.
 */
(function () {
   'use strict';

   var FOCUSABLE = 'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), '
      + 'select:not([disabled]), textarea:not([disabled]), summary, [tabindex="0"]';

   function text(node) {
      return node === null ? '' : node.textContent.replace(/\s+/g, ' ').trim();
   }

   /* Titre le plus proche : légende, titre du bloc, puis titre de la page. */
   function nameOf(box) {
      var card = box.closest('details, .card');
      var names = [
         text(box.querySelector('caption')),
         card === null ? '' : text(card.querySelector('.card-title, summary, h2, h3, h4')),
         text(document.querySelector('h1')),
         document.title
      ];
      return names.find(function (name) { return name !== ''; }) || '';
   }

   function update(box) {
      var ours = box.hasAttribute('data-cga-scroller');
      var scrolls = box.clientWidth > 0 && box.scrollWidth > box.clientWidth + 1;
      if (ours && !scrolls) {
         ['tabindex', 'role', 'aria-label', 'data-cga-scroller'].forEach(function (name) {
            box.removeAttribute(name);
         });
      } else if (!ours && scrolls && !box.hasAttribute('tabindex') && box.querySelector(FOCUSABLE) === null) {
         box.setAttribute('data-cga-scroller', '');
         box.setAttribute('tabindex', '0');
         box.setAttribute('role', 'region');
         box.setAttribute('aria-label', nameOf(box));
      }
   }

   function start() {
      if (typeof ResizeObserver !== 'function') {
         return;
      }
      /* Prévenu aussi quand un bloc replié s'ouvre : son tableau passe alors d'une largeur nulle à la sienne. */
      var observer = new ResizeObserver(function (entries) {
         entries.forEach(function (entry) { update(entry.target); });
      });
      document.querySelectorAll('.page-body .table-responsive').forEach(function (box) { observer.observe(box); });
   }

   if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', start);
   } else {
      start();
   }
}());
