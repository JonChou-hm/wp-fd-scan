<?php

namespace JobMonetizer\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Activator {

    public static function activate(): void {
        self::create_tracking_table();
        self::set_default_options();

        // Register rewrite rule before flushing so it gets picked up.
        add_rewrite_rule( '^job/([^/]+)/?$', 'index.php?jobmo_job_slug=$matches[1]', 'top' );
        flush_rewrite_rules();
    }

    private static function create_tracking_table(): void {
        global $wpdb;

        $table_name      = esc_sql( $wpdb->prefix . 'jobmo_tracking' );
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id VARCHAR(255) NOT NULL,
            job_title VARCHAR(500) DEFAULT '',
            click_type VARCHAR(10) DEFAULT 'rpc',
            location VARCHAR(255) DEFAULT '',
            referrer VARCHAR(2083) DEFAULT '',
            user_ip VARCHAR(45) DEFAULT '',
            user_agent VARCHAR(500) DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY job_id (job_id),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    private static function set_default_options(): void {
        $defaults = [
            'default_location'   => 'US',
            'default_niche_keywords' => 'technology, software, healthcare, education, retail, transportation',
            'default_sort_by'    => 'most_relevant',
            'default_job_type'   => 'all',
            'jobs_per_page'      => 12,
            'default_layout'     => 'list',
            'default_columns'    => 3,
            'primary_color'      => '#2563eb',
            'secondary_color'    => '#1e40af',
        ];

        if ( ! get_option( 'jobmo_settings' ) ) {
            add_option( 'jobmo_settings', $defaults );
        }
    }
}
