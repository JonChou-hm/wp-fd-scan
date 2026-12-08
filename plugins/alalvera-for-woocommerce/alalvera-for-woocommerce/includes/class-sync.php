<?php
/**
 * Runs: check, delta and full, driven by Action Scheduler in bounded slices.
 *
 * A run is: begin (the server answers with a run id and a start time), batches
 * with seq 0, 1, 2..., finish. Each scheduled slice does about 20 seconds of
 * work and queues itself again with the cursor saved, so PHP time limits never
 * cut a run in half. A product is read from WooCommerce only after begin has
 * answered, inside the run, and a body stored earlier is never sent again.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Sync {

	const HOOK_CHECK    = 'alalvera_wc_check';
	const HOOK_DELTA    = 'alalvera_wc_delta';
	const HOOK_FULL     = 'alalvera_wc_full';
	const HOOK_FULL_NOW = 'alalvera_wc_full_now';
	const HOOK_WAKE     = 'alalvera_wc_wake';
	const HOOK_SLICE    = 'alalvera_wc_slice';

	const CHECK_EVERY   = 900;
	const SLICE_SECONDS = 20;
	const BATCH         = 50;
	const BATCH_BYTES   = 800000;
	const SCAN          = 200;
	const LIST_CHUNK    = 5000;
	const MAX_PRODUCTS  = 200000;
	const MAX_DIRTY     = 5000;
	const MAX_FAILS     = 3;
	const WAKE_EVERY    = 900;
	const RECENT_KEEP   = 172800;
	const RECENT_MAX    = 200;

	/**
	 * Every error code the plugin may show. Anything else becomes 'error'.
	 *
	 * @return string[]
	 */
	public static function error_codes() {
		return array(
			'not_connected',
			'site_changed',
			'key_unreadable',
			'transport',
			'sign_failed',
			'encode',
			'unauthorized',
			'payment_required',
			'organization_deleting',
			'site_unverified',
			'run_open',
			'held',
			'sender_conflict',
			'plugin_outdated',
			'not_available',
			'out_of_order',
			'conflict',
			'too_large',
			'rate_limited',
			'unreachable',
			'invalid_item',
			'run_expired',
			'disconnected',
			'lease_expired',
			'clock_skew',
			'error',
		);
	}

	/**
	 * Names of every hook the plugin schedules.
	 *
	 * @return string[]
	 */
	public static function hook_names() {
		return array( self::HOOK_CHECK, self::HOOK_DELTA, self::HOOK_FULL, self::HOOK_FULL_NOW, self::HOOK_WAKE, self::HOOK_SLICE );
	}

	/**
	 * Register the scheduled-action handlers.
	 */
	public static function init() {
		add_action( self::HOOK_CHECK, array( __CLASS__, 'on_check' ) );
		add_action( self::HOOK_DELTA, array( __CLASS__, 'on_delta' ) );
		add_action( self::HOOK_FULL, array( __CLASS__, 'on_full_nightly' ) );
		add_action( self::HOOK_FULL_NOW, array( __CLASS__, 'on_full_now' ) );
		add_action( self::HOOK_WAKE, array( __CLASS__, 'on_check' ) );
		add_action( self::HOOK_SLICE, array( __CLASS__, 'run_slice' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'ensure_schedules' ) );
	}

	/* ---------- scheduling ---------- */

	/**
	 * Is an action with this hook waiting?
	 *
	 * @param string $hook Hook name.
	 * @return bool
	 */
	public static function has_scheduled( $hook ) {
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			return (bool) as_has_scheduled_action( $hook, null, Alalvera_WC_Options::AS_GROUP );
		}
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			return false !== as_next_scheduled_action( $hook, null, Alalvera_WC_Options::AS_GROUP ) && null !== as_next_scheduled_action( $hook, null, Alalvera_WC_Options::AS_GROUP );
		}
		return false;
	}

	/**
	 * Queue a single action after some seconds, unless one is already waiting.
	 *
	 * @param string $hook  Hook.
	 * @param int    $delay Seconds.
	 */
	public static function schedule_once( $hook, $delay ) {
		if ( ! function_exists( 'as_schedule_single_action' ) || self::has_scheduled( $hook ) ) {
			return;
		}
		as_schedule_single_action( time() + max( 0, (int) $delay ), $hook, array(), Alalvera_WC_Options::AS_GROUP );
	}

	/**
	 * Remove every scheduled action of the plugin.
	 */
	public static function unschedule_all() {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		foreach ( self::hook_names() as $hook ) {
			as_unschedule_all_actions( $hook, array(), Alalvera_WC_Options::AS_GROUP );
		}
	}

	/**
	 * Make sure the recurring check and the next nightly full run exist.
	 */
	public static function ensure_schedules() {
		if ( ! Alalvera_WC_Options::connected() || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		if ( ! self::has_scheduled( self::HOOK_CHECK ) ) {
			as_schedule_recurring_action( time() + 60, self::CHECK_EVERY, self::HOOK_CHECK, array(), Alalvera_WC_Options::AS_GROUP );
		}
		if ( ! self::has_scheduled( self::HOOK_FULL ) && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( self::next_nightly(), self::HOOK_FULL, array(), Alalvera_WC_Options::AS_GROUP );
		}
		$state = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		if ( ! empty( $state['full_needed'] ) ) {
			self::schedule_once( self::HOOK_FULL_NOW, 30 );
		}
	}

	/**
	 * The next nightly full run: a minute fixed per site between 01:00 and
	 * 05:00 site time.
	 *
	 * @return int Unix time.
	 */
	public static function next_nightly() {
		$offset = abs( (int) crc32( (string) home_url() ) ) % 14400;
		$zone   = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$day    = new DateTimeImmutable( 'today 01:00', $zone );
		$when   = $day->getTimestamp() + $offset;
		while ( $when <= time() + 60 ) {
			$day  = $day->modify( '+1 day' );
			$when = $day->getTimestamp() + $offset;
		}
		return $when;
	}

	/**
	 * Ask for a full run soon (settings changed, too many dirty ids, reactivation).
	 */
	public static function request_full() {
		Alalvera_WC_Options::state_merge( array( 'full_needed' => true ) );
		if ( Alalvera_WC_Options::connected() ) {
			self::schedule_once( self::HOOK_FULL_NOW, 60 );
		}
	}

	/**
	 * Ask for a delta run in about a minute.
	 */
	public static function request_delta() {
		if ( Alalvera_WC_Options::connected() ) {
			self::schedule_once( self::HOOK_DELTA, 60 );
		}
	}

	/**
	 * Ask for a check run in about 30 seconds (a chosen page changed).
	 */
	public static function request_check_soon() {
		if ( Alalvera_WC_Options::connected() ) {
			self::schedule_once( self::HOOK_WAKE, 30 );
		}
	}

	/**
	 * Called by the proof address after a valid ask: if nothing ran for over 60
	 * seconds, no run is open, no back-off holds checks and no wake was queued
	 * in the last 15 minutes, queue a check so a quiet store wakes up.
	 * `last_wake` is written BEFORE anything is queued, so a burst of asks
	 * queues at most one action.
	 */
	public static function wake_if_idle() {
		if ( ! Alalvera_WC_Options::connected() || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		$state = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		$now   = time();
		if ( ! empty( $state['run'] ) || ( $now - ( isset( $state['last_began'] ) ? (int) $state['last_began'] : 0 ) ) <= 60 ) {
			return;
		}
		// During a back-off a run cannot start, and a started action would only return at once.
		if ( self::backoff_active( $state, 'check' ) || ( $now - ( isset( $state['last_wake'] ) ? (int) $state['last_wake'] : 0 ) ) < self::WAKE_EVERY ) {
			return;
		}
		Alalvera_WC_Options::state_merge( array( 'last_wake' => $now ) );
		if ( ! self::has_scheduled( self::HOOK_WAKE ) ) {
			as_enqueue_async_action( self::HOOK_WAKE, array(), Alalvera_WC_Options::AS_GROUP );
		}
	}

	/**
	 * Does a back-off hold this kind of run (check, delta, full, rotate)?
	 * A wait on one kind never stops another.
	 *
	 * @param array  $state The state option.
	 * @param string $kind  Run kind.
	 * @return bool
	 */
	public static function backoff_active( array $state, $kind ) {
		return isset( $state['backoff'] ) && is_array( $state['backoff'] ) && ! empty( $state['backoff'][ $kind ] ) && time() < (int) $state['backoff'][ $kind ];
	}

	/**
	 * The back-off map without this kind (and without waits already over).
	 *
	 * @param array  $state The state option.
	 * @param string $kind  Run kind.
	 * @return array
	 */
	private static function backoff_without( array $state, $kind ) {
		$map = array();
		if ( isset( $state['backoff'] ) && is_array( $state['backoff'] ) ) {
			foreach ( $state['backoff'] as $k => $until ) {
				if ( $k !== $kind && time() < (int) $until ) {
					$map[ $k ] = (int) $until;
				}
			}
		}
		return $map;
	}

	/**
	 * Remember a run id with its time, for the proof route's known / unknown
	 * answer. Ids of the last 48 hours are kept, at most 200 (a counter
	 * conflict may name an older run, so five were too few).
	 *
	 * @param mixed  $recent Stored map id => unix time (a plain list of ids from an older version is read too).
	 * @param string $id     The new run id.
	 * @param int    $now    Unix time.
	 * @return array
	 */
	public static function remember_run( $recent, $id, $now ) {
		$map = array();
		foreach ( is_array( $recent ) ? $recent : array() as $k => $v ) {
			if ( is_int( $v ) ) {
				$map[ $k ] = $v;
			} elseif ( is_string( $v ) ) {
				$map[ $v ] = (int) $now;
			}
		}
		$map[ $id ] = (int) $now;
		foreach ( $map as $k => $at ) {
			if ( (int) $now - $at > self::RECENT_KEEP ) {
				unset( $map[ $k ] );
			}
		}
		return count( $map ) > self::RECENT_MAX ? array_slice( $map, -self::RECENT_MAX, null, true ) : $map;
	}

	/**
	 * Queue the next slice of the run in progress.
	 *
	 * @param int $delay Seconds.
	 */
	private static function schedule_slice( $delay = 0 ) {
		if ( $delay > 0 ) {
			self::schedule_once( self::HOOK_SLICE, $delay );
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) && ! self::has_scheduled( self::HOOK_SLICE ) ) {
			as_enqueue_async_action( self::HOOK_SLICE, array(), Alalvera_WC_Options::AS_GROUP );
		}
	}

	/* ---------- the dirty set ---------- */

	/**
	 * Add product ids to the set that waits for a delta run.
	 *
	 * @param int[] $ids Product ids.
	 */
	public static function add_dirty( array $ids ) {
		if ( ! Alalvera_WC_Options::connected() ) {
			return;
		}
		$dirty = Alalvera_WC_Options::get_array( Alalvera_WC_Options::DIRTY );
		$list  = isset( $dirty['ids'] ) && is_array( $dirty['ids'] ) ? $dirty['ids'] : array();
		$list  = array_values( array_unique( array_merge( array_map( 'intval', $list ), array_map( 'intval', $ids ) ) ) );
		if ( count( $list ) > self::MAX_DIRTY ) {
			Alalvera_WC_Options::remove( Alalvera_WC_Options::DIRTY );
			self::request_full();
			return;
		}
		Alalvera_WC_Options::put( Alalvera_WC_Options::DIRTY, array( 'ids' => $list ) );
		self::request_delta();
	}

	/**
	 * Take ids out of the dirty set (after a run began with them).
	 *
	 * @param int[] $ids Ids.
	 */
	private static function remove_dirty( array $ids ) {
		$dirty = Alalvera_WC_Options::get_array( Alalvera_WC_Options::DIRTY );
		$list  = isset( $dirty['ids'] ) && is_array( $dirty['ids'] ) ? $dirty['ids'] : array();
		$left  = array_values( array_diff( array_map( 'intval', $list ), array_map( 'intval', $ids ) ) );
		if ( empty( $left ) ) {
			Alalvera_WC_Options::remove( Alalvera_WC_Options::DIRTY );
		} else {
			Alalvera_WC_Options::put( Alalvera_WC_Options::DIRTY, array( 'ids' => $left ) );
		}
	}

	/* ---------- scheduled handlers ---------- */

	/** Recurring check (also the wake call). */
	public static function on_check() {
		self::start( 'check' );
	}

	/** Delta run after a save. */
	public static function on_delta() {
		self::start( 'delta' );
	}

	/** Nightly full run: schedule the next one first, then run. */
	public static function on_full_nightly() {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( self::next_nightly(), self::HOOK_FULL, array(), Alalvera_WC_Options::AS_GROUP );
		}
		self::start( 'full' );
	}

	/** A full run asked for right now. */
	public static function on_full_now() {
		self::start( 'full' );
	}

	/* ---------- lifecycle ---------- */

	/**
	 * Activation: sends nothing; a full run is due again if a link exists.
	 */
	public static function on_activate() {
		if ( Alalvera_WC_Options::connected() ) {
			Alalvera_WC_Options::state_merge( array( 'full_needed' => true ) );
		}
	}

	/**
	 * Deactivation: actions off, one best-effort signed pause. Key and link stay.
	 */
	public static function on_deactivate() {
		self::unschedule_all();
		if ( '' === Alalvera_WC_Client::link_problem() ) {
			Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/pause', Alalvera_WC_Serializer::empty_body(), array( 'timeout' => 5 ) );
		}
	}

	/**
	 * Forget the link on this site (after a disconnect from either side).
	 *
	 * @param string $reason A code from error_codes() or ''.
	 */
	public static function local_disconnect( $reason ) {
		self::unschedule_all();
		foreach ( array( Alalvera_WC_Options::LINK, Alalvera_WC_Options::PENDING, Alalvera_WC_Options::RUNLIST, Alalvera_WC_Options::DIRTY, Alalvera_WC_Options::STATE ) as $name ) {
			Alalvera_WC_Options::remove( $name );
		}
		Alalvera_WC_Options::put( Alalvera_WC_Options::CONNECTED, '0' );
		if ( '' !== $reason ) {
			Alalvera_WC_Options::put( Alalvera_WC_Options::STATE, array( 'last_error' => in_array( $reason, self::error_codes(), true ) ? $reason : 'error' ) );
		}
	}

	/* ---------- starting a run ---------- */

	/**
	 * Begin a run and do the first slice of it.
	 *
	 * @param string $kind check, delta or full.
	 */
	public static function start( $kind ) {
		if ( ! Alalvera_WC_Options::connected() ) {
			return;
		}
		$state = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		$now   = time();
		if ( self::backoff_active( $state, $kind ) ) {
			return;
		}
		if ( ! empty( $state['run'] ) && is_array( $state['run'] ) ) {
			if ( $now <= (int) $state['run']['lease_until'] ) {
				self::schedule_slice();
				return;
			}
			self::drop_run( 'lease_expired' );
		}
		if ( ! self::backoff_active( $state, 'rotate' ) ) {
			self::finish_rotation();
		}

		$admin    = Alalvera_WC_Settings::values();
		$settings = Alalvera_WC_Serializer::run_settings( $admin );
		$ids      = array();
		if ( 'delta' === $kind ) {
			$dirty = Alalvera_WC_Options::get_array( Alalvera_WC_Options::DIRTY );
			$ids   = isset( $dirty['ids'] ) && is_array( $dirty['ids'] ) ? array_map( 'intval', $dirty['ids'] ) : array();
			if ( empty( $ids ) ) {
				return;
			}
		}
		Alalvera_WC_Options::state_merge( array( 'last_began' => $now ) );
		$res = Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/runs', Alalvera_WC_Serializer::begin_body( $kind, $settings ) );
		if ( ! $res['ok'] || 201 !== $res['status'] || empty( $res['data']['run_id'] ) || ! is_string( $res['data']['run_id'] ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $res['data']['run_id'] ) ) {
			self::note( $res, $kind );
			return;
		}
		$lease = isset( $res['data']['lease_seconds'] ) && is_int( $res['data']['lease_seconds'] ) ? max( 60, min( 7200, $res['data']['lease_seconds'] ) ) : 300;
		if ( 'delta' === $kind ) {
			self::remove_dirty( $ids );
		} elseif ( 'check' === $kind ) {
			$ids = self::wanted_ids( $res['data'] );
		}
		$run = array(
			'id'          => $res['data']['run_id'],
			'kind'        => $kind,
			'lease'       => $lease,
			'lease_until' => $now + $lease,
			'seq'         => 0,
			'phase'       => 'full' === $kind ? 'listing' : 'items',
			'ids'         => $ids,
			'pos'         => 0,
			'sent'        => 0,
			'unreadable'  => 0,
			'listed'      => 0,
			'excl'        => array(
				'hidden'        => 0,
				'password'      => 0,
				'not_published' => 0,
			),
			'scan'        => 0,
			'exhausted'   => false,
			'chunk'       => array(),
			'pages_sent'  => false,
			'fails'       => 0,
		);
		$recent = self::remember_run( isset( $state['recent_runs'] ) ? $state['recent_runs'] : array(), $run['id'], $now );
		Alalvera_WC_Options::remove( Alalvera_WC_Options::RUNLIST );
		Alalvera_WC_Options::state_merge(
			array(
				'run'           => $run,
				'recent_runs'   => $recent,
				'last_error'    => '',
				'backoff'       => self::backoff_without( $state, $kind ),
			)
		);
		self::run_slice();
	}

	/**
	 * Product ids the server wants re-read: a list, or "all" for a small store.
	 *
	 * @param array $data The begin answer.
	 * @return int[]
	 */
	private static function wanted_ids( array $data ) {
		if ( ! isset( $data['wanted']['products'] ) ) {
			return array();
		}
		$wanted = $data['wanted']['products'];
		if ( 'all' === $wanted ) {
			return self::first_published_ids( 50 );
		}
		if ( ! is_array( $wanted ) ) {
			return array();
		}
		$ids = array();
		foreach ( array_slice( $wanted, 0, 50 ) as $id ) {
			if ( is_int( $id ) && $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * The first published product ids.
	 *
	 * @param int $limit How many.
	 * @return int[]
	 */
	private static function first_published_ids( $limit ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$ids = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => $limit,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'ids',
			)
		);
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/* ---------- slices ---------- */

	/**
	 * Work on the run in progress for about 20 seconds.
	 */
	public static function run_slice() {
		if ( ! Alalvera_WC_Options::connected() ) {
			return;
		}
		$state = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		if ( empty( $state['run'] ) || ! is_array( $state['run'] ) ) {
			return;
		}
		$run = $state['run'];
		if ( time() > (int) $run['lease_until'] ) {
			self::drop_run( 'lease_expired' );
			return;
		}
		if ( self::backoff_active( $state, (string) $run['kind'] ) ) {
			self::schedule_slice( (int) $state['backoff'][ $run['kind'] ] - time() );
			return;
		}
		$deadline = microtime( true ) + self::SLICE_SECONDS;
		$out      = 'more';
		try {
			while ( 'more' === $out ) {
				$out = self::step( $run );
				if ( 'more' === $out ) {
					self::save_run( $run );
					if ( microtime( true ) >= $deadline ) {
						self::schedule_slice();
						return;
					}
				}
			}
		} catch ( Throwable $e ) {
			// A product that cannot be read must not leave a run open. No text is kept.
			Alalvera_WC_Options::state_merge( array( 'last_error' => 'error' ) );
			self::abort( $run );
			return;
		}
		if ( 'wait' === $out ) {
			self::save_run( $run );
			self::schedule_slice( 60 );
		}
	}

	/**
	 * One step of the run. Returns 'more' (call again), 'wait' (try later),
	 * 'done' or 'stop' (the run is gone).
	 *
	 * @param array $run The run state (changed in place).
	 * @return string
	 */
	private static function step( array &$run ) {
		switch ( $run['phase'] ) {
			case 'listing':
				return self::step_listing( $run );
			case 'items':
				return self::step_items( $run );
			default:
				return self::step_finish( $run );
		}
	}

	/**
	 * Full run, listing: every published, visible id in id order, in chunks.
	 *
	 * @param array $run Run state.
	 * @return string
	 */
	private static function step_listing( array &$run ) {
		if ( ! empty( $run['exhausted'] ) || count( $run['chunk'] ) >= self::LIST_CHUNK ) {
			$take = array_slice( $run['chunk'], 0, self::LIST_CHUNK );
			$last = ! empty( $run['exhausted'] ) && count( $run['chunk'] ) <= self::LIST_CHUNK;
			$out  = self::post_batch( $run, Alalvera_WC_Serializer::batch_body( $run['seq'], array( 'ids' => $take, 'last' => $last ), null, null ) );
			if ( 'ok' !== $out ) {
				return $out;
			}
			$run['chunk'] = array_slice( $run['chunk'], count( $take ) );
			$list         = Alalvera_WC_Options::get_array( Alalvera_WC_Options::RUNLIST );
			$ids          = isset( $list['ids'] ) && is_array( $list['ids'] ) ? $list['ids'] : array();
			Alalvera_WC_Options::put( Alalvera_WC_Options::RUNLIST, array( 'ids' => array_merge( $ids, $take ) ) );
			if ( $last ) {
				$run['phase'] = 'items';
				$run['pos']   = 0;
			}
			return 'more';
		}
		$products = function_exists( 'wc_get_products' ) ? wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => self::SCAN,
				'offset'  => (int) $run['scan'],
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		) : array();
		if ( ! is_array( $products ) ) {
			$products = array();
		}
		foreach ( $products as $product ) {
			if ( ! is_object( $product ) ) {
				continue;
			}
			$why = Alalvera_WC_Serializer::exclusion( $product );
			if ( null === $why ) {
				$run['chunk'][] = (int) $product->get_id();
				$run['listed']++;
			} else {
				$run['excl'][ $why ]++;
			}
		}
		$run['scan'] += count( $products );
		if ( count( $products ) < self::SCAN ) {
			$run['exhausted'] = true;
		}
		if ( $run['listed'] > self::MAX_PRODUCTS ) {
			Alalvera_WC_Options::state_merge( array( 'last_error' => 'too_large' ) );
			self::abort( $run );
			return 'stop';
		}
		return 'more';
	}

	/**
	 * Items: each listed product, up to 50 or about 800 KB per batch.
	 *
	 * @param array $run Run state.
	 * @return string
	 */
	private static function step_items( array &$run ) {
		if ( 'full' === $run['kind'] ) {
			$list = Alalvera_WC_Options::get_array( Alalvera_WC_Options::RUNLIST );
			$ids  = isset( $list['ids'] ) && is_array( $list['ids'] ) ? $list['ids'] : array();
		} else {
			$ids = $run['ids'];
		}
		$total = count( $ids );
		$pages = $run['pages_sent'] ? null : self::pages();
		if ( (int) $run['pos'] >= $total && null === $pages ) {
			$run['phase'] = 'finish';
			return 'more';
		}
		$admin    = Alalvera_WC_Settings::values();
		$settings = Alalvera_WC_Serializer::run_settings( $admin );
		$items    = array();
		$bytes    = 0;
		$consumed = 0;
		$bad      = 0;
		$pos      = (int) $run['pos'];
		while ( $consumed < self::BATCH && ( $pos + $consumed ) < $total ) {
			$item = self::item_for( (int) $ids[ $pos + $consumed ], $settings );
			if ( null === $item ) {
				++$bad;
				++$consumed;
				continue;
			}
			$size = Alalvera_WC_Serializer::json_size( $item );
			if ( ! empty( $items ) && ( $bytes + $size ) > self::BATCH_BYTES ) {
				break;
			}
			$items[] = $item;
			$bytes  += $size;
			++$consumed;
		}
		if ( empty( $items ) && null === $pages ) {
			$run['pos']        = $pos + $consumed;
			$run['unreadable'] = (int) $run['unreadable'] + $bad;
			return 'more';
		}
		$res = self::send_batch( $run, Alalvera_WC_Serializer::batch_body( $run['seq'], null, $items, $pages ) );
		// The server names one item it refuses (a limit the plugin did not foresee): leave that
		// item out, count it as unreadable and send the batch again, for as long as it names one.
		// A limit that several products break must not stop every run for ever either (review 2,
		// R2-M3). Each round drops a product, so a batch is sent at most once per product it
		// holds. Any other refusal ends the run as before.
		$index = self::refused_item( $res, count( $items ) );
		while ( null !== $index ) {
			array_splice( $items, $index, 1 );
			++$bad;
			if ( empty( $items ) && null === $pages ) {
				$run['pos']        = $pos + $consumed;
				$run['unreadable'] = (int) $run['unreadable'] + $bad;
				return 'more';
			}
			$res   = self::send_batch( $run, Alalvera_WC_Serializer::batch_body( $run['seq'], null, $items, $pages ) );
			$index = self::refused_item( $res, count( $items ) );
		}
		$out = self::settle_batch( $run, $res );
		if ( 'ok' !== $out ) {
			return $out;
		}
		$run['pos']        = $pos + $consumed;
		$run['sent']       = (int) $run['sent'] + count( $items );
		$run['unreadable'] = (int) $run['unreadable'] + $bad;
		if ( null !== $pages ) {
			$run['pages_sent'] = true;
		}
		return 'more';
	}

	/**
	 * The item for one product id: the product, or "gone" when it no longer
	 * passes the visibility rules; null when it cannot be read.
	 *
	 * @param int   $id       Product id.
	 * @param array $settings Run settings.
	 * @return array|null
	 */
	private static function item_for( $id, array $settings ) {
		try {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			// A product that cannot be loaded at all (false) is unreadable, never "gone": gone is only
			// what WooCommerce read and found to be off the visibility rules.
			if ( ! is_object( $product ) ) {
				return null;
			}
			if ( 'variation' === $product->get_type() || null !== Alalvera_WC_Serializer::exclusion( $product ) ) {
				return Alalvera_WC_Serializer::gone_item( $id );
			}
			return Alalvera_WC_Serializer::fit( Alalvera_WC_Serializer::product_item( $product, $settings ) );
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/**
	 * Policy page hints for the chosen pages (a hint only; our crawler reads the page).
	 *
	 * @return array|null Null when no page is chosen.
	 */
	private static function pages() {
		$values  = Alalvera_WC_Settings::values();
		$blocked = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $slug ) {
			if ( function_exists( 'wc_get_page_id' ) ) {
				$blocked[] = (int) wc_get_page_id( $slug );
			}
		}
		$out  = array();
		$seen = array();
		foreach ( $values['pages'] as $role => $id ) {
			$id = (int) $id;
			if ( $id <= 0 || isset( $seen[ $id ] ) || ! function_exists( 'get_post' ) ) {
				continue;
			}
			$post = get_post( $id );
			if ( ! is_object( $post ) ) {
				continue;
			}
			$ancestors = function_exists( 'get_post_ancestors' ) ? array_map( 'intval', (array) get_post_ancestors( $post ) ) : array();
			if ( array_intersect( $ancestors, $blocked ) ) {
				continue;
			}
			$hint = Alalvera_WC_Serializer::page_hint( $post, (string) $role, (string) get_permalink( $id ), $blocked );
			if ( null !== $hint ) {
				$out[]      = $hint;
				$seen[ $id ] = true;
			}
		}
		return empty( $out ) ? null : $out;
	}

	/**
	 * Send one batch. On success the seq moves on and the lease is extended.
	 *
	 * @param array $run  Run state.
	 * @param array $body Body.
	 * @return string 'ok', 'wait' or 'stop'.
	 */
	private static function post_batch( array &$run, array $body ) {
		return self::settle_batch( $run, self::send_batch( $run, $body ) );
	}

	/**
	 * Send one batch and return the client's answer unjudged.
	 *
	 * @param array $run  Run state.
	 * @param array $body Body.
	 * @return array See Alalvera_WC_Client::result().
	 */
	private static function send_batch( array $run, array $body ) {
		return Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/runs/' . rawurlencode( $run['id'] ) . '/items', $body );
	}

	/**
	 * Which product (its place in the batch) did the server refuse with
	 * 400 invalid_item? Only a path that names a product counts, and only a
	 * place that exists; the text is never kept.
	 *
	 * @param array $res   The client's answer.
	 * @param int   $count Products in the batch that was sent.
	 * @return int|null
	 */
	public static function refused_item( array $res, $count ) {
		if ( 400 !== (int) $res['status'] || 'invalid_item' !== $res['error'] || ! isset( $res['data']['path'] ) || ! is_string( $res['data']['path'] ) ) {
			return null;
		}
		if ( ! preg_match( '/^products\[([0-9]{1,4})\](?:[.\[]|$)/', $res['data']['path'], $m ) || (int) $m[1] >= (int) $count ) {
			return null;
		}
		return (int) $m[1];
	}

	/**
	 * Judge the answer to a batch. On success the seq moves on and the lease is extended.
	 *
	 * @param array $run Run state.
	 * @param array $res The client's answer.
	 * @return string 'ok', 'wait' or 'stop'.
	 */
	private static function settle_batch( array &$run, array $res ) {
		// The first try may have arrived although its answer did not: then the
		// server expects the next seq and the batch counts as accepted.
		$accepted = $res['ok'] && 202 === $res['status'];
		if ( ! $accepted && (int) $run['fails'] > 0 && 409 === $res['status'] && 'out_of_order' === $res['error'] && isset( $res['data']['expected_seq'] ) && (int) $res['data']['expected_seq'] === (int) $run['seq'] + 1 ) {
			$accepted = true;
		}
		if ( $accepted ) {
			$next = isset( $res['data']['next_seq'] ) && is_int( $res['data']['next_seq'] ) ? $res['data']['next_seq'] : (int) $run['seq'] + 1;
			$run['seq']         = $next;
			$run['fails']       = 0;
			$run['lease_until'] = time() + (int) $run['lease'];
			return 'ok';
		}
		return self::failed( $run, $res );
	}

	/**
	 * Finish the run.
	 *
	 * @param array $run Run state.
	 * @return string
	 */
	private static function step_finish( array &$run ) {
		$admin    = Alalvera_WC_Settings::values();
		$settings = Alalvera_WC_Serializer::run_settings( $admin );
		$counts   = array(
			'listed'          => (int) $run['listed'],
			'sent'            => (int) $run['sent'],
			'unreadable'      => (int) $run['unreadable'],
			'published_total' => 'full' === $run['kind'] ? self::published_total() : 0,
			'excluded'        => $run['excl'],
		);
		$res = Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/runs/' . rawurlencode( $run['id'] ) . '/finish', Alalvera_WC_Serializer::finish_body( $counts, $settings ) );
		if ( $res['ok'] && 202 === $res['status'] ) {
			$changes = array(
				'run'           => null,
				'last_ok_at'    => time(),
				'last_kind'     => $run['kind'],
				'last_counts'   => array(
					'listed'     => (int) $run['listed'],
					'sent'       => (int) $run['sent'],
					'unreadable' => (int) $run['unreadable'],
				),
				'last_error'    => '',
				'backoff'       => self::backoff_without( Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE ), (string) $run['kind'] ),
			);
			if ( 'full' === $run['kind'] ) {
				$changes['full_needed'] = false;
			}
			Alalvera_WC_Options::state_merge( $changes );
			Alalvera_WC_Options::remove( Alalvera_WC_Options::RUNLIST );
			return 'done';
		}
		return self::failed( $run, $res );
	}

	/**
	 * How many products are published right now (counted fresh at finish).
	 *
	 * @return int
	 */
	private static function published_total() {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}
		$result = wc_get_products(
			array(
				'status'   => 'publish',
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * A call failed: note it, then retry later or give the run up.
	 *
	 * @param array $run Run state.
	 * @param array $res The client's answer.
	 * @return string 'wait' or 'stop'.
	 */
	private static function failed( array &$run, array $res ) {
		self::note( $res, (string) $run['kind'] );
		if ( 410 === $res['status'] && ( 'run_expired' === $res['error'] || self::ends_link( $res ) ) ) {
			return 'stop';
		}
		$transient = 0 === $res['status'] || $res['status'] >= 500;
		if ( $transient || 429 === $res['status'] ) {
			if ( $transient ) {
				$run['fails'] = (int) $run['fails'] + 1;
			}
			if ( (int) $run['fails'] >= self::MAX_FAILS ) {
				self::abort( $run );
				return 'stop';
			}
			return 'wait';
		}
		self::abort( $run );
		return 'stop';
	}

	/**
	 * Give a run up: tell the server (best effort), put its ids back.
	 *
	 * @param array $run Run state.
	 */
	private static function abort( array $run ) {
		$state = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		if ( ! empty( $run['id'] ) && 'disconnected' !== ( isset( $state['last_error'] ) ? $state['last_error'] : '' ) && Alalvera_WC_Options::connected() ) {
			Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/runs/' . rawurlencode( $run['id'] ) . '/abandon', Alalvera_WC_Serializer::empty_body(), array( 'timeout' => 5 ) );
		}
		self::drop_run( '', $run );
	}

	/**
	 * Forget the run in progress; ids it had not sent go back to the dirty set.
	 *
	 * @param string     $reason Error code to remember, or ''.
	 * @param array|null $run    The run, if the caller has it.
	 */
	private static function drop_run( $reason, $run = null ) {
		if ( null === $run ) {
			$state = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
			$run   = isset( $state['run'] ) && is_array( $state['run'] ) ? $state['run'] : null;
		}
		if ( is_array( $run ) && in_array( $run['kind'], array( 'delta', 'check' ), true ) && ! empty( $run['ids'] ) ) {
			$left = array_slice( $run['ids'], (int) $run['pos'] );
			if ( 'delta' === $run['kind'] && ! empty( $left ) ) {
				self::add_dirty( $left );
			}
		}
		$changes = array( 'run' => null );
		if ( '' !== $reason ) {
			$changes['last_error'] = $reason;
		}
		Alalvera_WC_Options::state_merge( $changes );
		Alalvera_WC_Options::remove( Alalvera_WC_Options::RUNLIST );
	}

	/**
	 * Save the run state.
	 *
	 * @param array $run Run state.
	 */
	private static function save_run( array $run ) {
		Alalvera_WC_Options::state_merge( array( 'run' => $run ) );
	}

	/* ---------- answers ---------- */

	/**
	 * Remember what a failed answer means: a fixed code, and how long to wait.
	 * A 410 means the server ended the link: this site forgets it too.
	 *
	 * @param array $res The client's answer.
	 */
	public static function note( array $res, $kind = 'check' ) {
		$status = (int) $res['status'];
		$error  = (string) $res['error'];
		$now    = time();
		if ( 410 === $status && 'run_expired' === $error ) {
			Alalvera_WC_Options::state_merge( array( 'last_error' => 'run_expired' ) );
			return;
		}
		if ( 410 === $status && self::ends_link( $res ) ) {
			self::local_disconnect( 'disconnected' );
			return;
		}
		$code  = 'error';
		$delay = 3600;
		if ( 0 === $status ) {
			$code  = in_array( $error, self::error_codes(), true ) ? $error : 'transport';
			$delay = 'site_changed' === $code || 'key_unreadable' === $code || 'not_connected' === $code ? 3600 : 900;
		} elseif ( 401 === $status ) {
			$code = 'clock_skew' === $error ? 'clock_skew' : 'unauthorized';
		} elseif ( 402 === $status ) {
			$code  = 'payment_required';
			$delay = 21600;
		} elseif ( 409 === $status ) {
			$code = in_array( $error, self::error_codes(), true ) ? $error : 'conflict';
			if ( 'organization_deleting' === $code ) {
				$delay = 21600;
			} elseif ( in_array( $code, array( 'site_unverified', 'run_open', 'out_of_order' ), true ) ) {
				$delay = 300;
			}
		} elseif ( 413 === $status ) {
			$code = 'too_large';
		} elseif ( 429 === $status ) {
			$code  = 'rate_limited';
			$delay = $res['retry_after'] > 0 ? max( 60, min( 21600, (int) $res['retry_after'] ) ) : 300;
		} elseif ( $status >= 500 ) {
			$code  = 'unreachable';
			$delay = 900;
		} elseif ( 400 === $status && 'invalid_item' === $error ) {
			$code = 'invalid_item';
		}
		// The wait belongs to the kind of run that failed: a wait on checks never stops a delta or the nightly full run.
		$state                   = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		$map                     = self::backoff_without( $state, (string) $kind );
		$map[ (string) $kind ]   = $now + $delay;
		Alalvera_WC_Options::state_merge(
			array(
				'last_error' => $code,
				'backoff'    => $map,
			)
		);
	}

	/**
	 * Does this answer end the link? Only a 410 from the base the request went
	 * to counts, and that base must still be the real API host (or the test
	 * override when one is set). An answer without a base is not trusted.
	 *
	 * @param array $res The client's answer.
	 * @return bool
	 */
	public static function ends_link( array $res ) {
		return 410 === (int) $res['status']
			&& 'run_expired' !== (string) $res['error']
			&& isset( $res['base'] ) && is_string( $res['base'] )
			&& hash_equals( Alalvera_WC_Client::base(), $res['base'] );
	}

	/* ---------- key rotation ---------- */

	/**
	 * Rotate the key: a new pair, signed with the old key, kept beside the old
	 * one until one call succeeds (a lost answer must not strand the plugin).
	 *
	 * @return string 'ok', 'failed', 'not_connected' or 'key_failed'.
	 */
	public static function rotate() {
		if ( ! Alalvera_WC_Options::connected() ) {
			return 'not_connected';
		}
		$link = Alalvera_WC_Options::get_array( Alalvera_WC_Options::LINK );
		if ( empty( $link['rotating']['sealed'] ) ) {
			$pair = Alalvera_WC_Keys::generate();
			if ( null === $pair ) {
				return 'key_failed';
			}
			$sealed = Alalvera_WC_Keys::seal( $pair['secret'] );
			if ( '' === $sealed ) {
				return 'key_failed';
			}
			$link['rotating'] = array(
				'public' => Alalvera_WC_Keys::b64url_encode( $pair['public'] ),
				'sealed' => $sealed,
			);
			Alalvera_WC_Options::put( Alalvera_WC_Options::LINK, $link );
		}
		$new_secret = Alalvera_WC_Keys::unseal( $link['rotating']['sealed'] );
		$proof      = Alalvera_WC_Keys::sign( Alalvera_WC_Keys::rotate_string( (string) $link['integration_id'], (string) $link['key_id'], (string) $link['rotating']['public'] ), $new_secret );
		if ( '' === $proof ) {
			return 'key_failed';
		}
		$res = Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/keys/rotate', Alalvera_WC_Serializer::rotate_body( $link['rotating']['public'], $proof ) );
		if ( $res['ok'] && 200 === $res['status'] && isset( $res['data']['key_id'] ) && is_string( $res['data']['key_id'] ) && preg_match( '/^wk_[a-z0-9]{12}$/', $res['data']['key_id'] ) ) {
			$link           = Alalvera_WC_Options::get_array( Alalvera_WC_Options::LINK );
			$link['key_id'] = $res['data']['key_id'];
			$link['public'] = $link['rotating']['public'];
			$link['sealed'] = $link['rotating']['sealed'];
			unset( $link['rotating'] );
			Alalvera_WC_Options::put( Alalvera_WC_Options::LINK, $link );
			return 'ok';
		}
		if ( 400 === $res['status'] ) {
			// The server refused the proof: drop this attempt, keep the old key.
			unset( $link['rotating'] );
			Alalvera_WC_Options::put( Alalvera_WC_Options::LINK, $link );
			return 'failed';
		}
		self::note( $res, 'rotate' );
		return 'failed';
	}

	/**
	 * If a rotation was left half done, try to finish it.
	 */
	public static function finish_rotation() {
		$link = Alalvera_WC_Options::get_array( Alalvera_WC_Options::LINK );
		if ( ! empty( $link['rotating'] ) ) {
			self::rotate();
		}
	}
}
