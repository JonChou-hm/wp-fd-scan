<?php
if (!defined('ABSPATH')) exit;

class WPMM_Configuration_Security {

    const TABLE = 'wpmm_config_findings';

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            check_key VARCHAR(100) NOT NULL,
            severity VARCHAR(20) NOT NULL,
            description TEXT NOT NULL,
            recommendation TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        dbDelta($sql);
    }

    public static function init() {
        add_action('admin_post_wpmm_scan_configuration', [__CLASS__, 'handle_scan']);
        add_action('admin_post_wpmm_config_status', [__CLASS__, 'handle_update_status']);
    }

    protected static function add_finding($key, $severity, $description, $recommendation) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE, [
            'check_key'      => $key,
            'severity'       => $severity,
            'description'    => $description,
            'recommendation' => $recommendation,
            'status'         => 'open',
            'created_at'     => current_time('mysql', true),
        ]);
    }

    public static function run_scan() {
        global $wpdb;
        $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $wpdb->prefix . self::TABLE));

        self::check_debug_settings();
        self::check_default_salts();
        self::check_wp_config_constants();
        self::check_htaccess();
        self::check_php_settings();
        self::check_bootstrap_backdoors();

        update_option('wpmm_config_last_scan', current_time('mysql', true));

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('configuration_scanned', 'site', 'Configuration security scan completed');
        }
    }

    protected static function check_debug_settings() {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $log_exposed = false;
            if (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                $log_path = (WP_DEBUG_LOG === true) ? WP_CONTENT_DIR . '/debug.log' : WP_DEBUG_LOG;
                if (is_file($log_path)) {
                    $response = wp_remote_get(content_url('debug.log'), ['timeout' => 5]);
                    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                        $log_exposed = true;
                    }
                }
            }
            $is_local = function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local';
            if (!$is_local || $log_exposed) {
                self::add_finding('wp_debug', $log_exposed ? 'critical' : 'medium',
                    'WP_DEBUG is enabled on what appears to be a live site' . ($log_exposed ? ', and the debug log is publicly accessible' : ''),
                    'Disable WP_DEBUG on production sites, or at minimum ensure wp-content/debug.log cannot be accessed directly.');
            }
        }
        if (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) {
            self::add_finding('script_debug', 'low', 'SCRIPT_DEBUG is enabled', 'Disable SCRIPT_DEBUG on production sites.');
        }
    }

protected static function check_default_salts() {
        $salt_constants = ['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'];
        $placeholder_markers = ['put your unique phrase here', 'generate-key.php'];

        foreach ($salt_constants as $const) {
            if (!defined($const)) continue;
            $value = constant($const);
            foreach ($placeholder_markers as $marker) {
                if (stripos($value, $marker) !== false) {
                    self::add_finding('default_salts', 'critical',
                        "The $const security key still contains the default placeholder text",
                        'Generate fresh unique keys from https://api.wordpress.org/secret-key/1.1/salt/ and update wp-config.php.');
                    return; 
                }
            }
        }
    }

    protected static function check_wp_config_constants() {
        if (defined('DISALLOW_FILE_EDIT') && !DISALLOW_FILE_EDIT) {
            self::add_finding('file_edit', 'low', 'DISALLOW_FILE_EDIT is explicitly set to false', 'Remove this line, or set it to true / enable "Disable File Editor" in the Hardening Center.');
        }
        if (defined('WP_ALLOW_MULTISITE') && WP_ALLOW_MULTISITE && !is_multisite()) {
            self::add_finding('multisite', 'low', 'WP_ALLOW_MULTISITE is enabled but this is not a multisite install', 'Remove this constant if multisite is not actually being used.');
        }
        if (defined('FS_METHOD') && FS_METHOD === 'direct') {

self::add_finding('fs_method', 'low', "FS_METHOD is set to 'direct'",
                'This is normal on many hosts, but means WordPress (and anything running as WordPress) can write files without any additional prompt. No action needed if you trust your hosting environment.');
        }
    }

    protected static function check_htaccess() {
        $path = ABSPATH . '.htaccess';
        if (!is_file($path)) return;
        $content = WPMM_FS::read($path);
        if ($content === false) return;

        if (preg_match('/RewriteRule[^\n]*https?:\/\/(?!' . preg_quote(wp_parse_url(home_url(), PHP_URL_HOST), '/') . ')/i', $content)) {
            self::add_finding('htaccess_redirect', 'high', 'An unexpected redirect rule to an external domain was found in .htaccess',
                'Review .htaccess for injected redirect rules pointing to a different domain.');
        }
    }

protected static function check_bootstrap_backdoors() {
        $targets = [];
        foreach (glob(ABSPATH . '.env*') as $f) $targets[] = $f;
        foreach (glob(ABSPATH . '.user.ini') as $f) $targets[] = $f;
        foreach (glob(WP_CONTENT_DIR . '/.user.ini') as $f) $targets[] = $f;

        foreach ($targets as $path) {
            if (!is_file($path)) continue;
            $content = WPMM_FS::read($path);
            if ($content === false) continue;

            if (preg_match('/<\?php|<\?=/i', $content)) {
                self::add_finding('bootstrap_backdoor', 'critical',
                    basename($path) . ' contains PHP code - this file type should only ever contain plain configuration values, never executable PHP',
                    'Review this file immediately - a plain .env/.user.ini file should never contain a <?php tag. Remove the injected code and confirm no other mechanism is set up to execute it.');
            }
        }
    }

    protected static function check_php_settings() {
        if (ini_get('display_errors')) {
            self::add_finding('php_display_errors', 'medium', 'PHP display_errors is enabled',
                'Disable display_errors in production (php.ini or .user.ini) - error output can reveal file paths and other internal details.');
        }
        if (ini_get('allow_url_include')) {
            self::add_finding('php_allow_url_include', 'critical', 'PHP allow_url_include is enabled',
                'Disable allow_url_include immediately - this setting makes remote file inclusion (RFI) attacks possible.');
        }
    }

    public static function get_findings($status = null) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        if ($status) {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE status = %s ORDER BY FIELD(severity,'critical','high','medium','low')", $status), ARRAY_A);
        }
        return $wpdb->get_results("SELECT * FROM $table ORDER BY FIELD(severity,'critical','high','medium','low')", ARRAY_A);
    }

    public static function handle_scan() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_scan_configuration');
        self::run_scan();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=configuration&scanned=1'));
        exit;
    }

    public static function handle_update_status() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_config_status');
        global $wpdb;
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $status = isset($_POST['status']) ? sanitize_key($_POST['status']) : '';
        if ($id && in_array($status, ['open', 'ignored', 'resolved'], true)) {
            $wpdb->update($wpdb->prefix . self::TABLE, ['status' => $status], ['id' => $id]);
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=configuration'));
        exit;
    }
}
