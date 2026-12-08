<?php
/**
 * Installer Class
 *
 * @package RuxoSEO
 * @since 16.1.0
 */

namespace RuxoSEO;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Installer class
 *
 * Handles plugin activation and deactivation
 */
class Installer
{

    /**
     * Plugin activation
     *
     * @param bool $network_wide Network wide activation
     * @return void
     */
    public static function activate($network_wide = false)
    {
        // Check requirements
        if (!class_exists('WooCommerce')) {
            deactivate_plugins(\RUXOSEO_BASENAME);
            wp_die(
                // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                esc_html__('Ruxo SEO requires WooCommerce to function.', 'ruxoseo'),
                // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                esc_html__('Plugin Activation Error', 'ruxoseo'),
                ['back_link' => true]
            );
        }

        if (is_multisite() && $network_wide) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
            $blog_ids = $wpdb->get_col("SELECT blog_id FROM $wpdb->blogs");
            foreach ($blog_ids as $blog_id) {
                switch_to_blog($blog_id);
                self::set_default_options();
                self::create_files();
                self::create_tables();
                restore_current_blog();
            }
        } else {
            // Set default options
            self::set_default_options();

            // Create necessary files
            self::create_files();

            // Create database tables
            self::create_tables();
        }

        // Schedule weekly PageSpeed cron
        if (!wp_next_scheduled('ruxoseo_weekly_pagespeed_audit')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'weekly', 'ruxoseo_weekly_pagespeed_audit');
        }

        // Register the sitemap rewrite rules NOW so they are present in the
        // rules array before we flush. On activation the plugin's normal
        // `init` hook has not run yet, so without this the sitemap rules would
        // be missing from the flushed rewrite set and every sitemap URL would
        // return a 404 until permalinks were saved manually.
        if (class_exists('\\RuxoSEO\\Features\\Technical_SEO')) {
            \RuxoSEO\Features\Technical_SEO::add_sitemap_rewrite_rules();
        }

        // Flush rewrite rules
        flush_rewrite_rules();

        // Set activation flag
        set_transient('ruxoseo_activated', true, 30);
    }

    /**
     * Initialize new blog on multisite network
     *
     * @param int $blog_id Blog ID
     * @return void
     */
    public static function new_blog_init($blog_id)
    {
        // Make sure plugin function exists network-wide
        if (is_multisite() && is_plugin_active_for_network(\RUXOSEO_BASENAME)) {
            switch_to_blog($blog_id);
            self::set_default_options();
            self::create_files();
            self::create_tables();
            restore_current_blog();
        }
    }

    /**
     * Plugin deactivation
     *
     * @return void
     */
    public static function deactivate()
    {
        // Clean up transients
        self::cleanup_transients();

        // Clear scheduled crons
        wp_clear_scheduled_hook('ruxoseo_weekly_pagespeed_audit');

        // Flush rewrite rules
        flush_rewrite_rules();
    }


    /**
     * Set default plugin options
     *
     * @return void
     */
    private static function set_default_options()
    {
        $defaults = [
            'ruxoseo_version' => \RUXOSEO_VERSION,
            'ruxoseo_indexnow_enabled' => '0',
        ];

        foreach ($defaults as $key => $value) {
            if (get_option($key) === false) {
                add_option($key, $value);
            }
        }
    }

    /**
     * Create necessary files
     *
     * @return void
     */
    private static function create_files()
    {
        // Create IndexNow key file if enabled
        $indexnow_key = get_option('ruxoseo_indexnow_key');
        if ($indexnow_key) {
            $key_file = ABSPATH . $indexnow_key . '.txt';
            if (!file_exists($key_file)) {
                global $wp_filesystem;
                if (empty($wp_filesystem)) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    WP_Filesystem();
                }
                if ($wp_filesystem) {
                    $wp_filesystem->put_contents($key_file, $indexnow_key, FS_CHMOD_FILE);
                }
            }
        }
    }

    /**
     * Cleanup transients
     *
     * @return void
     */
    private static function cleanup_transients()
    {
        global $wpdb;

        // Delete all Ruxo SEO transients
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
            WHERE option_name LIKE '_transient_ruxoseo_%' 
            OR option_name LIKE '_transient_timeout_ruxoseo_%'"
        );
    }

    /**
     * Create custom database tables
     *
     * @return void
     */
    private static function create_tables()
    {
        global $wpdb;

        $table_logs = $wpdb->prefix . 'ruxoseo_logs';
        $table_ranks = $wpdb->prefix . 'ruxoseo_ranks';
        $table_redirects = $wpdb->prefix . 'ruxoseo_redirects';
        $charset_collate = $wpdb->get_charset_collate();

        $sql_logs = "CREATE TABLE $table_logs (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            level varchar(20) NOT NULL,
            message text NOT NULL,
            context longtext DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY level (level),
            KEY created_at (created_at)
        ) $charset_collate;";

        $sql_ranks = "CREATE TABLE $table_ranks (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            keyword varchar(255) NOT NULL,
            position float NOT NULL,
            clicks int NOT NULL DEFAULT 0,
            impressions int NOT NULL DEFAULT 0,
            date date NOT NULL,
            PRIMARY KEY  (id),
            KEY keyword (keyword(191)),
            KEY date (date)
        ) $charset_collate;";

        $sql_redirects = "CREATE TABLE $table_redirects (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            url_from varchar(255) NOT NULL,
            url_to varchar(255) NOT NULL,
            status_code int NOT NULL DEFAULT 301,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY url_from (url_from(191))
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_logs);
        dbDelta($sql_ranks);
        dbDelta($sql_redirects);
    }
}
