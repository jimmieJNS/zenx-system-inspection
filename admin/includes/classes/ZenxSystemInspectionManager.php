<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX System Inspection — data collector.
 * Original zenX code. Read-only: this class never changes files,
 * settings or database content. Secrets are never collected:
 * configuration values are read from a fixed whitelist of
 * non-sensitive keys, and report text is passed through redact().
 */
require_once __DIR__ . '/ZenxSystemInspectionBaseline.php';

class ZenxSystemInspectionManager
{
    public const VERSION = 'v1.1.2';

    public static function e($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    public static function boolSetting(string $key, bool $default): bool
    {
        if (!defined($key)) return $default;
        $v = strtolower(trim((string)constant($key)));
        return in_array($v, ['true', '1', 'yes', 'on'], true);
    }

    /** Section toggles: key => [config constant, label] */
    public static function sectionToggles(): array
    {
        return [
            'overview'      => ['ZENX_SYSTEM_INSPECTION_SHOW_OVERVIEW', 'Overview'],
            'extensions'    => ['ZENX_SYSTEM_INSPECTION_SHOW_EXTENSIONS', 'PHP Extensions'],
            'permissions'   => ['ZENX_SYSTEM_INSPECTION_SHOW_PERMISSIONS', 'File Permissions'],
            'configuration' => ['ZENX_SYSTEM_INSPECTION_SHOW_CONFIGURATION', 'Configuration Health'],
            'plugins'       => ['ZENX_SYSTEM_INSPECTION_SHOW_PLUGINS', 'Plugin Inventory'],
            'database'      => ['ZENX_SYSTEM_INSPECTION_SHOW_DATABASE', 'Database'],
            'security'      => ['ZENX_SYSTEM_INSPECTION_SHOW_SECURITY', 'Security Checks'],
            'additions'     => ['ZENX_SYSTEM_INSPECTION_SHOW_ADDITIONS', 'Additions & Anomalies'],
        ];
    }

    public static function enabledSections(): array
    {
        $out = [];
        foreach (self::sectionToggles() as $key => [$const, $label]) {
            if (self::boolSetting($const, true)) $out[$key] = $label;
        }
        return $out;
    }

    private static function row(string $label, string $value, string $status = 'info', string $note = ''): array
    {
        return ['label' => $label, 'value' => $value, 'status' => $status, 'note' => $note];
    }

    private static function humanSize($bytes): string
    {
        $bytes = (float)$bytes;
        if ($bytes < 1024) return number_format($bytes) . ' B';
        foreach (['KB', 'MB', 'GB', 'TB'] as $unit) {
            $bytes /= 1024;
            if ($bytes < 1024) return number_format($bytes, 1) . ' ' . $unit;
        }
        return number_format($bytes, 1) . ' PB';
    }

    /** Run a SELECT via Zen Cart's $db and return rows as assoc arrays. */
    private static function query(string $sql): array
    {
        global $db;
        $rows = [];
        if (!isset($db) || !is_object($db)) return $rows;
        try {
            $res = $db->Execute($sql);
            while (!$res->EOF) {
                $rows[] = $res->fields;
                $res->MoveNext();
            }
        } catch (Throwable $ex) {
            return [];
        }
        return $rows;
    }

    private static function prefix(): string
    {
        return defined('DB_PREFIX') ? (string)DB_PREFIX : '';
    }

    private static function configValue(string $key): ?string
    {
        // Fixed whitelist only — never read arbitrary configuration values,
        // some of which hold payment credentials and API keys.
        static $whitelist = [
            'SEND_EMAILS', 'SESSION_FORCE_COOKIE_USE', 'SESSION_CHECK_SSL_SESSION_ID',
            'SESSION_CHECK_USER_AGENT', 'SESSION_CHECK_IP_ADDRESS', 'SESSION_RECREATE',
            'STORE_PAGE_PARSE_TIME', 'DISPLAY_PAGE_PARSE_TIME', 'EMAIL_TRANSPORT',
            'DOWN_FOR_MAINTENANCE', 'SHOW_BANNERS_GROUP_SET_ALL',
        ];
        if (!in_array($key, $whitelist, true)) return null;
        if (defined($key)) return (string)constant($key);
        $rows = self::query("SELECT configuration_value AS v FROM " . self::prefix()
            . "configuration WHERE configuration_key = '" . $key . "' LIMIT 1");
        return $rows ? (string)$rows[0]['v'] : null;
    }

    private static function logsDir(): string
    {
        if (defined('DIR_FS_LOGS') && is_dir(DIR_FS_LOGS)) return rtrim(DIR_FS_LOGS, '/') . '/';
        if (defined('DIR_FS_CATALOG') && is_dir(DIR_FS_CATALOG . 'logs')) return DIR_FS_CATALOG . 'logs/';
        return '';
    }

    public static function myDebugCount(): int
    {
        $dir = self::logsDir();
        if ($dir === '') return 0;
        $files = glob($dir . 'myDEBUG*.log');
        return is_array($files) ? count($files) : 0;
    }

    // ------------------------------------------------------------------
    public static function overview(): array
    {
        $rows = [];
        $zc = self::zcVersion();
        $rows[] = self::row('Zen Cart version', $zc, 'info');
        $phpStatus = version_compare(PHP_VERSION, '8.0.0', '>=') ? 'ok' : 'warn';
        $rows[] = self::row('PHP version', PHP_VERSION, $phpStatus,
            $phpStatus === 'ok' ? '' : 'Zen Cart 2.2.x works best on PHP 8.0 or newer (8.2 recommended).');
        $rows[] = self::row('PHP SAPI', php_sapi_name(), 'info');
        $dbv = self::query("SELECT VERSION() AS v");
        $rows[] = self::row('Database server', $dbv ? (string)$dbv[0]['v'] : 'unknown', 'info',
            'MySQL or MariaDB version reported by the database server.');
        $rows[] = self::row('Operating system', php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')', 'info');
        $rows[] = self::row('Web server', (string)($_SERVER['SERVER_SOFTWARE'] ?? 'unknown'), 'info');
        $rows[] = self::row('Server time', date('Y-m-d H:i:s T'), 'info');
        $rows[] = self::row('PHP timezone', date_default_timezone_get(), 'info');
        $mem = (string)ini_get('memory_limit');
        $memBytes = self::iniBytes($mem);
        $rows[] = self::row('PHP memory limit', $mem, ($memBytes === -1 || $memBytes >= 128 * 1024 * 1024) ? 'ok' : 'warn',
            '128M or more is recommended for a large catalog.');
        $up = (string)ini_get('upload_max_filesize');
        $post = (string)ini_get('post_max_size');
        $rows[] = self::row('Upload limit (upload_max_filesize)', $up, self::iniBytes($up) >= 8 * 1024 * 1024 ? 'ok' : 'warn',
            'Small limits make product image and file uploads fail.');
        $rows[] = self::row('POST limit (post_max_size)', $post,
            (self::iniBytes($post) === 0 || self::iniBytes($post) >= self::iniBytes($up)) ? 'ok' : 'warn',
            'Should be at least as large as upload_max_filesize.');
        $rows[] = self::row('Max execution time', (string)ini_get('max_execution_time') . 's', 'info');
        $rows[] = self::row('Max input vars', (string)ini_get('max_input_vars'),
            (int)ini_get('max_input_vars') >= 5000 ? 'ok' : 'warn',
            'Large attribute / options pages need 5000 or more.');
        // Catalog configure.php defines ENABLE_SSL; the admin one defines
        // ENABLE_SSL_CATALOG instead, and only the admin file is loaded here.
        $ssl = defined('ENABLE_SSL') ? strtolower((string)ENABLE_SSL)
            : (defined('ENABLE_SSL_CATALOG') ? strtolower((string)ENABLE_SSL_CATALOG) : 'unknown');
        $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        $rows[] = self::row('SSL enabled (ENABLE_SSL / ENABLE_SSL_CATALOG)', $ssl, $ssl === 'true' ? 'ok' : 'bad',
            $ssl === 'true' ? '' : 'Turn SSL on in includes/configure.php and the admin configure.php.');
        $rows[] = self::row('This admin request over HTTPS', $https ? 'yes' : 'no', $https ? 'ok' : 'warn');
        $rows[] = self::row('Session save path', (string)(ini_get('session.save_path') ?: '(default)'), 'info');
        $rows[] = self::row('Session cookie lifetime', (string)ini_get('session.cookie_lifetime') . 's', 'info');
        $rows[] = self::row('Session GC max lifetime', (string)ini_get('session.gc_maxlifetime') . 's', 'info');
        $rows[] = self::row('Catalog URL', defined('HTTP_SERVER') ? (string)HTTP_SERVER : 'unknown', 'info');
        return $rows;
    }

    private static function iniBytes(string $v): int
    {
        $v = trim($v);
        if ($v === '-1') return -1;
        if ($v === '' || $v === '0') return 0;
        $num = (float)$v;
        switch (strtoupper(substr($v, -1))) {
            case 'G': $num *= 1024 * 1024 * 1024; break;
            case 'M': $num *= 1024 * 1024; break;
            case 'K': $num *= 1024; break;
        }
        return (int)$num;
    }

    // ------------------------------------------------------------------
    public static function extensions(): array
    {
        $required = ['curl', 'gd', 'intl', 'json', 'mbstring', 'mysqli', 'openssl', 'xml', 'zip', 'bcmath', 'fileinfo', 'ctype', 'filter', 'hash', 'iconv', 'pcre', 'session', 'simplexml', 'tokenizer'];
        $recommended = ['exif', 'imagick', 'soap', 'xsl', 'gettext', 'sodium', 'pdo_mysql', 'ftp', 'sockets'];
        $rows = [];
        foreach ($required as $ext) {
            $loaded = extension_loaded($ext);
            $ver = $loaded ? (string)(phpversion($ext) ?: '') : '';
            $rows[] = self::row($ext . ' (required)', $loaded ? ('loaded' . ($ver !== '' ? ' ' . $ver : '')) : 'MISSING',
                $loaded ? 'ok' : 'bad',
                $loaded ? '' : 'Ask your host to enable the PHP ' . $ext . ' extension.');
        }
        $opcache = function_exists('opcache_get_status');
        $rows[] = self::row('opcache (recommended)', $opcache ? 'available' : 'not available', $opcache ? 'ok' : 'warn',
            $opcache ? '' : 'OPcache noticeably speeds up Zen Cart; ask your host to enable it.');
        foreach ($recommended as $ext) {
            $loaded = extension_loaded($ext);
            $ver = $loaded ? (string)(phpversion($ext) ?: '') : '';
            $rows[] = self::row($ext . ' (recommended)', $loaded ? ('loaded' . ($ver !== '' ? ' ' . $ver : '')) : 'not loaded',
                $loaded ? 'ok' : 'info',
                $loaded ? '' : 'Optional; some payment/shipping/image modules use it.');
        }
        $rows[] = self::row('Loaded extensions (total)', (string)count(get_loaded_extensions()), 'info');
        return $rows;
    }

    // ------------------------------------------------------------------
    private static function permString(string $path): string
    {
        $perms = @fileperms($path);
        if ($perms === false) return '????';
        return substr(sprintf('%o', $perms), -4);
    }

    private static function ownerName(string $path): string
    {
        $uid = @fileowner($path);
        if ($uid === false) return 'unknown';
        if (function_exists('posix_getpwuid')) {
            $info = @posix_getpwuid($uid);
            if (is_array($info) && !empty($info['name'])) return $info['name'];
        }
        return (string)$uid;
    }

    public static function permissions(): array
    {
        $catalog = defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG : '';
        $admin = defined('DIR_FS_ADMIN') ? DIR_FS_ADMIN : '';
        $checks = [
            // label, path, shouldBeWritable, guidance
            ['logs/ folder', self::logsDir(), true, 'Zen Cart writes myDEBUG error logs here; it must be writable by the web server.'],
            ['cache/ folder', $catalog . 'cache', true, 'Used for cached data; must be writable.'],
            ['images/ folder', $catalog . 'images', true, 'Product/category images are uploaded here; must be writable.'],
            ['download/ folder', $catalog . 'download', true, 'Downloadable products live here; must be writable for uploads.'],
            ['pub/ folder', $catalog . 'pub', true, 'Used for download symlinks/redirects; must be writable.'],
            ['includes/configure.php', $catalog . 'includes/configure.php', false, 'Contains database credentials — it should be read-only (444) once the store is installed.'],
            ['admin includes/configure.php', $admin . 'includes/configure.php', false, 'Contains database credentials — it should be read-only (444) once installed.'],
        ];
        $rows = [];
        foreach ($checks as [$label, $path, $wantWrite, $guide]) {
            if ($path === '' || !file_exists($path)) {
                $rows[] = self::row($label, 'not found', 'warn', $guide);
                continue;
            }
            $writable = is_writable($path);
            $perm = self::permString($path);
            if ($wantWrite) {
                $rows[] = self::row($label, ($writable ? 'writable' : 'NOT writable') . ' (' . $perm . ', owner ' . self::ownerName($path) . ')',
                    $writable ? 'ok' : 'bad',
                    $writable ? '' : $guide . ' Fix ownership/permissions (typically 755 with the web-server user as owner).');
            } else {
                $rows[] = self::row($label, ($writable ? 'WRITABLE' : 'read-only') . ' (' . $perm . ', owner ' . self::ownerName($path) . ')',
                    $writable ? 'warn' : 'ok',
                    $writable ? $guide : '');
            }
        }
        // zc_plugins summary
        $pluginsDir = $catalog . 'zc_plugins';
        if (is_dir($pluginsDir)) {
            $entries = scandir($pluginsDir) ?: [];
            $dirs = 0; $notWritable = 0; $worldWritable = 0; $owners = [];
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') continue;
                $p = $pluginsDir . '/' . $entry;
                if (!is_dir($p)) continue;
                $dirs++;
                if (!is_writable($p)) $notWritable++;
                $perms = @fileperms($p);
                if ($perms !== false && ($perms & 0002)) $worldWritable++;
                $owners[self::ownerName($p)] = true;
            }
            $rows[] = self::row('zc_plugins/ folder',
                $dirs . ' plugin folders, ' . self::permString($pluginsDir) . ', owner ' . self::ownerName($pluginsDir),
                is_writable($pluginsDir) ? 'ok' : 'warn',
                is_writable($pluginsDir) ? '' : 'The Plugin Manager needs to write here to install/update plugins.');
            $rows[] = self::row('Plugin folder owners', implode(', ', array_keys($owners)), count($owners) > 1 ? 'warn' : 'ok',
                count($owners) > 1 ? 'Mixed owners can cause install/update failures; make ownership consistent.' : '');
            $rows[] = self::row('Plugin folders not writable', (string)$notWritable, $notWritable > 0 ? 'warn' : 'ok',
                $notWritable > 0 ? 'Updates/removals of those plugins may fail until ownership/permissions are fixed.' : '');
            $rows[] = self::row('World-writable plugin folders', (string)$worldWritable, $worldWritable > 0 ? 'bad' : 'ok',
                $worldWritable > 0 ? 'World-writable (777-style) folders are a security risk; use 755 with correct ownership.' : '');
        } else {
            $rows[] = self::row('zc_plugins/ folder', 'not found', 'warn', 'Encapsulated plugins cannot be installed without it.');
        }
        return $rows;
    }

