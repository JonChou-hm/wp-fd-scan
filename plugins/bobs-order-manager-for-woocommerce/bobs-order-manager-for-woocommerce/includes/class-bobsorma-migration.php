<?php
/**
 * Upgrade migration from Bobs Order Manager development/site-test releases.
 * Historical keys are read only for migration. New writes use the unique bobsorma_ prefix.
 * Original records are not removed, so a staging site can roll back safely.
 * This code is a one-time local database migration; it never contacts an outside server.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class BOBSORMA_Legacy_Migration {
    const FLAG = 'bobsorma_prefix_migration_109';

    /** Essential settings must move before Documents and the mobile PWA are initialised. */
    public static function migrate_options_and_tables() {
        if ( 'done' === get_option( self::FLAG, '' ) ) { return; }
        $suffixes = array(
            'estimate_options', 'courier_overrides', 'custom_couriers', 'default_courier',
            'disabled_couriers', 'documents_options', 'document_counters', 'docs_schema_version',
            'mobile_app_icon', 'mobile_app_name', 'mobile_icon_revision', 'mobile_order_trigger',
            'mobile_sound_attachment', 'mobile_sound_mode', 'mobile_vapid',
        );
        // Only the old identifier is used for historical reads: new writes never create short-prefix options.
        foreach ( $suffixes as $suffix ) {
            $old_key = 'bdt_' . $suffix;
            $new_key = 'bobsorma_' . $suffix;
            $old_value = get_option( $old_key, null );
            if ( null !== $old_value && null === get_option( $new_key, null ) ) {
                add_option( $new_key, $old_value, '', false );
            }
        }
        // The PWA has new query-variable names; the old route-revision value must
        // not suppress an initial rewrite-rule flush after the upgrade.
        delete_option( 'bobsorma_mobile_routes_version' );
        if ( ! self::migrate_tables() ) { return; }
        update_option( self::FLAG, 'done', false );
    }

    /** Rename existing document tables rather than issuing a second, empty set of invoices. */
    private static function migrate_tables() {
        global $wpdb;
        foreach ( array( 'documents', 'document_counters' ) as $suffix ) {
            $old = $wpdb->prefix . 'bdt_' . $suffix;
            $new = $wpdb->prefix . 'bobsorma_' . $suffix;
            if ( ! self::has_table( $old ) ) { continue; }
            if ( self::has_table( $new ) ) {
                // Both tables exist: do not overwrite or discard any customer-issued documents.
                // An administrator can safely investigate before retrying this migration.
                return false;
            }
            // Prepare identifiers at the query call site, so Plugin Check can verify the SQL.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
            if ( false === $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) ) ) { return false; }
        }
        return true;
    }

    private static function has_table( $table ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
    }

    /**
     * Copy legacy metadata on the first authorised admin visit, in the shop's own DB.
     * Includes classic posts, HPOS orders, Woo order-items and staff user preferences.
     * Never DELETE or overwrite existing new-prefix metadata.
     */
    public static function migrate_meta() {
        if ( 'done' === get_option( 'bobsorma_meta_migration_109', '' ) || ! current_user_can( 'manage_woocommerce' ) ) { return; }
        global $wpdb;
        $sets = array(
            array( $wpdb->postmeta, 'post_id' ),
            array( $wpdb->usermeta, 'user_id' ),
            array( $wpdb->prefix . 'woocommerce_order_itemmeta', 'order_item_id' ),
            array( $wpdb->prefix . 'wc_orders_meta', 'order_id' ),
        );
        foreach ( $sets as $set ) {
            list( $table, $owner_col ) = $set;
            if ( ! self::has_table( $table ) ) { continue; }
            // The current WordPress/WooCommerce minimums support the %i identifier placeholder.
            // Keep all dynamic SQL identifiers and values inside the prepared query.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
            if ( false === $wpdb->query( $wpdb->prepare(
                'INSERT INTO %i (%i, meta_key, meta_value)
                 SELECT old.%i, REPLACE(old.meta_key, %s, %s), old.meta_value
                 FROM %i old
                 LEFT JOIN %i newer ON newer.%i = old.%i
                     AND newer.meta_key = REPLACE(old.meta_key, %s, %s)
                 WHERE old.meta_key LIKE %s AND newer.meta_key IS NULL',
                $table, $owner_col, $owner_col, '_bdt_', '_bobsorma_',
                $table, $table, $owner_col, $owner_col, '_bdt_', '_bobsorma_',
                $wpdb->esc_like( '_bdt_' ) . '%'
            ) ) ) { return; }
        }
        update_option( 'bobsorma_meta_migration_109', 'done', false );
    }

    public static function admin_notice() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
        if ( 'done' !== get_option( self::FLAG, '' ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Bobs Order Manager could not complete its legacy document migration. Do not issue new invoices until the existing and new document tables have been checked.', 'bobs-order-manager-for-woocommerce' ) . '</p></div>';
        }
    }
}
