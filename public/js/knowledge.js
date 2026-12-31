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
 * Issue #349 : carte de la base de connaissances (replier, chercher, carte ou liste) et formulaire d'une
 * étape de parcours guidé. Tout se passe dans le navigateur, sans rien demander au serveur.
 *
 * Le script est relu à chaque ouverture de l'onglet : les écouteurs ne sont posés qu'une fois, sur le
 * document. Le choix carte / liste est gardé dans le navigateur.
 */
(function () {
   'use strict';

   var STORAGE = 'configurationglpiauto.knowledge.view';

   function closest(event, selector) {
      return event.target instanceof Element ? event.target.closest(selector) : null;
   }

   function plain(text) {
      return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
   }

   function childrenOf(button) {
      return document.getElementById(button.getAttribute('aria-controls'));
   }

   function setOpen(button, open) {
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
      childrenOf(button).hidden = !open;
   }

   function setView(root, view) {
      root.dataset.view = view;
      root.querySelectorAll('[data-cga-view]').forEach(function (button) {
         var active = button.dataset.cgaView === view;
         button.classList.toggle('active', active);
         button.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
   }

   // Texte recherché dans un nœud ou plus bas : ce nœud reste affiché, sa branche s'ouvre si besoin.
   function filter(item, words, inherited, found) {
      var name = plain(item.dataset.cgaName);
      var match = words.every(function (word) { return name.indexOf(word) !== -1; });
      var button = item.querySelector(':scope > .cga-tree-node > [data-cga-toggle]');
      var below = false;
      if (button) {
         childrenOf(button).querySelectorAll(':scope > [data-cga-node]').forEach(function (child) {
            below = filter(child, words, inherited || match, found) || below;
         });
         setOpen(button, below);
      }
      if (match) {
         // Un article rangé à deux endroits ne compte qu'une fois.
         var link = item.querySelector(':scope > .cga-tree-node > .cga-tree-link');
         found.add(link ? link.getAttribute('href') : item);
      }
      item.classList.toggle('cga-tree-match', match);
      item.hidden = !(match || below || inherited);
      return match || below;
   }

   function search(root, text) {
      var words = plain(text).split(/\s+/).filter(Boolean);
      var status = root.querySelector('[data-cga-status]');
      var found = new Set();
      root.querySelectorAll('.cga-tree-first > [data-cga-node]').forEach(function (item) {
         if (words.length > 0) {
            filter(item, words, false, found);
         }
      });
      if (words.length === 0) {
         root.querySelectorAll('[data-cga-node]').forEach(function (item) {
            item.hidden = false;
            item.classList.remove('cga-tree-match');
         });
         root.querySelectorAll('[data-cga-toggle]').forEach(function (button) { setOpen(button, false); });
      }
      status.textContent = words.length > 0 ? status.dataset.found.replace('%d', found.size) : '';
      root.querySelector('[data-cga-empty]').hidden = words.length === 0 || found.size > 0;
   }

   function onClick(event) {
      var root = closest(event, '.cga-knowledge-map');
      var toggle = closest(event, '[data-cga-toggle]');
      var expand = closest(event, '[data-cga-expand]');
      var view = closest(event, 'button[data-cga-view]');
      var confirmed = closest(event, '[data-cga-confirm]');
      if (confirmed && !window.confirm(confirmed.dataset.cgaConfirm)) {
         event.preventDefault();
      }
      if (!root) {
         return;
      }
      if (toggle) {
         setOpen(toggle, toggle.getAttribute('aria-expanded') !== 'true');
         if (toggle.getAttribute('aria-expanded') === 'true') {
            childrenOf(toggle).scrollIntoView({block: 'nearest', inline: 'nearest'});
         }
      } else if (expand) {
         root.querySelectorAll('[data-cga-toggle]').forEach(function (button) {
            setOpen(button, expand.dataset.cgaExpand === '1');
         });
      } else if (view) {
         setView(root, view.dataset.cgaView);
         try {
            window.localStorage.setItem(STORAGE, view.dataset.cgaView);
         } catch (e) {
            // Stockage du navigateur indisponible : le choix ne vaut que pour cette page.
         }
      }
   }

   function showKind(form) {
      var kind = form.querySelector('[data-cga-kind]:checked');
      if (!kind) {
         return;
      }
      form.querySelectorAll('[data-cga-kind-for]').forEach(function (block) {
         block.hidden = block.dataset.cgaKindFor.split(' ').indexOf(kind.value) === -1;
      });
   }

   if (!window.cgaKnowledge) {
      window.cgaKnowledge = {timer: null};
      document.addEventListener('click', onClick);
      document.addEventListener('input', function (event) {
         var field = closest(event, '[data-cga-search]');
         if (field) {
            window.clearTimeout(window.cgaKnowledge.timer);
            window.cgaKnowledge.timer = window.setTimeout(function () {
               search(field.closest('.cga-knowledge-map'), field.value);
            }, 200);
         }
      });
      document.addEventListener('change', function (event) {
         var kind = closest(event, '[data-cga-kind]');
         if (kind) {
            showKind(kind.form);
         }
      });
   }

   var root = document.getElementById('cga-knowledge-map');
   try {
      if (root && window.localStorage.getItem(STORAGE) === 'list') {
         setView(root, 'list');
      }
   } catch (e) {
      // Stockage du navigateur indisponible : la carte s'affiche.
   }
})();