    // ------------------------------------------------------------------
    public static function configuration(): array
    {
        $rows = [];
        $send = self::configValue('SEND_EMAILS');
        $rows[] = self::row('SEND_EMAILS', $send ?? 'unknown',
            ($send !== null && strtolower($send) === 'true') ? 'ok' : 'warn',
            ($send !== null && strtolower($send) === 'true') ? '' : 'Store email is OFF — order confirmations and password resets will not be sent. (Expected on a test/staging copy.)');
        $transport = self::configValue('EMAIL_TRANSPORT');
        if ($transport !== null) $rows[] = self::row('Email transport', $transport, 'info');
        // Catalog configure.php defines ENABLE_SSL; the admin one defines
        // ENABLE_SSL_CATALOG instead, and only the admin file is loaded here.
        $ssl = defined('ENABLE_SSL') ? strtolower((string)ENABLE_SSL)
            : (defined('ENABLE_SSL_CATALOG') ? strtolower((string)ENABLE_SSL_CATALOG) : 'unknown');
        $rows[] = self::row('SSL enabled', $ssl, $ssl === 'true' ? 'ok' : 'bad',
            $ssl === 'true' ? '' : 'Enable SSL in both configure.php files.');
        $forceCookie = self::configValue('SESSION_FORCE_COOKIE_USE');
        if ($forceCookie !== null) {
            $on = strtolower($forceCookie) === 'true';
            $rows[] = self::row('Force cookie use (sessions)', $forceCookie, $on ? 'ok' : 'info',
                $on ? '' : 'Off is normal for most stores; turning it on can break shoppers who block cookies.');
        }
        foreach (['SESSION_CHECK_IP_ADDRESS' => 'Check IP address in session',
                  'SESSION_CHECK_USER_AGENT' => 'Check user agent in session',
                  'SESSION_RECREATE' => 'Recreate session ID'] as $key => $label) {
            $v = self::configValue($key);
            if ($v !== null) $rows[] = self::row($label, $v, 'info');
        }
        $rows[] = self::row('Session cookie HttpOnly', ini_get('session.cookie_httponly') ? 'on' : 'off',
            ini_get('session.cookie_httponly') ? 'ok' : 'warn', 'HttpOnly helps protect session cookies from scripts.');
        $rows[] = self::row('Session cookie Secure', ini_get('session.cookie_secure') ? 'on' : 'off (or set by app)', 'info');
        $samesite = (string)ini_get('session.cookie_samesite');
        $rows[] = self::row('Session cookie SameSite', $samesite !== '' ? $samesite : '(not set)', 'info');
        $strict = defined('STRICT_ERROR_REPORTING') ? (STRICT_ERROR_REPORTING ? 'on' : 'off') : 'unknown';
        $rows[] = self::row('Strict error reporting (debug)', $strict, $strict === 'on' ? 'warn' : 'ok',
            $strict === 'on' ? 'Debug mode is on (includes/local/configure.php). Turn it off on a live store.' : '');
        $debugCount = self::myDebugCount();
        $rows[] = self::row('myDEBUG log files', (string)$debugCount, $debugCount > 0 ? 'warn' : 'ok',
            $debugCount > 0 ? 'Error logs exist in logs/ — review them, then delete old ones.' : '');
        $cacheRows = self::query("SELECT COUNT(*) AS c FROM " . self::prefix() . "db_cache");
        if ($cacheRows) {
            $c = (int)$cacheRows[0]['c'];
            $rows[] = self::row('db_cache entries', number_format($c), $c > 50000 ? 'warn' : 'info',
                $c > 50000 ? 'Very large; truncating db_cache is safe (entries regenerate).' : 'Cached query results; safe to truncate, entries regenerate.');
        }
        $maint = self::configValue('DOWN_FOR_MAINTENANCE');
        if ($maint !== null) {
            $down = strtolower($maint) === 'true';
            $rows[] = self::row('Down for maintenance', $maint, $down ? 'warn' : 'ok',
                $down ? 'Shoppers currently see the maintenance page.' : '');
        }
        $parse = self::configValue('DISPLAY_PAGE_PARSE_TIME');
        if ($parse !== null) {
            $on = strtolower($parse) === 'true';
            $rows[] = self::row('Display page parse time', $parse, $on ? 'warn' : 'ok',
                $on ? 'Parse-time output is visible to shoppers; turn it off on a live store.' : '');
        }
        return $rows;
    }

