<?php
/**
 * Plan descriptor helpers.
 *
 * Single source of truth for plan codes, paid/pro-plus checks, labels,
 * prices, and badge colours. Never compare `$plan === 'pro'` inline —
 * call BitBot_Plan methods so adding a new tier (or renaming one) is a
 * single-file change.
 *
 * @package    BitBot
 * @subpackage BitBot/includes
 * @since      1.7.0
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plan helper.
 *
 * Matches the plan codes returned by the backend `GetPlanStatus` RPC.
 *
 * @since 1.7.0
 */
class BitBot_Plan {

    const FREE     = 'free';
    const PRO      = 'pro';
    const PRO_PLUS = 'pro_plus';

    /**
     * Every paying tier. Anything in this set disables upsell CTAs and
     * unlocks gated UI. The plan never decides the "Powered by" link: that
     * is the site administrator's own opt-in (BitBot_Consent).
     */
    const PAID = array( self::PRO, self::PRO_PLUS );

    /**
     * Persistent option that holds the last-known plan snapshot
     * (plan + usage + limits). Read by both the admin UI and the
     * front-end widget — the widget has no business hitting the API
     * on every page view, so it relies on this cache being kept
     * reasonably fresh by admin-side refreshes + the scheduled cron.
     */
    const STATUS_OPTION = 'bitbot_plan_status_cached';

    /**
     * Short-lived throttle transient. While present, admin-side
     * callers skip the API round-trip and reuse the persisted
     * option. Expiring the transient doesn't invalidate the option —
     * it only signals "you may re-fetch now".
     */
    const STATUS_THROTTLE_TRANSIENT = 'bitbot_plan_status';

    // 60s throttle: short enough that plan changes (Stripe checkout,
    // cancellation, manual DB flip) reflect on the next admin page load
    // within ~1 minute, long enough to avoid hammering our backend on
    // rapid-fire admin navigation. Webhook-driven plan changes also
    // bust the cache directly on the ?subscription=success / cancelled
    // landing URL, so 60s is the worst case, not the typical case.
    const STATUS_THROTTLE_SECONDS = 60;

    /**
     * The visitor-side refresh (the widget settings endpoint): how long the
     * backend is left alone after a good answer, and after a failed one.
     */
    const VISITOR_THROTTLE_TRANSIENT = 'bitbot_widget_plan_throttle';
    const VISITOR_REFRESH_SECONDS    = 300;
    const VISITOR_RETRY_SECONDS      = 60;
    // Seconds the visitor request may wait for the backend. Well inside
    // VISITOR_RETRY_SECONDS, and a visitor's page must not hang on our backend.
    const VISITOR_FETCH_TIMEOUT      = 10;

    /**
     * When the newest stored plan was ASKED for (this server's clock, float
     * seconds). An answer asked for earlier than this is older than what is
     * stored and is thrown away; see store_cached_status().
     */
    const ASKED_AT_OPTION = 'bitbot_plan_asked_at';

    /** Seconds a cache bust waits for the store lock; a store waits 3. */
    const BUST_LOCK_WAIT = 10;

    /** Test seam: a callable returning the current time as a float. */
    public static $clock = null;

    /**
     * Cron hook name used by the plugin activation hook to keep the
     * persisted status fresh even on sites where an admin rarely
     * opens the dashboard.
     */
    const REFRESH_CRON_HOOK = 'bitbot_refresh_plan_status';

    /**
     * Coerce an unknown value into a recognised plan code.
     * Anything we don't know about is treated as Free.
     *
     * @param mixed $plan
     * @return string One of self::FREE | self::PRO | self::PRO_PLUS.
     */
    public static function normalize( $plan ) {
        if ( $plan === self::PRO || $plan === self::PRO_PLUS ) {
            return $plan;
        }
        return self::FREE;
    }

    /**
     * True for any paying tier (Assistant or Agent).
     *
     * @param mixed $plan
     * @return bool
     */
    public static function is_paid( $plan ) {
        return in_array( self::normalize( $plan ), self::PAID, true );
    }

    /**
     * True only for the top Agent tier (code pro_plus).
     *
     * @param mixed $plan
     * @return bool
     */
    public static function is_pro_plus( $plan ) {
        return self::normalize( $plan ) === self::PRO_PLUS;
    }

