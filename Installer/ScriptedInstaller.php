<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX System Inspection installer (v1.1.1).
 * Creates Configuration > zenX System Inspection settings and the
 * Tools > zenX System Inspection admin page. No tables are created
 * and nothing on the store is changed. Uninstall deregisters the
 * page and removes the settings.
 */
class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys/
     *  addConfigurationGroup) arrived in Zen Cart 2.0.1, and
     *  addConfigurationGroup took (string $title, array $properties) there
     *  before switching to (array $properties) in 2.1. These wrappers use
     *  the core helpers when present (either signature) and do the same
     *  work directly on 2.0.0. */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION, $data);
    }

    private function zenxDeleteConfigurationKeys(array $keys): void
    {
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
            return;
        }
        if (empty($keys)) return;
        global $db;
        $list = implode("','", array_map(static fn ($v) => $db->prepare_input((string)$v), $keys));
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key IN ('" . $list . "')");
    }

    private function zenxAddConfigurationGroup(array $properties): int
    {
        global $db;
        $title = (string)($properties['configuration_group_title'] ?? '');
        if ($title !== '') {
            $exists = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
                . " WHERE configuration_group_title = '" . $db->prepare_input($title) . "' LIMIT 1");
            if (!$exists->EOF) return (int)$exists->fields['configuration_group_id'];
        }
        if (empty($properties['sort_order'])) {
            // Zen Cart 2.0.1's helper fatals fixing up an empty sort_order
            // (double WHERE in its UPDATE); supply one so it never tries.
            $max = $db->Execute("SELECT COALESCE(MAX(configuration_group_id), 0) + 1 AS nxt FROM " . TABLE_CONFIGURATION_GROUP);
            $properties['sort_order'] = (int)$max->fields['nxt'];
        }
        if (method_exists($this, 'addConfigurationGroup')) {
            $method = new ReflectionMethod($this, 'addConfigurationGroup');
            $params = $method->getParameters();
            $firstType = !empty($params) ? $params[0]->getType() : null;
            if (count($params) >= 2 || ($firstType instanceof ReflectionNamedType && $firstType->getName() === 'string')) {
                // Zen Cart 2.0.1 signature: (string $group_title, array $properties)
                return (int)$this->addConfigurationGroup($title, $properties);
            }
            return (int)$this->addConfigurationGroup($properties);
        }
        $data = [];
        foreach (['configuration_group_title', 'configuration_group_description', 'sort_order', 'visible'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION_GROUP, $data);
        $groupId = (int)$db->insert_ID();
        if (empty($properties['sort_order']) && $groupId > 0) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP . " SET sort_order = " . $groupId
                . " WHERE configuration_group_id = " . $groupId);
        }
        return $groupId;
    }
    private function installSettings(): void
    {
        $groupId = $this->zenxAddConfigurationGroup([
            'configuration_group_title' => 'zenX System Inspection',
            'configuration_group_description' => 'Read-only store health dashboard section toggles',
            'visible' => 1,
        ]);
        $bool = "zen_cfg_select_option(['true', 'false'], ";
        $settings = [
            'ZENX_SYSTEM_INSPECTION_ENABLED' => ['System Inspection Enabled', 'true', 'Master switch. When off, the dashboard is blocked (settings stay reachable so it can be turned back on).', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_OVERVIEW' => ['Show Overview Section', 'true', 'Zen Cart, PHP, database and server overview.', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_EXTENSIONS' => ['Show PHP Extensions Section', 'true', 'Required and recommended PHP extensions.', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_PERMISSIONS' => ['Show File Permissions Section', 'true', 'Writable checks for logs, cache, images, download, pub and configure.php files.', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_CONFIGURATION' => ['Show Configuration Health Section', 'true', 'Email, SSL, session, debug-log and db_cache health.', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_PLUGINS' => ['Show Plugin Inventory Section', 'true', 'Installed/enabled plugin counts and duplicate hints.', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_DATABASE' => ['Show Database Section', 'true', 'Table count, size, engines, largest tables and catalog counts.', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_SECURITY' => ['Show Security Checks Section', 'true', 'Admin folder name, installer folder, sensitive files and PHP exposure checks.', $bool],
            'ZENX_SYSTEM_INSPECTION_SHOW_ADDITIONS' => ['Show Additions & Anomalies Section', 'true', 'Differences from a default Zen Cart install: added admin pages, tables, modules, configuration groups, plugins and templates, plus anomalies such as missing files and orphaned settings.', $bool],
        ];
        $sort = 1;
        foreach ($settings as $key => [$title, $default, $description, $setFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => $description,
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ];
            if ($setFunction !== null) $properties['set_function'] = $setFunction;
            $this->zenxAddConfigurationKey($key, $properties);
        }
    }

    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('toolsZenxSystemInspection')) {
                zen_register_admin_page('toolsZenxSystemInspection', 'BOX_TOOLS_ZENX_SYSTEM_INSPECTION',
                    'FILENAME_ZENX_SYSTEM_INSPECTION', '', 'tools', 'Y', 24);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('toolsZenxSystemInspection','BOX_TOOLS_ZENX_SYSTEM_INSPECTION','FILENAME_ZENX_SYSTEM_INSPECTION','','tools','Y',24)");
        }
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'toolsZenxSystemInspection')");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (2, 'toolsZenxSystemInspection')");
    }

    protected function executeInstall()
    {
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['toolsZenxSystemInspection']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'toolsZenxSystemInspection'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'toolsZenxSystemInspection'");
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP : $p . 'configuration_group';
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'ZENX_SYSTEM_INSPECTION_%'");
        $db->Execute("DELETE FROM " . $groupTable . " WHERE configuration_group_title = 'zenX System Inspection'");
        parent::executeUninstall();
    }
}
