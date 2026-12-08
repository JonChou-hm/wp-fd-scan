<?php
if (!defined('ABSPATH')) exit;

class DFUXWHLA_DB {
    public static function activate() {
        self::create_tables();
        update_option('dfuxwhla_db_version', DFUXWHLA_Suite::VERSION, false);
    }

    public static function maybe_upgrade() {
        $v = get_option('dfuxwhla_db_version', '0');
        if (version_compare($v, DFUXWHLA_Suite::VERSION, '<')) {
            self::create_tables();
            update_option('dfuxwhla_db_version', DFUXWHLA_Suite::VERSION, false);
        }
    }

    private static function table($name) {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    public static function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        // Core tables - auth logs only
        $authlogs  = self::table(DFUXWHLA_Suite::TABLE_AUTH_LOGS);

        dbDelta("CREATE TABLE $authlogs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            action VARCHAR(60) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            ip VARCHAR(60) NULL,
            user_agent VARCHAR(255) NULL,
            context LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY action (action),
            KEY created_at (created_at),
            KEY user_id (user_id)
        ) $charset;");
    }
}