    // ------------------------------------------------------------------
    public static function plugins(): array
    {
        $rows = [];
        $plugins = self::query("SELECT unique_key, name, version, status, author FROM "
            . self::prefix() . "plugin_control ORDER BY name");
        if (!$plugins) {
            return [self::row('Plugin inventory', 'plugin_control table not readable', 'warn', '')];
        }
        $enabled = 0; $zenx = 0; $core = 0; $third = 0;
        $coreKeys = ['SystemInspection', 'PayPalRestful'];
        $namesSeen = [];
        $dupNames = [];
        foreach ($plugins as $p) {
            if ((int)$p['status'] === 1) $enabled++;
            $author = (string)$p['author'];
            if (stripos($author, 'zenX') === 0 || stripos((string)$p['unique_key'], 'Zenx') === 0) $zenx++;
            elseif (in_array((string)$p['unique_key'], $coreKeys, true)) $core++;
            else $third++;
            $norm = strtolower(preg_replace('/[^a-z0-9]/', '', (string)$p['name']));
            if (isset($namesSeen[$norm])) $dupNames[] = (string)$p['name'];
            $namesSeen[$norm] = true;
        }
        $total = count($plugins);
        $rows[] = self::row('Plugins installed', (string)$total, 'info');
        $rows[] = self::row('Plugins enabled', $enabled . ' of ' . $total, 'info');
        $rows[] = self::row('Plugins disabled', (string)($total - $enabled), ($total - $enabled) > 0 ? 'info' : 'ok',
            ($total - $enabled) > 0 ? 'Disabled plugins still occupy disk; remove ones you no longer use.' : '');
        $rows[] = self::row('zenX plugins', (string)$zenx, 'info');
        $rows[] = self::row('Bundled/core plugins', (string)$core, 'info');
        $rows[] = self::row('Third-party plugins', (string)$third, 'info');
        $rows[] = self::row('Duplicate plugin names', $dupNames ? implode(', ', array_unique($dupNames)) : 'none',
            $dupNames ? 'warn' : 'ok',
            $dupNames ? 'Two plugins share a name — one may be a leftover of an older install.' : '');
        // Multiple version folders on disk for one plugin
        $catalog = defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG : '';
        $multi = [];
        if (is_dir($catalog . 'zc_plugins')) {
            foreach (scandir($catalog . 'zc_plugins') ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') continue;
                $p = $catalog . 'zc_plugins/' . $entry;
                if (!is_dir($p)) continue;
                $versions = [];
                foreach (scandir($p) ?: [] as $v) {
                    if ($v !== '.' && $v !== '..' && is_dir($p . '/' . $v)) $versions[] = $v;
                }
                if (count($versions) > 1) $multi[] = $entry . ' (' . implode(', ', $versions) . ')';
            }
        }
        $rows[] = self::row('Plugins with multiple version folders', $multi ? implode('; ', $multi) : 'none',
            $multi ? 'warn' : 'ok',
            $multi ? 'Old version folders are usually leftovers; the Plugin Manager shows which version is active. Remove old ones only after confirming the active version.' : '');
        // Enabled list (name + version only, no settings)
        foreach ($plugins as $p) {
            $rows[] = self::row((string)$p['name'], (string)$p['version'] . ' — ' . ((int)$p['status'] === 1 ? 'enabled' : 'disabled')
                . ' (' . (string)$p['author'] . ')', (int)$p['status'] === 1 ? 'info' : 'warn');
        }
        return $rows;
    }

