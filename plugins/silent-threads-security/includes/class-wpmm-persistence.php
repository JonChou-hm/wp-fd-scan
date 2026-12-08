<?php
if (!defined('ABSPATH')) exit;

class WPMM_Persistence_Scanner {

    const TABLE_FINDINGS = 'wpmm_persistence_findings';
    const TABLE_DROPIN_BASELINE = 'wpmm_dropin_baseline';
    const TABLE_CRON_BASELINE = 'wpmm_cron_baseline';

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        $findings = $wpdb->prefix . self::TABLE_FINDINGS;
        $sql1 = "CREATE TABLE $findings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            category VARCHAR(50) NOT NULL,
            item VARCHAR(255) NOT NULL,
            evidence TEXT NOT NULL,
            risk VARCHAR(20) NOT NULL,
            confidence VARCHAR(20) NOT NULL DEFAULT 'medium',
            recommendation TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        $dropins = $wpdb->prefix . self::TABLE_DROPIN_BASELINE;
        $sql2 = "CREATE TABLE $dropins (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            file_path VARCHAR(255) NOT NULL,
            file_hash CHAR(64) NOT NULL,
            first_seen DATETIME NOT NULL,
            last_modified DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY file_path_unique (file_path)
        ) $charset_collate;";

        $cron = $wpdb->prefix . self::TABLE_CRON_BASELINE;
        $sql3 = "CREATE TABLE $cron (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            hook VARCHAR(255) NOT NULL,
            callback_signature VARCHAR(255) NOT NULL,
            first_seen DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY hook_unique (hook)
        ) $charset_collate;";

        dbDelta($sql1);
        dbDelta($sql2);
        dbDelta($sql3);
    }

    public static function init() {
        add_action('admin_post_wpmm_scan_persistence', [__CLASS__, 'handle_scan']);
        add_action('admin_post_wpmm_persistence_status', [__CLASS__, 'handle_update_status']);
    }

    protected static function add_finding($category, $item, $evidence, $risk, $confidence, $recommendation) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE_FINDINGS, [
            'category'       => $category,
            'item'           => $item,
            'evidence'       => $evidence,
            'risk'           => $risk,
            'confidence'     => $confidence,
            'recommendation' => $recommendation,
            'status'         => 'open',
            'created_at'     => current_time('mysql', true),
        ]);

        if ($risk === 'critical' && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', "Persistence mechanism found: $item - $evidence", 'critical');
        }
    }

    public static function run_scan() {
        global $wpdb;
        $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $wpdb->prefix . self::TABLE_FINDINGS));

        self::check_mu_plugins_and_dropins();
        self::check_cron_events();
        self::check_suspicious_autoload_options();
        self::check_important_files();
        self::check_hidden_plugins();
        self::check_theme_bootstrap_persistence();

        update_option('wpmm_persistence_last_scan', current_time('mysql', true));

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('persistence_scanned', 'site', 'Persistence scan completed');
        }
    }

protected static function known_dropins() {
        return ['object-cache.php', 'advanced-cache.php', 'db.php', 'install.php', 'maintenance.php', 'sunrise.php', 'wp-atomic.php', 'wp-cache.php'];
    }

    protected static function check_mu_plugins_and_dropins() {
        global $wpdb;
        $baseline_table = $wpdb->prefix . self::TABLE_DROPIN_BASELINE;

        $paths = [];

        $mu_dir = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : null;
        if ($mu_dir && is_dir($mu_dir)) {
            foreach (glob($mu_dir . '/*.php') ?: [] as $file) {
                $paths[] = $file;
            }
        }
        foreach (self::known_dropins() as $dropin) {
            $full = WP_CONTENT_DIR . '/' . $dropin;
            if (is_file($full)) $paths[] = $full;
        }

        $now = current_time('mysql', true);
        $seen_paths = [];
        foreach ($paths as $full_path) {
            $relative = str_replace(ABSPATH, '', $full_path);
            $seen_paths[] = $relative;
            $content = WPMM_FS::read($full_path);
            if ($content === false) continue;
            $hash = hash('sha256', $content);
            $mtime = gmdate('Y-m-d H:i:s', filemtime($full_path));

            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $baseline_table WHERE file_path = %s", $relative), ARRAY_A);

            if (!$existing) {
                $wpdb->insert($baseline_table, ['file_path' => $relative, 'file_hash' => $hash, 'first_seen' => $now, 'last_modified' => $mtime]);
                self::add_finding('hidden_component', $relative,
                    'A new MU-plugin or drop-in file appeared that was not present in the trusted baseline',
                    'high', 'medium', 'Review this file manually - MU-plugins and drop-ins load before normal plugin security checks and are a common persistence location.');
            } elseif ($existing['file_hash'] !== $hash) {
                $wpdb->update($baseline_table, ['file_hash' => $hash, 'last_modified' => $mtime], ['id' => $existing['id']]);
                self::add_finding('hidden_component', $relative,
                    'This MU-plugin/drop-in file changed since it was first seen',
                    'high', 'medium', 'Review the change - unexpected modifications here are a strong persistence indicator.');
            }
        }

$all_tracked = $wpdb->get_col("SELECT file_path FROM $baseline_table");
        foreach ($all_tracked as $tracked_path) {
            if (!in_array($tracked_path, $seen_paths, true)) {
                $wpdb->delete($baseline_table, ['file_path' => $tracked_path]);
                if (class_exists('WPMM_Activity_Log')) {
                    WPMM_Activity_Log::log('hidden_component_removed', $tracked_path, 'This MU-plugin/drop-in file no longer exists and was removed from tracking');
                }
            }
        }
    }

