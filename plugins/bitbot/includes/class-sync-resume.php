<?php
/**
 * What to do next with a site's sync, decided in one place.
 *
 * A sync is a chain of ticks. The chain used to depend on wp-cron or on the
 * owner keeping the admin open, a failed batch ended the run for good, and
 * the hourly retry started over from page one. Now anything that wants the
 * sync to move (the backend's nudge, the hourly cron, an admin load) asks
 * this class, and a run that stopped is picked up where it stopped.
 *
 * Pure: no WordPress calls, so it runs under tests/test-sync-resume.php.
 *
 * @package BitBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BitBot_Sync_Resume {

    /** A run that failed this many times in a row is left for the owner's "Sync now". */
    const MAX_REVIVES = 12;

    /** The longest wait between two tries of a run that keeps failing. */
    const MAX_WAIT = 1800;

    /** Tries a run gets after a failure the backend answered with a refusal (it may pass; it usually will not). */
    const MAX_REVIVES_REFUSED = 2;

    /**
     * How long one tick's lease lasts before another worker may take the run over. A tick renews it before
     * every batch; a worker that outlives it loses the lease, and with it the right to write progress.
     */
    const LEASE_SECONDS = 300;

    /** How long the lease is held while deciding what to do (no page work happens under it). */
    const DECIDE_LEASE_SECONDS = 60;

    /** How long a new run may spend reading its page list before a tick reads it instead. */
    const LISTING_GRACE_SECONDS = 600;

    /** A tick that finds the run leased looks again after this long. */
    const BUSY_RETRY_SECONDS = 90;

    /** The run option holds this prefix after the owner pressed Stop. */
    const STOP_PREFIX = 'stopped-';

    /** Did the owner stop the sync? Readable from the run id alone, which Stop writes first. */
    public static function is_stopped( $current_run ) {
        return 0 === strpos( (string) $current_run, self::STOP_PREFIX );
    }

    /**
     * How many more tries a failed batch earns.
     *
     * No answer, a rate limit or a server error passes by itself: MAX_REVIVES.
     * A refusal the backend spoke (HTTP 4xx) is tried MAX_REVIVES_REFUSED more
     * times, because a refusal can come from a passing fault behind it. A
     * failure marked permanent (the key is not known) earns none: it stays
     * until the site reconnects or the owner presses Sync now.
     *
     * @param array $result The failed result of BitBot_Api_Client::sync_batch.
     * @return int
     */
    public static function tries_for( $result ) {
        if ( ! is_array( $result ) || ! empty( $result['permanent'] ) ) {
            return 0;
        }
        if ( ! empty( $result['transport'] ) ) {
            return self::MAX_REVIVES;
        }
        $status = isset( $result['status'] ) ? (int) $result['status'] : 0;
        if ( 429 === $status || $status >= 500 ) {
            return self::MAX_REVIVES;
        }
        return self::MAX_REVIVES_REFUSED;
    }

    /**
     * Seconds a failed run waits before its next try: 1 minute, then 2, 4, 8...
     * up to MAX_WAIT. A site that keeps failing is asked less and less often.
     */
    public static function revive_wait( $revives ) {
        $revives = max( 0, (int) $revives );
        return (int) min( self::MAX_WAIT, 60 * pow( 2, min( $revives, 10 ) ) );
    }

    /**
     * The next step.
     *
     * @param mixed  $progress     The stored sync progress (array) or anything else when there is none.
     * @param string $current_run  The site's current run id.
     * @param string $engine_state The render pass's state ('' when there is none).
     * @param bool   $never_synced The backend has no finished sync from this site.
     * @param int    $now          Unix time.
     * @param bool   $rebuild      The backend asked for a REBUILD (its knowledge base was cleared): a finished
     *                             run does not stop the start. Everything in flight still comes first, and a Stop
     *                             (run id or an idle record) still means no.
     * @return string 'tick'   a run is collecting pages: do one tick of it
     *                'revive' a run stopped on an error it can recover from, and its wait is over: put it back and tick
     *                'wait'   such a run, but it failed too recently
     *                'render' the page collecting is done and the render pass is in flight: continue that
     *                'render_setup' the page collecting is done, a render pass is owed, and none exists: set it up
     *                'start'  the site has never finished a sync and the current run has left no record: start one
     *                'none'   nothing to do
     */
    public static function decide( $progress, $current_run, $engine_state, $never_synced, $now, $rebuild = false ) {
        $mine = is_array( $progress ) && isset( $progress['run_id'], $progress['state'] ) && (string) $progress['run_id'] === (string) $current_run;
        if ( $mine && 'running' === $progress['state'] ) {
            return 'tick';
        }
        if ( $mine && 'error' === $progress['state'] && ! empty( $progress['resumable'] ) ) {
            $revives = isset( $progress['revives'] ) ? (int) $progress['revives'] : 0;
            $allowed = isset( $progress['max_revives'] ) ? (int) $progress['max_revives'] : self::MAX_REVIVES;
            if ( $revives < $allowed ) {
                $since = (int) $now - (int) ( isset( $progress['updated_at'] ) ? $progress['updated_at'] : 0 );
                return $since >= self::revive_wait( $revives ) ? 'revive' : 'wait';
            }
            // Failed too many times: left for the owner, unless the backend explicitly asks for a rebuild.
            if ( ! $rebuild ) {
                return 'none';
            }
        }
        if ( in_array( (string) $engine_state, array( 'running', 'stalled' ), true ) ) {
            return 'render';
        }
        // The page pass finished owing a render pass, and none exists: its worker died between the two.
        if ( $mine && 'done' === $progress['state'] && ! empty( $progress['render_pending'] ) && in_array( (string) $engine_state, array( '', 'off' ), true ) ) {
            return 'render_setup';
        }
        // Start only when this run has left no record at all. A record means the plugin already tried and the
        // outcome is the owner's to act on: stopped by them (idle), finished (done), or failed for good (error).
        // And never after a Stop, even one whose record is not written yet: the run id already says so.
        if ( $never_synced && ! $mine && ! self::is_stopped( $current_run ) ) {
            return 'start';
        }
        // A rebuild is an explicit request: a finished (or failed for good) record does not stop it. The owner's
        // Stop does, whether it shows in the run id or in an idle record.
        if ( $rebuild && ! self::is_stopped( $current_run ) && ! ( $mine && 'idle' === $progress['state'] ) ) {
            return 'start';
        }
        return 'none';
    }

    /** wp_json_encode when WordPress is loaded, json_encode otherwise (the test harness). */
    private static function json( $value ) {
        return function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value );
    }

    /** A "pending" mark older than this is a start that never took hold: the next request may start again. */
    const REBUILD_PENDING_SECONDS = 180;

    /**
     * Whether a rebuild request may START a sync, given what was stored for earlier requests.
     *
     * The stored value is array( generation, run_id|null, at ). run_id null = PENDING: a start was requested for
     * this generation and no run has been established yet. run_id set = ESTABLISHED: the run that start created.
     * A request for generation G is refused only when a run was established FOR G (in flight, finished, or
     * stopped by the owner: the in-flight and Stop cases are decided by decide() before this). A pending mark
     * refuses only while it is fresh (a repeat arriving mid-start must not start a second sync); an old one
     * is a start that died and lets the next request start again. An established run that the run option still
     * names but that left no progress record never started either, so that is allowed to start again too.
     *
     * @param string $action      What decide() said.
     * @param mixed  $stored      The stored value (array) or anything else when there is none.
     * @param string $generation  The generation of this request.
     * @param int    $now         Unix time.
     * @param string $current_run The run option now.
     * @param mixed  $progress    The stored progress record.
     * @return string 'start', 'none' (this generation already has its run), 'busy' (a start is pending), or $action
     */
    public static function rebuild_action( $action, $stored, $generation, $now = 0, $current_run = '', $progress = false ) {
        if ( 'start' !== $action || ! is_array( $stored ) || ! isset( $stored['generation'] ) || (string) $stored['generation'] !== (string) $generation ) {
            return $action;
        }
        $run = isset( $stored['run_id'] ) ? (string) $stored['run_id'] : '';
        if ( '' === $run ) {
            $age = (int) $now - (int) ( isset( $stored['at'] ) ? $stored['at'] : 0 );
            return $age < self::REBUILD_PENDING_SECONDS ? 'busy' : 'start';
        }
        $has_record = is_array( $progress ) && isset( $progress['run_id'] ) && (string) $progress['run_id'] === $run;
        if ( $run === (string) $current_run && ! $has_record ) {
            return 'start';
        }
        return 'none';
    }

    /**
     * One rebuild request, end to end, over an atomic key store.
     *
     * Every attempt has an identity: a token, written into its own pending mark. The mark is only ever changed
     * with compare-and-swap on the EXACT stored text (store->cas / store->delete_if are single SQL statements
     * that match the stored value byte for byte, BitBot_Gather_WP_Store), so a caller that has lost its place
     * (a stalled request, a lease that expired and was taken over) can never change a mark that is no longer its
     * own. The steps:
     *   1. read the raw mark once; decide the verdict (rebuild_action) from it;
     *   2. put this attempt's PENDING mark down: add() when there was none, else cas(the raw text read, pending).
     *      Losing that race means another attempt got there first: answer 'busy', start nothing;
     *   3. start. The starter calls back the moment its run claim succeeds; the callback links the mark to the
     *      run with cas(pending, established), which only applies while the mark still holds THIS token;
     *   4. a start that returns 'superseded' BEFORE its claim drops its own pending mark (delete_if on its exact
     *      text). One that was superseded AFTER its claim (the callback ran) leaves the mark alone: a run was
     *      established for the generation. A caller whose mark is gone or replaced touches nothing.
     * An exception from the starter leaves the pending mark: it goes stale and the next request starts again.
     *
     * @param string   $generation
     * @param int      $now
     * @param object   $store        get / add / cas / delete_if (BitBot_Gather_Store)
     * @param string   $key          The mark's key
     * @param string   $current_run
     * @param mixed    $progress
     * @param callable $start        function( callable $on_claimed ): array   may throw
     * @param string   $token        This attempt's identity (random per call)
     * @return array array( 'action' => start|none|busy, 'started' => the starter's answer or null )
     */
    public static function start_rebuild( $generation, $now, $store, $key, $current_run, $progress, $start, $token ) {
        $raw     = $store->get( $key );
        $stored  = is_string( $raw ) ? json_decode( $raw, true ) : null;
        $verdict = self::rebuild_action( 'start', $stored, $generation, $now, $current_run, $progress );
        if ( 'start' !== $verdict ) {
            return array( 'action' => $verdict, 'started' => null );
        }
        $mark    = function ( $run_id ) use ( $generation, $now, $token ) {
            return (string) self::json( array( 'generation' => (string) $generation, 'run_id' => $run_id, 'at' => (int) $now, 'token' => (string) $token ) );
        };
        $pending = $mark( null );
        $placed  = null === $raw ? $store->add( $key, $pending ) : $store->cas( $key, (string) $raw, $pending );
        if ( ! $placed ) {
            return array( 'action' => 'busy', 'started' => null );
        }
        $claimed = false;
        $started = call_user_func( $start, function ( $run_id ) use ( $store, $key, $pending, $mark, &$claimed ) {
            $claimed = true;
            $store->cas( $key, $pending, $mark( (string) $run_id ) );
        } );
        if ( is_array( $started ) && ! empty( $started['superseded'] ) ) {
            if ( ! $claimed ) {
                $store->delete_if( $key, $pending );
            }
            return array( 'action' => 'none', 'started' => $started );
        }
        return array( 'action' => 'start', 'started' => $started );
    }

    /**
     * Set up the render pass a finished page pass owes, and take the "owed" flag off only once it exists.
     *
     * Only the holder of the sync lease may do this, one at a time: setting a render pass up clears whatever
     * render pass is stored, so a second caller doing it beside the first would wipe the first one's pass.
     * The steps, each a callable so the order can be tested without WordPress:
     *
     * @param callable $owns     function(): bool   this caller still holds the lease
     * @param callable $exists   function(): bool   a render pass of THIS run is stored
     * @param callable $can      function(): bool   a render pass can be set up at all (gather v2 is on)
     * @param callable $begin    function(): void   set the render pass up (clears any stored one first)
     * @param callable $clear    function(): bool   take the flag off, fenced on the lease
     * @return string 'lost'    the lease is gone: nothing was touched
     *                'ready'   a render pass of this run exists and the flag is off
     *                'dropped' no render pass can be set up, so nothing is owed any more: the flag is off
     *                'owed'    still owed (the setup did not leave a pass, or the flag write was fenced off)
     */
    public static function setup_owed_render( $owns, $exists, $can, $begin, $clear ) {
        if ( ! call_user_func( $owns ) ) {
            return 'lost';
        }
        if ( ! call_user_func( $exists ) ) {
            if ( ! call_user_func( $can ) ) {
                return call_user_func( $clear ) ? 'dropped' : 'owed';
            }
            call_user_func( $begin );
        }
        // The flag comes off only for a pass that is really stored, and only by a caller still holding the lease.
        if ( call_user_func( $exists ) && call_user_func( $clear ) ) {
            return 'ready';
        }
        return 'owed';
    }
}
