<?php

namespace PopupControl\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Owns the plugin's custom tables. Popups are application/configuration data,
 * not blog content, so they live in dedicated tables instead of post meta.
 */
class Schema
{
    /**
     * Bumped whenever the table structure changes. maybe_upgrade() compares
     * this against the stored option and re-runs dbDelta (which only adds/
     * modifies columns, never drops data) when they differ - the standard
     * WordPress pattern for evolving custom tables after initial install.
     */
    private const DB_VERSION = '1.2.0';
    private const OPTION_DB_VERSION = 'popup_control_db_version';

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $popups_table = $wpdb->prefix . 'popup_control_popups';
        $connections_table = $wpdb->prefix . 'popup_control_connections';

        $popups_sql = "CREATE TABLE {$popups_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            uuid VARCHAR(36) NOT NULL,
            name VARCHAR(191) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            title VARCHAR(191) NOT NULL,
            content LONGTEXT NULL,
            display_rules LONGTEXT NULL,
            design_settings LONGTEXT NULL,
            behavior_settings LONGTEXT NULL,
            disable_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uuid (uuid)
        ) {$charset_collate};";

        $connections_sql = "CREATE TABLE {$connections_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id VARCHAR(64) NOT NULL,
            label VARCHAR(191) NULL,
            access_token_hash CHAR(64) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            telegram_popup_id BIGINT UNSIGNED NULL,
            plan VARCHAR(20) NULL DEFAULT 'FREE_TRIAL',
            trial_ends_at DATETIME NULL,
            last_used_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY access_token_hash (access_token_hash)
        ) {$charset_collate};";

        dbDelta($popups_sql);
        dbDelta($connections_sql);

        self::add_capabilities();

        update_option(self::OPTION_DB_VERSION, self::DB_VERSION);
    }

    /**
     * Runs on every request (cheap: a single option read) and re-runs
     * install() only when the stored DB version is behind. Needed because
     * activation-only hooks don't fire again for sites that already had
     * the plugin active before a new column (disable_at, telegram_popup_id)
     * was introduced.
     */
    public static function maybe_upgrade(): void
    {
        if (get_option(self::OPTION_DB_VERSION) === self::DB_VERSION) {
            return;
        }

        self::install();
    }

    public static function uninstall(): void
    {
        global $wpdb;

        $popups_table = $wpdb->prefix . 'popup_control_popups';
        $connections_table = $wpdb->prefix . 'popup_control_connections';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping this plugin's own custom tables on uninstall; no core WP API exists for this, and caching does not apply to a DDL statement.
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $popups_table));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping this plugin's own custom tables on uninstall; no core WP API exists for this, and caching does not apply to a DDL statement.
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $connections_table));

        delete_option(self::OPTION_DB_VERSION);

        self::remove_capabilities();
    }

    private static function add_capabilities(): void
    {
        $role = get_role('administrator');

        if ($role && !$role->has_cap('manage_popup_control')) {
            $role->add_cap('manage_popup_control');
        }
    }

    private static function remove_capabilities(): void
    {
        $role = get_role('administrator');

        if ($role && $role->has_cap('manage_popup_control')) {
            $role->remove_cap('manage_popup_control');
        }
    }
}
