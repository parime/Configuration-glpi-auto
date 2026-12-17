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

use GlpiPlugin\Configurationglpiauto\Data\NotificationBrandingCatalog;
use Notification;
use Notification_NotificationTemplate;
use NotificationTemplate;
use NotificationTemplateTranslation;

/**
 * Replaces GLPI's single shared "Tickets" notification template
 * (`glpi_notifications_notificationtemplates` - confirmed in a fresh install: every ticket event
 * points at the same template id, so they're all stuck with identical, plain-text-looking HTML)
 * with one dedicated, branded template per event: using the admin's own primary color
 * (`BrandingBuilder`) and root-entity logo, real GLPI notification tags confirmed one by one
 * against `NotificationTargetCommonITILObject`/`NotificationTargetTicket` source (never guessed):
 * every `##xxx##` tag below was grep'd out of GLPI 11 core before being used here.
 *
 * Covers all 23 events exposed by `NotificationTargetTicket::getEvents()` (14 ticket-specific:
 * new/update/solved/rejectsolution/validation/validation_answer/validation_reminder/closed/delete/
 * alertnotclosed/recall/recall_ola/satisfaction/replysatisfaction: 9 shared with every ITILObject
 * via `NotificationTargetCommonITILObject::getEvents()`: requester_user/requester_group/
 * observer_user/observer_group/assign_user/assign_group/assign_supplier/add_task/update_task/
 * delete_task/add_followup/update_followup/delete_followup/user_mention/add_document: not every
 * one of those ~28 has a natural "branded card" shape (recall/recall_ola/satisfaction/
 * replysatisfaction/rejectsolution/validation_reminder/pendingreason_* are cron/survey/reminder
 * events whose native plain-text content is already adequate and whose exact tag set wasn't
 * cross-checked here): TEMPLATES below deliberately covers the 23 events with a clear "new
 * information to review" shape: the ones a recipient actually reads and acts on.
 *
 * Layout directly modeled on a real production HTML notification set handed over for audit (dark
 * header, colored accent bar, colored CTA button, "-- via GLPI" style footer): same "generalize a
 * real pattern, drop the org-specific branding" approach already used for `RuleRightBuilder`/
 * `SlaBuilder`. The reference export's exact colors/company name are never reused, only the
 * structure; the admin's own computed color/logo (already collected in step 9) replace them.
 *
 * Links (`##ticket.url##`/`##ticket.urlvalidation##`) are GLPI's own native tags, resolved by
 * `NotificationTarget::formatURL()` from `$CFG_GLPI['url_base']` (Configuration générale > URL de
 * l'application): nothing built or guessed here, this class never touches that config value
 * directly, it just never hand-builds a URL either.
 *
 * One `NotificationTemplateTranslation` row per language (`LABELS` below) rather than a single
 * `language=''` one: a real bug caught in review: GLPI resolves content by the *recipient's own*
 * language (`NotificationTemplate::getByLanguage()`, confirmed in source:
 * `WHERE language IN ($recipient_language, '')`), so a single French-only row would have shown
 * French labels to every recipient regardless of their GLPI language, undermining the 6-language UI
 * translation work shipped just before this. `''` (empty language) doubles as both the universal
 * fallback *and* the French-specific row: matches the SQL `IN` clause, one less row to maintain,
 * same reasoning already used for this plugin's own `fr_FR` locale file (no separate row needed
 * when the fallback content IS the French content).
 *
 * Idempotent via an HTML comment marker rather than the usual "row already exists, skip" pattern:
 * this *modifies* native GLPI rows (or its own, on a second run) rather than creating new ones, so
 * "already has our marker" is the only safe re-run signal: an admin's own hand-edit after the fact
 * (no marker anymore, since they'd naturally replace the whole content) is respected, matching the
 * project's "point of entry, not final" convention rather than clobbering it silently. Checked only
 * on the `''` row: all languages are always written together in the same run, so that row's state
 * is representative of the whole set.
 */
class NotificationBrandingBuilder
{
    private const MARKER = '<!-- configurationglpiauto:notification-branding -->';

    /**
     * grcmanager #380 : couleur de la charte publiée dans la configuration de GLPI, pour que les
     * autres plugins habillent leurs propres notifications de la même couleur sans dépendre de ce
     * code. Contrat stable, sur le modèle de SecurityCategories : contexte
     * `plugin:configurationglpiauto`, clé `notification_branding_color`, valeur `#rrggbb` en
     * minuscules. Écrite quand la charte est appliquée, retirée à la désinstallation.
     */
    public const CONTEXT = StaffMovement::CONTEXT;
    public const COLOR_KEY = 'notification_branding_color';