protected static function describe_callback($callback) {
        if (is_string($callback)) {
            return function_exists($callback) ? "function: $callback" : "unknown function: $callback";
        }
        if (is_array($callback) && count($callback) === 2) {
            $class = is_object($callback[0]) ? get_class($callback[0]) : $callback[0];
            return "method: {$class}::{$callback[1]}";
        }
        if ($callback instanceof Closure) {
            return 'anonymous closure';
        }
        return 'unresolvable callback';
    }

    protected static function check_cron_events() {
        global $wpdb;
        $baseline_table = $wpdb->prefix . self::TABLE_CRON_BASELINE;
        $crons = _get_cron_array();
        if (!is_array($crons)) return;

        $now = current_time('mysql', true);

        foreach ($crons as $timestamp => $hooks) {
            foreach ($hooks as $hook => $events) {
                foreach ($events as $event) {
                    $callbacks = $wp_filter = $GLOBALS['wp_filter'][$hook] ?? null;
                    $callback_desc = 'no callback registered (orphaned event)';
                    $confidence = 'medium';

                    if ($callbacks instanceof WP_Hook) {
                        $descs = [];
                        foreach ($callbacks->callbacks as $priority => $fns) {
                            foreach ($fns as $fn) {
                                $descs[] = self::describe_callback($fn['function']);
                            }
                        }
                        $callback_desc = implode(', ', $descs);
                    }

                    $signature = substr(md5($hook . '|' . $callback_desc), 0, 32);
                    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $baseline_table WHERE hook = %s", $hook), ARRAY_A);

                    $is_suspicious_name = (bool) preg_match('/_[0-9]{4,}$|^wp_[a-z]+_[0-9a-f]{6,}$/i', $hook);
                    $has_no_callback = (strpos($callback_desc, 'no callback registered') === 0);
                    $has_unknown_function = (strpos($callback_desc, 'unknown function') !== false);

                    if (!$existing) {
                        $wpdb->insert($baseline_table, ['hook' => $hook, 'callback_signature' => $signature, 'first_seen' => $now]);

                        if ($has_no_callback || $has_unknown_function || $is_suspicious_name) {
                            self::add_finding('cron', $hook,
                                "Callback: $callback_desc" . ($is_suspicious_name ? ' (randomized-looking hook name)' : ''),
                                $has_no_callback ? 'high' : 'medium',
                                $has_no_callback ? 'medium' : 'low',
                                'Investigate this scheduled event - orphaned callbacks or unusual naming can indicate a backdoor re-installer.');
                        }
                    } elseif ($existing['callback_signature'] !== $signature) {
                        $wpdb->update($baseline_table, ['callback_signature' => $signature], ['id' => $existing['id']]);
                        self::add_finding('cron', $hook,
                            "This cron event's callback changed. Now: $callback_desc",
                            'high', 'medium', 'A cron event whose callback changed after being baselined is worth investigating.');
                    }
                }
            }
        }
    }

protected static function check_suspicious_autoload_options() {
        global $wpdb;
        $options = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE autoload NOT IN ('no','off')", ARRAY_A
        );

        foreach ($options as $row) {

if (class_exists('WPMM_Detector')) {
                $matches = WPMM_Detector::scan_content($row['option_value'], false);
                foreach ($matches as $m) {
                    if (in_array($m['severity'], ['critical', 'high'], true)) {
                        self::add_finding('suspicious_option', $row['option_name'],
                            $m['reason'], 'critical', 'high',
                            'This autoloaded option contains code-execution patterns - review via the Database Scanner and remove if malicious.');
                    }
                }
            }
        }
    }