    // ------------------------------------------------------------------
    public static function database(): array
    {
        $rows = [];
        $stats = self::query("SELECT COUNT(*) AS tables_count, COALESCE(SUM(data_length + index_length),0) AS total_bytes "
            . "FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()");
        if ($stats) {
            $rows[] = self::row('Tables', number_format((int)$stats[0]['tables_count']), 'info');
            $rows[] = self::row('Total database size', self::humanSize($stats[0]['total_bytes']), 'info',
                'Data + indexes, as reported by information_schema.');
        }
        $engines = self::query("SELECT ENGINE AS engine, COUNT(*) AS c, COALESCE(SUM(data_length + index_length),0) AS bytes "
            . "FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE IS NOT NULL "
            . "GROUP BY ENGINE ORDER BY c DESC");
        foreach ($engines as $e) {
            $rows[] = self::row('Engine: ' . $e['engine'], number_format((int)$e['c']) . ' tables, ' . self::humanSize($e['bytes']), 'info',
                $e['engine'] === 'MyISAM' ? 'MyISAM tables do not support transactions/rollback.' : '');
        }
        $largest = self::query("SELECT TABLE_NAME AS t, ENGINE AS engine, TABLE_ROWS AS r, "
            . "(data_length + index_length) AS bytes FROM information_schema.TABLES "
            . "WHERE TABLE_SCHEMA = DATABASE() ORDER BY bytes DESC LIMIT 10");
        foreach ($largest as $t) {
            $rows[] = self::row('Largest: ' . $t['t'],
                self::humanSize($t['bytes']) . ', ~' . number_format((int)$t['r']) . ' rows (' . $t['engine'] . ')', 'info');
        }
        $prefix = self::prefix();
        foreach (['products' => 'Products', 'categories' => 'Categories', 'customers' => 'Customers', 'orders' => 'Orders'] as $table => $label) {
            $exists = self::query("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '"
                . $prefix . $table . "'");
            if ($exists && (int)$exists[0]['c'] > 0) {
                $count = self::query("SELECT COUNT(*) AS c FROM " . $prefix . $table);
                if ($count) $rows[] = self::row($label, number_format((int)$count[0]['c']), 'info');
            }
        }
        $charset = self::query("SELECT DEFAULT_CHARACTER_SET_NAME AS cs, DEFAULT_COLLATION_NAME AS co "
            . "FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()");
        if ($charset) {
            $rows[] = self::row('Database charset / collation', $charset[0]['cs'] . ' / ' . $charset[0]['co'],
                $charset[0]['cs'] === 'utf8mb4' ? 'ok' : 'info',
                $charset[0]['cs'] === 'utf8mb4' ? '' : 'utf8mb4 is the modern default; changing charset is a planned migration, not a quick fix.');
        }
        return $rows;
    }

