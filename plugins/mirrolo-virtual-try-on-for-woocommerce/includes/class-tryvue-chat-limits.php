<?php
/**
 * AI Shopping Assistant — request admission control.
 *
 * Everything that decides whether ONE storefront request is allowed to cost the
 * shop money or a PHP worker lives here, in one place:
 *
 *   1. DAILY QUOTAS  — per logged-in account, or per client IP for guests.
 *      Claimed atomically BEFORE the upstream call so a message can never be
 *      billed without a slot, and refunded when the upstream call fails so an
 *      error never eats a shopper's allowance.
 *
 *   2. CONCURRENCY SLOTS — a bounded number of chat requests may be in flight
 *      at once. An assistant turn holds a PHP-FPM worker for as long as the
 *      model takes to answer; without a ceiling, a handful of visitors (or one
 *      script) can occupy every worker a shared host has and take the WHOLE
 *      storefront down, not just the chat. The cap is the difference between
 *      "the assistant is busy" and "the shop is offline".
 *
 * Both mechanisms are self-healing by construction: every lock either lives in
 * a cache entry with a TTL or carries a timestamp that makes it reclaimable, so
 * a request killed mid-flight (fatal error, worker timeout, deploy) can never
 * leave the store permanently throttled.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Chat_Limits {

	/**
	 * Default daily message allowance for an anonymous visitor, applied to
	 * stores that have never chosen one.
	 *
	 * WHY A NON-ZERO DEFAULT: every assistant turn spends the shop's credits,
	 * and the widget is public by default. "Unlimited unless the owner thinks to
	 * cap it" makes the safe configuration the one nobody picks — a single
	 * scripted client could drain a month of credits before anyone notices. A
	 * generous-but-finite default protects the owner's money by construction,
	 * and is far above what a genuine shopper ever sends in a day.
	 */
	const DEFAULT_GUEST_DAILY_LIMIT = 25;

	/**
	 * Default daily allowance for a logged-in customer. Higher than the guest
	 * cap: an account is harder to forge than an IP, and a signed-in shopper
	 * mid-purchase is exactly who we want to keep talking.
	 */
	const DEFAULT_ACCOUNT_DAILY_LIMIT = 100;

	/**
	 * Maximum assistant turns in flight at once on this site.
	 *
	 * Deliberately SMALL. The number has to sit comfortably below the site's
	 * PHP worker count, and entry-level shared hosting — which is where most
	 * WooCommerce stores live — commonly runs two to four workers. A ceiling of
	 * six on such a host is not a ceiling at all: it permits the assistant to
	 * hold every worker the site has for the length of a model reply, which is
	 * the exact outcome this class exists to prevent. Three leaves headroom on
	 * the smallest host and still serves far more concurrent shoppers than a
	 * real storefront produces; dedicated infrastructure raises it through the
	 * `tryvue_chat_max_concurrent` filter, where the person changing it knows
	 * how many workers they actually have.
	 */
	const DEFAULT_MAX_CONCURRENT = 3;

	/**
	 * How long a concurrency slot may be held before it is considered abandoned.
	 *
	 * Must exceed the WORST CASE a healthy request can take, or a slow-but-fine
	 * reply has its slot stolen while it is still legitimately working — which
	 * shows up as the assistant refusing shoppers on a site that is not actually
	 * busy.
	 *
	 * That worst case is NOT one upstream timeout. TryVue_Chat::message() can
	 * make the call TWICE: a server that predates page context rejects the
	 * unknown key with a 400, and the request is retried without it. Two
	 * MESSAGE_TIMEOUT (90s) calls is 180 seconds — exactly the old value, so the
	 * boundary case had a live slot eligible for reclaim at the very moment it
	 * was still working. 240 clears both calls with real headroom and is still
	 * far below anything a shopper would wait through.
	 */
	const SLOT_TTL = 240;

	/** Option/cache key prefix for concurrency slots. */
	const SLOT_PREFIX = 'tryvue_chat_slot_';

	/** Cache group for the counters (only used with a persistent object cache). */
	const CACHE_GROUP = 'tryvue';

	/** Option key prefix for the quota mutex (no-object-cache sites only). */
	const MUTEX_PREFIX = 'tryvue_chat_qlock_';

	/**
	 * How long a quota lock may be held before a waiter steals it. The critical
	 * section is two fast queries, so anything at this scale means the holder
	 * died mid-flight rather than that it is still working.
	 */
	const MUTEX_TTL = 10;

	/** How many times a waiter retries before giving up on the lock. */
	const MUTEX_TRIES = 12;

	/** Pause between mutex attempts, in microseconds (12 x 15ms ≈ 180ms worst case). */
	const MUTEX_WAIT_US = 15000;

	/** @var string[] Slots acquired by THIS request, released on shutdown. */
	private static $held = array();

	/* ─────────────────────────────────────────────────────────────────────
	 *  THE ATOMIC PRIMITIVE EVERY LOCK IN THIS MODULE IS BUILT ON
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Create an option row ONLY if nobody else already has, atomically.
	 *
	 * WHY THIS IS NOT add_option(). Every lock here — the quota mutex, the
	 * concurrency slots, and the catalog sync's batch lock — used to be built on
	 * add_option(), on the belief that the UNIQUE index on `option_name` makes
	 * it succeed for exactly one caller. It does not. WordPress core (see
	 * wp-includes/option.php) reads first and writes second:
	 *
	 *     if ( ... !== get_option( $option ) ) { return false; }        // check
	 *     $wpdb->query( "INSERT ... ON DUPLICATE KEY UPDATE ..." );     // act
	 *
	 * so two requests that arrive between the SELECT and the INSERT both pass
	 * the check, and the INSERT overwrites instead of failing — both callers are
	 * told they hold the lock. The window is a single cached read, which is why
	 * it never showed up in testing, and the consequences were real all the
	 * same: a visitor slipping past their daily allowance, more assistant turns
	 * in flight than the site has PHP workers, two sync batches shipping the
	 * same products and double-counting the progress bar.
	 *
	 * INSERT IGNORE has no check to race. MySQL resolves the duplicate key
	 * inside the statement and reports 1 affected row for the caller that
	 * created it and 0 for everyone else, which is the guarantee the comments
	 * above these locks always claimed. It is what WordPress core itself uses
	 * for the upgrader lock (WP_Upgrader::create_lock), and what the studio's
	 * per-product write lock in TryVue_Studio already does — this module was
	 * the one place still trusting add_option().
	 *
	 * The cache housekeeping afterwards is not optional. Writing behind
	 * WordPress's back leaves get_option() serving whatever it last decided
	 * about this key — and every lock here READS the row it just failed to take,
	 * to find out whether the holder abandoned it. A stale `notoptions` entry
	 * would answer "no such row" for a lock that plainly exists, so the waiter
	 * would never reclaim it.
	 *
	 * @param string $option Option name to claim.
	 * @param string $value  Value to store (a timestamp, for the reclaim logic).
	 * @return bool True when THIS caller created the row.
	 */
	public static function claim_row( string $option, string $value ): bool {
		global $wpdb;

		// 'off' is the WP 6.6+ spelling of the pre-6.6 'no'. Both are excluded
		// from wp_load_alloptions(), so these hot, short-lived rows are never
		// loaded into every page request either way.
		$autoload = function_exists( 'wp_autoload_values_to_autoload' ) ? 'off' : 'no';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the whole point is an atomic test-and-set that add_option() cannot provide; caching is repaired below.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, %s)",
				$option,
				$value,
				$autoload
			)
		);

		// Whatever the outcome, WordPress's idea of this key is now wrong.
		wp_cache_delete( $option, 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $option ] ) ) {
			unset( $notoptions[ $option ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}

		// A query error (false) is not a claim. Every caller treats "no lock" as
		// "do less work", so failing this way is the safe direction.
		return 1 === (int) $inserted;
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  DAILY QUOTAS
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Resolve the quota that applies to the CURRENT request.
	 *
	 * A logged-in customer is capped by the per-ACCOUNT limit (keyed on their
	 * user id) — the fairer, harder-to-evade limit, since it follows the account
	 * across devices and IPs. A guest is capped by the per-IP limit. Either can
	 * be switched off by the owner (0 = unlimited).
	 *
	 * @param TryVue $plugin Plugin singleton (settings source).
	 * @param string $ip     Resolved client IP for guest keying.
	 * @return array{key: string, limit: int} Empty key means "no quota applies".
	 */
	public static function resolve_quota( TryVue $plugin, string $ip ): array {
		$uid = get_current_user_id();
		$day = self::quota_day();

		if ( $uid > 0 ) {
			$limit = (int) $plugin->get_setting( 'chat_account_daily_limit', self::DEFAULT_ACCOUNT_DAILY_LIMIT );
			return $limit > 0
				? array(
					'key'   => 'tryvue_cu_' . $uid . '_' . $day,
					'limit' => $limit,
				)
				: array(
					'key'   => '',
					'limit' => 0,
				);
		}

		$limit = (int) $plugin->get_setting( 'chat_visitor_daily_limit', self::DEFAULT_GUEST_DAILY_LIMIT );
		return $limit > 0
			? array(
				'key'   => 'tryvue_cv_' . md5( $ip . $day ),
				'limit' => $limit,
			)
			: array(
				'key'   => '',
				'limit' => 0,
			);
	}

	/**
	 * Which day a message counts against, in the STORE's timezone.
	 *
	 * The counter used to roll over at midnight UTC, while the refusal it
	 * produces says "please come back tomorrow". For a shop in Bucharest those
	 * are different moments — the allowance resets at 02:00 or 03:00 local, so
	 * a shopper told to come back tomorrow found the assistant still refusing
	 * them the next morning, and the owner reading the setting had no way to
	 * predict when it lifted. A daily limit should mean the merchant's day.
	 */
	private static function quota_day(): string {
		return function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	/**
	 * Atomically claim one message slot from the visitor's daily allowance.
	 *
	 * Returns false when the limit is already exhausted (the message must be
	 * rejected).
	 *
	 * BOTH paths are atomic, by different primitives:
	 *
	 *   - Persistent object cache: wp_cache_incr() is a single atomic
	 *     read-modify-write, so two concurrent requests can never both take the
	 *     last slot.
	 *   - No object cache: the counter lives in a transient, and get/set on a
	 *     transient are two separate queries — read-modify-write across them is
	 *     NOT atomic on its own, so two simultaneous requests could each read
	 *     `limit - 1` and both write `limit`, letting the quota be exceeded.
	 *     The whole read-modify-write is therefore wrapped in mutex(), which is
	 *     backed by the UNIQUE index on option_name and is the one genuinely
	 *     atomic primitive WordPress offers without a persistent cache.
	 *
	 * @param string $key   Counter key.
	 * @param int    $limit Daily allowance.
	 */
	public static function claim( string $key, int $limit ): bool {
		if ( '' === $key || $limit <= 0 ) {
			return true; // no quota applies
		}

		if ( wp_using_ext_object_cache() ) {
			// Seed the counter (no-op if it already exists), then increment
			// atomically and check the claimed slot against the limit.
			wp_cache_add( $key, 0, self::CACHE_GROUP, DAY_IN_SECONDS );
			$count = wp_cache_incr( $key, 1, self::CACHE_GROUP );
			if ( false === $count ) {
				// Cache hiccup — fall through to the transient path below.
				wp_cache_delete( $key, self::CACHE_GROUP );
			} elseif ( $count > $limit ) {
				wp_cache_decr( $key, 1, self::CACHE_GROUP ); // release the over-claimed slot
				return false;
			} else {
				return true;
			}
		}

		return (bool) self::with_mutex(
			$key,
			static function () use ( $key, $limit ) {
				$count = (int) get_transient( $key );
				if ( $count >= $limit ) {
					return false;
				}
				set_transient( $key, $count + 1, DAY_IN_SECONDS );
				return true;
			},
			// FAIL CLOSED on lock contention we could not resolve: refusing one
			// message costs a shopper a retry, while admitting it costs the shop
			// real credits and is the failure this class exists to prevent.
			false
		);
	}

	/**
	 * Release a previously claimed slot (the upstream call failed).
	 *
	 * Mirrors claim(): atomic decrement under an object cache, and the same
	 * mutex around the transient read-modify-write otherwise, so a refund and a
	 * concurrent claim can never overwrite each other's counter.
	 *
	 * @param string $key Counter key.
	 */
	public static function refund( string $key ): void {
		if ( '' === $key ) {
			return;
		}
		if ( wp_using_ext_object_cache() ) {
			$count = wp_cache_decr( $key, 1, self::CACHE_GROUP );
			if ( false !== $count ) {
				return;
			}
		}

		self::with_mutex(
			$key,
			static function () use ( $key ) {
				$count = (int) get_transient( $key );
				if ( $count > 0 ) {
					set_transient( $key, $count - 1, DAY_IN_SECONDS );
				}
				return true;
			},
			// A refund that loses its lock simply leaves the slot spent. That is
			// the conservative direction and self-heals when the day rolls over.
			null
		);
	}

	/**
	 * Run $work while holding an exclusive, self-healing lock on $key.
	 *
	 * claim_row() is an atomic test-and-set on the UNIQUE index over
	 * `option_name`: it succeeds for exactly ONE caller and returns false for
	 * every other. Losers spin briefly rather than fail, because the critical
	 * section here is two fast queries; a lock older than MUTEX_TTL belonged to
	 * a request that died mid-flight and is stolen so the quota can never wedge.
	 *
	 * @param string   $key      Counter key the lock guards.
	 * @param callable $work     Critical section. Its return value is returned.
	 * @param mixed    $on_error Returned when the lock could not be taken.
	 * @return mixed
	 */
	private static function with_mutex( string $key, callable $work, $on_error ) {
		$lock = self::MUTEX_PREFIX . md5( $key );
		$now  = time();
		$held = false;

		for ( $try = 0; $try < self::MUTEX_TRIES; $try++ ) {
			if ( self::claim_row( $lock, (string) $now ) ) {
				$held = true;
				break;
			}
			// Steal a lock abandoned by a request that died holding it.
			$taken_at = (int) get_option( $lock, 0 );
			if ( $taken_at && $now - $taken_at > self::MUTEX_TTL ) {
				update_option( $lock, (string) $now, false );
				$held = true;
				break;
			}
			usleep( self::MUTEX_WAIT_US );
		}

		if ( ! $held ) {
			return $on_error;
		}

		try {
			return $work();
		} finally {
			delete_option( $lock );
		}
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  CONCURRENCY SLOTS
	 * ─────────────────────────────────────────────────────────────────── */

	/** How many assistant turns may run at once (filterable per host). */
	public static function max_concurrent(): int {
		/**
		 * Filter the number of concurrent assistant turns this site allows.
		 *
		 * The right number is a property of the HOST, not of the plugin: it
		 * should stay comfortably below the site's PHP worker count so the
		 * assistant can never starve the storefront of workers. Raise it on
		 * dedicated infrastructure; lower it on entry-level shared hosting.
		 *
		 * @param int $max Default concurrency ceiling.
		 */
		$max = (int) apply_filters( 'tryvue_chat_max_concurrent', self::DEFAULT_MAX_CONCURRENT );
		return max( 1, $max );
	}

	/**
	 * Take one concurrency slot, or return '' when the site is already at its
	 * ceiling (the caller must then answer "busy" WITHOUT calling upstream).
	 *
	 * Implementation notes — both paths are chosen for their atomicity:
	 *   - object cache: wp_cache_add() succeeds for exactly one caller per key,
	 *     and the entry expires on its own, so a killed request frees its slot.
	 *   - no object cache: claim_row() is an atomic test-and-set on the UNIQUE
	 *     index over option_name. Reclaiming an EXPIRED slot is not atomic —
	 *     two requests could in principle reclaim the same one — but that only
	 *     ever makes the ceiling slightly loose for a single window; it can
	 *     never deadlock the assistant, which is the failure mode that actually
	 *     matters.
	 *
	 * @return string The acquired slot key, or '' when none was free.
	 */
	public static function acquire_slot(): string {
		$max       = self::max_concurrent();
		$now       = time();
		$reclaim   = '';
		$has_cache = wp_using_ext_object_cache();

		for ( $i = 0; $i < $max; $i++ ) {
			$key = self::SLOT_PREFIX . $i;

			if ( $has_cache ) {
				if ( wp_cache_add( $key, $now, self::CACHE_GROUP, self::SLOT_TTL ) ) {
					self::hold( $key );
					return $key;
				}
				continue;
			}

			// Atomic: exactly one caller ever creates this row.
			if ( self::claim_row( $key, (string) $now ) ) {
				self::hold( $key );
				return $key;
			}
			if ( '' === $reclaim && $now - (int) get_option( $key, 0 ) > self::SLOT_TTL ) {
				$reclaim = $key; // abandoned by a request that died mid-flight
			}
		}

		if ( '' !== $reclaim ) {
			update_option( $reclaim, (string) $now, false );
			self::hold( $reclaim );
			return $reclaim;
		}

		return '';
	}

	/**
	 * Give a concurrency slot back.
	 *
	 * @param string $key Slot key returned by acquire_slot().
	 */
	public static function release_slot( string $key ): void {
		if ( '' === $key ) {
			return;
		}
		self::$held = array_values( array_diff( self::$held, array( $key ) ) );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_delete( $key, self::CACHE_GROUP );
			return;
		}
		delete_option( $key );
	}

	/**
	 * Remember a slot so it is released even if this request dies before the
	 * normal release path runs (a fatal error, or a client that disconnects
	 * while PHP is configured to abort). The TTL/timestamp reclaim is the
	 * backstop; this is the fast path that keeps the ceiling accurate.
	 *
	 * @param string $key Slot key.
	 */
	private static function hold( string $key ): void {
		if ( empty( self::$held ) ) {
			register_shutdown_function( array( __CLASS__, 'release_all' ) );
		}
		self::$held[] = $key;
	}

	/** Release every slot still held by this request. Shutdown handler. */
	public static function release_all(): void {
		foreach ( self::$held as $key ) {
			self::release_slot( $key );
		}
		self::$held = array();
	}

	/**
	 * Sweep abandoned no-object-cache slot rows.
	 *
	 * Only reachable on sites without a persistent object cache, where a slot is
	 * a real wp_options row. The reclaim logic in acquire_slot() already makes
	 * stale rows harmless; this simply keeps the table tidy and is called from
	 * the assistant's hourly maintenance run.
	 */
	public static function sweep_slots(): void {
		if ( wp_using_ext_object_cache() ) {
			return;
		}
		$now = time();
		// The ceiling is filterable and may have been LOWERED since a slot was
		// taken, so sweep a generous range rather than only the live window.
		$max = max( self::max_concurrent(), self::DEFAULT_MAX_CONCURRENT ) + 8;
		for ( $i = 0; $i < $max; $i++ ) {
			$key = self::SLOT_PREFIX . $i;
			$ts  = (int) get_option( $key, 0 );
			if ( $ts && $now - $ts > self::SLOT_TTL ) {
				delete_option( $key );
			}
		}
	}
}