protected static function check_important_files() {
        $files = ['wp-config.php', '.htaccess', '.user.ini'];
        foreach ($files as $file) {
            $path = ABSPATH . $file;
            if (!is_file($path)) continue;
            $content = WPMM_FS::read($path);
            if ($content === false) continue;

            if (class_exists('WPMM_Detector')) {
                $matches = WPMM_Detector::scan_content($content, false);
                foreach ($matches as $m) {
                    if (in_array($m['severity'], ['critical', 'high'], true)) {
                        self::add_finding('important_file', $file, $m['reason'], 'critical', 'high',
                            "$file contains code-execution patterns that shouldn't normally be there - review immediately.");
                    }
                }
            }

            if ($file === '.htaccess' && preg_match('/AddType\s+application\/x-httpd-php\s+\.(jpg|png|gif|txt)/i', $content)) {
                self::add_finding('important_file', '.htaccess',
                    'Directive found that makes image/text files execute as PHP',
                    'critical', 'high', 'Remove this directive - it is a common technique to disguise a webshell as a media file.');
            }

if (in_array($file, ['.htaccess', '.user.ini'], true)) {
                self::check_config_persistence_directives($file, $content);
            }
        }

foreach (['uploads', 'uploads/2024', 'uploads/2025', 'uploads/2026'] as $subdir) {
            foreach (['.htaccess', '.user.ini'] as $fname) {
                $path = WP_CONTENT_DIR . '/' . $subdir . '/' . $fname;
                if (!is_file($path)) continue;
                $content = WPMM_FS::read($path);
                if ($content === false) continue;
                self::add_finding('important_file', "wp-content/$subdir/$fname",
                    'A configuration file exists inside the uploads directory, which should only ever contain media - WordPress never creates one here itself',
                    'high', 'standard',
                    'Review this file immediately. If it enables PHP execution or contains a rewrite/redirect rule, it is almost certainly malicious - uploads/ is not meant to run code.');
                self::check_config_persistence_directives("wp-content/$subdir/$fname", $content);
            }
        }
    }

protected static function check_config_persistence_directives($file_label, $content) {
        $checks = [
            '/AddHandler\s+.*php/i' =>
                'AddHandler directive found that maps a file extension to the PHP handler - if this covers an extension used by uploaded files (images, documents), it can make WordPress execute an uploaded "image" as code',
            '/SetHandler\s+.*php/i' =>
                'SetHandler directive found that forces requests to run through the PHP handler - the same effect as AddHandler, via a different Apache directive',
            '/<FilesMatch[^>]*\.(jpe?g|png|gif|pdf|txt|zip)[^>]*>[\s\S]{0,200}?(SetHandler|AddHandler|php)/i' =>
                'A FilesMatch block appears to enable PHP execution specifically for image/document file extensions - exactly the technique used to let an uploaded webshell disguised as a media file actually run',
            '/auto_prepend_file\s*=/i' =>
                'auto_prepend_file directive found - this silently runs an attacker-chosen PHP file before EVERY single page request on the site, without that file ever needing to be directly requested or linked anywhere',
            '/auto_append_file\s*=/i' =>
                'auto_append_file directive found - this silently runs an attacker-chosen PHP file after every page request completes',
            '/include_path\s*=/i' =>
                'include_path directive found - this can redirect PHP\'s file-lookup to include a malicious file from an unexpected location whenever legitimate code does a relative include/require',
        ];
        foreach ($checks as $pattern => $reason) {
            if (preg_match($pattern, $content)) {
                self::add_finding('important_file', $file_label, $reason, 'critical', 'high',
                    'Review this directive immediately and remove it unless you specifically and intentionally configured it yourself.');
            }
        }
    }