    public static function recordColor(string $color): void
    {
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1) {
            \Config::setConfigurationValues(self::CONTEXT, [self::COLOR_KEY => strtolower($color)]);
        }
    }

    /**
     * Mise à jour : une charte déjà appliquée par une version antérieure publie sa couleur, sans
     * remplacer une couleur déjà publiée.
     */
    public static function recordExisting(): void
    {
        $published = \Config::getConfigurationValues(self::CONTEXT, [self::COLOR_KEY]);
        if (!empty($published[self::COLOR_KEY])) {
            return;
        }
        $config = Config::getConfig();
        if (!empty($config->fields['notification_branding_enabled'])) {
            self::recordColor((string) ($config->fields['branding_primary_color'] ?? ''));
        }
    }

    public static function uninstall(): void
    {
        \Config::deleteConfigurationValues(self::CONTEXT, [self::COLOR_KEY]);
    }

    /**
     * Modèles par événement et libellés par langue : données seules, dans
     * `Data\NotificationBrandingCatalog` (#529).
     */
    private const TEMPLATES = NotificationBrandingCatalog::TEMPLATES;

    private const LABELS = NotificationBrandingCatalog::LABELS;

    public function apply(Config $config, string $color, ?string $logoDataUri): int
    {
        if (empty($config->fields['notification_branding_enabled'])) {
            return 0;
        }
        // Publiée même si les modèles portent déjà le repère (charte appliquée une fois, puis
        // couleur changée) : les autres plugins suivent la couleur choisie dans l'assistant.
        self::recordColor($color);

        $count = 0;
        foreach (self::TEMPLATES as $definition) {
            if ($this->applyOne($definition, $color, $logoDataUri)) {
                $count++;
            }
        }

        return $count;
    }

    private function applyOne(array $definition, string $color, ?string $logoDataUri): bool
    {
        $templateId = $this->getOrCreateTemplate($definition, $color, $logoDataUri);
        if ($templateId === null) {
            // Marker already present on the '' row: an earlier run (or, once edited, an admin) owns
            // this content now: don't overwrite it again.
            return false;
        }

        $this->assignToEvent($definition['event'], $templateId);

        return true;
    }

    private function getOrCreateTemplate(array $definition, string $color, ?string $logoDataUri): ?int
    {
        $template = new NotificationTemplate();
        $isNewTemplate = !Lookup::loadFirst($template, ['name' => $definition['name'], 'itemtype' => 'Ticket']);

        if (!$isNewTemplate) {
            $templateId = (int) $template->getID();

            $marker = new NotificationTemplateTranslation();
            if (Lookup::loadFirst($marker, ['notificationtemplates_id' => $templateId, 'language' => ''])) {
                $existing = (string) ($marker->fields['content_html'] ?? '');
                if (str_contains($existing, self::MARKER)) {
                    return null;
                }
            }
        } else {
            $templateId = (int) $template->add([
                'name' => $definition['name'],
                'itemtype' => 'Ticket',
                'comment' => 'Créé par Configuration GLPI Auto : habillage HTML personnalisé.',
            ]);
        }

        foreach (self::LABELS as $language => $labels) {
            $html = $this->buildHtml($definition, $labels, $color, $logoDataUri);
            $subject = '##ticket.title##';

            $translation = new NotificationTemplateTranslation();
            if (Lookup::loadFirst($translation, ['notificationtemplates_id' => $templateId, 'language' => $language])) {
                $translation->update(['id' => $translation->getID(), 'content_html' => $html, 'subject' => $subject]);
            } else {
                $translation->add([
                    'notificationtemplates_id' => $templateId,
                    'language' => $language,
                    'subject' => $subject,
                    'content_html' => $html,
                    'content_text' => '',
                ]);
            }
        }

        return $templateId;
    }

    /**
     * Re-points the existing `mailing` join row for this event from GLPI's shared default template
     * to our dedicated one: the row already exists natively for every core Ticket event, so this
     * is always an update, never an insert (confirmed via `DESCRIBE`: one row per event+mode).
     */
    private function assignToEvent(string $event, int $templateId): void
    {
        $notification = new Notification();
        if (!Lookup::loadFirst($notification, ['itemtype' => 'Ticket', 'event' => $event])) {
            return;
        }
        $notificationId = (int) $notification->getID();

        $join = new Notification_NotificationTemplate();
        if (Lookup::loadFirst($join, ['notifications_id' => $notificationId, 'mode' => 'mailing'])) {
            $join->update(['id' => $join->getID(), 'notificationtemplates_id' => $templateId]);
        } else {
            $join->add([
                'notifications_id' => $notificationId,
                'mode' => 'mailing',
                'notificationtemplates_id' => $templateId,
            ]);
        }
    }

    private function buildHtml(array $definition, array $labels, string $color, ?string $logoDataUri): string
    {
        [$r, $g, $b] = $this->hexToRgb($color);

        return PluginTemplate::render('notifications/branding.html.twig', [
            'color'       => $color,
            'cta_fg'      => (0.299 * $r + 0.587 * $g + 0.114 * $b) > 149 ? '#1e293b' : '#ffffff',
            'logo'        => $logoDataUri,
            'meta_label'  => $labels[$definition['meta_label']],
            'meta_tag'    => $definition['meta_tag'],
            'rows'        => array_map(
                static fn (array $row): array => ['label' => $labels[$row[0]], 'tag' => $row[1]],
                $definition['rows']
            ),
            'highlight'   => $definition['highlight_label'] === null ? null : [
                'label' => $labels[$definition['highlight_label']],
                'tag'   => $definition['highlight_tag'],
            ],
            'cta_tag'     => $definition['cta_tag'],
            'cta_label'   => $labels[$definition['cta_label']],
            'access_glpi' => $labels['access_glpi'],
        ]);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function hexToRgb(string $color): array
    {
        $hex = ltrim($color, '#');

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
