<?php
/**
 * Database installer / uninstaller
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olisearch_DB {

    public static function install() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $table_engines   = $wpdb->prefix . OLISEARCH_TABLE_ENGINES;
        $table_products  = $wpdb->prefix . OLISEARCH_TABLE_PRODUCTS;

        $sql = [];

        // Note: no "IF NOT EXISTS" — dbDelta() needs a plain CREATE TABLE to
        // parse the table name and ALTER existing tables with new columns.
        $sql[] = "CREATE TABLE `{$table_engines}` (
            `id_olisearch_search` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(255) DEFAULT NULL,
            `url` VARCHAR(255) DEFAULT 'https://panel.olisearch.com',
            `clientid` VARCHAR(255) DEFAULT NULL,
            `feed_token` VARCHAR(64) DEFAULT NULL,
            `pointers` VARCHAR(255) DEFAULT NULL,
            `image` VARCHAR(255) DEFAULT NULL,
            `iso_lang` VARCHAR(10) NOT NULL DEFAULT 'es',
            `currency` VARCHAR(10) NOT NULL DEFAULT 'EUR',
            `user_role` VARCHAR(100) DEFAULT '',
            `image_size` VARCHAR(100) DEFAULT 'woocommerce_thumbnail',
            `prices_use_tax` TINYINT(1) NOT NULL DEFAULT 1,
            `show_prices` TINYINT(1) NOT NULL DEFAULT 1,
            `showStock` TINYINT(1) NOT NULL DEFAULT 0,
            `showDiscountBadge` TINYINT(1) NOT NULL DEFAULT 0,
            `features_on` TINYINT(1) NOT NULL DEFAULT 0,
            `features_select` TEXT DEFAULT NULL,
            `attributes_on` TINYINT(1) NOT NULL DEFAULT 0,
            `attributes_select` TEXT DEFAULT NULL,
            `primaryColor` VARCHAR(20) DEFAULT '#1d1d1d',
            `date_add` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `date_upd` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (`id_olisearch_search`)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE `{$table_products}` (
            `id_olisearch_search_product` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_olisearch_search` INT(10) UNSIGNED NOT NULL,
            `id_product` BIGINT(20) UNSIGNED NOT NULL,
            `date_add` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (`id_olisearch_search_product`),
            UNIQUE KEY `engine_product` (`id_olisearch_search`, `id_product`),
            KEY `id_olisearch_search` (`id_olisearch_search`),
            KEY `id_product` (`id_product`)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach ( $sql as $query ) {
            dbDelta( $query );
        }

        self::backfill_feed_tokens();

        update_option( 'olisearch_db_version', OLISEARCH_DB_VERSION );

        // Defer the rewrite flush to the next 'init', once the feed rewrite rule
        // has been registered (see OlisearchWidget::register_feed_endpoint()).
        update_option( 'olisearch_flush_needed', 1 );
    }

    /**
     * Runs the schema installer when the stored DB version is behind the
     * plugin version. Handles upgrades where the activation hook does not
     * fire (e.g. plugin updated in place), so new columns like `feed_token`
     * are added to existing tables via dbDelta.
     */
    public static function maybe_upgrade() {
        if ( get_option( 'olisearch_db_version' ) !== OLISEARCH_DB_VERSION ) {
            self::install();
        }
    }

    /**
     * Gives every engine created before `feed_token` existed its own token,
     * so its feed URL can be shown and the feed is not left inaccessible.
     */
    private static function backfill_feed_tokens() {
        global $wpdb;
        $table = $wpdb->prefix . OLISEARCH_TABLE_ENGINES;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $ids = $wpdb->get_col( "SELECT id_olisearch_search FROM `{$table}` WHERE feed_token IS NULL OR feed_token = ''" );
        foreach ( $ids ?: [] as $id ) {
            $wpdb->update(
                $table,
                [ 'feed_token' => wp_generate_password( 32, false ) ],
                [ 'id_olisearch_search' => (int) $id ],
                [ '%s' ],
                [ '%d' ]
            );
        }
    }

    public static function deactivate() {
        flush_rewrite_rules();
    }

    public static function uninstall() {
        global $wpdb;
        // Table names are built from $wpdb->prefix and plugin constants (no user
        // input), so they cannot be passed as prepared placeholders.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}" . OLISEARCH_TABLE_PRODUCTS . "`" );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}" . OLISEARCH_TABLE_ENGINES . "`" );
        delete_option( 'olisearch_db_version' );
        delete_option( 'olisearch_flush_needed' );
    }
}
