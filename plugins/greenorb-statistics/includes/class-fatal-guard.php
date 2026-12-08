<?php
/**
 * GreenOrbStatistics_Fatal_Guard
 *
 * Last-resort attribution for *uncatchable* fatals (defence layer 3).
 *
 * try/catch handles the common case — undefined method/function, TypeError,
 * uncaught exceptions — because those are \Throwable in PHP 7+. It cannot catch
 * out-of-memory, execution-timeout, or core/compile errors. A shutdown function
 * can still read error_get_last() AFTER such a fatal and record it, so a
 * plugin-caused crash is attributable instead of a generic "critical error".
 *
 * This does NOT prevent or recover the crash — WordPress's own
 * WP_Fatal_Error_Handler still shows the friendly error page and emails the
 * admin. This just makes sure the admin-visible error log says it was us, and
 * where.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Fatal_Guard {

    /** Error types that cannot be intercepted with try/catch. */
    const FATAL_MASK = E_ERROR | E_PARSE | E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_COMPILE_WARNING | E_USER_ERROR;

    /**
     * Crash fuse: how many plugin-attributed fatals within the rolling window
     * before greenorb_statistics_guardian() deactivates the plugin to protect the
     * site. Fatals further apart than FUSE_WINDOW seconds restart the streak,
     * so an isolated one-off (e.g. during a mid-update file swap) never trips it.
     */
    const FUSE_THRESHOLD     = 3;
    const FUSE_WINDOW        = 600; // seconds
    const FUSE_STREAK_OPTION = 'greenorb_statistics_fatal_streak';
    const FUSE_LAST_OPTION   = 'greenorb_statistics_fatal_last';

    /** Whether the crash fuse has blown (streak reached the threshold). */
    public static function fuse_blown(): bool {
        return (int) get_option( self::FUSE_STREAK_OPTION, 0 ) >= self::FUSE_THRESHOLD;
    }

    /** Clear the crash-fuse counters (after disarming, or on a fresh activation). */
    public static function reset_fuse(): void {
        delete_option( self::FUSE_STREAK_OPTION );
        delete_option( self::FUSE_LAST_OPTION );
    }

    /** Register the shutdown listener. Call once, early, after the error store loads. */
    public static function register(): void {
        register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
    }

    /**
     * Inspect the last error at shutdown; if it was a fatal originating in this
     * plugin's own files, record it to the error log.
     *
     * @param array|null $error Optional injected error (for testing). Defaults to
     *                          the live error_get_last().
     */
    public static function on_shutdown( ?array $error = null ): void {
        if ( null === $error ) {
            $error = error_get_last();
        }
        if ( null === $error || empty( $error['type'] ) || ! ( $error['type'] & self::FATAL_MASK ) ) {
            return; // clean shutdown, or a non-fatal we don't claim
        }

        $file = isset( $error['file'] ) ? (string) $error['file'] : '';
        // Only claim fatals that happened inside our own files.
        if ( '' === $file || false === strpos( $file, GREENORB_STATISTICS_DIR ) ) {
            return;
        }

        $message = isset( $error['message'] ) ? (string) $error['message'] : 'Unknown fatal error';

        // If we ran out of memory, the logger itself needs a little room to run.
        if ( false !== stripos( $message, 'allowed memory size' ) ) {
            @ini_set( 'memory_limit', '256M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed,WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged
        }

        // Best-effort: never let the logger throw during shutdown.
        try {
            $rel = ltrim( str_replace( GREENORB_STATISTICS_DIR, '', $file ), '/' );
            $entry = sprintf( '%s in %s:%d', $message, $rel, isset( $error['line'] ) ? (int) $error['line'] : 0 );
            if ( class_exists( 'GreenOrbStatistics_Error_Store' ) ) {
                GreenOrbStatistics_Error_Store::log( 'fatal', $entry );
            } else {
                error_log( 'GreenOrb Statistics [fatal]: ' . $entry ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }

            // Advance the crash fuse. Only fatals inside our own files reach
            // this point, so the streak can never be tripped by another
            // plugin's crash. greenorb_statistics_guardian() reads it next request.
            $last   = (int) get_option( self::FUSE_LAST_OPTION, 0 );
            $streak = ( time() - $last ) <= self::FUSE_WINDOW ? (int) get_option( self::FUSE_STREAK_OPTION, 0 ) : 0;
            update_option( self::FUSE_STREAK_OPTION, $streak + 1 );
            update_option( self::FUSE_LAST_OPTION, time() );
        } catch ( \Throwable $ignored ) {
            // Already shutting down — nothing more we can safely do.
        }
    }
}