    /**
     * True when the cached plan snapshot reports accessMode === "expired"
     * (subscription lapsed or access force-expired). Drives the proactive widget
     * hide on enqueue so visitors don't see a FAB they'd click into a
     * dead chat. Defaults to false on missing cache / older payloads so
     * we fail OPEN — the widget's reactive expired-access handler still
     * catches anything we miss here.
     *
     * @return bool
     */
    public static function is_access_expired() {
        $status = self::get_cached_status();
        if ( ! is_array( $status ) ) {
            return false;
        }
        return isset( $status['accessMode'] ) && $status['accessMode'] === 'expired';
    }

    /**
     * True when the cached plan snapshot says voice calls are part of the
     * site's plan: a paid plan (Assistant or Agent) that is not expired.
     * The widget shows its Call button only then, so a site that dropped
     * to Free stops offering a call the backend would refuse, and the
     * button comes back on its own when the site is paid again (the
     * owner's "Voice calls" switch is kept).
     *
     * Fails OPEN on a missing cache, like its siblings: the backend
     * checks the plan again on every call start.
     *
     * @since 2.2.11
     * @return bool
     */
    public static function voice_included() {
        $status = self::get_cached_status();
        if ( ! is_array( $status ) || ! isset( $status['plan'] ) ) {
            return true;
        }
        if ( isset( $status['accessMode'] ) && $status['accessMode'] === 'expired' ) {
            return false;
        }
        return self::is_paid( $status['plan'] );
    }

