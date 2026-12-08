<?php
if (!defined('ABSPATH')) exit;

class WPMM_Honeypot {

    const OPTION_PATHS = 'wpmm_honeypot_paths';
    const OPTION_ACTIONS = 'wpmm_honeypot_actions';
    const OPTION_LAST_ROTATED = 'wpmm_honeypot_last_rotated';
    const TABLE = 'wpmm_honeypot_hits';

    public static function on_activate() {
        self::create_table();

        if (!get_option(self::OPTION_PATHS)) {
            self::rotate_honeypots();
        }
    }

    public static function create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ip_address VARCHAR(45) NOT NULL,
            honeypot_type VARCHAR(20) NOT NULL,
            target VARCHAR(255) NOT NULL,
            user_agent TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY ip_idx (ip_address)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function init() {
        add_action('init', [__CLASS__, 'check_honeypot_path'], 1);
        add_action('admin_post_wpmm_rotate_honeypots', [__CLASS__, 'handle_rotate']);

        foreach (self::get_ajax_actions() as $action) {
            add_action('wp_ajax_nopriv_' . $action, [__CLASS__, 'trigger_ajax_honeypot']);
            add_action('wp_ajax_' . $action, [__CLASS__, 'trigger_ajax_honeypot']);
        }

        if (!wp_next_scheduled('wpmm_rotate_honeypots_event')) {
            wp_schedule_event(time() + WEEK_IN_SECONDS, 'wpmm_weekly', 'wpmm_rotate_honeypots_event');
        }
        add_action('wpmm_rotate_honeypots_event', [__CLASS__, 'rotate_honeypots']);
    }

protected static function path_pool() {
        return [
            '.env', '.env.bak', '.env.production', 'wp-config.php.bak', 'wp-config.php.old',
            'wp-config.php.save', 'wp-config.bak', 'config.php.bak', 'backup.sql', 'database.sql.gz',
            'wp-content/uploads/shell.php', 'wp-content/uploads/c99.php', 'wp-content/uploads/r57.php',
            'wp-content/uploads/wso.php', 'wp-content/uploads/adminer.php', 'wp-content/debug.log',
            'phpinfo.php', 'info.php', 'test.php', 'xmlrpc.php.bak', '.git/config', '.svn/entries',
        ];
    }

    protected static function ajax_action_pool() {
        return ['debug_console', 'backup_download', 'db_export', 'file_manager', 'system_info', 'admin_tools'];
    }

    public static function get_paths() {
        $paths = get_option(self::OPTION_PATHS, []);
        return is_array($paths) ? $paths : [];
    }

    public static function get_ajax_actions() {
        $actions = get_option(self::OPTION_ACTIONS, []);
        return is_array($actions) ? $actions : [];
    }

public static function rotate_honeypots() {
        $paths = self::path_pool();
        shuffle($paths);
        update_option(self::OPTION_PATHS, array_slice($paths, 0, 10));

        $actions = self::ajax_action_pool();
        shuffle($actions);
        update_option(self::OPTION_ACTIONS, array_slice($actions, 0, 3));

        update_option(self::OPTION_LAST_ROTATED, current_time('mysql', true));

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('honeypot_rotated', 'site', 'Honeypot bait paths/actions were regenerated');
        }
    }

public static function check_honeypot_path() {
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = trim((string) wp_parse_url($uri, PHP_URL_PATH), '/');
        $site_path = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($site_path && strpos($path, $site_path) === 0) {
            $path = trim(substr($path, strlen($site_path)), '/');
        }

        foreach (self::get_paths() as $honeypot_path) {
            if ($path === trim($honeypot_path, '/')) {
                self::trigger('file', $honeypot_path);
                return;
            }
        }
    }

    public static function trigger_ajax_honeypot() {
        $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : 'unknown';
        self::trigger('ajax', $action);
    }

protected static function trigger($type, $target) {
        $ip = class_exists('WPMM_Firewall') ? WPMM_Firewall::get_client_ip() : sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 255) : '';
        $is_trusted_admin = is_user_logged_in() && current_user_can('manage_options');

        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE, [
            'ip_address'     => $ip,
            'honeypot_type'  => $type,
            'target'         => $target,
            'user_agent'     => $ua,
            'created_at'     => current_time('mysql', true),
        ]);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('honeypot_triggered', $ip, "Honeypot hit ($type): $target" . ($is_trusted_admin ? ' - from the logged-in administrator, not blocked' : ''));
        }

        if (!$is_trusted_admin) {
            if (class_exists('WPMM_Firewall')) {
                WPMM_Firewall::block_ip($ip, "Accessed a honeypot $type ($target) - no legitimate visitor has any reason to request this, so this is treated as a confirmed attacker", 'auto', 'honeypot');
            }
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('malware_detected', "Honeypot triggered: $ip accessed a decoy $type ($target) - automatically blocked as a confirmed attacker", 'critical');
            }
        }

status_header(404);
        nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL was not found on this server.</p></body></html>';
        exit;
    }

    public static function get_recent_hits($limit = 50) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        return $wpdb->get_results("SELECT * FROM $table ORDER BY id DESC LIMIT " . (int) $limit, ARRAY_A);
    }

    public static function handle_rotate() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_rotate_honeypots');
        self::rotate_honeypots();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall&honeypot_rotated=1'));
        exit;
    }
}
