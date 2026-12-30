# zenX System Inspection v1.1.1 — Instructions

Read-only store health dashboard for Zen Cart 2.0.0 through 2.2.3 admin
(**Tools > zenX System Inspection**).

## What it shows

- **Overview** — Zen Cart version, PHP version/SAPI, MySQL/MariaDB version,
  operating system, web server, memory limit, upload/POST limits, timezone,
  session settings and SSL status.
- **PHP Extensions** — required and recommended extensions, loaded/missing,
  with versions where available.
- **File Permissions** — writable checks for `logs/`, `cache/`, `images/`,
  `download/` and `pub/`; `configure.php` files flagged if writable;
  `zc_plugins/` ownership/permission summary. Problems include fix guidance.
- **Configuration Health** — SEND_EMAILS, SSL, session/cookie settings,
  debug mode, myDEBUG log count, db_cache size, maintenance mode.
- **Plugin Inventory** — installed/enabled/disabled counts, zenX vs
  bundled/core vs third-party, duplicate-name and multiple-version-folder
  hints, and the full enabled/disabled list.
- **Database** — table count, total size, MyISAM vs InnoDB breakdown,
  largest tables, product/category/customer/order counts, charset.
- **Security Checks** — admin folder name, configure.php permissions,
  installer folder presence, sensitive files in the web root,
  display_errors / expose_php.
- **Additions & Anomalies** — "This store is presently using Zen Cart
  version X. This report shows additions or anomalies, indicating
  differences from a default Zen Cart install." Diffs the store against a
  default-install baseline (Zen Cart 2.0.0 through 2.2.3, including plugins
  bundled with Zen Cart itself): added admin pages, database tables,
  shipping/payment/order-total modules (legacy and encapsulated),
  configuration groups, encapsulated plugins and templates, each with a
  likely-owner note (zenX vs third-party/custom). Anomalies flag missing
  core tables/pages/groups/module files, configuration groups with no
  menu page or no settings, settings in a missing group, admin pages
  whose file is missing or that no profile can open, installed modules
  whose file is gone, and plugin folder/record mismatches. Filter box
  searches every group; large groups collapse.
- **Report** — copy or download a plain-text report for support.
  Passwords, keys and tokens are never collected or included; redaction
  is always on for secrets.
- **Settings** — turn each section on or off.

The plugin only reads. It changes no files, settings or database content
(apart from its own settings when you save them).

## Requirements

- Zen Cart 2.0.0 through 2.2.3
- PHP 8.2 (works on PHP 8.0+)

## Install

1. Copy the `ZenxSystemInspection` folder into your store's `zc_plugins/`
   folder (so you have `zc_plugins/ZenxSystemInspection/v1.1.2/`).
2. In admin, go to **Modules > Plugin Manager**, find
   **zenX System Inspection**, and click **Install**.
3. Open **Tools > zenX System Inspection**.

No core files are edited. To uninstall, use the Plugin Manager; the
admin page and its settings are removed.

## License

GNU General Public License v2.0 (see LICENSE).

## v1.1.1 (2026-12-23)

Zen Cart 2.0.0-2.2.3 compatibility: installer configuration key/group writes wrapped for 2.0.0 (no ScriptedInstallHelpers) and 2.0.1 (string-title addConfigurationGroup signature); default-install baseline is now version-aware (featured_categories/admin_expired_tokens from 2.1, customers_auth_tokens/products_additional_images/tax_rates_description and bundled PayPal/Scan plugins from 2.2) so older stores are not flagged for missing newer core items.


## v1.1.2 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
