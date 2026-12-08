<?php
/**
 * OAIB_Logger — DB-backed logging for the Lite version.
 *
 * Slim version — no token/post/error counters (Pro tracks those for the
 * dashboard chart; the free version's dashboard uses only the monthly counter).
 *
 * Plugin Check note: WPCS flags table-name concatenation inside $wpdb->prepare
 * because it can't tell that the concatenated value is a known constant + the
 * site's $wpdb->prefix (both safe). Table identifiers cannot be passed via %s
 * placeholders, so concatenation is the canonical pattern. Same goes for the
 * "no caching" warning on the admin-only log viewer — caching a log tail would
 * defeat its purpose.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_Logger {

    const TABLE = 'oaib_logs';

    public static function log( $message, $level = 'info' ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- writing to our own log table; insert() handles preparation.
        $wpdb->insert(
            $wpdb->prefix . self::TABLE,
            [
                'created_at' => current_time( 'mysql' ),
                'level'      => sanitize_key( $level ),
                'message'    => (string) $message,
            ],
            [ '%s', '%s', '%s' ]
        );
    }

    public static function info(    $msg ) { self::log( $msg, 'info'    ); }
    public static function warning( $msg ) { self::log( $msg, 'warning' ); }
    public static function error(   $msg ) { self::log( $msg, 'error'   ); }

    // No-op stubs so any leftover Pro-style track_tokens calls never fatal.
    public static function track_tokens( $tokens ) { /* no-op in Lite */ }
    public static function track_post( $success = true ) { /* no-op in Lite */ }

    public static function tail( $limit = 200 ) {
        global $wpdb;
        $limit      = max( 1, min( 500, (int) $limit ) );
        $table_name = $wpdb->prefix . self::TABLE;
        // Table identifiers cannot use placeholders; the value is a fixed
        // constant + WP-managed prefix. Caching a real-time log tail is
        // counterproductive — admins want fresh entries, not a stale page.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_name} ORDER BY id DESC LIMIT %d", $limit ) );
    }

    public static function clear() {
        global $wpdb;
        $table_name = $wpdb->prefix . self::TABLE;
        // Same justification as tail() — fixed identifier; the action is admin-
        // gated and clears our own table.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( "TRUNCATE TABLE {$table_name}" );
    }

    public static function create_table() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}" . self::TABLE . " (
            id         BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
            level      VARCHAR(10)         NOT NULL DEFAULT 'info',
            message    TEXT                NOT NULL,
            PRIMARY KEY (id),
            KEY idx_level   (level),
            KEY idx_created (created_at)
        ) {$charset};" );
    }
}