protected static function check_theme_bootstrap_persistence() {
        $theme_root = get_theme_root();

foreach (array_unique([get_stylesheet(), get_template()]) as $theme_slug) {
            $functions_file = $theme_root . '/' . $theme_slug . '/functions.php';
            if (!is_file($functions_file)) continue;

            $content = WPMM_FS::read($functions_file);
            if ($content === false) continue;

            $theme_dir_normalized = wp_normalize_path($theme_root . '/' . $theme_slug);

            if (preg_match_all('/(?:include_once|require_once|include|require)\s*\(?\s*([^;)\n]+)/i', $content, $matches)) {
                foreach ($matches[1] as $arg) {

if (!preg_match('/^[\'"]([^\'"]+)[\'"]$/', trim($arg), $path_match)) continue;
                    $literal_path = $path_match[1];

if (strpos($literal_path, '/') !== 0 && strpos($literal_path, ':') !== 1) continue;
                    $resolved = wp_normalize_path($literal_path);
                    if (strpos($resolved, $theme_dir_normalized) === 0) continue; 

self::add_finding('theme_bootstrap', "themes/{$theme_slug}/functions.php",
                        "This theme's functions.php includes a file from OUTSIDE its own theme folder ({$literal_path}) - loaded on every single page view via this one line, which is a way to keep the actual malicious code somewhere far less obvious than \"inside the active theme\"",
                        'high', 'standard',
                        'Open the referenced file directly and inspect it. If you did not deliberately set this up yourself, remove the include line and the file it points to.');
                }
            }
        }
    }

protected static function check_hidden_plugins() {
        $plugins_dir = WP_PLUGIN_DIR;
        if (!is_dir($plugins_dir)) return;

        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

$raw_found = [];
        foreach (glob($plugins_dir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            foreach (glob($dir . '/*.php') ?: [] as $file) {
                $data = get_plugin_data($file, false, false);
                if (!empty($data['Name'])) {
                    $raw_found[plugin_basename($file)] = $data['Name'];
                }
            }
        }
        
        foreach (glob($plugins_dir . '/*.php') ?: [] as $file) {
            $data = get_plugin_data($file, false, false);
            if (!empty($data['Name'])) {
                $raw_found[plugin_basename($file)] = $data['Name'];
            }
        }

$reported = apply_filters('all_plugins', $raw_found);

        $hidden = array_diff_key($raw_found, $reported);
        foreach ($hidden as $basename => $name) {
            self::add_finding('hidden_plugin', $basename,
                "A plugin file with a genuine WordPress plugin header (\"$name\") exists on disk but does not appear in WordPress's own plugin list - this is the signature of an 'all_plugins' filter being used to hide a plugin from administrators while it continues to run",
                'critical', 'high',
                'Inspect this plugin\'s code directly via file access (not through wp-admin, since it is specifically hidden from that view) and remove it if it is not something you deliberately installed and configured this way.');
        }

self::check_all_plugins_filter_usage();
    }

    protected static function check_all_plugins_filter_usage() {
        $targets = [];
        if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR)) {
            foreach (glob(WPMU_PLUGIN_DIR . '/*.php') ?: [] as $f) $targets[] = $f;
        }
        foreach (get_option('active_plugins', []) as $plugin) {
            $full = WP_PLUGIN_DIR . '/' . $plugin;
            if (is_file($full)) $targets[] = $full;
        }

        foreach ($targets as $file) {

if (strpos($file, WPMM_PLUGIN_DIR) === 0) continue;

            $content = WPMM_FS::read($file);
            if ($content === false) continue;

            if (preg_match('/add_filter\s*\(\s*[\'"]all_plugins[\'"]/', $content)) {
                $relative = str_replace(ABSPATH, '', $file);
                self::add_finding('plugin_list_filter', $relative,
                    'This file registers a filter on \'all_plugins\' - the same mechanism used to hide a plugin from the Plugins screen. A small number of legitimate white-label/client-management tools do this intentionally; this is flagged for review, not automatically treated as malicious',
                    'medium', 'standard',
                    'Confirm this is a deliberate, known feature of this specific plugin/tool. If you don\'t recognize why this file would need to touch the plugin list at all, investigate further.');
            }
        }
    }

    public static function get_findings($status = null) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_FINDINGS;
        if ($status) {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE status = %s ORDER BY FIELD(risk,'critical','high','medium','low')", $status), ARRAY_A);
        }
        return $wpdb->get_results("SELECT * FROM $table ORDER BY FIELD(risk,'critical','high','medium','low')", ARRAY_A);
    }

    public static function get_dropin_baseline() {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY file_path", $wpdb->prefix . self::TABLE_DROPIN_BASELINE), ARRAY_A);
    }

    public static function handle_scan() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_scan_persistence');
        self::run_scan();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=persistence&scanned=1'));
        exit;
    }

    public static function handle_update_status() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_persistence_status');
        global $wpdb;
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $status = isset($_POST['status']) ? sanitize_key($_POST['status']) : '';
        if ($id && in_array($status, ['open', 'ignored', 'resolved'], true)) {
            $wpdb->update($wpdb->prefix . self::TABLE_FINDINGS, ['status' => $status], ['id' => $id]);
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=persistence'));
        exit;
    }
}
