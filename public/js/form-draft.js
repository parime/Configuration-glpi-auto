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

/**
 * Saisie rendue quand GLPI refuse un formulaire (idée reprise de GRC Manager et d'AssetSign). Concerne les seuls formulaires
 * qui portent l'attribut data-cga-keep : à l'envoi, les champs visibles sont gardés dans l'onglet du
 * navigateur (sessionStorage), rien sur le serveur. La page suivante efface toujours cette copie, et ne la
 * remet dans le formulaire que si elle affiche une erreur. Un formulaire qui contient un champ de mot de
 * passe n'est jamais gardé.
 */
(function () {
    'use strict';

    if (window.cgaFormDraftReady) {
        return;
    }
    window.cgaFormDraftReady = true;

    const STORAGE_KEY = 'configurationglpiauto-form-draft';
    const MAX_AGE = 10 * 60 * 1000;
    const IGNORED = ['submit', 'button', 'image', 'reset', 'password', 'fieldset'];
    // Boutons d'un même formulaire qui n'envoient pas la saisie.
    const NOT_KEPT = ['purge', 'delete_step'];

    const isDate = function (field) {
        return field.closest('.flatpickr') !== null;
    };
    const fieldsOf = function (form) {
        return Array.prototype.filter.call(form.elements, function (field) {
            return field.name !== '' && !field.disabled && IGNORED.indexOf(field.type) === -1
                && (field.type !== 'hidden' || isDate(field));
        });
    };
    // Même formulaire d'une page à l'autre : son nom et l'élément auquel il se rapporte (champs cachés id, step...).
    const formKey = function (form) {
        const target = Array.prototype.filter.call(form.elements, function (field) {
            return field.type === 'hidden' && /(^|_)id$|\[id\]$|^(step|parent)$/.test(field.name);
        }).map(function (field) {
            return field.name + '=' + field.value;
        });
        return form.getAttribute('data-cga-keep') + '?' + target.sort().join('&');
    };
    const pageKey = function () {
        return window.location.pathname + '#' + (new URLSearchParams(window.location.search).get('id') || '0');
    };
    const read = function (field) {
        const entry = {name: field.name, type: field.type};
        if (field.type === 'checkbox' || field.type === 'radio') {
            entry.value = field.value;
            entry.checked = field.checked;
        } else if (field.tagName === 'SELECT') {
            entry.options = Array.prototype.map.call(field.selectedOptions, function (option) {
                return [option.value, option.textContent];
            });
        } else if (field.type === 'file') {
            entry.filled = field.files.length > 0;
        } else {
            entry.value = field.value;
        }
        return entry;
    };
    const keep = function (event) {
        const form = event.target;
        const button = event.submitter ? event.submitter.name : '';
        if (NOT_KEPT.indexOf(button) !== -1 || event.defaultPrevented || !(form instanceof HTMLFormElement) || !form.hasAttribute('data-cga-keep')
            || form.querySelector('input[type="password"]') !== null) {
            return;
        }
        try {
            window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                page: pageKey(), form: formKey(form), at: Date.now(), fields: fieldsOf(form).map(read),
            }));
        } catch (ignore) {
            // Stockage refusé ou plein : la page se comporte comme avant.
        }
    };
    const take = function () {
        try {
            const text = window.sessionStorage.getItem(STORAGE_KEY);
            window.sessionStorage.removeItem(STORAGE_KEY);
            const draft = text === null ? null : JSON.parse(text);
            return draft !== null && draft.page === pageKey() && Date.now() - draft.at < MAX_AGE ? draft : null;
        } catch (ignore) {
            return null;
        }
    };

    const writeText = function (field, value) {
        const picker = isDate(field) ? field.closest('.flatpickr')._flatpickr : undefined;
        const editor = window.tinymce && field.id !== '' ? window.tinymce.get(field.id) : null;
        if (picker !== undefined) {
            picker.setDate(value, false);
        } else {
            field.value = value;
        }
        if (editor && editor.initialized) {
            editor.setContent(value);
        } else if (editor) {
            editor.on('init', function () { editor.setContent(value); });
        }
    };
    const writeOptions = function (field, options) {
        options.forEach(function (option) {
            // Liste chargée à la demande : seules ses valeurs déjà choisies existent dans la page.
            if (!Array.prototype.some.call(field.options, function (known) { return known.value === option[0]; })) {
                field.add(new Option(option[1], option[0]));
            }
        });
        Array.prototype.forEach.call(field.options, function (known) {
            known.selected = options.some(function (option) { return option[0] === known.value; });
        });
    };
    /** Champ du formulaire qui correspond à une valeur gardée ; plusieurs champs peuvent porter le même nom. */
    const fieldFor = function (fields, entry, seen) {
        const isBox = entry.type === 'checkbox' || entry.type === 'radio';
        const key = entry.name + (isBox ? '=' + entry.value : '');
        seen[key] = (seen[key] || 0) + 1;
        return fields.filter(function (field) {
            return field.name === entry.name && field.type === entry.type && (!isBox || field.value === entry.value);
        })[seen[key] - 1];
    };
    const write = function (field, entry) {
        const before = JSON.stringify(read(field));
        if (entry.checked !== undefined) {
            field.checked = entry.checked;
        } else if (entry.options !== undefined) {
            writeOptions(field, entry.options);
        } else if (entry.type !== 'file') {
            writeText(field, entry.value);
        }
        return before !== JSON.stringify(read(field));
    };
    const notifyChange = function (field) {
        // select2 et les blocs affichés selon un choix suivent la valeur reprise.
        if (typeof window.jQuery === 'function' && field.tagName === 'SELECT') {
            window.jQuery(field).trigger('change');
        } else {
            field.dispatchEvent(new Event('change', {bubbles: true}));
        }
    };
    /** Remet la saisie ; un champ ajouté par un autre choix (liste qui dépend du type) est repris à son arrivée. */
    const restore = function (form, entries) {
        const seen = {};
        const fields = fieldsOf(form);
        const missing = [];
        const changed = [];
        entries.forEach(function (entry) {
            const field = fieldFor(fields, entry, seen);
            if (field === undefined) {
                missing.push(entry);
            } else if ((!field.readOnly || isDate(field)) && write(field, entry)) {
                changed.push(field);
            }
        });
        changed.forEach(notifyChange);
        return missing;
    };
    const watchLateFields = function (form, missing) {
        const observer = new MutationObserver(function () {
            const fields = fieldsOf(form);
            missing = missing.filter(function (entry) {
                const field = fieldFor(fields, entry, {});
                if (field !== undefined && write(field, entry)) {
                    notifyChange(field);
                }
                return field === undefined;
            });
            if (missing.length === 0) {
                observer.disconnect();
            }
        });
        observer.observe(form, {subtree: true, childList: true});
        window.setTimeout(function () { observer.disconnect(); }, 5000);
    };

    const explain = function (form, texts, hasFiles) {
        const box = document.createElement('div');
        box.className = 'alert alert-danger d-block w-100';
        box.setAttribute('role', 'group');
        box.setAttribute('tabindex', '-1');
        box.setAttribute('data-cga-refusal', '');
        const advice = [() => window.__('Votre saisie est conservée : corrigez-la, puis envoyez de nouveau.', 'configurationglpiauto')];
        if (hasFiles) {
            advice.push(() => window.__('Choisissez de nouveau les fichiers : le navigateur ne les garde pas.', 'configurationglpiauto'));
        }
        const addLine = function (text) {
            const line = document.createElement('div');
            line.textContent = text;
            box.appendChild(line);
            return line;
        };
        texts.forEach(addLine);
        const lines = advice.map(function () { return addLine(''); });
        const translate = function () {
            lines.forEach(function (line, index) { line.textContent = advice[index](); });
        };
        translate();
        // GLPI charge les traductions après la page.
        window.jQuery(document).on('ajaxSuccess', function (event, request, settings) {
            if (/\/locale\.php\?.*domain=configurationglpiauto\b/.test(settings.url)) {
                translate();
            }
        });
        box.setAttribute('aria-label', texts[0]);
        form.insertAdjacentElement('beforebegin', box);
        if (form.getClientRects().length > 0) {
            box.focus();
        }
    };
    const start = function () {
        const draft = take();
        document.addEventListener('submit', keep);
        const toasts = Array.prototype.slice.call(document.querySelectorAll('#messages_after_redirect .toast'));
        const refusals = toasts.filter(function (toast) { return toast.querySelector('.bg-danger') !== null; });
        // Une information à côté de l'erreur : une partie est enregistrée, la page montre l'état réel.
        const saved = toasts.some(function (toast) { return toast.querySelector('.bg-info') !== null; });
        if (draft === null || refusals.length === 0 || saved) {
            return;
        }
        const texts = refusals.map(function (toast) { return toast.querySelector('.toast-body').innerText.trim(); });
        const recover = function () {
            const forms = document.querySelectorAll('form[data-cga-keep]');
            const form = Array.prototype.find.call(forms, function (candidate) {
                return formKey(candidate) === draft.form && candidate.querySelector('input[type="password"]') === null;
            });
            if (form === undefined) {
                return false;
            }
            // Un bloc replié s'ouvre sur la saisie rendue.
            for (let block = form.closest('details'); block !== null; block = block.parentElement.closest('details')) {
                block.open = true;
            }
            const missing = restore(form, draft.fields);
            if (missing.length > 0) {
                watchLateFields(form, missing);
            }
            explain(form, texts, draft.fields.some(function (entry) { return entry.filled === true; }));
            return true;
        };
        // Le contenu des onglets arrive après la page.
        if (!recover()) {
            const observer = new MutationObserver(function () {
                if (recover()) {
                    observer.disconnect();
                }
            });
            observer.observe(document.body, {subtree: true, childList: true});
            window.setTimeout(function () { observer.disconnect(); }, 15000);
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
