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
 * Issue #348 : onglet « Ma journée ». Fait avancer le temps restant avant chaque échéance (même calcul que
 * src/Workday/RemainingTime.php), sans rien demander au serveur : la page ne prolonge donc pas la session.
 * Le lecteur d'écran n'entend que les changements d'état, jamais chaque minute.
 *
 * Le script est relu à chaque ouverture de l'onglet : une seule minuterie est lancée.
 */
(function () {
   'use strict';

   var PERIOD = 15000;

   function format(text, values) {
      return values.reduce(function (result, value, index) {
         return result.replace('%' + (index + 1) + '$d', value);
      }, text);
   }

   function describe(seconds, labels) {
      var minutes = Math.floor(Math.abs(seconds) / 60);
      var duration = labels.underminute;
      if (minutes >= 1440) {
         duration = format(labels.days, [Math.floor(minutes / 1440), Math.floor((minutes % 1440) / 60)]);
      } else if (minutes >= 60) {
         duration = format(labels.hours, [Math.floor(minutes / 60), minutes % 60]);
      } else if (minutes >= 1) {
         duration = format(labels.minutes, [minutes]);
      }
      return (seconds < 0 ? labels.late : labels.left).replace('%s', duration);
   }

   function stateOf(seconds, alert) {
      if (seconds < 0) {
         return 'overdue';
      }
      return seconds <= alert ? 'near' : 'later';
   }

   function announce(root, text) {
      var status = root.querySelector('[data-cga-workday-status]');
      if (status) {
         status.textContent = text;
      }
   }

   function update() {
      var root = document.getElementById('cga-workday');
      if (!root) {
         return;
      }
      // Heure du serveur : l'horloge du poste peut être décalée.
      if (!root.dataset.offset) {
         root.dataset.offset = String(Number(root.dataset.now) - Math.floor(Date.now() / 1000));
      }
      var now = Math.floor(Date.now() / 1000) + Number(root.dataset.offset);
      var labels = JSON.parse(root.dataset.labels);
      var changes = [];
      root.querySelectorAll('[data-cga-due]').forEach(function (row) {
         var seconds = Number(row.dataset.cgaDue) - now;
         var state = stateOf(seconds, Number(root.dataset.alert));
         var remaining = describe(seconds, labels);
         var target = row.querySelector('[data-cga-remaining]');
         if (target.textContent !== remaining) {
            target.textContent = remaining;
         }
         if (row.dataset.state !== state) {
            row.dataset.state = state;
            row.querySelectorAll('[data-cga-state]').forEach(function (badge) {
               badge.hidden = badge.dataset.cgaState !== state;
               if (!badge.hidden) {
                  changes.push(row.dataset.ticket + ' : ' + badge.textContent.trim() + '. ' + remaining);
               }
            });
         }
      });
      if (changes.length > 0) {
         announce(root, changes.join(' ; '));
      }
   }

   function onClick(event) {
      var button = event.target instanceof Element ? event.target.closest('[data-cga-workday-refresh]') : null;
      if (!button || typeof window.reloadTab !== 'function') {
         return;
      }
      button.disabled = true;
      window.cgaWorkday.refreshing = true;
      // Fonction de GLPI : recharge le contenu du seul onglet ouvert.
      window.reloadTab('');
   }

   if (!window.cgaWorkday) {
      window.cgaWorkday = {update: update, refreshing: false};
      window.setInterval(update, PERIOD);
      document.addEventListener('click', onClick);
      document.addEventListener('visibilitychange', update);
   }
   window.cgaWorkday.update();

   if (window.cgaWorkday.refreshing) {
      window.cgaWorkday.refreshing = false;
      var root = document.getElementById('cga-workday');
      var button = root ? root.querySelector('[data-cga-workday-refresh]') : null;
      if (button) {
         button.focus();
         announce(root, root.querySelector('[data-cga-workday-status]').dataset.refreshed);
      }
   }
})();
