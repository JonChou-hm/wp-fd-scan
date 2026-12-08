<?php
if (!defined('ABSPATH')) exit;

class WPMM_Database_Write_Guard {

    const TABLE_EVENTS = 'wpmm_db_write_events';

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            category VARCHAR(50) NOT NULL,
            classification VARCHAR(20) NOT NULL,
            actor VARCHAR(255) NOT NULL,
            details TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY classification_idx (classification)
        ) $charset_collate;";
        dbDelta($sql);
    }

    public static function init() {
        add_action('update_option_active_plugins', [__CLASS__, 'on_active_plugins_changed'], 10, 2);
        add_action('wp_create_application_password', [__CLASS__, 'on_application_password_created'], 10, 3);
    }

protected static function classify_context() {
        $user_id = get_current_user_id();
        if ($user_id > 0) {
            $user = get_userdata($user_id);
            $login = $user ? $user->user_login : "user #{$user_id}";
            if (is_admin()) {
                return ['classification' => 'legitimate', 'actor' => "{$login} (via wp-admin)"];
            }
            return ['classification' => 'suspicious', 'actor' => "{$login} (outside wp-admin - e.g. REST API or front-end request)"];
        }
        if (defined('WP_CLI') && WP_CLI) {
            return ['classification' => 'suspicious', 'actor' => 'WP-CLI (no logged-in user)'];
        }
        if (wp_doing_cron()) {
            return ['classification' => 'suspicious', 'actor' => 'a scheduled cron event (no logged-in user)'];
        }
        return ['classification' => 'critical', 'actor' => 'an unidentifiable execution context with no logged-in user, no WP-CLI, and no cron - this is how unauthorized direct code execution (e.g. a webshell) would appear'];
    }

    protected static function record_event($category, $classification, $actor, $details) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        if ($wpdb->get_var("SHOW TABLES LIKE '{$table}'") !== $table) return;

        $wpdb->insert($table, [
            'category' => $category, 'classification' => $classification, 'actor' => $actor,
            'details' => $details, 'created_at' => current_time('mysql', true),
        ]);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('db_write_' . $category, $classification, $details);
        }

        if ($classification === 'critical' && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', "Critical database write detected ({$category}): {$details}", 'critical');
        }
    }

public static function on_active_plugins_changed($old_value, $new_value) {
        $old = is_array($old_value) ? $old_value : [];
        $new = is_array($new_value) ? $new_value : [];
        $added = array_diff($new, $old);
        $removed = array_diff($old, $new);
        if (empty($added) && empty($removed)) return;

        $context = self::classify_context();

        foreach ($added as $plugin) {
            $exists_on_disk = file_exists(WP_PLUGIN_DIR . '/' . $plugin);
            $classification = $context['classification'];
            if (!$exists_on_disk) {
                $classification = 'critical';
            }
            $details = "Plugin activated: {$plugin}" . (!$exists_on_disk ? ' (file does not exist on disk - unexplainable)' : '') . " - by {$context['actor']}.";
            self::record_event('active_plugins', $classification, $context['actor'], $details);
        }
        foreach ($removed as $plugin) {
            self::record_event('active_plugins', $context['classification'], $context['actor'], "Plugin deactivated: {$plugin} - by {$context['actor']}.");
        }
    }

public static function on_application_password_created($user_id, $new_item, $new_password) {
        $user = get_userdata($user_id);
        $login = $user ? $user->user_login : "user #{$user_id}";
        $app_name = $new_item['name'] ?? 'unnamed';
        $is_admin_user = $user && in_array('administrator', (array) $user->roles, true);
        $classification = $is_admin_user ? 'high_risk' : 'suspicious';

        self::record_event(
            'application_password',
            $classification,
            $login,
            "New Application Password (\"{$app_name}\") created for {$login}" . ($is_admin_user ? ' - an administrator account' : '') . '.'
        );
    }

    public static function get_recent_events($classification = null, $limit = 50) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        if ($classification) {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE classification = %s ORDER BY id DESC LIMIT %d", $classification, $limit), ARRAY_A);
        }
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY id DESC LIMIT %d", $limit), ARRAY_A);
    }
}