    // ------------------------------------------------------------------
    public static function security(): array
    {
        $rows = [];
        $catalog = defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG : '';
        $adminWs = defined('DIR_WS_ADMIN') ? trim((string)DIR_WS_ADMIN, '/') : '';
        $adminName = $adminWs !== '' ? basename($adminWs) : '';
        $defaultAdmin = in_array(strtolower($adminName), ['admin', 'administrator'], true);
        $rows[] = self::row('Admin folder name', $adminName !== '' ? $adminName : 'unknown',
            $defaultAdmin ? 'bad' : 'ok',
            $defaultAdmin ? 'The admin folder still has a default/guessable name — rename it (and update both configure.php files).' : 'Renamed from the default. Good.');
        foreach (['includes/configure.php' => $catalog . 'includes/configure.php',
                  'admin includes/configure.php' => (defined('DIR_FS_ADMIN') ? DIR_FS_ADMIN : '') . 'includes/configure.php'] as $label => $path) {
            if (file_exists($path)) {
                $w = is_writable($path);
                $rows[] = self::row($label . ' permissions', self::permString($path) . ($w ? ' (writable)' : ' (read-only)'),
                    $w ? 'warn' : 'ok', $w ? 'Set to 444 so it cannot be modified through the web server.' : '');
            }
        }
        $installDirs = [];
        foreach (['zc_install', 'install'] as $d) {
            if (is_dir($catalog . $d)) $installDirs[] = $d . '/';
        }
        $rows[] = self::row('Installer folder present', $installDirs ? implode(', ', $installDirs) : 'no',
            $installDirs ? 'bad' : 'ok',
            $installDirs ? 'Delete or rename the installer folder on a live store.' : '');
        $sensitive = [];
        foreach (['.env', 'phpinfo.php', 'info.php', 'test.php'] as $f) {
            if (file_exists($catalog . $f)) $sensitive[] = $f;
        }
        foreach (['*.sql', '*.bak', '*.backup', 'configure.php.bak', 'configure.php~'] as $pattern) {
            foreach (glob($catalog . $pattern) ?: [] as $f) $sensitive[] = basename($f);
            foreach (glob($catalog . 'includes/' . $pattern) ?: [] as $f) $sensitive[] = 'includes/' . basename($f);
        }
        $sensitive = array_values(array_unique($sensitive));
        $rows[] = self::row('Sensitive files in web root', $sensitive ? implode(', ', $sensitive) : 'none found',
            $sensitive ? 'bad' : 'ok',
            $sensitive ? 'Move backups/SQL dumps out of the web root — they may be downloadable.' : '');
        $display = ini_get('display_errors');
        $displayOn = $display && strtolower((string)$display) !== 'off' && (string)$display !== '0';
        $rows[] = self::row('PHP display_errors', $displayOn ? 'on' : 'off', $displayOn ? 'warn' : 'ok',
            $displayOn ? 'Errors shown to visitors can leak paths/details. Turn display_errors off on a live store (log them instead).' : '');
        $expose = ini_get('expose_php');
        $exposeOn = $expose && strtolower((string)$expose) !== 'off' && (string)$expose !== '0';
        $rows[] = self::row('PHP expose_php', $exposeOn ? 'on' : 'off', $exposeOn ? 'info' : 'ok',
            $exposeOn ? 'Responses advertise the PHP version. Minor; can be turned off in php.ini.' : '');
        $urlFopen = ini_get('allow_url_fopen');
        $rows[] = self::row('allow_url_fopen', $urlFopen ? 'on' : 'off', 'info',
            'Some shipping/payment modules need this on; it is not by itself a problem.');
        $rows[] = self::row('Admin over HTTPS', (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'yes' : 'no',
            (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'ok' : 'bad',
            'Admin must always be used over HTTPS.');
        return $rows;
    }


    // ------------------------------------------------------------------
    // Additions & anomalies: diff this store against a default
    // (vanilla) Zen Cart install baseline. Read-only; configuration
    // values are never read except the three module-installed lists
    // (module codes only, no credentials).
    // ------------------------------------------------------------------
    public static function zcVersion(): string
    {
        return function_exists('zen_get_zcversion') ? (string)zen_get_zcversion()
            : (defined('PROJECT_VERSION_MAJOR') ? PROJECT_VERSION_MAJOR . '.' . (defined('PROJECT_VERSION_MINOR') ? PROJECT_VERSION_MINOR : '') : 'unknown');
    }

    private static function likelyOwner(string $name): string
    {
        if (stripos($name, 'zenx') !== false) return 'zenX';
        return 'third-party / custom';
    }

    /** Basenames (no .php) of admin page files in admin/ and plugin admin/ folders. */
    private static function adminPageFiles(string $catalog, string $admin): array
    {
        $files = [];
        foreach (glob($admin . '*.php') ?: [] as $f) $files[basename($f, '.php')] = 'admin';
        foreach (glob($catalog . 'zc_plugins/*/*/admin/*.php') ?: [] as $f) {
            $parts = explode('/', str_replace('\\', '/', $f));
            $plugin = $parts[count($parts) - 4] ?? 'plugin';
            $files[basename($f, '.php')] ??= 'zc_plugins/' . $plugin;
        }
        return $files;
    }

    /** Module files by kind: code => where found (legacy folder or plugin). */
    private static function moduleFiles(string $catalog): array
    {
        $out = ['shipping' => [], 'payment' => [], 'order_total' => []];
        foreach (array_keys($out) as $kind) {
            foreach (glob($catalog . 'includes/modules/' . $kind . '/*.php') ?: [] as $f) {
                $out[$kind][basename($f, '.php')] = 'includes/modules/' . $kind;
            }
            foreach (glob($catalog . 'zc_plugins/*/*/catalog/includes/modules/' . $kind . '/*.php') ?: [] as $f) {
                $parts = explode('/', str_replace('\\', '/', $f));
                // .../zc_plugins/<Plugin>/<version>/catalog/includes/modules/<kind>/<file>
                $plugin = $parts[count($parts) - 7] ?? 'plugin';
                $out[$kind][basename($f, '.php')] ??= 'zc_plugins/' . $plugin;
            }
        }
        foreach ($out as $kind => $mods) ksort($out[$kind]);
        return $out;
    }

    private static function installedModules(): array
    {
        $keys = ['shipping' => 'MODULE_SHIPPING_INSTALLED',
                 'payment' => 'MODULE_PAYMENT_INSTALLED',
                 'order_total' => 'MODULE_ORDER_TOTAL_INSTALLED'];
        $out = [];
        foreach ($keys as $kind => $key) {
            $rows = self::query("SELECT configuration_value AS v FROM " . self::prefix()
                . "configuration WHERE configuration_key = '" . $key . "' LIMIT 1");
            $list = [];
            if ($rows) {
                foreach (explode(';', (string)$rows[0]['v']) as $code) {
                    $code = trim(str_replace('.php', '', $code));
                    if ($code !== '') $list[] = $code;
                }
            }
            $out[$kind] = $list;
        }
        return $out;
    }

    public static function additionsReport(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $catalog = defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG : '';
        $admin = defined('DIR_FS_ADMIN') ? DIR_FS_ADMIN : '';
        $prefix = self::prefix();
        $groups = [];
        $addGroup = static function (string $key, string $title, string $kind, array $rows) use (&$groups): void {
            $groups[$key] = ['title' => $title, 'kind' => $kind, 'rows' => $rows];
        };

        // ---- Database tables ----
        $tableRows = self::query("SELECT TABLE_NAME AS t, ENGINE AS engine, TABLE_ROWS AS r, "
            . "(data_length + index_length) AS bytes FROM information_schema.TABLES "
            . "WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME");
        $coreTables = array_flip(ZenxSystemInspectionBaseline::coreTables());
        $bundledTables = array_flip(ZenxSystemInspectionBaseline::bundledTables());
        $presentTables = [];
        $addedTables = [];
        $unprefixed = [];
        foreach ($tableRows as $t) {
            $name = (string)$t['t'];
            $bare = $name;
            if ($prefix !== '') {
                if (strpos($name, $prefix) === 0) $bare = substr($name, strlen($prefix));
                else $unprefixed[] = $name;
            }
            $presentTables[$bare] = true;
            if (isset($coreTables[$bare]) || isset($bundledTables[$bare])) continue;
            $addedTables[] = self::row($name,
                ($t['engine'] ?: 'view') . ', ~' . number_format((int)$t['r']) . ' rows, ' . self::humanSize($t['bytes']),
                'info', self::likelyOwner($bare));
        }
        $missingCore = [];
        foreach (ZenxSystemInspectionBaseline::coreTables() as $t) {
            if (!isset($presentTables[$t])) {
                $missingCore[] = self::row('Missing core table: ' . $prefix . $t, 'not in database', 'bad',
                    'A default install has this table. Its absence can break core features; restore from a backup or the installer SQL.');
            }
        }
        foreach ($unprefixed as $name) {
            $missingCore[] = self::row('Table without DB prefix: ' . $name, 'no "' . $prefix . '" prefix', 'warn',
                'Every Zen Cart table normally carries the DB_PREFIX. This may be a leftover or another app sharing the database.');
        }

        // ---- Admin pages ----
        $pageRows = self::query("SELECT p.page_key, p.main_page, p.page_params, p.menu_key, p.display_on_menu, "
            . "(SELECT COUNT(*) FROM " . $prefix . "admin_pages_to_profiles pp WHERE pp.page_key = p.page_key) AS profiles "
            . "FROM " . $prefix . "admin_pages p ORDER BY p.menu_key, p.page_key");
        $corePages = array_flip(ZenxSystemInspectionBaseline::coreAdminPages());
        $bundledPages = array_flip(ZenxSystemInspectionBaseline::bundledAdminPages());
        $pageFiles = self::adminPageFiles($catalog, $admin);
        $presentPages = [];
        $addedPages = [];
        $pageAnomalies = [];
        $configMenuGids = [];
        foreach ($pageRows as $p) {
            $key = (string)$p['page_key'];
            $presentPages[$key] = true;
            if (preg_match('/(?:^|&)gID=(\d+)/', (string)$p['page_params'], $mm)) {
                $configMenuGids[(int)$mm[1]] = $key;
            }
            $mainPage = (string)$p['main_page'];
            $resolved = defined($mainPage) ? (string)constant($mainPage) : $mainPage;
            $fileBase = basename(str_replace('.php', '', $resolved));
            if ($fileBase !== '' && !isset($pageFiles[$fileBase])) {
                $pageAnomalies[] = self::row('Admin page file missing: ' . $key,
                    $resolved . '.php not found in admin or plugin admin folders', 'warn',
                    'Menu key "' . $p['menu_key'] . '". The page registration exists but its file is gone — a leftover from a removed plugin, or a broken install.');
            }
            if (isset($corePages[$key]) || isset($bundledPages[$key])) continue;
            $addedPages[] = self::row($key,
                'menu: ' . $p['menu_key'] . ($p['display_on_menu'] === 'Y' ? '' : ' (hidden)') . ', file: ' . $resolved . '.php',
                'info', self::likelyOwner($key));
        }
        foreach (ZenxSystemInspectionBaseline::coreAdminPages() as $key) {
            if (!isset($presentPages[$key])) {
                $missingCore[] = self::row('Missing core admin page: ' . $key, 'not registered in admin_pages', 'warn',
                    'A default install registers this page. A missing registration hides a core screen from the menu.');
            }
        }

        // ---- Configuration groups ----
        $groupRows = self::query("SELECT g.configuration_group_id AS id, g.configuration_group_title AS title, "
            . "g.visible, (SELECT COUNT(*) FROM " . $prefix . "configuration c "
            . "WHERE c.configuration_group_id = g.configuration_group_id) AS keys_count "
            . "FROM " . $prefix . "configuration_group g ORDER BY g.configuration_group_id");
        $addedGroups = [];
        $groupAnomalies = [];
        // Encapsulated plugins manage their settings from their own admin
        // page, not a Configuration gID menu page. A group whose title
        // matches an installed plugin is managed, not orphaned.
        $normalize = static fn(string $v): string => strtolower(preg_replace('/[^a-z0-9]/', '', $v));
        $managedNames = [];
        foreach (self::query("SELECT unique_key, name FROM " . $prefix . "plugin_control") as $pc) {
            $managedNames[] = $normalize((string)$pc['name']);
            $managedNames[] = $normalize((string)$pc['unique_key']);
        }
        $presentGroupIds = [];
        foreach ($groupRows as $g) {
            $id = (int)$g['id'];
            $presentGroupIds[$id] = true;
            $isCore = isset(ZenxSystemInspectionBaseline::CORE_CONFIG_GROUPS[$id]);
            $hasMenu = isset($configMenuGids[$id]);
            if (!$isCore) {
                $addedGroups[] = self::row((string)$g['title'],
                    'group ' . $id . ', ' . number_format((int)$g['keys_count']) . ' settings, '
                    . ((int)$g['visible'] === 1 ? 'visible' : 'hidden') . ', menu page: ' . ($hasMenu ? 'yes' : 'no'),
                    'info', self::likelyOwner((string)$g['title']));
            }
            $groupNorm = $normalize((string)$g['title']);
            $managedElsewhere = false;
            foreach ($managedNames as $mn) {
                if ($mn !== '' && ($mn === $groupNorm || strpos($mn, $groupNorm) !== false || strpos($groupNorm, $mn) !== false)) {
                    $managedElsewhere = true;
                    break;
                }
            }
            if ((int)$g['visible'] === 1 && !$hasMenu && !$managedElsewhere) {
                $groupAnomalies[] = self::row('Configuration group with no menu page: ' . $g['title'],
                    'group ' . $id . ' is visible but no admin page links to gID=' . $id, 'warn',
                    'Its ' . number_format((int)$g['keys_count']) . ' settings cannot be reached from the Configuration menu — usually an incomplete plugin install/upgrade or a removed menu registration.');
            }
            if ((int)$g['keys_count'] === 0) {
                $groupAnomalies[] = self::row('Empty configuration group: ' . $g['title'],
                    'group ' . $id . ' has no settings', 'warn',
                    'An empty group is normally a leftover from an uninstalled plugin.');
            }
        }
        foreach (ZenxSystemInspectionBaseline::CORE_CONFIG_GROUPS as $id => $title) {
            if (!isset($presentGroupIds[$id])) {
                $missingCore[] = self::row('Missing core configuration group: ' . $title,
                    'group ' . $id . ' not in configuration_group', 'warn',
                    'A default install has this group; its settings screen will be missing or broken.');
            }
        }
        $orphanKeys = self::query("SELECT c.configuration_key AS k, c.configuration_group_id AS gid FROM "
            . $prefix . "configuration c LEFT JOIN " . $prefix . "configuration_group g "
            . "ON g.configuration_group_id = c.configuration_group_id "
            . "WHERE g.configuration_group_id IS NULL ORDER BY c.configuration_key LIMIT 50");
        foreach ($orphanKeys as $ok) {
            $groupAnomalies[] = self::row('Setting in missing group: ' . $ok['k'],
                'configuration_group_id ' . $ok['gid'] . ' does not exist', 'warn',
                'The setting still loads, but it cannot be edited in admin. Key name only shown; values are never read.');
        }

        // ---- Modules (shipping / payment / order total) ----
        $moduleFiles = self::moduleFiles($catalog);
        $installed = self::installedModules();
        $coreModules = [
            'shipping' => array_flip(ZenxSystemInspectionBaseline::CORE_SHIPPING_MODULES),
            'payment' => array_flip(ZenxSystemInspectionBaseline::CORE_PAYMENT_MODULES),
            'order_total' => array_flip(ZenxSystemInspectionBaseline::CORE_ORDER_TOTAL_MODULES),
        ];
        $kindLabels = ['shipping' => 'Shipping', 'payment' => 'Payment', 'order_total' => 'Order total'];
        $addedModules = [];
        $moduleAnomalies = [];
        foreach ($moduleFiles as $kind => $mods) {
            $bundled = array_flip(ZenxSystemInspectionBaseline::bundledModules()[$kind] ?? []);
            foreach ($mods as $code => $where) {
                if (isset($coreModules[$kind][$code]) || isset($bundled[$code])) continue;
                $addedModules[] = self::row($kindLabels[$kind] . ': ' . $code,
                    (in_array($code, $installed[$kind], true) ? 'installed' : 'not installed') . ', ' . $where,
                    'info', self::likelyOwner($code));
            }
            foreach ($coreModules[$kind] as $code => $_) {
                if (!isset($mods[$code])) {
                    $missingCore[] = self::row('Missing core ' . strtolower($kindLabels[$kind]) . ' module file: ' . $code,
                        'includes/modules/' . $kind . '/' . $code . '.php not found', 'warn',
                        'A default install ships this module file, even if the module is not installed.');
                }
            }
            foreach ($installed[$kind] as $code) {
                if (!isset($mods[$code])) {
                    $moduleAnomalies[] = self::row('Installed ' . strtolower($kindLabels[$kind]) . ' module file missing: ' . $code,
                        'listed as installed but no module file found', 'bad',
                        'Checkout can fail when an installed module file is gone. Restore the file or uninstall the module in admin.');
                }
            }
        }

        // ---- Encapsulated plugins ----
        $controlRows = self::query("SELECT unique_key, name, version, status FROM "
            . $prefix . "plugin_control ORDER BY name");
        $control = [];
        foreach ($controlRows as $c) $control[(string)$c['unique_key']] = $c;
        $bundledPlugins = array_flip(ZenxSystemInspectionBaseline::bundledPlugins());
        $addedPlugins = [];
        $pluginAnomalies = [];
        $folders = [];
        if (is_dir($catalog . 'zc_plugins')) {
            foreach (scandir($catalog . 'zc_plugins') ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || !is_dir($catalog . 'zc_plugins/' . $entry)) continue;
                $folders[$entry] = true;
                $versions = [];
                foreach (scandir($catalog . 'zc_plugins/' . $entry) ?: [] as $v) {
                    if ($v !== '.' && $v !== '..' && is_dir($catalog . 'zc_plugins/' . $entry . '/' . $v)) $versions[] = $v;
                }
                if (!isset($bundledPlugins[$entry])) {
                    $state = isset($control[$entry])
                        ? ((int)$control[$entry]['status'] === 1 ? 'enabled' : 'disabled') . ' ' . $control[$entry]['version']
                        : 'not installed';
                    $addedPlugins[] = self::row($entry,
                        $state . ', folder version(s): ' . ($versions ? implode(', ', $versions) : 'none'),
                        'info', self::likelyOwner($entry));
                }
                if (!isset($control[$entry]) && !isset($bundledPlugins[$entry])) {
                    $pluginAnomalies[] = self::row('Plugin folder not installed: ' . $entry,
                        'zc_plugins/' . $entry . ' exists but has no plugin_control row', 'warn',
                        'Either it was never installed, or its install record was removed. Install it in Plugin Manager or delete the leftover folder.');
                }
            }
        }
        foreach ($control as $key => $c) {
            if (!isset($folders[$key])) {
                $pluginAnomalies[] = self::row('Installed plugin folder missing: ' . $c['name'],
                    'plugin_control lists ' . $key . ' ' . $c['version'] . ' but zc_plugins/' . $key . ' is gone', 'bad',
                    'The store may try to load files that no longer exist. Restore the folder or uninstall the plugin.');
            }
        }

        // ---- Templates ----
        $addedTemplates = [];
        $coreTemplates = array_flip(ZenxSystemInspectionBaseline::CORE_TEMPLATES);
        if (is_dir($catalog . 'includes/templates')) {
            foreach (scandir($catalog . 'includes/templates') ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || !is_dir($catalog . 'includes/templates/' . $entry)) continue;
                if (isset($coreTemplates[$entry])) continue;
                $addedTemplates[] = self::row($entry, 'includes/templates/' . $entry, 'info', self::likelyOwner($entry));
            }
        }

        // Anomalies first, then additions — same order on screen and in the report.
        $addGroup('missing_core', 'Anomalies — missing or unexpected core items', 'anomaly', $missingCore);
        $addGroup('config_group_anomalies', 'Anomalies — configuration groups', 'anomaly', $groupAnomalies);
        $addGroup('admin_page_anomalies', 'Anomalies — admin pages', 'anomaly', $pageAnomalies);
        $addGroup('module_anomalies', 'Anomalies — modules', 'anomaly', $moduleAnomalies);
        $addGroup('plugin_anomalies', 'Anomalies — plugins', 'anomaly', $pluginAnomalies);
        $addGroup('added_admin_pages', 'Added admin pages', 'addition', $addedPages);
        $addGroup('added_tables', 'Added database tables', 'addition', $addedTables);
        $addGroup('added_modules', 'Added modules (shipping / payment / order total)', 'addition', $addedModules);
        $addGroup('added_config_groups', 'Added configuration groups', 'addition', $addedGroups);
        $addGroup('added_plugins', 'Added encapsulated plugins', 'addition', $addedPlugins);
        $addGroup('added_templates', 'Added templates', 'addition', $addedTemplates);

        $summary = ['anomalies' => 0, 'additions' => 0];
        foreach ($groups as $g) {
            $summary[$g['kind'] === 'anomaly' ? 'anomalies' : 'additions'] += count($g['rows']);
        }
        return $cache = [
            'zc_version' => self::zcVersion(),
            'baseline_version' => ZenxSystemInspectionBaseline::baselineVersion(),
            'summary' => $summary,
            'groups' => $groups,
        ];
    }

