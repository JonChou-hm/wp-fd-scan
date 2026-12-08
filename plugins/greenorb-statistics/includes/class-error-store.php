<?php
/**
 * GreenOrbStatistics_Error_Store
 *
 * Lightweight admin-visible error log. Stores the last 20 critical errors in
 * wp_options so site owners can diagnose problems without access to server log
 * files. Entries expire automatically after 30 days. The option is cleaned up
 * on uninstall via the DELETE WHERE option_name LIKE 'greenorb_statistics_%' sweep
 * (see includes/uninstall-cleanup.php).
 *
 * Usage:
 *   // Record an error (also writes to PHP error_log for server-side visibility):
 *   GreenOrbStatistics_Error_Store::log( 'context_slug', $e->getMessage() );
 *
 *   // Read stored errors for the settings page:
 *   $entries = GreenOrbStatistics_Error_Store::get_recent();  // array of [ time, ctx, msg ]
 *
 *   // Clear all stored errors:
 *   GreenOrbStatistics_Error_Store::clear();
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Error_Store {

    /** wp_options key for the stored error array. */
    const OPTION_NAME = 'greenorb_statistics_error_log';

    /** Maximum number of entries kept (oldest are silently dropped). */
    const MAX_ENTRIES = 20;

    /** Entries older than this many days are pruned on every write. */
    const MAX_AGE_DAYS = 30;

    /**
     * Record a critical error.
     *
     * Prepends the entry to the stored list (newest first), prunes entries
     * older than MAX_AGE_DAYS, then caps the list at MAX_ENTRIES.
     * Also writes to PHP error_log() so server-side visibility is preserved.
     *
     * @param string $context  Short label identifying the source (e.g. 'schema_upgrade', 'visit_insert').
     *                         Truncated to 50 chars.
     * @param string $message  The error message. Truncated to 500 chars.
     */
    public static function log( string $context, string $message ): void {
        // Always write to the PHP error log for server-side visibility.
        error_log( 'GreenOrb Statistics [' . $context . ']: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

        $entries = self::get_raw();

        // Prepend new entry (newest first).
        array_unshift( $entries, array(
            'time' => time(),
            'ctx'  => substr( $context, 0, 50 ),
            'msg'  => substr( $message, 0, 500 ),
        ) );

        // Discard entries older than MAX_AGE_DAYS.
        $cutoff  = time() - ( self::MAX_AGE_DAYS * DAY_IN_SECONDS );
        $entries = array_values( array_filter( $entries, function ( $entry ) use ( $cutoff ) {
            return isset( $entry['time'] ) && $entry['time'] >= $cutoff;
        } ) );

        // Cap to MAX_ENTRIES (oldest entries fall off the bottom).
        $entries = array_slice( $entries, 0, self::MAX_ENTRIES );

        update_option( self::OPTION_NAME, $entries, false );
    }

    /**
     * Return stored error entries, newest first.
     *
     * @param  int   $limit  Maximum number of entries to return (default: MAX_ENTRIES).
     * @return array<int, array{time: int, ctx: string, msg: string}>
     */
    public static function get_recent( int $limit = self::MAX_ENTRIES ): array {
        return array_slice( self::get_raw(), 0, $limit );
    }

    /**
     * Return true when at least one error entry is stored.
     */
    public static function has_errors(): bool {
        return ! empty( self::get_raw() );
    }

    /**
     * Delete all stored error entries.
     */
    public static function clear(): void {
        delete_option( self::OPTION_NAME );
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    private static function get_raw(): array {
        $raw = get_option( self::OPTION_NAME, array() );
        return is_array( $raw ) ? $raw : array();
    }
}
