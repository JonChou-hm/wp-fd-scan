<?php
/**
 * Adaptive async queue facade (ADR-0007): work is dispatched through
 * Action Scheduler when the host already provides it, and through WP-Cron
 * with a transient mutex otherwise, so no scheduler is ever bundled.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The only async dispatch path in the plugin (iron rule 3 forbids
 * synchronous wp_remote_* during front-end requests).
 */
final class Gr_Queue {

    /**
     * Public daily maintenance hook (docs/05 §5); maintenance job
     * subscribers attach here and always run inside the mutex.
     */
    public const DAILY_HOOK = 'greenpng_cron_daily_maintenance';

    /**
     * Internal recurring event that triggers the daily routine. Kept
     * separate from DAILY_HOOK so the routine always runs inside the
     * mutex regardless of whether cron or the CLI triggered it, and so
     * firing the public hook can never recurse.
     */
    public const EVENT_HOOK = 'greenpng_queue_daily_event';

    /** Action Scheduler group for every plugin action, for traceability and bulk cleanup. */
    public const AS_GROUP = 'greenpng';

    /** Mutex lifetime: a crashed holder may block re-entry at most this long. */
    public const LOCK_TTL = 300;

    /**
     * Registers the daily runner and heals a lost schedule; called on
     * every request, front-end safe because the schedule check reads an
     * already-autoloaded option and re-scheduling only happens when the
     * event is missing.
     *
     * @return void
     */
    public static function boot(): void {
        add_action( self::EVENT_HOOK, array( self::class, 'run_daily' ) );
        self::ensure_daily();
    }

