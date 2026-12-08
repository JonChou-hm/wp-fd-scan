<?php
/**
 * IOTC – Event Logger
 *
 * Per-event, timestamped log of cleanup activity (trash / restore /
 * force-delete / optimize), stored in its own table so activity can be
 * queried by date range — the cumulative `iotc_total_*` options alone
 * cannot answer "what happened between these two dates". record() is the
 * single write path for both the log and the cumulative counters, so the
 * two can't drift out of sync from a call site that forgets one of them.
 */

// Security: Prevent direct access to plugin files.
defined( 'ABSPATH' ) || exit;

class IOTC_Event_Logger {

    /**
     * Bump when the table schema changes, so maybe_upgrade() re-runs
     * dbDelta on existing installs (which don't get register_activation_hook
     * fired again by an in-place update).
     */
    const DB_VERSION = '1.0';

    /**
     * Event types whose size_mb contributes to the cumulative
     * "space freed" counter, kept in sync with the meaning that counter
     * already had before this log existed.
     */
    private static $space_freed_events = array( 'force_delete', 'auto_cleanup' );

    /**
     * Full table name for the event log.
     */
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'iotc_events';
    }

    /**
     * Creates the table if it's missing or its schema is out of date.
     * Cheap on the common case (one option read); only runs dbDelta when
     * DB_VERSION doesn't match what's stored.
     */
    public static function maybe_upgrade() {
        if ( get_option( 'iotc_events_db_version' ) === self::DB_VERSION ) {
            return;
        }

        self::create_table();
        update_option( 'iotc_events_db_version', self::DB_VERSION );
    }

    /**
     * Creates the event log table. Safe to call repeatedly
     * (dbDelta only applies the diff).
     */
    public static function create_table() {
        global $wpdb;

        $table_name      = self::table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_type varchar(32) NOT NULL,
            table_name varchar(191) NOT NULL DEFAULT '',
            size_mb decimal(10,2) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    /**
     * Records a cleanup event: writes one row to the event log and, for
     * event types that historically bumped a cumulative counter, updates
     * that counter too. Every action call site (single, bulk, cron) must
     * go through this method instead of touching the options directly, so
     * the log and the totals can't diverge.
     *
     * @param string $event_type One of: trash, restore, force_delete, optimize, auto_cleanup.
     * @param string $table_name Affected table name, or '' when not table-specific (e.g. a full-DB optimize run).
     * @param float  $size_mb    Space freed by this event in MB, or 0 when not applicable.
     */
    public static function record( $event_type, $table_name = '', $size_mb = 0.0 ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            self::table(),
            array(
                'event_type' => $event_type,
                'table_name' => $table_name,
                'size_mb'    => $size_mb,
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%f', '%s' )
        );

        if ( 'force_delete' === $event_type ) {
            update_option( 'iotc_total_tables_deleted', (int) get_option( 'iotc_total_tables_deleted', 0 ) + 1 );
        }

        if ( $size_mb > 0 && in_array( $event_type, self::$space_freed_events, true ) ) {
            update_option( 'iotc_total_space_freed_mb', round( (float) get_option( 'iotc_total_space_freed_mb', 0 ) + $size_mb, 2 ) );
        }
    }

    /**
     * Timestamp (MySQL datetime string) of the earliest event ever logged,
     * or null when the log is empty — lets callers tell "nothing happened
     * in this period" apart from "per-period tracking doesn't reach back
     * this far".
     *
     * @return string|null
     */
    public static function get_earliest_event_date() {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        return $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_at) FROM %i", $table ) );
    }
}
