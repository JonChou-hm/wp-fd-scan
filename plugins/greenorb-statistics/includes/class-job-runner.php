<?php
/**
 * GreenOrbStatistics_Job_Runner — self-healing periodic jobs.
 *
 * WP-cron silently dies on hosts with DISABLE_WP_CRON set (and no server cron),
 * which used to freeze the daily summary, weekly pruning and session closing.
 * This runner makes the stat-critical jobs self-healing, WP-pseudo-cron style:
 * every request ends with an O(1) "anything overdue?" check on shutdown, and an
 * overdue job is run right there — after the response has been flushed to the
 * visitor, behind an atomic lock so concurrent requests can't double-run it.
 *
 * Design rules:
 *   • Cron stays the primary scheduler for daily/weekly jobs (exact timing);
 *     each job's cron hook routes through run() so both paths share one
 *     last-run stamp. The runner only fires when a job is overdue by its
 *     interval PLUS a grace window — a healthy cron always wins the race.
 *   • Session closing has no cron at all any more (its old 30-minute schedule
 *     tripped Site Health's "late cron event" check); it runs purely
 *     opportunistically. With zero traffic there is nothing to close, and the
 *     first admin page load sweeps any leftovers.
 *   • First run on a fresh install just plants the stamp (no heavy work inside
 *     a random visitor's request); real work starts one interval later.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Job_Runner {

    /** Option holding array<job, unix-ts> of last runs. Autoloaded → free reads. */
    const OPT_STAMPS = 'greenorb_statistics_job_last_run';

    /** Lock option name (add_option() is atomic: the INSERT fails if it exists). */
    const OPT_LOCK = 'greenorb_statistics_job_lock';

    /** Seconds after which an abandoned lock (crashed request) may be stolen. */
    const LOCK_TTL = 600;

    /**
     * The self-healing jobs.
     *
     * @return array<string, array{interval:int, grace:int, callback:callable, daily_at?:int}>
     */
    private static function jobs(): array {
        return array(
            'close_sessions' => array(
                'interval' => 1800,             // matches GREENORB_STATISTICS_COOLDOWN
                'grace'    => 300,
                'callback' => array( 'GreenOrbStatistics_PageViews_Module', 'run_close_sessions' ),
            ),
            'daily_summary'  => array(
                'interval' => DAY_IN_SECONDS,
                'grace'    => 2 * HOUR_IN_SECONDS, // cron (01:00 daily) gets first go
                // Fallback is tied to the calendar day, not to the last run:
                // due from 03:00 UTC (the clock the cron event and the summary
                // dates use) on any day it has not yet run. On
                // interval + grace alone the run time slipped two hours later
                // every day and "yesterday" stayed empty for most of the next.
                'daily_at' => 3,
                'callback' => array( 'GreenOrbStatistics_PageViews_Module', 'run_daily_summary' ),
            ),
            'prune_visits'   => array(
                'interval' => WEEK_IN_SECONDS,
                'grace'    => 6 * HOUR_IN_SECONDS,
                'callback' => array( 'GreenOrbStatistics_PageViews_Module', 'run_prune' ),
            ),
            // Behavioural bot flagging (flag-only) — no cron of its own; runs
            // purely opportunistically like close_sessions.
            'bot_scan'       => array(
                'interval' => DAY_IN_SECONDS,
                'grace'    => 3 * HOUR_IN_SECONDS,
                'callback' => array( 'GreenOrbStatistics_Bot_Scanner', 'scan' ),
            ),
        );
    }

    public static function init(): void {
        // O(1) overdue check at the very end of every request (front, admin, ajax).
        add_action( 'shutdown', array( __CLASS__, 'maybe_run_due' ), 100 );
    }

    /**
     * Run one job now (used by both the cron hooks and the opportunistic path)
     * and record the stamp. Safe against a missing worker class.
     */
    public static function run( string $job ): void {
        $jobs = self::jobs();
        if ( ! isset( $jobs[ $job ] ) ) {
            return;
        }
        try {
            call_user_func( $jobs[ $job ]['callback'] );
        } catch ( \Throwable $e ) {
            if ( class_exists( 'GreenOrbStatistics_Error_Store' ) ) {
                GreenOrbStatistics_Error_Store::log( 'job_runner', $job . ': ' . $e->getMessage() );
            }
        }
        self::stamp( $job );
    }

    /** Record that a job ran just now. */
    public static function stamp( string $job ): void {
        $stamps         = self::stamps();
        $stamps[ $job ] = time();
        update_option( self::OPT_STAMPS, $stamps ); // autoloaded on purpose
    }

    /**
     * Unix timestamp a given job last ran, or 0 if it never has.
     *
     * @param  string $job Job key (e.g. 'bot_scan').
     * @return int
     */
    public static function last_run( string $job ): int {
        $stamps = self::stamps();
        return (int) ( $stamps[ $job ] ?? 0 );
    }

    /**
     * Seconds after its last run that a job counts as overdue (interval plus
     * grace) — the point from which any request will try to run it.
     *
     * @param  string $job Job key (e.g. 'prune_visits').
     * @return int    0 for an unknown job.
     */
    public static function overdue_after( string $job ): int {
        $jobs = self::jobs();
        return isset( $jobs[ $job ] ) ? $jobs[ $job ]['interval'] + $jobs[ $job ]['grace'] : 0;
    }

    /**
     * The last-run stamps.
     *
     * @return array<string, int>
     */
    private static function stamps(): array {
        $stamps = get_option( self::OPT_STAMPS, array() );
        return is_array( $stamps ) ? array_map( 'intval', $stamps ) : array();
    }

    /**
     * Shutdown handler: if any job is overdue (interval + grace), take the lock
     * and run what's due. Bails instantly on the healthy path.
     */
    public static function maybe_run_due(): void {
        if ( wp_doing_cron() ) {
            return; // cron requests already run jobs via their own hooks
        }

        $stamps = self::stamps();
        $due    = array();
        $now    = time();
        $fresh  = false;

        foreach ( self::jobs() as $name => $job ) {
            if ( ! isset( $stamps[ $name ] ) ) {
                // Fresh install / first sighting: plant the stamp, don't do heavy
                // work inside whatever request happened to come first.
                $stamps[ $name ] = $now;
                $fresh           = true;
                continue;
            }
            if ( isset( $job['daily_at'] ) ) {
                if ( gmdate( 'Y-m-d', $stamps[ $name ] ) < gmdate( 'Y-m-d', $now )
                    && (int) gmdate( 'G', $now ) >= (int) $job['daily_at']
                ) {
                    $due[] = $name;
                }
                continue;
            }
            if ( ( $now - $stamps[ $name ] ) >= ( $job['interval'] + $job['grace'] ) ) {
                $due[] = $name;
            }
        }

        if ( $fresh ) {
            update_option( self::OPT_STAMPS, $stamps );
        }
        if ( ! $due ) {
            return;
        }

        if ( ! self::acquire_lock() ) {
            return; // another request is already on it
        }

        // Don't make the visitor wait: hand the response back first when the
        // SAPI supports it, and keep going even if they disconnect.
        ignore_user_abort( true );
        if ( function_exists( 'fastcgi_finish_request' ) ) {
            fastcgi_finish_request();
        }

        foreach ( $due as $name ) {
            self::run( $name );
        }

        delete_option( self::OPT_LOCK );
    }

    /** Atomic lock via add_option(); steals locks older than LOCK_TTL. */
    private static function acquire_lock(): bool {
        if ( add_option( self::OPT_LOCK, (string) time(), '', false ) ) {
            return true;
        }
        $held = (int) get_option( self::OPT_LOCK, 0 );
        if ( $held && ( time() - $held ) > self::LOCK_TTL ) {
            // Abandoned (request died mid-run) — steal it.
            update_option( self::OPT_LOCK, (string) time(), false );
            return true;
        }
        return false;
    }
}