    /**
     * True when the bot genuinely can't reply right now, from the cached
     * plan snapshot — either the sub is expired OR a Free site has used its
     * monthly chat allowance. Drives the server-authoritative widget hide
     * (build_widget_config -> config.accessPaused) so visitors never see a
     * FAB that clicks into a dead chat, and the widget reappears on its own
     * once the cap resets / the site upgrades (no client flag or timer).
     *
     * Fails OPEN on a missing / partial cache so an install that hasn't
     * fetched its plan once stays functional.
     *
     * @return bool
     */
    public static function is_access_paused() {
        $status = self::get_cached_status();
        if ( ! is_array( $status ) ) {
            return false;
        }
        // Expired sub / ToS force-expire.
        if ( isset( $status['accessMode'] ) && $status['accessMode'] === 'expired' ) {
            return true;
        }
        // Free monthly chat cap reached.
        $plan = self::normalize( isset( $status['plan'] ) ? $status['plan'] : self::FREE );
        if ( $plan === self::FREE ) {
            $used = isset( $status['usage']['chatMessagesThisMonth'] ) ? (int) $status['usage']['chatMessagesThisMonth'] : 0;
            $cap  = isset( $status['limits']['chatMessagesPerMonth'] ) ? (int) $status['limits']['chatMessagesPerMonth'] : 0;
            if ( $cap > 0 && $used >= $cap ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Short human label: "Free", "Assistant", "Agent" (codes: free, pro, pro_plus).
     *
     * @param mixed $plan
     * @return string
     */
    public static function label( $plan ) {
        switch ( self::normalize( $plan ) ) {
            case self::PRO_PLUS:
                return 'Agent';
            case self::PRO:
                return 'Assistant';
            default:
                return 'Free';
        }
    }

    /**
     * Display price for the Plan card.
     *
     * @param mixed $plan
     * @return string
     */
    public static function price( $plan ) {
        switch ( self::normalize( $plan ) ) {
            case self::PRO_PLUS:
                return '$49/month';
            case self::PRO:
                return '$20/month';
            default:
                return __( 'Free forever', 'bitbot' );
        }
    }

    /**
     * Badge background colour for the plan pill.
     *
     * @param mixed $plan
     * @return string Hex colour.
     */
    public static function badge_color( $plan ) {
        switch ( self::normalize( $plan ) ) {
            case self::PRO_PLUS:
                return '#8b5cf6';
            case self::PRO:
                return '#46b450';
            default:
                return '#6b6b6b';
        }
    }

    /**
     * Read the persisted plan snapshot, or null if no cache exists.
     *
     * Front-end callers (widget) should use this directly — they
     * must not hit the API on every page view.
     *
     * @return array|null { plan: string, limits: array, usage: array } or null if uncached.
     */
    public static function get_cached_status() {
        $status = get_option( self::STATUS_OPTION, null );
        return is_array( $status ) ? $status : null;
    }

    /** The current time on this server, float seconds. Take it BEFORE asking the backend. */
    public static function now() {
        return is_callable( self::$clock ) ? (float) call_user_func( self::$clock ) : microtime( true );
    }

    /**
     * Persist a plan snapshot for both the admin UI and the widget
     * to read. Also re-arms the admin-side refresh throttle so we
     * don't re-hit the API within STATUS_THROTTLE_SECONDS.
     *
     * Several requests can be asking the backend at once (an admin page, a
     * visitor's widget, the first boot), and they answer in any order. Each
     * passes the time it ASKED; the answer is stored only if nothing asked
     * later has been stored already, so an older answer never replaces a newer
     * plan. The compare and the write happen under a database lock and the
     * stored time is read from the database itself, because each PHP request
     * keeps its own copy of options and transients and cannot see another
     * request's write through them.
     *
     * @param array      $status   Must at minimum contain a 'plan' key.
     * @param float|null $asked_at self::now() taken before the backend was asked. Null: now.
     * @return bool False when the answer was older than the stored plan and was thrown away.
     */
    public static function store_cached_status( array $status, $asked_at = null ) {
        $asked_at = null === $asked_at ? self::now() : (float) $asked_at;
        $lock     = self::lock();
        $locked   = 'held' === $lock;
        $stored   = false;
        // 'busy': another request is storing or busting right now and did not
        // finish in time. This answer is skipped, not written unlocked beside
        // it; the plan is asked for again within a minute.
        if ( 'busy' !== $lock && $asked_at >= self::stored_asked_at() ) {
            // The backend's id for this site: the widget answer stream is addressed by it.
            if ( isset( $status['siteId'] ) ) {
                BitBot_API_Client::remember_site_id( $status['siteId'] );
            }
            self::put_option( self::ASKED_AT_OPTION, sprintf( '%.6F', $asked_at ) );
            self::put_option( self::STATUS_OPTION, $status );
            $stored = true;
        }
        if ( $locked ) {
            self::unlock();
        }
        // A skipped store leaves the admin throttle alone, so the next admin page asks again.
        if ( 'busy' !== $lock ) {
            set_transient(
                self::STATUS_THROTTLE_TRANSIENT,
                true,
                self::STATUS_THROTTLE_SECONDS
            );
        }
        return $stored;
    }

    /**
     * The asked-at time of the stored plan, read from the database, never from
     * this request's cache. A time more than a minute in the future (the
     * server clock was set back) is ignored, so it cannot block every store.
     *
     * @return float 0.0 when there is none.
     */
    private static function stored_asked_at() {
        global $wpdb;
        if ( is_object( $wpdb ) && ! empty( $wpdb->options ) ) {
            $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::ASKED_AT_OPTION ) );
        } else {
            $raw = get_option( self::ASKED_AT_OPTION, 0 );
        }
        $at = is_numeric( $raw ) ? (float) $raw : 0.0;
        return $at > self::now() + 60 ? 0.0 : $at;
    }

    /** The lock's name: per database and table prefix, since MySQL lock names are server-wide. */
    private static function lock_name() {
        global $wpdb;
        return 'bitbot_plan_' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . ( is_object( $wpdb ) && isset( $wpdb->prefix ) ? $wpdb->prefix : '' ) );
    }

