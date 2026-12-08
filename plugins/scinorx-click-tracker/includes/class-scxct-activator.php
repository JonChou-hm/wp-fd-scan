<?php
/**
 * Activation tasks.
 *
 * @package ClickTrackerByScinorx
 */

if (!defined('ABSPATH')) {
    exit;
}

class SCXCT_Activator
{
    public static function activate()
    {
        global $wpdb;

        $scxct_table_name      = esc_sql(SCXCT_Helpers::clicks_table_name());
        $scxct_charset_collate = $wpdb->get_charset_collate();

        $scxct_sql = "CREATE TABLE {$scxct_table_name} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            click_type VARCHAR(50) NOT NULL DEFAULT 'other',
            tracking_tag VARCHAR(100) DEFAULT '',
            label VARCHAR(190) DEFAULT '',
            target_url TEXT DEFAULT '',
            source_url TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY click_type (click_type),
            KEY tracking_tag (tracking_tag),
            KEY created_at (created_at)
        ) {$scxct_charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($scxct_sql);

        if (false === get_option('scxct_settings')) {
            add_option('scxct_settings', SCXCT_Helpers::default_settings());
        } else {
            update_option('scxct_settings', SCXCT_Helpers::get_settings());
        }

        update_option('scxct_db_version', SCXCT_DB_VERSION);
    }
}
