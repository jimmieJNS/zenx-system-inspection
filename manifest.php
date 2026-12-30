<?php
return [
    'pluginVersion' => 'v1.1.2',
    'pluginName' => 'zenX System Inspection',
    'pluginDescription' => 'Read-only store health dashboard for Zen Cart admin (Tools > zenX System Inspection): Zen Cart/PHP/database/server overview, PHP extension checks, file and folder permission audit with fix guidance, configuration health (email, SSL, sessions, debug logs, db_cache), plugin inventory with duplicate and multiple-version hints, database size/engine/largest-table summary with product/category/customer/order counts, security checks (admin folder name, configure.php permissions, installer folder, sensitive files in the web root, display_errors), and an Additions & Anomalies report diffing the store against a default Zen Cart install (added admin pages, database tables, shipping/payment/order-total modules, configuration groups, encapsulated plugins and templates; anomalies such as missing core items, configuration groups with no menu page, admin pages whose file is missing, installed modules whose file is gone, and plugin folder/record mismatches). Copy or download a plain-text report for support; passwords, keys and tokens are never collected or included. Section toggles in Settings. Encapsulated, no core edits, changes nothing on the store.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.1.2 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error). v1.1.1 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility: installer configuration key/group writes wrapped for 2.0.0 (no ScriptedInstallHelpers) and 2.0.1 (string-title addConfigurationGroup signature); default-install baseline is now version-aware (featured_categories/admin_expired_tokens from 2.1, customers_auth_tokens/products_additional_images/tax_rates_description and bundled PayPal/Scan plugins from 2.2) so older stores are not flagged for missing newer core items. No settings or data changes. v1.1.0 2026-12-20: Additions & Anomalies tab/report versus a default-install baseline, with filter and likely-owner notes. v1.0.0 2026-12-20: initial release.',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