    /**
     * Schedules the recurring daily event when missing.
     *
     * @return void
     */
    public static function ensure_daily(): void {
        if ( wp_next_scheduled( self::EVENT_HOOK ) ) {
            return;
        }

        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENT_HOOK );
    }

    /**
     * Dispatches one unit of async work.
     *
     * @param string                  $hook  Work hook fired on execution.
     * @param array<array-key, mixed> $args  Arguments delivered with the hook; action arguments are positional lists by convention, so both list and keyed shapes are accepted.
     * @param int                     $delay Seconds from now; retry backoff uses this.
     * @return void
     */
    public static function enqueue( string $hook, array $args = array(), int $delay = 0 ): void {
        $when = time() + max( 0, $delay );

        if ( self::uses_action_scheduler() ) {
            $scheduled = 0;
            try {
                $scheduled = as_schedule_single_action( $when, $hook, $args, self::AS_GROUP );
            } catch ( \Throwable $e ) {
                // AS 3.x's DB store answers a failed insert (its
                // tables not created yet — a fresh WooCommerce before
                // the installer ran) by throwing RuntimeException
                // instead of returning: a refusal in disguise, not a
                // crash, and the queueing request must never die
                // for it.
                $scheduled = 0;
            }

            if ( is_numeric( $scheduled ) && (int) $scheduled > 0 ) {
                return;
            }

            // AS refused the dispatch — zero id, WP_Error, or a
            // thrown refusal — so the work rides wp-cron instead of
            // being dropped: the queue never silently loses a
            // dispatch.
        }

        wp_schedule_single_event( $when, $hook, $args );
    }

    /**
     * Which backend a dispatch would use right now; surfaced on the status
     * page so the owner can see why dispatch timing differs between sites.
     *
     * @return string 'action-scheduler' or 'wp-cron'.
     */
    public static function backend(): string {
        return self::uses_action_scheduler() ? 'action-scheduler' : 'wp-cron';
    }

    /**
     * Whether the host already loaded Action Scheduler (every WooCommerce
     * site does). The plugin never bundles it (GPLv3, docs/02 §2.4), so
     * this is a runtime fact, not a dependency.
     *
     * @return bool
     */
    private static function uses_action_scheduler(): bool {
        return function_exists( 'as_schedule_single_action' );
    }

    /**
     * Runs the daily routine once under the mutex; the cron event and the
     * CLI command both land here, so the routine cannot overlap itself.
     *
     * @return bool True when the routine ran, false when the lock was busy.
     */
    public static function run_daily(): bool {
        return self::with_mutex(
            'daily',
            static function (): void {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::DAILY_HOOK is the literal 'greenpng_cron_daily_maintenance'; the sniff cannot resolve class constants.
                do_action( self::DAILY_HOOK );
            }
        );
    }

    /**
     * Runs the callable while holding a mutex. WP-Cron lacks Action
     * Scheduler's concurrency locks, so the fallback backend needs its
     * own guard; a crashed holder is taken over after LOCK_TTL.
     *
     * @param string   $scope Mutex scope, e.g. 'daily'.
     * @param callable $work  Executed only while the lock is held.
     * @return bool True when $work ran; false when the lock was busy.
     */
    public static function with_mutex( string $scope, callable $work ): bool {
        $lock  = 'greenpng_queue_lock_' . $scope;
        $token = self::acquire_lock( $lock );
        if ( '' === $token ) {
            return false;
        }

        try {
            $work();
        } finally {
            self::release_lock( $lock, $token );
        }

        return true;
    }

    /**
     * Takes the lock row in one statement so concurrent workers cannot
     * both win. get/set_transient and add_option are check-then-set
     * (core's add_option even upserts), so neither is a mutex; the
     * options table's unique option_name key is.
     *
     * @param string $lock Lock option name.
     * @return string The holder token, or '' when the lock is busy.
     */
    private static function acquire_lock( string $lock ): string {
        global $wpdb;

        $now   = time();
        $token = (string) $now;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic insert on the unique key is the mutex itself; a cached read would reintroduce the race.
        $taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $lock, $token ) );

        if ( 1 !== $taken ) {
            // A crashed holder's row is reclaimed by one conditional
            // update, so workers racing on the same stale lock still
            // produce a single winner.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- same atomic takeover; the WHERE clause is the compare-and-swap.
            $taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $token, $lock, $now - self::LOCK_TTL ) );
        }

        return 1 === $taken ? $token : '';
    }

    /**
     * Drops the lock only if this holder still owns it: after a
     * takeover the row carries the new holder's token and survives.
     *
     * @param string $lock  Lock option name.
     * @param string $token Holder token from acquire_lock().
     * @return void
     */
    private static function release_lock( string $lock, string $token ): void {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- owner-conditional delete of the mutex row; see acquire_lock().
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock, $token ) );
    }

    /**
     * Removes every trace the queue can leave behind on deactivation:
     * both schedules, the mutex, and the plugin's pending AS actions.
     *
     * @return void
     */
    public static function teardown(): void {
        wp_clear_scheduled_hook( self::DAILY_HOOK );
        wp_clear_scheduled_hook( self::EVENT_HOOK );
        delete_option( 'greenpng_queue_lock_daily' );

        // Pending single work events run under caller-owned greenpng_ hooks
        // (crawler verification, queued sends), so the namespace needs
        // a sweep beyond the queue's own two hooks.
        self::clear_plugin_cron();

        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( '', array(), self::AS_GROUP );
        }
    }

    /**
     * Clears every pending wp-cron event whose hook lives in the
     * plugin's greenpng_ namespace. The prefix family is the plugin's
     * reserved namespace (docs/04), so no foreign work is ever
     * touched.
     *
     * @return void
     */
    public static function clear_plugin_cron(): void {
        // Core yields false when the cron record is filtered away, and
        // array keys are int|string by PHP law, so both guards carry
        // real weight.
        $cron = _get_cron_array();
        if ( ! is_array( $cron ) ) {
            return;
        }

        // Per-instance unscheduling, because wp_clear_scheduled_hook()
        // only removes events whose args exactly match the ones passed
        // with it — arg-carrying work events would survive a hook-only
        // clear.
        foreach ( $cron as $timestamp => $events ) {
            foreach ( $events as $hook => $signatures ) {
                if ( ! is_string( $hook ) || 0 !== strpos( $hook, 'greenpng_' ) ) {
                    continue;
                }
                foreach ( $signatures as $data ) {
                    // isset() on a garbage bucket is safely false; the
                    // args check is the one carrying real weight.
                    if ( ! isset( $data['args'] ) || ! is_array( $data['args'] ) ) {
                        continue;
                    }
                    wp_unschedule_event( (int) $timestamp, $hook, $data['args'] );
                }
            }
        }
    }
}