    /**
     * Take the plan-store lock (MySQL GET_LOCK).
     *
     * @param int $wait Seconds to wait for it.
     * @return string 'held': taken, release it. 'busy': another request holds
     *                it and did not let go in time. 'none': this database has
     *                no such lock (GET_LOCK answered NULL or there is no
     *                database object), so there is nothing to wait for.
     */
    private static function lock( $wait = 3 ) {
        global $wpdb;
        if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
            return 'none';
        }
        $hide = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : null;
        $got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name(), (int) $wait ) );
        if ( null !== $hide ) {
            $wpdb->suppress_errors( $hide );
        }
        if ( null === $got ) {
            return 'none';
        }
        return '1' === (string) $got ? 'held' : 'busy';
    }

    private static function unlock() {
        global $wpdb;
        $hide = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : null;
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
        if ( null !== $hide ) {
            $wpdb->suppress_errors( $hide );
        }
    }

    /**
     * Store a non-autoloaded option that an admin request writes and visitor
     * requests read, so the object cache cannot keep serving the old value.
     *
     * Some persistent object caches (LiteSpeed with "Cache WP-Admin" off)
     * ignore cache WRITES made from wp-admin: an admin page stores the new
     * value in the database while visitors keep reading the old one from the
     * cache, and a later visitor-side write cannot repair it, because
     * update_option() finds the database row already equal and leaves the
     * cache alone. On the configuration observed a cache DELETE is honoured
     * from wp-admin, so the cached copy is dropped before the write, and again
     * after it whatever update_option() returned: a visitor that read between
     * the first delete and the write has put the OLD row back. This narrows
     * that window to the write itself; it is not an atomic protocol.
     *
     * @param string $name     Option name (not autoloaded).
     * @param mixed  $value    Value.
     * @return bool update_option()'s answer.
     */
    public static function put_option( $name, $value ) {
        wp_cache_delete( $name, 'options' );
        $changed = update_option( $name, $value, false );
        wp_cache_delete( $name, 'options' );
        return $changed;
    }

    /**
     * Refresh the stored plan from a visitor request, at most once per
     * VISITOR_REFRESH_SECONDS.
     *
     * The hold set before asking is the SHORT one. It keeps other visitors
     * from asking at the same time, and it is all that remains when the
     * request fails or its answer is thrown away as older than the stored
     * plan, so a request that never reaches the backend costs a minute, not a
     * further five. Only a stored answer earns the full hold. The hold is a
     * rate limit, not a lock: two visitors arriving in the same instant can
     * both ask, and store_cached_status() decides which answer stands.
     *
     * @param callable $fetch Returns the GetPlanStatus answer array. Must
     *                        time out inside VISITOR_FETCH_TIMEOUT.
     */
    public static function refresh_for_visitors( callable $fetch ) {
        if ( get_transient( self::VISITOR_THROTTLE_TRANSIENT ) ) {
            return;
        }
        set_transient( self::VISITOR_THROTTLE_TRANSIENT, 1, self::VISITOR_RETRY_SECONDS );
        $asked_at = self::now();
        $plan     = $fetch();
        if ( ! is_array( $plan ) || empty( $plan['success'] ) || empty( $plan['data'] ) || ! is_array( $plan['data'] ) ) {
            return;
        }
        if ( self::store_cached_status( $plan['data'], $asked_at ) ) {
            set_transient( self::VISITOR_THROTTLE_TRANSIENT, 1, self::VISITOR_REFRESH_SECONDS );
        }
    }

    /**
     * True while the throttle transient is live — admin-side code
     * should skip the API call and reuse the persisted option.
     *
     * @return bool
     */
    public static function is_refresh_throttled() {
        return (bool) get_transient( self::STATUS_THROTTLE_TRANSIENT );
    }

    /**
     * Clear both caches. Called on successful checkout, cancel, or
     * any other point where the plan may have changed server-side.
     */
    public static function bust_cache() {
        // The plan changed just now: an answer asked for before this moment
        // describes the old plan and must not be stored after the bust. Under
        // the same lock as store_cached_status(), so a store that has already
        // passed its compare finishes first and is then cleared here, instead
        // of writing the old plan back after the bust.
        // A bust cannot be skipped, so it waits longer than any store may
        // (BUST_LOCK_WAIT). If the lock is still busy after that, it goes ahead
        // unlocked: a store stalled that long inside its two writes could then
        // put the old plan back, until the next refresh (a minute in wp-admin,
        // five for visitors) replaces it.
        $locked = 'held' === self::lock( self::BUST_LOCK_WAIT );
        self::put_option( self::ASKED_AT_OPTION, sprintf( '%.6F', self::now() ) );
        wp_cache_delete( self::STATUS_OPTION, 'options' );
        delete_option( self::STATUS_OPTION );
        if ( $locked ) {
            self::unlock();
        }
        delete_transient( self::STATUS_THROTTLE_TRANSIENT );
    }
}
