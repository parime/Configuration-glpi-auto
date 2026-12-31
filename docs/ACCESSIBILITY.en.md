[🇫🇷 Français](ACCESSIBILITY.md) | [🇬🇧 English](ACCESSIBILITY.en.md)

# Accessibility: findings of the first manual audit

Issue #444. Reference: WCAG 2.2, levels A and AA. **This is not a conformance audit**: it does not allow anyone
to say that the plugin conforms.

## Method

- GLPI 11.0.13, French interface, light (`auror`) and dark (`midnight`) palettes; fixed screens checked again on
  GLPI 12.0.2.
- axe-core 4.10 in Chromium (Playwright) on the `front/` screens, the tabs of the plugin page, the wizard steps,
  the import previews, the map and guided paths, "My day" and the profile tab.
- Also: keyboard walk, focus visibility, fields linked to their help and errors, 640 px width (equivalent to a
  200% zoom).

## Findings

| Screen | WCAG 2.2 criterion | Finding | Status |
|---|---|---|---|
| Wizard | 1.3.1, 4.1.2 | Fields without a name (calendar, SLA/OLA delays, addresses, SMTP, colors, logos, LDAP rights) | Fixed |
| Wizard | 1.4.1 | Links inside text told apart by color only | Fixed |
| Wizard | 2.4.3, 4.1.3 | Focus lost on the first and last step; step change not announced | Fixed |
| Wizard | 3.3.1 | Rejected value on a hidden step: "Finish" did nothing, with no message | Fixed |
| Imports, settings | 1.3.1, 3.3.2 | Help texts not linked to their field; entity and group lists without a named group | Fixed |
| Imports | 3.3.1 | Rejected file or entity messages not linked to the field | Fixed |
| Imports, spaces, address plan, history | 1.4.3 | Green buttons at 2.6:1 | Fixed |
| "My day" (dark palette) | 1.4.3 | Secondary text at 1.3:1 | Fixed |
| Audit | 2.5.8 | List links less than 24 px high | Fixed |
| Knowledge map | 2.4.7 | Pressed "Map" or "List" button without a visible focus outline | Fixed |
| Guided path editor | 1.3.1 | Open step shown by its border only | Fixed |
| Blueprint | 1.4.10 | Buttons overflowing at 200% zoom | Fixed |

## Next pass: 320 px, tooltips and names

Same tools, GLPI 11.0.13 in French.

| Screen | WCAG 2.2 criterion | Finding | Status |
|---|---|---|---|
| Button rows, labels, fields, wizard | 1.4.10 | Horizontal scrolling at 320 px | Fixed |
| Deployment, wizard, audit, history, spaces | 1.4.13, 2.1.1 | Text readable on hover only | Fixed |
| Entity, group, category and article lists | 4.1.2 | Unnamed information button | Removed |
| Challenges and badges | 4.1.2 | Unnamed multiple list | Fixed |
| Imports, audit, address plan | 4.1.3 | Results and alerts without a role | Fixed |
| Tables that scroll at 320 px (audit, backups...) | 2.1.1 | Could not be scrolled with the keyboard | Fixed: the frame takes focus when it scrolls |

Left at 320 px: the two dates in GLPI's form footer overflow by 4 px on a profile template.

## Coming from GLPI (not worked around)

| GLPI element | Criterion | Finding |
|---|---|---|
| Dropdown lists | 4.1.2 | Unlabeled search field of a multiple list; the visible label is not linked to the list (the plugin names the surrounding group) |
| Profile rights matrix | 1.3.1, 4.1.2 | Unlabeled checkboxes, empty column header |
| Item header, user menu, breadcrumb | 1.4.3, 2.5.8 | 4.1:1 contrast, small targets |
| Search lists (profiles, history, fuel types) | 1.3.1, 2.1.1 | Empty column header, tooltips on elements that cannot be focused |
| All pages | 1.3.1, 2.1.4 | No level 1 heading, duplicate access keys |

## Not checked

- No real screen reader (NVDA, JAWS, VoiceOver).
- Neither Firefox nor Safari, no forced colors mode, no text spacing override (1.4.12).
- The other GLPI palettes, the self-service interface, the emails sent by the plugin.
- Screens that need an external service (live import from Jira or a help desk).

## Automated check

`tests/Unit/TemplateAccessibilityTest.php` rejects, in the templates, a field without a label, an icon-only
button or link without a name and an image without `alt`. `tests/Unit/ScreenContrastTest.php` watches the color
classes. They do not replace the audit.
