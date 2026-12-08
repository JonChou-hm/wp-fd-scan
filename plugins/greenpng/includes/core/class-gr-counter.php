<?php
/**
 * Windowed counters that stay exact under concurrent requests.
 *
 * @package GreenPNG\Core
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Brute-force and rate counters cannot be read, incremented and written
 * back: parallel requests would all read the same value and slip past
 * the threshold together. Each increment here is one atomic statement
 * that hands back this request's own post-increment value, so exactly
 * one request ever sees the threshold value itself.
 */
final class Gr_Counter {

    /** Object-cache group. */
    private const GROUP = 'greenpng';

    /** Option-name prefix of the database-backed counter rows. */
    public const OPTION_PREFIX = 'greenpng_ctr_';

    /**
     * Adds one and returns the count after this request's increment.
     * The window starts with the first increment and does not slide.
     *
     * @param string $name   Counter name, e.g. 'login_fails_<md5>'.
     * @param int    $window Window seconds.
     * @return int
     */
    public static function increment( string $name, int $window ): int {
        $window = max( 1, $window );

        if ( wp_using_ext_object_cache() ) {
            wp_cache_add( $name, 0, self::GROUP, $window );
            $count = wp_cache_incr( $name, 1, self::GROUP );

            return false === $count ? 1 : (int) $count;
        }

        global $wpdb;

        $now     = time();
        $expires = $now + $window;

        // The value is "<expires>:<count>". LAST_INSERT_ID(expr) hands
        // this connection its own new count, unaffected by increments
        // other requests make right after.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the single atomic upsert is the whole point; a cached read-modify-write would reopen the race.
        $affected = $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')"
                . ' ON DUPLICATE KEY UPDATE option_value = IF('
                . " CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d,"
                . " CONCAT(%d, ':', LAST_INSERT_ID(1)),"
                . " CONCAT(SUBSTRING_INDEX(option_value, ':', 1), ':', LAST_INSERT_ID(CAST(SUBSTRING_INDEX(option_value, ':', -1) AS UNSIGNED) + 1)))",
                self::OPTION_PREFIX . $name,
                $expires . ':1',
                $now,
                $expires
            )
        );

        if ( 1 === $affected ) {
            return 1;
        }

        // insert_id comes from the same connection as the write, so a
        // read replica can never answer with another session's value.
        return max( 1, (int) $wpdb->insert_id );
    }

    /**
     * The current count, 0 when absent or expired.
     *
     * @param string $name Counter name.
     * @return int
     */
    public static function get( string $name ): int {
        if ( wp_using_ext_object_cache() ) {
            $count = wp_cache_get( $name, self::GROUP );

            return false === $count ? 0 : (int) $count;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the counter row changes on every attempt; a cached copy would be stale by design.
        $value = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION_PREFIX . $name ) );
        if ( 1 !== preg_match( '/^(\d+):(\d+)$/', $value, $m ) || (int) $m[1] < time() ) {
            return 0;
        }

        return (int) $m[2];
    }

    /**
     * Drops the counter.
     *
     * @param string $name Counter name.
     * @return void
     */
    public static function reset( string $name ): void {
        if ( wp_using_ext_object_cache() ) {
            wp_cache_delete( $name, self::GROUP );

            return;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removes the counter row written by increment().
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::OPTION_PREFIX . $name ) );
    }

    /**
     * Deletes expired database counter rows; runs with the daily
     * maintenance so abandoned windows do not accumulate.
     *
     * @return void
     */
    public static function purge_expired(): void {
        if ( wp_using_ext_object_cache() ) {
            return;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk cleanup of the plugin's own counter rows.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d",
                $wpdb->esc_like( self::OPTION_PREFIX ) . '%',
                time()
            )
        );
    }
}