    /** Flattened additions/anomalies rows for the dashboard counts and text report. */
    public static function additions(): array
    {
        $report = self::additionsReport();
        $rows = [];
        $rows[] = self::row('This store is presently using Zen Cart version', $report['zc_version'], 'info',
            'Compared against a default Zen Cart ' . $report['baseline_version'] . ' install. '
            . 'This report shows additions or anomalies, indicating differences from a default Zen Cart install.');
        $rows[] = self::row('Additions vs default install', number_format($report['summary']['additions']), 'info',
            'Admin pages, tables, modules, configuration groups, plugins and templates a default install does not have.');
        $rows[] = self::row('Anomalies vs default install', number_format($report['summary']['anomalies']),
            $report['summary']['anomalies'] > 0 ? 'warn' : 'ok',
            $report['summary']['anomalies'] > 0 ? 'See the Additions & Anomalies tab for each item and what to do about it.' : '');
        foreach ($report['groups'] as $g) {
            if (!$g['rows']) continue;
            $rows[] = self::row($g['title'], number_format(count($g['rows'])) . ' item(s)', 'info');
            foreach ($g['rows'] as $r) {
                $rows[] = self::row($g['title'] . ' — ' . $r['label'], $r['value'], $r['status'], $r['note']);
            }
        }
        return $rows;
    }

