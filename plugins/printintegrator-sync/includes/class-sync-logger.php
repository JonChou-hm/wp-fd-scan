<?php
/**
 * Sync Logger
 *
 * Writes per-sync records to a custom WordPress database table
 * (wp_odoo_sync_log) so admins can review history in the admin UI.
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Logger {

    const TABLE_VERSION_OPTION = 'storecanvas_log_db_version';
    const TABLE_VERSION        = '1.0';

    // ------------------------------------------------------------------ //
    //  Table setup                                                         //
    // ------------------------------------------------------------------ //

    public static function create_table() {
        global $wpdb;

        $table_name      = $wpdb->prefix . STORECANVAS_LOG_TABLE;
        $charset_collate = $wpdb->get_charset_collate();

        // dbDelta requires: no IF NOT EXISTS, lowercase types, two spaces after PRIMARY KEY.
        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            sync_date datetime NOT NULL,
            trigger_type varchar(20) NOT NULL,
            wc_product_id bigint(20) unsigned DEFAULT NULL,
            wc_sku varchar(255) DEFAULT NULL,
            wc_name varchar(255) DEFAULT NULL,
            odoo_id bigint(20) unsigned DEFAULT NULL,
            action varchar(20) DEFAULT NULL,
            stock_sent float DEFAULT NULL,
            state varchar(20) NOT NULL,
            error_message text,
            PRIMARY KEY  (id),
            KEY idx_wc_product_id (wc_product_id),
            KEY idx_sync_date (sync_date)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        update_option( self::TABLE_VERSION_OPTION, self::TABLE_VERSION );
    }

    // ------------------------------------------------------------------ //
    //  Writing log entries                                                 //
    // ------------------------------------------------------------------ //

    /**
     * Insert a log row.
     *
     * @param array $data  Keys: trigger_type, wc_product_id, wc_sku, wc_name,
     *                           odoo_id, action, stock_sent, state, error_message
     */
    public static function log( $data ) {
        global $wpdb;
        $table = $wpdb->prefix . STORECANVAS_LOG_TABLE;
        $wpdb->insert( $table, array_merge( [
            'sync_date'    => current_time( 'mysql' ),
            'trigger_type' => 'manual',
            'state'        => 'success',
        ], $data ) );
    }

    public static function log_success( $args ) {
        self::log( array_merge( $args, [ 'state' => 'success' ] ) );
    }

    public static function log_error( $args, $error_message ) {
        self::log( array_merge( $args, [
            'state'         => 'failed',
            'error_message' => $error_message,
        ] ) );
    }

    // ------------------------------------------------------------------ //
    //  Reading log entries                                                 //
    // ------------------------------------------------------------------ //

    /**
     * Return the most recent log rows.
     *
     * @param int $limit
     * @return array
     */
    public static function get_recent( $limit = 50 ) {
        global $wpdb;
        $table = $wpdb->prefix . STORECANVAS_LOG_TABLE;
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return array();
        }
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY sync_date DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        );
    }

    /** Return aggregate stats for the admin dashboard widget. */
    public static function get_stats() {
        global $wpdb;
        $table = $wpdb->prefix . STORECANVAS_LOG_TABLE;
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return array(
                'total'   => 0,
                'success' => 0,
                'failed'  => 0,
                'last'    => null,
            );
        }
        return array(
            'total'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ),
            'success' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE state = 'success'" ),
            'failed'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE state = 'failed'" ),
            'last'    => $wpdb->get_var( "SELECT sync_date FROM {$table} ORDER BY sync_date DESC LIMIT 1" ),
        );
    }

    /** Purge rows older than N days. */
    public static function purge_old( $days = 30 ) {
        global $wpdb;
        $table = $wpdb->prefix . STORECANVAS_LOG_TABLE;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE sync_date < DATE_SUB(NOW(), INTERVAL %d DAY)",
                (int) $days
            )
        );
    }
}
