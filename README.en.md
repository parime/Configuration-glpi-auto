# Configuration GLPI Auto

[![License: GPLv3](https://img.shields.io/badge/license-GPLv3-blue)](LICENSE) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)](composer.json) [![GLPI 11 | 12](https://img.shields.io/badge/GLPI-11%20%7C%2012-green)](setup.php) [![CI](https://img.shields.io/github/actions/workflow/status/parime/Configuration-glpi-auto/continuous-integration.yml?branch=main&label=CI)](https://github.com/parime/Configuration-glpi-auto/actions/workflows/continuous-integration.yml) [![Version](https://img.shields.io/github/v/release/parime/Configuration-glpi-auto?label=version)](https://github.com/parime/Configuration-glpi-auto/releases/latest) [![Downloads](https://img.shields.io/github/downloads/parime/Configuration-glpi-auto/total?label=downloads)](https://github.com/parime/Configuration-glpi-auto/releases) [![PHPStan level 6](https://img.shields.io/badge/PHPStan-level%206-brightgreen)](phpstan.neon) [![Quality Gate](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Coverage](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=coverage)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Security](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Reliability](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Maintainability](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=sqale_rating)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parime/Configuration-glpi-auto/badge)](https://scorecard.dev/viewer/?uri=github.com/parime/Configuration-glpi-auto)

[🇫🇷 Français](README.md) | 🇬🇧 **English**

<p align="center"><strong>Turn a blank GLPI into a ready-to-use service platform with a guided wizard, then keep it secure with continuous configuration auditing.</strong></p>

**Who is it for?** The administrator installing GLPI for the first time, the team that must roll out the same configuration to several sites or customers (MSP), and the one that wants to check that an existing instance stays properly set up.

A fresh GLPI install is a blank page: no entities, no calendar, no SLAs, no ticket categories, no templates. Configuring all of that correctly by hand, while following ITIL best practices and ISO 27001 requirements, typically takes a newcomer administrator several days, with the risk of missing something important (SLA escalation, document classification, per-site rights...). This plugin condenses that work into a guided 20-step wizard: you answer questions about your organization, the wizard builds the matching configuration, and nothing is created in GLPI until you confirm the final summary.

> See [CHANGELOG.md](CHANGELOG.md) for the release history (the "Latest Release" badge above
> shows the most recent one) and [ROADMAP.md](ROADMAP.md) for what's planned.

📖 **[See the full tutorial](docs/TUTORIAL.md)**: all 20 wizard steps, one screenshot per step
(available in French and English).

## Where to start?

Pick your role: each guide is a few steps, with the exact menus ([all guides](docs/ROLES.en.md)).

| You are... | You want to... | Guide |
|---|---|---|
| GLPI administrator | Install the plugin and run the wizard (first configuration in 10 steps) | [GLPI administrator](docs/ROLES.en.md#glpi-administrator) |
| Asset manager | Statuses, locations, asset types, dictionaries, fleet checks | [Asset manager](docs/ROLES.en.md#asset-manager) |
| Helpdesk manager | Form catalog, SLAs, receiving tickets by email | [Helpdesk manager](docs/ROLES.en.md#helpdesk-manager) |
| Configuration auditor | Check the instance and follow up on gaps | [Configuration auditor](docs/ROLES.en.md#configuration-auditor) |

## Table of contents

- [Where to start?](#where-to-start)
- [What sets it apart](#what-sets-it-apart)
- [Screenshots](#screenshots)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Plugin data backup](#plugin-data-backup)
- [Documentation](#documentation)
- [Contributing](#contributing)
- [License](#license)

## What sets it apart

- **Nothing is created until the end**: the 20 steps only build up a configuration in memory, with a live-updating preview (see screenshot below); you can go back, change anything, start over, without ever touching GLPI before confirming the final summary.
- **An express mode for the impatient**: a single click at step 1 applies the chosen profile's recommended settings directly, without going through the following 19 steps one by one: for a simple installation, an operational GLPI instance in a few seconds.
- **Built for multi-site and MSP from the start**: the same entity tree, the same SLAs and the same visual customization can be differentiated per site or per client, without juggling several separate GLPI installations.
- **ISO 27001 compliance built in**: knowledge base document topics and criticality levels are offered right in the wizard, not bolted on afterwards by digging through GLPI's documentation.
- **An instance that stays clean after installation**: the configuration audit scores the instance's hardening as a percentage, compares two audits, fixes in one click what is unambiguous and sends a periodic report; the configuration is exported as a JSON Blueprint, applied again elsewhere or from the command line, and drift is reported.
- **No orphaned data**: every setting the wizard proposes (categories, statuses, templates...) is immediately usable: the service catalog generated in step 7 already routes automatically to the right category created in step 6, for example.

## Screenshots

**The starting profile choice**: four predefined profiles pre-fill the following 19 steps with values suited to your organization, freely adjustable afterwards; an express mode applies the recommended settings directly without going through every step:

![Step 1: profile choice and express mode](docs/screenshots/catalogue/01-assistant-profil-et-mode-express.png)

**The entity structure, with a live preview**: single-site, multi-site or MSP: the tree is built on the left, the preview on the right updates with every change, before anything is saved:

![Step 2: entity structure with live preview](docs/screenshots/catalogue/02-structure-des-entites-apercu.png)

All other screenshots (all 20 steps in detail) are in the [tutorial](docs/TUTORIAL.md).

## Features

- A 20-step graphical wizard with a progress bar and an express mode (applies the recommended
  settings directly, without going through every step)
- 4 predefined profiles (Simple install, Multiple sites or departments, Multiple client companies
  / MSP, Custom) that pre-fill the following steps with values suited to each
- Entity structure (single-site, multi-site, or MSP) with a real-time preview
- Calendar, SLA/OLA with automatic escalation between support tiers (L1 -> L2 -> L3), fixed-date
  public holidays per country (dedicated calendar per country, France by default)
- Topic-based ticket categories (11 selectable branches, up to 3 levels) and a self-service
  catalog (native GLPI 11 and 12 forms, automatic routing to the right category, conditional
  sections and questions, urgency, device, observers and approval taken from the answers, forms
  updated without duplicates unless they were edited in GLPI)
- Asset statuses, additional project statuses and pending reasons with automatic follow-up/closure
- If the assetsign-glpi plugin is active: its form triggers (handover, return, donation, sale,
  destruction, decommissioning) linked to the created statuses, never changing an existing setting
- If the Docker Inventory plugin (0.7.0 or later) is active: a step declares its Portainer, WUD,
  Harbor and Kubernetes connections, each tested before saving (secret encrypted by that plugin
  with the GLPI key), with no automatic import and no change to an existing connection
- Receiving tickets by email: GLPI mail receivers created disabled (password encrypted by GLPI,
  never kept by the plugin), per-mailbox routing to an entity, a category and a group, refusal of
  automatic replies and delivery failures, connection test
- Visual customization: color and logo, native or custom GLPI palette, settings differentiated
  per client/site in MSP mode
- Ticket templates (simplified / full) automatically assigned based on the user's GLPI profile,
  LDAP rights (per site and per role/department)
- Libraries of task, solution, follow-up and validation templates, with dynamic Twig variables
  (real ticket/requester data), change and problem templates
- A library of ticket templates for common recurring tasks (user review, maintenance, updates) -
  ready-to-use content only, no automatic scheduling imposed
- Locations, manufacturers, knowledge base categories, document topics (ISO 27001 classification)
  and criticality levels, Projects module dropdowns
- Optional custom assets: Vehicle, Server, Building/Local (dedicated branches), Fire Safety & First
  Aid and Physical Security (aligned with ISO/IEC 27001 Annex A.7), each with its own compliance
  fields (verification dates, warranty...)
- Software license types, certificate types (SSL/TLS, code signing, S/MIME...) and database
  instance types, on top of standard equipment types (computers, monitors, network, peripherals,
  phones)
- Optional activation of GLPI's native inventory (FusionInventory/GLPI Agent)
- Offer to require GLPI's native two-factor authentication for privileged profiles
  (Super-Admin, Admin, Technician), at the administrator's choice
- Configuration audit of the GLPI instance (default accounts, password policy, privileged
  accounts without two-factor authentication, notifications,
  SLAs, statuses...) with one-click fixes when the right setting is unambiguous, continuous
  checking and a periodic email report (weekly or monthly, editable GLPI notification, no secret
  sent)
- Useful RSS feeds (CERT-FR security advisories, GLPI release notes) and plugin version tracking
  against the latest GitHub release
- Ticket import from Jira, from a CSV export or directly through the REST API (Jira Cloud or Data
  Center, token never stored): dry-run preview of status and type mappings, comments as
  follow-ups, original dates, re-import without duplicates, no notification sent
- Ticket import from iTop through its REST/JSON API, read only (account or token never stored):
  organizations suggested as entities, public and private logs as followups, solution and original
  dates, optional servers, PCs and software, re-import without duplicates
- Ticket import from Zendesk, Freshdesk and Znuny (or OTRS 6) through their API, read only (access never
  stored): conversations as followups, internal notes as private followups, original dates, rate limits
  respected, reading resumed after an interruption, re-import without duplicates
- Generic ticket import from a CSV file (another helpdesk tool, a spreadsheet): column mapping
  suggested from the headers and savable as a template (JSON export/import), dry-run preview with
  status, type, priority and category mappings, comments and attachments, re-import without
  duplicates by original identifier; ready-made osTicket template
- Hardening score as a %, history and comparison of two audits, end of support of hardware and
  systems, active sessions and re-authentication, instance exposure (HTTPS, cookies, files/ and
  config/ folders, debug mode), API access (clients, tokens, OAuth), health of automatic actions and of the notification queue,
  database state, log retention, unused configuration (categories, groups, templates, rules, profiles,
  entities), custom checks, indicative mapping to ISO/IEC 27001, CIS Controls and
  the ANSSI hygiene guide
- Configuration exported as a JSON Blueprint and applied again on another instance, from the
  "Profiles and Blueprints" page or from the command line (`bin/console`), Blueprint drift
  reported, history of applied configurations with restore
- Department spaces (HR, facilities, legal) prepared as a draft then published in the chosen entity: group,
  categories, forms, FAQ articles and a disabled mail receiver, preview and confirmation, no duplicates,
  texts in English or French
- Address plan pasted from a spreadsheet or imported as CSV: VLANs and IP networks created,
  consistency checks
- Reference data imported from a CSV table (entities, locations, groups, ticket and knowledge base
  categories, manufacturers): downloadable templates, column mapping saved for the next file, mandatory
  preview, no duplicates, rows kept in a Blueprint; ready-to-use models for the Data Injection plugin
  (suppliers, contacts, equipment)
- Asset fleet imported from a CSV table, with a Snipe-IT preset: native types and custom assets, type
  chosen per category, mandatory preview, no duplicates, undo from the history
- Rules created in bulk from a CSV table: authorizations (LDAP or SSO attribute to profile, entity,
  group), tickets (category or requester to technician group), inventory entity; mandatory preview,
  rules disabled by default, no duplicates, undo from the history
- "My day" tab on the GLPI home page (off by default): tickets sorted by urgency and impact, time left
  before the next deadlines, schedule of the day
- Knowledge base map and guided paths made of questions and answers, in the knowledge base and in the
  simplified interface (off by default), following GLPI reading rights
- Team challenges and personal badges in "My day" (off by default): a shared quality goal per group, no
  ranking of people, badges visible to their owner only unless they choose to show them
- Merging of duplicate dropdown entries (models, types, operating systems, software)
- Interface translated into 7 languages (French, English, German, Italian, Spanish, Polish,
  Portuguese)

## Requirements

- PHP 8.2+
- GLPI 11.0+ or GLPI 12 (one package for both versions, it adapts at load time)

On GLPI 12 (checked in CI on GLPI 12.0.1, on every PR):

- "knowledge base categories" become container articles under the root article (GLPI 12
  removed categories);
- each OLA is attached to the "Support N1" group (GLPI 12 requires a group per OLA);
- GLPI 12.0.1 or later recommended: on 12.0.0, the item picked in a form's "Item" question (vehicle,
  room, equipment) was not linked to the created ticket (GLPI core bug, glpi-project/glpi#25903, fixed
  in 12.0.1). GLPI 11 is not affected.
- Database: the one required by GLPI 11 (MySQL 8.0+ or MariaDB 10.6+); GLPI does not support
  PostgreSQL

## Installation

No Composer package (GLPI isn't distributed via Packagist). Two ways to get the plugin:

### Recommended: release archive (no Git or Composer required)

Ideal for a production GLPI instance, including a minimal Docker container.

1. Download `configuration-glpi-auto-X.Y.Z.zip` from
   [GitHub Releases](https://github.com/parime/Configuration-glpi-auto/releases) (the "Latest
   Release" badge at the top of this page links to the newest one).
2. Extract the archive into GLPI's `plugins/` folder:
   ```bash
   cd /path/to/glpi/plugins
   unzip configuration-glpi-auto-X.Y.Z.zip
   ```
   The archive already contains a `configurationglpiauto/` folder at its root, `vendor/` included
   (no `composer install` step needed on the target server), nothing to rename.
3. Install and activate it, either from the UI (**Configuration > Plugins**, search for
   "Configuration GLPI Auto") or from the command line:
   ```bash
   php bin/console plugin:install configurationglpiauto
   php bin/console plugin:activate configurationglpiauto
   ```

### From source (to contribute or develop)

`vendor/autoload.php` is a hard runtime requirement (PSR-4 autoloading for `src/`, see
`setup.php`), but the plugin has no real production dependency (`composer.json`: `php >= 8.2`
only), so `composer install --no-dev` is fast, nothing else gets downloaded.

```bash
cd /path/to/glpi/plugins
git clone https://github.com/parime/Configuration-glpi-auto.git
mv Configuration-glpi-auto configurationglpiauto
cd configurationglpiauto
composer install --no-dev
```

Then install/activate as above (UI or `bin/console`).

### Updating

The plugin is in the [GLPI plugin catalogue](https://plugins.glpi-project.org/#/plugin/configurationglpiauto):
with a GLPI Network key, GLPI reports and installs updates (Setup > Plugins > Marketplace). Otherwise,
fetch the new code the same way you installed it (a new release ZIP, or `git pull` +
`composer install --no-dev` if installed from source), then re-run `plugin:install --force`
(database migration if needed) and `plugin:activate`. The plugin data is copied before each
migration: see [Plugin data backup](#plugin-data-backup).

### Docker test stack

A ready-to-use Docker stack (GLPI + MariaDB) for testing the plugin is provided in
`docker-compose.test.yml`: see the comments at the top of that file for the full walkthrough
(installing GLPI, installing the plugin, known permission/cache pitfalls).

## Usage

Once the plugin is active, the wizard is available from **Configuration > Configuration
profiles > Configuration**. Choose a starting profile (step 1), then go through the 20 steps,
adjusting each setting to your needs; nothing is created in GLPI before the last step (Summary).
Express mode (a button available from step 1) applies the chosen profile's recommended settings
directly, without going through every step. See the [tutorial](docs/TUTORIAL.md) for a screenshot
of each step.

## Plugin data backup

The plugin backs up its data before changing or deleting it: an uninstallation made by mistake or
an update that fails halfway (MariaDB does not roll back a structure change) does not cost the
data. Common component of our plugins (`glpi-plugin-template`). The **Backups** page of **Setup >
Plugins > Configuration GLPI Auto** ("General" tab) sums it up: content, location, existing files with their
integrity check, commands.

**What is saved**: every table of the plugin (structure and rows: wizard settings, Blueprints,
department spaces, guided paths, team challenges and consent to show badges, history and checkpoints, CSV import profiles, mapping of imported tickets (Jira, iTop, Zendesk, Freshdesk, Znuny, CSV), audit history,
login attempts and blocks, antivirus log...), its settings stored in the GLPI configuration
(antivirus, "My day", knowledge base map, arrivals and departures, security categories, notification colour) and its rights in
each profile. The objects the wizard creates in GLPI (entities, locations, categories, SLAs,
templates, forms...) are GLPI objects: the uninstallation does not delete them, so they are not in
the backup. Neither are the plugin notifications and the settings of its automatic actions: the
reinstallation recreates them with their default values.

**When**:

- **before uninstallation**: full export. If the export fails (full disk, read-only folder), the
  uninstallation stops with a message, **nothing is deleted** and the plugin stays installed;
- **before each update**: copy `pre-update-<version>.jsonl.gz`. It is **never overwritten**: if the
  update fails and is run again, the copy keeps the state from before the first attempt. If the
  copy fails, the update is not run;
- **on demand**: `plugins:configurationglpiauto:backup:create`.

**Where**: `files/_plugins/configurationglpiauto/backups/` (under the GLPI files folder, outside
the web root), readable by the web server account only (files in 0600). No GLPI page downloads
these files; the **Backups** page only lists them, for profiles allowed to change the GLPI
configuration from the root entity.

**Restore** (console, in the GLPI folder, as the web server account):

```sh
php bin/console plugins:configurationglpiauto:backup:list                     # existing backups
php bin/console plugins:configurationglpiauto:backup:restore <file>           # simulation: nothing is written
php bin/console plugins:configurationglpiauto:backup:restore <file> --apply   # restore
php bin/console plugins:configurationglpiauto:backup:rollback [--apply]       # copy from before the last update
```

- After an uninstallation, **reinstall and enable the plugin first** (the commands only exist for
  an enabled plugin), then restore the `uninstall-<date>-<time>.jsonl.gz` file.
- The simulation shows, table by table, the number of rows in the backup and the number of current
  rows they would replace. With `--apply`, the replaced state is saved first
  (`pre-restore-<date>-<time>.jsonl.gz`).
- `backup:list` (and the **Backups** page of the plugin settings) shows the **data version** of each
  backup and, for a copy from before an update, the version the update was going **to** ("Before
  update to" column). Data version "Unknown": copy taken before the plugin recorded it (first
  update from 1.45.0 or an earlier version).
- Data older than the installed plugin (or a copy from before an update whose data version is
  unknown) puts the plugin back to **to be updated**: run its update (**Setup > Plugins**) to replay the migration, then enable it.
  Data from a newer version is refused.
- Files are signed with the GLPI encryption key (`config/glpicrypt.key`): a file that was changed,
  truncated or comes from another GLPI instance is refused before anything is written. Restoring on
  another server needs the same key.

**If the plugin no longer enables after a failed update**: GLPI only loads the commands of an
enabled plugin. To run the rollback, set the plugin back to "enabled" for the version of its files
(shown in **Setup > Plugins**), on a backed-up database:

```sql
UPDATE glpi_plugins SET state = 1, version = '<files version>' WHERE directory = 'configurationglpiauto';
```

then `php bin/console plugins:configurationglpiauto:backup:rollback` (simulation) and
`php bin/console plugins:configurationglpiauto:backup:rollback --apply`. The plugin goes back to
"to be updated"; fix the cause of the failure, then run the update again.

**Secrets**: values encrypted with the GLPI key stay encrypted in the backup; on restore, they are
read with that same key. A value whose name suggests a secret without being encrypted is not copied
(the "offer password reset" box of the login protection is kept: it is not a secret). SMTP and mail
collector passwords entered in the wizard are stored by GLPI in its own tables, not in the plugin
tables.

**Personal data, retention**: a backup holds the plugin data, including account names and IP
addresses (login attempts and blocks, antivirus log, history). Handle these files like the GLPI
database: restricted access, entry in the record of processing activities, retention period of your
policy. The plugin never deletes a backup: remove the ones you no longer need by hand.

## Documentation

Rules shared by all parime plugins, to read before contributing: [common plugin charter](https://github.com/parime/glpi-plugin-template/blob/main/CHARTE.md) (in French).

- [Accessibility](docs/ACCESSIBILITY.en.md): manual audit findings and known limits.
- [Guides by role](docs/ROLES.en.md): GLPI administrator, asset manager, helpdesk manager,
  configuration auditor.
- [Tutorial](docs/TUTORIAL.md): a step-by-step walkthrough of the wizard's 20 steps, with a
  screenshot of each.
- [ITIL Guide](docs/ITIL_GUIDE.md): why the wizard suggests what it suggests - which ITIL 4
  practice each step translates into concrete GLPI settings.
- [CHANGELOG.md](CHANGELOG.md) and [ROADMAP.md](ROADMAP.md) for the technical detail of each
  feature.

## Contributing

Contributions are welcome! Please read [CONTRIBUTING.md](CONTRIBUTING.md) for the guidelines.

## Translations

The plugin is translated into French, English, German, Spanish, Italian, Polish and Portuguese
(Brazil). **Translation contributions are welcome on [Hosted Weblate](https://hosted.weblate.org/engage/configuration-glpi-auto/)**: fixing a term,
improving domain vocabulary or adding a language is done directly in the browser, without Git.
Weblate then proposes the translations through a Pull Request, reviewed before being merged.

## Reuse and citation

This project is licensed under **GPL-3.0-or-later**. If you reuse code, even partially and without
forking the repository: keep the copyright headers and the [NOTICE](NOTICE) file, keep the same
licence with the source code, state your changes and credit the original project
(https://github.com/parime/Configuration-glpi-auto). To cite the project, see [CITATION.cff](CITATION.cff) (GitHub "Cite this repository"
button). Coding assistants will find these rules in [AGENTS.md](AGENTS.md).

## License

GPLv3 - See [LICENSE](LICENSE) for details.
