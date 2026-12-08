<?php
/**
 * Lesuto Chameleon Commerce — Sync Manager
 *
 * Handles cache management and scheduled sync tasks.
 * Products are fetched on-demand and cached using WordPress transients.
 * Webhooks provide instant cache invalidation for real-time updates.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Sync {

    /**
     * Clean up expired transient caches.
     * Hooked to the daily cron event 'lesuto_cache_cleanup'.
     */
    public static function cleanup_expired_caches(): void {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE a, b FROM {$wpdb->options} a
                 JOIN {$wpdb->options} b ON b.option_name = REPLACE(a.option_name, '_transient_timeout_', '_transient_')
                 WHERE a.option_name LIKE %s
                 AND a.option_value < UNIX_TIMESTAMP()",
                $wpdb->esc_like( '_transient_timeout_lesuto_' ) . '%'
            )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE a, b FROM {$wpdb->options} a
                 JOIN {$wpdb->options} b ON b.option_name = REPLACE(a.option_name, '_transient_timeout_', '_transient_')
                 WHERE a.option_name LIKE %s
                 AND a.option_value < UNIX_TIMESTAMP()",
                $wpdb->esc_like( '_transient_timeout_lcc_' ) . '%'
            )
        );
    }

    /**
     * Force full resync — purges all caches so fresh data is fetched.
     */
    public static function force_resync(): void {
        Lesuto_API::purge_cache();
    }

    /**
     * Get sync status for the admin dashboard.
     */
    public static function get_status(): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $cache_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( '_transient_lesuto_' ) . '%'
            )
        );

        return [
            'connected'       => Lesuto_Settings::is_connected(),
            'domain_verified' => (bool) get_option( 'lesuto_domain_verified', false ),
            'webhook_active'  => ! empty( get_option( 'lesuto_webhook_id', '' ) ),
            'cache_entries'   => $cache_count,
            'cache_ttl'       => (int) get_option( 'lesuto_cache_ttl', 300 ),
        ];
    }
}

// Register the cache cleanup cron.
add_action( 'lesuto_cache_cleanup', [ 'Lesuto_Sync', 'cleanup_expired_caches' ] );