    // ------------------------------------------------------------------
    public static function sections(): array
    {
        $all = [
            'overview' => ['Overview', 'overview'],
            'extensions' => ['PHP Extensions', 'extensions'],
            'permissions' => ['File Permissions', 'permissions'],
            'configuration' => ['Configuration Health', 'configuration'],
            'plugins' => ['Plugin Inventory', 'plugins'],
            'database' => ['Database', 'database'],
            'security' => ['Security Checks', 'security'],
            'additions' => ['Additions & Anomalies', 'additions'],
        ];
        $enabled = self::enabledSections();
        $out = [];
        foreach ($all as $key => [$title, $method]) {
            if (!isset($enabled[$key])) continue;
            $out[$key] = ['title' => $title, 'rows' => self::$method()];
        }
        return $out;
    }

    public static function healthSummary(array $sections): array
    {
        $counts = ['ok' => 0, 'warn' => 0, 'bad' => 0, 'info' => 0];
        foreach ($sections as $section) {
            foreach ($section['rows'] as $r) {
                if (isset($counts[$r['status']])) $counts[$r['status']]++;
            }
        }
        return $counts;
    }

    /** Always-on credential redaction for report text. */
    public static function redact(string $text): string
    {
        $patterns = [
            '/(password|passwd|pwd|secret|token|api[_-]?key|access[_-]?key|private[_-]?key|authorization)\s*[:=]\s*\S+/i' => '$1=[redacted]',
            '/(DB_SERVER_PASSWORD|DB_SERVER_USERNAME)\b[^\n]*/i' => '$1 [redacted]',
            '/\b(sk|pk)_(live|test)_[A-Za-z0-9]+\b/' => '[redacted]',
            '/\bAKIA[0-9A-Z]{16}\b/' => '[redacted]',
            '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s' => '[redacted private key]',
        ];
        foreach ($patterns as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }
        return $text;
    }

    public static function reportText(array $sections): string
    {
        $lines = [];
        $lines[] = 'zenX System Inspection report ' . self::VERSION;
        $lines[] = 'Generated: ' . date('Y-m-d H:i:s T');
        $lines[] = 'Store: ' . (defined('HTTP_SERVER') ? HTTP_SERVER : 'unknown');
        $lines[] = 'Note: passwords, keys and tokens are never included in this report.';
        $lines[] = str_repeat('=', 72);
        foreach ($sections as $section) {
            $lines[] = '';
            $lines[] = strtoupper($section['title']);
            $lines[] = str_repeat('-', 72);
            foreach ($section['rows'] as $r) {
                $flag = ['ok' => 'OK  ', 'warn' => 'WARN', 'bad' => 'FAIL', 'info' => 'INFO'][$r['status']] ?? 'INFO';
                $lines[] = '[' . $flag . '] ' . $r['label'] . ': ' . $r['value'];
                if ($r['note'] !== '') $lines[] = '       ' . $r['note'];
            }
        }
        $lines[] = '';
        $lines[] = 'End of report.';
        return self::redact(implode("\n", $lines) . "\n");
    }
}
