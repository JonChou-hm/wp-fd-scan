<?php
/**
 * Background bulk optimization – same architecture as Converter for Media 6.7.4
 * (CronInitiator / CronStatusManager / CronConversionEndpoint / CronEventGenerator):
 *
 *  - Queue: the pending images are stored in a queue, filled in chunks of 1000
 *    (refilled when empty).
 *  - Request chain: every request takes ONE unit from the queue (here: one set,
 *    "Images per set"), removes it from the queue BEFORE converting (a crashing
 *    image never blocks the queue), converts it, then fires a non-blocking POST
 *    to its own REST endpoint for the next unit.
 *  - Security: each chained request carries a one-time request id in the
 *    "Patronis-Io-Nonce" header, stored in a 60s transient and renewed on every
 *    dispatch; the endpoint accepts only the current id (so only one chain runs).
 *    HTTP Basic Auth of the current request is forwarded (password-protected staging).
 *  - Lock: a transient lock prevents parallel workers.
 *  - Uploads: new uploads are put in their own queue and converted right after the
 *    upload by the same request chain (they go before the bulk queue).
 *  - Cron: an hourly WP-Cron event (filter "patronis_io_bg_cron_interval"), always
 *    scheduled, restarts a broken chain, deletes originals whose waiting time passed
 *    and, with "Automatic hourly conversion", starts a run for images left behind.
 * Additions for this plugin: pause / resume / cancel, progress counters, images that
 * crashed mid-conversion are marked as errors, and the open admin page restarts a
 * broken chain right away. Caches are cleared once at the end, on pause or cancel.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Patronis_IO_Background {

	const REST_NAMESPACE   = 'patronis-image-optimizer/v1';
	const REST_ROUTE       = 'bg-conversion';
	const NONCE_HEADER     = 'Patronis-Io-Nonce';

	const STATE_OPTION     = 'patronis_io_bg';
	const QUEUE_OPTION     = 'patronis_io_bg_queue';
	const UPLOAD_QUEUE     = 'patronis_io_upload_queue';
	const LOCK_TRANSIENT   = 'patronis_io_bg_locked';
	const REQUEST_TRANSIENT = 'patronis_io_bg_request_id';
	const CRON_HOOK        = 'patronis_io_bg_cron';
	const CRON_SCHEDULE    = 'patronis_io_bg_cron';

	const QUEUE_LIMIT      = 1000; // like CronStatusManager::CRON_PATHS_LIMIT.
	const LOCK_TTL         = 300;  // a set of AVIF images can take a while.
	const SET_MAX          = 60;   // never more images than this in one request.
	const REQUEST_TTL      = 60;
	const RECENT_MAX       = 30;
	const WORKERS_MAX      = 4;
	const DB_LOCK          = 'patronis_io_db_locked';

	/** @var array|null The set this request is working on (for the shutdown handler). */
	private $current = null;
	private $shutdown_registered = false;

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
		add_action( self::CRON_HOOK, array( $this, 'cron_tick' ) );
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_action( 'init', array( $this, 'add_cron_event' ) );
	}

	/**
	 * Hourly event, always scheduled while the plugin is active
	 * (like CronEventGenerator::add_cron_event()).
	 */
	public function add_cron_event() {
		// Events created by older versions used another recurrence.
		if ( wp_next_scheduled( self::CRON_HOOK ) && wp_get_schedule( self::CRON_HOOK ) !== self::CRON_SCHEDULE ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Cron & REST registration                                            */
	/* ------------------------------------------------------------------ */

	public function cron_schedules( $schedules ) {
		$schedules[ self::CRON_SCHEDULE ] = array(
			'interval' => (int) apply_filters( 'patronis_io_bg_cron_interval', HOUR_IN_SECONDS ),
			'display'  => 'Patronis Image Optimizer',
		);
		return $schedules;
	}

	public function register_route() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/' . self::REST_ROUTE,
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'rest_permission' ),
				'callback'            => array( $this, 'rest_callback' ),
			)
		);
	}

	public function rest_permission( $request ) {
		$header = $request->get_header( self::NONCE_HEADER );
		if ( null === $header ) {
			return new WP_Error( 'patronis_io_rest_token_not_found', 'Sorry, you do not have permission to do that.', array( 'status' => rest_authorization_required_code() ) );
		}
		$saved = is_string( $header ) ? self::get_request_id( self::slot_of( $header ) ) : null;
		if ( null === $saved || ! is_string( $header ) || strlen( $header ) > 128 || ! hash_equals( $saved, $header ) ) {
			return new WP_Error( 'patronis_io_rest_token_invalid', 'Sorry, you do not have permission to do that.', array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	public function rest_callback( $request ) {
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'Patronis Image Optimizer' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook: keeps this REST response out of its cache.
		ignore_user_abort( true );
		$this->init_conversion( (string) $request->get_header( self::NONCE_HEADER ), 'chain' );
		return new WP_REST_Response( null, 200 );
	}

	public static function rest_url() {
		return get_rest_url( null, user_trailingslashit( self::REST_NAMESPACE . '/' . self::REST_ROUTE ) );
	}

	/* ------------------------------------------------------------------ */
	/* Status manager (transients, like CronStatusManager)                 */
	/* ------------------------------------------------------------------ */

	/** Transient name of a worker slot (slot 0 keeps the names of earlier versions). */
	private static function slot_key( $base, $slot ) {
		return $slot ? $base . '_' . (int) $slot : $base;
	}

	/** Parallel workers chosen in Settings (1–4). */
	public static function workers() {
		return max( 1, min( self::WORKERS_MAX, (int) apply_filters( 'patronis_io_workers', (int) Patronis_IO_Settings::get( 'workers' ) ) ) );
	}

	/** Worker slot of a request id ("2-ab12…" = slot 2; plain = slot 0). */
	private static function slot_of( $request_id ) {
		return ( is_string( $request_id ) && preg_match( '/^([1-9])-/', $request_id, $m ) ) ? (int) $m[1] : 0;
	}

	private static function get_request_id( $slot = 0 ) {
		$id = get_site_transient( self::slot_key( self::REQUEST_TRANSIENT, $slot ) );
		return $id ? (string) $id : null;
	}

	private static function refresh_request_id( $slot = 0 ) {
		// Cryptographically secure, single-use (renewed on every dispatch).
		$id = ( $slot ? (int) $slot . '-' : '' ) . bin2hex( random_bytes( 24 ) );
		set_site_transient( self::slot_key( self::REQUEST_TRANSIENT, $slot ), $id, self::REQUEST_TTL );
		return $id;
	}

	/** @param int|null $slot null = every slot. */
	private static function reset_request_id( $slot = null ) {
		foreach ( null === $slot ? range( 0, self::WORKERS_MAX - 1 ) : array( (int) $slot ) as $k ) {
			delete_site_transient( self::slot_key( self::REQUEST_TRANSIENT, $k ) );
		}
	}

	/** @param int|null $slot null = any slot is converting right now. */
	public static function is_locked( $slot = null ) {
		foreach ( null === $slot ? range( 0, self::WORKERS_MAX - 1 ) : array( (int) $slot ) as $k ) {
			if ( 'yes' === get_site_transient( self::slot_key( self::LOCK_TRANSIENT, $k ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Slots other than $slot that are converting right now. */
	private static function others_locked( $slot ) {
		foreach ( range( 0, self::WORKERS_MAX - 1 ) as $k ) {
			if ( $k !== (int) $slot && self::is_locked( $k ) ) {
				return true;
			}
		}
		return false;
	}

	private static function set_locked( $locked, $slot = 0 ) {
		if ( $locked ) {
			set_site_transient( self::slot_key( self::LOCK_TRANSIENT, $slot ), 'yes', self::LOCK_TTL );
			self::reset_request_id( $slot );
		} else {
			delete_site_transient( self::slot_key( self::LOCK_TRANSIENT, $slot ) );
		}
	}

	/**
	 * Run $fn alone: parallel workers change the queue and the counters one at a
	 * time (a database lock, held for milliseconds). Without database locks
	 * (rare hosts), $fn simply runs.
	 */
	private static function mutex( callable $fn ) {
		global $wpdb;
		$name = 'patronis_io_' . ( function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1 );
		$got  = null;
		if ( isset( $wpdb ) && method_exists( $wpdb, 'get_var' ) && method_exists( $wpdb, 'prepare' ) ) {
			$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 10 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- short named lock, not data.
		}
		try {
			return $fn();
		} finally {
			if ( '1' === (string) $got ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- short named lock, not data.
			}
		}
	}

	/** Start (or restart) every worker of the run. */
	private static function dispatch_all() {
		foreach ( range( 0, self::workers() - 1 ) as $k ) {
			if ( ! self::is_locked( $k ) ) {
				self::init_async_conversion( $k );
			}
		}
	}

	private static function get_queue() {
		wp_cache_delete( self::QUEUE_OPTION, 'options' );
		$q = get_option( self::QUEUE_OPTION, array() );
		return is_array( $q ) ? array_values( array_map( 'intval', $q ) ) : array();
	}

	private static function set_queue( array $ids ) {
		update_option( self::QUEUE_OPTION, array_values( $ids ), false );
	}

	private static function get_upload_queue() {
		wp_cache_delete( self::UPLOAD_QUEUE, 'options' );
		$q = get_option( self::UPLOAD_QUEUE, array() );
		return is_array( $q ) ? array_values( array_unique( array_map( 'intval', $q ) ) ) : array();
	}

	private static function set_upload_queue( array $ids ) {
		update_option( self::UPLOAD_QUEUE, array_values( $ids ), false );
	}

	/**
	 * New upload → conversion right after the upload (add_paths_to_conversion()).
	 */
	public static function enqueue_upload( $id ) {
		$q   = self::get_upload_queue();
		$q[] = (int) $id;
		self::set_upload_queue( array_unique( $q ) );
	}

	/**
	 * Shutdown of the upload request: start the conversion request
	 * (init_async_conversion( true )). If a worker is busy, it will pick the
	 * uploads up first when its set ends.
	 */
	public static function dispatch_uploads() {
		if ( self::get_upload_queue() && ! self::is_locked() ) {
			self::init_async_conversion();
		}
	}

	public static function upload_queue_count() {
		return count( self::get_upload_queue() );
	}

	/**
	 * Fill the queue with the next chunk of pending images (max 1000).
	 */
	private static function refill_queue() {
		$ids = Patronis_IO_Optimizer::pending_ids( self::QUEUE_LIMIT, ! empty( self::state()['with_restored'] ) );
		self::set_queue( $ids );
		return $ids;
	}

	/* ------------------------------------------------------------------ */
	/* Progress state                                                      */
	/* ------------------------------------------------------------------ */

	public static function defaults() {
		return array(
			'status'    => 'idle', // idle | running | paused | finished | error
			'job'       => 'convert', // convert | restore
			'run'       => '',        // restore of a whole conversion run: its id
			'cursor'    => 0,         // ... and the next image below this ID
			'with_restored' => 1,     // bulk run: also images that were restored (Undo)
			'started'   => 0,
			'finished'  => 0,
			'last'      => 0,
			'chain_bad' => 0,         // the site cannot call itself: the open admin page converts
			'restarted' => 0,         // time of the last restart of a stalled chain
			'active'    => 0.0,
			'total'     => 0,
			'processed' => 0,
			'done'      => 0,
			'skipped'   => 0,
			'error'     => 0,
			'saved'     => 0,
			'requests'  => 0,
			'message'   => '',
			'recent'    => array(),
		);
	}

	public static function state() {
		wp_cache_delete( self::STATE_OPTION, 'options' );
		$s = get_option( self::STATE_OPTION, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	private static function save( array $s ) {
		update_option( self::STATE_OPTION, $s, false );
	}

	/* ------------------------------------------------------------------ */
	/* Controls                                                            */
	/* ------------------------------------------------------------------ */

	public static function start( $trigger = 'admin' ) {
		if ( false === Patronis_IO_Settings::target_mime() ) {
			return new WP_Error( 'patronis_io_target', __( 'The server cannot create the selected format (missing Imagick/GD support).', 'patronis-image-optimizer' ) );
		}
		// The automatic hourly run never re-converts images an administrator restored.
		$with_restored = 'cron_auto' !== $trigger;
		$stats         = Patronis_IO_Optimizer::stats();
		$pending       = (int) ( $with_restored ? $stats['pending'] : $stats['pending_new'] );
		if ( ! $pending ) {
			return new WP_Error( 'patronis_io_empty', __( 'There are no pending images.', 'patronis-image-optimizer' ) );
		}

		$s                  = self::defaults();
		$s['with_restored'] = $with_restored ? 1 : 0;
		$s['status']  = 'running';
		$s['started'] = time();
		$s['last']    = time();
		$s['total']   = $pending;
		self::save( $s );
		self::refill_queue();

		Patronis_IO_Logger::info(
			'bg_start',
			sprintf( 'Background optimization started: %d image(s).', $pending ),
			array(
				'total'    => $pending,
				'batch'    => (int) Patronis_IO_Settings::get( 'batch' ),
				'target'   => Patronis_IO_Settings::target_mime(),
				'mode'     => Patronis_IO_Settings::get( 'mode' ),
				'endpoint' => self::rest_url(),
				'trigger'  => $trigger,
				'wp_cron'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'disabled (server cron expected)' : 'enabled',
				'user'     => get_current_user_id(),
				'workers'  => self::workers(),
			)
		);

		self::dispatch_all();
		return $s;
	}

	public static function pause() {
		$s = self::state();
		if ( 'running' !== $s['status'] ) {
			return $s;
		}
		$s['status'] = 'paused';
		self::save( $s );
		self::reset_request_id();
		Patronis_IO_Logger::info( 'bg_pause', 'Background optimization paused.', array( 'processed' => $s['processed'], 'total' => $s['total'] ) );
		self::flush_caches();
		self::continue_db_work();
		return $s;
	}

	public static function resume() {
		$s = self::state();
		if ( ! in_array( $s['status'], array( 'paused', 'error' ), true ) ) {
			return $s;
		}
		$s['status']  = 'running';
		$s['message'] = '';
		$s['last']    = time();
		$s['total']   = max( (int) $s['total'], (int) $s['processed'] + count( self::get_queue() ) );
		self::save( $s );
		Patronis_IO_Logger::info( 'bg_resume', 'Background optimization resumed.', array( 'processed' => $s['processed'], 'total' => $s['total'] ) );
		self::dispatch_all();
		return $s;
	}

	public static function cancel() {
		$s           = self::state();
		$was         = $s['status'];
		$s['status'] = 'idle';
		self::save( $s );
		self::set_queue( array() );
		self::reset_request_id();
		Patronis_IO_Logger::info( 'bg_cancel', 'Background optimization cancelled.', array( 'previous' => $was, 'processed' => $s['processed'], 'total' => $s['total'] ) );
		self::flush_caches();
		self::continue_db_work();
		return $s;
	}

	/** Images already converted or restored still get their database update after pause / cancel. */
	private static function continue_db_work() {
		if ( Patronis_IO_Optimizer::db_work_count() && ! self::is_locked( 0 ) ) {
			self::init_async_conversion( 0 );
		}
	}

	/**
	 * Background restore of the selected images (Undo for more than one image):
	 * same request chain, sets and progress bar as the bulk optimization.
	 *
	 * @param int[] $ids Attachment IDs chosen in "Completed conversions".
	 * @return array|WP_Error
	 */
	public static function start_restore( array $ids ) {
		$s = self::state();
		if ( in_array( $s['status'], array( 'running', 'paused' ), true ) ) {
			return new WP_Error( 'patronis_io_busy', __( 'Another background run is in progress. Wait for it to finish or cancel it first.', 'patronis-image-optimizer' ) );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$ok  = array();
		foreach ( $ids as $id ) {
			$info = get_post_meta( $id, '_patronis_io', true );
			if ( 'attachment' === get_post_type( $id ) && is_array( $info ) && 'keep' === ( $info['mode'] ?? '' ) && current_user_can( 'edit_post', $id ) ) {
				$ok[] = $id;
			}
		}
		if ( ! $ok ) {
			return new WP_Error( 'patronis_io_empty', __( 'None of the selected images can be restored.', 'patronis-image-optimizer' ) );
		}

		$s            = self::defaults();
		$s['status']  = 'running';
		$s['job']     = 'restore';
		$s['started'] = time();
		$s['last']    = time();
		$s['total']   = count( $ok );
		self::save( $s );
		self::set_queue( $ok );

		Patronis_IO_Logger::info(
			'restore_bulk_start',
			sprintf( 'Background restore started: %d image(s).', count( $ok ) ),
			array(
				'ids'     => $ok,
				'refused' => array_values( array_diff( $ids, $ok ) ),
				'user'    => get_current_user_id(),
			)
		);
		self::dispatch_all();
		return $s;
	}

	/**
	 * Background restore of every restorable image of one conversion run
	 * ("Undo all of this run"): the queue is filled from the database 1000 at a
	 * time, so even tens of thousands of images need no list from the browser.
	 *
	 * @return array|WP_Error
	 */
	public static function start_restore_run( $run ) {
		$s = self::state();
		if ( in_array( $s['status'], array( 'running', 'paused' ), true ) ) {
			return new WP_Error( 'patronis_io_busy', __( 'Another background run is in progress. Wait for it to finish or cancel it first.', 'patronis-image-optimizer' ) );
		}
		$run = (string) $run;
		if ( Patronis_IO_Optimizer::FAILED_VIEW !== $run && ! preg_match( '/^[a-z_]{1,20}-\d{8,10}$/', $run ) ) {
			return new WP_Error( 'patronis_io_run', __( 'Unknown conversion run.', 'patronis-image-optimizer' ) );
		}
		$total = Patronis_IO_Optimizer::run_count( $run );
		if ( ! $total ) {
			return new WP_Error( 'patronis_io_empty', __( 'None of the selected images can be restored.', 'patronis-image-optimizer' ) );
		}
		$ids = Patronis_IO_Optimizer::run_ids( $run, PHP_INT_MAX, self::QUEUE_LIMIT );

		$s            = self::defaults();
		$s['status']  = 'running';
		$s['job']     = 'restore';
		$s['run']     = $run;
		$s['cursor']  = $ids ? min( $ids ) : 0;
		$s['started'] = time();
		$s['last']    = time();
		$s['total']   = $total;
		self::save( $s );
		self::set_queue( $ids );

		Patronis_IO_Logger::info(
			'restore_run_start',
			sprintf( 'Background restore of a whole run started: %d image(s).', $total ),
			array(
				'run'   => $run,
				'label' => Patronis_IO_Optimizer::FAILED_VIEW === $run ? 'failed restores' : Patronis_IO_Optimizer::run_label( $run ),
				'user'  => get_current_user_id(),
			)
		);
		self::dispatch_all();
		return $s;
	}

	/**
	 * Fire the next request of the chain (non-blocking), like
	 * CronInitiator::init_async_conversion().
	 */
	public static function init_async_conversion( $slot = 0 ) {
		$headers = array(
			self::NONCE_HEADER => self::refresh_request_id( (int) $slot ),
		);
		// Password-protected staging: forward HTTP Basic Auth, but ONLY to this
		// site's own host (never to a host changed by a filter / proxy / CDN).
		$target_host = strtolower( (string) wp_parse_url( self::rest_url(), PHP_URL_HOST ) );
		$own_host    = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( $target_host && $target_host === $own_host && isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) . ':' . wp_unslash( $_SERVER['PHP_AUTH_PW'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic Auth header for the site's own loopback request (credentials must not be altered).
		}
		wp_remote_post(
			self::rest_url(),
			array(
				// Long enough for the HTTPS handshake to finish, so the request really reaches
				// the server (with 0.01 s it is often dropped); the reply is not awaited.
				'timeout'   => (float) apply_filters( 'patronis_io_loopback_timeout', 1 ),
				'blocking'  => false,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for loopback requests (same as WP-Cron).
				'headers'   => $headers,
			)
		);
	}

	/**
	 * Hourly cron:
	 *  1. images left in "processing" by a crash become errors,
	 *  2. originals waiting for deletion are deleted (after a final DB check),
	 *  3. a broken request chain is restarted,
	 *  4. "Automatic hourly conversion": images left behind start a new run.
	 */
	public function cron_tick() {
		if ( ! self::is_locked() ) {
			$this->mark_crashed();
			self::requeue_stray_uploads();
		}

		Patronis_IO_Feed::maybe_refresh();

		$deleted = Patronis_IO_Optimizer::process_delete_queue();
		if ( $deleted ) {
			Patronis_IO_Compat::flush();
			Patronis_IO_Compat::flush_pending();
		}

		$s       = self::state();
		$uploads = self::get_upload_queue();

		if ( ( 'running' === $s['status'] || $uploads || Patronis_IO_Optimizer::db_work_count() ) && ! self::is_locked() ) {
			Patronis_IO_Logger::warning( 'bg_restart', 'Request chain was not running; restarted by WP-Cron.', array( 'bulk' => $s['status'], 'uploads_waiting' => count( $uploads ) ) );
			self::reset_request_id();
			$this->init_conversion( null, 'cron', 0 ); // one set (or database step) here, then the chain continues.
			return;
		}

		if ( Patronis_IO_Settings::get( 'cron_auto' ) && ! in_array( $s['status'], array( 'running', 'paused' ), true ) && Patronis_IO_Settings::target_mime() ) {
			$pending = (int) Patronis_IO_Optimizer::stats()['pending_new'];
			if ( $pending > 0 ) {
				self::start( 'cron_auto' );
			}
		}
	}

	/**
	 * Uploads marked "queued" but missing from the queue (e.g. a lost request)
	 * are put back.
	 */
	private static function requeue_stray_uploads() {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_patronis_io_status' AND meta_value = 'queued'" ) ); // phpcs:ignore
		$q   = self::get_upload_queue();
		$add = array_diff( $ids, $q );
		if ( $add ) {
			self::set_upload_queue( array_merge( $q, $add ) );
			Patronis_IO_Logger::warning( 'upload_requeued', 'Queued uploads were missing from the queue and were added again.', array( 'ids' => array_values( $add ) ) );
		}
	}

	/**
	 * Called by the status polling of the open plugin page.
	 */
	public static function nudge() {
		$s       = self::state();
		$running = 'running' === $s['status'];
		$other   = self::get_upload_queue() || Patronis_IO_Optimizer::db_work_count();
		if ( ! $running && ! $other ) {
			return;
		}
		if ( self::is_locked() ) {
			return; // a worker is converting (or updating the database) right now.
		}
		$idle = time() - (int) $s['last'];

		// The site cannot call itself: this open page does the next step right away.
		if ( ! empty( $s['chain_bad'] ) ) {
			if ( $idle >= 3 || ! $running ) {
				self::reset_request_id();
				self::instance()->init_conversion( null, 'admin_page', 0 );
			}
			return;
		}
		if ( ! $running ) {
			if ( null === self::get_request_id( 0 ) ) {
				self::init_async_conversion( 0 );
			}
			return;
		}

		if ( $idle <= 20 ) {
			return; // the next request of the chain should be starting.
		}
		if ( $s['restarted'] && time() - (int) $s['restarted'] > 15 && (int) $s['restarted'] >= (int) $s['last'] ) {
			// A restart did not help either: requests from the site to itself are blocked or
			// dropped (firewall, security plugin, Basic Auth, server setup...).
			self::mutex(
				function () {
					$s              = self::state();
					$s['chain_bad'] = 1;
					self::save( $s );
				}
			);
			Patronis_IO_Logger::warning( 'bg_inline', 'The site cannot reach its own REST API; the open admin page converts the sets until the run finishes.', array( 'idle_seconds' => $idle, 'endpoint' => self::rest_url() ) );
			self::reset_request_id();
			self::instance()->init_conversion( null, 'admin_page', 0 );
			return;
		}
		if ( ! $s['restarted'] || (int) $s['restarted'] < (int) $s['last'] ) {
			self::mutex(
				function () {
					$s              = self::state();
					$s['restarted'] = time();
					self::save( $s );
				}
			);
			Patronis_IO_Logger::warning( 'bg_restart', 'Request chain was broken; restarted from the open admin page.', array( 'idle_seconds' => $idle ) );
			self::reset_request_id();
			self::dispatch_all();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Worker: one set per request (CronInitiator::init_conversion)        */
	/* ------------------------------------------------------------------ */

	public function init_conversion( $request_id = null, $via = 'chain', $slot = null ) {
		$slot  = null === $slot ? self::slot_of( $request_id ) : (int) $slot;
		$saved = self::get_request_id( $slot );
		if ( self::is_locked( $slot ) || ( null !== $saved && $request_id !== $saved ) ) {
			return;
		}
		$s       = self::state();
		$bulk    = ( 'running' === $s['status'] );
		$uploads = self::get_upload_queue();
		$db_left = Patronis_IO_Optimizer::db_work_count();
		if ( ! $bulk && ! $uploads && ! $db_left ) {
			self::reset_request_id( $slot );
			return;
		}

		self::set_locked( true, $slot );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( self::LOCK_TTL ); // phpcs:ignore
		}
		Patronis_IO_Compat::defer();
		$this->current = array(
			'slot'  => $slot,
			'phase' => 'convert',
			'ids'   => array(),
			'via'   => $via,
		);
		if ( ! $this->shutdown_registered ) {
			register_shutdown_function( array( $this, 'shutdown' ) );
			$this->shutdown_registered = true;
		}

		$batch    = max( 1, (int) Patronis_IO_Settings::get( 'batch' ) );
		$t0       = microtime( true );
		$budget   = self::time_budget();
		$deadline = $t0 + $budget;

		// 0. Long runs: once 2000 images wait for their database update, one worker does
		// a pass now (the others keep converting), so references never lag far behind.
		if ( $bulk && $db_left >= Patronis_IO_Optimizer::DB_PASS_MAX && ! self::get_upload_queue() && $this->take_db_lock() ) {
			$this->current['phase'] = 'db';
			Patronis_IO_Optimizer::db_work( $deadline );
			delete_site_transient( self::DB_LOCK );
			self::touch();
			$this->current = null;
			self::set_locked( false, $slot );
			self::init_async_conversion( $slot );
			return;
		}

		// 1. Take a set: new uploads first, then the run's queue (one worker at a time).
		$kind = '';
		$ids  = array();
		self::mutex(
			function () use ( &$kind, &$ids, $batch, $bulk, $s ) {
				$up = self::get_upload_queue();
				if ( $up ) {
					$kind = 'upload';
					$ids  = array_slice( $up, 0, $batch );
					self::set_upload_queue( array_slice( $up, $batch ) );
					return;
				}
				if ( ! $bulk ) {
					return;
				}
				$kind  = 'restore' === $s['job'] ? 'restore' : 'bulk';
				$queue = self::get_queue();
				if ( ! $queue && 'bulk' === $kind ) {
					$queue = self::refill_queue();
				} elseif ( ! $queue && 'restore' === $kind && '' !== $s['run'] && $s['cursor'] > 0 ) {
					// Whole run: next 1000 images below the cursor (failed ones are never re-read).
					$queue = Patronis_IO_Optimizer::run_ids( $s['run'], (int) $s['cursor'], self::QUEUE_LIMIT );
					if ( $queue ) {
						self::set_queue( $queue );
						$fresh           = self::state();
						$fresh['cursor'] = min( $queue );
						self::save( $fresh );
					}
				}
				if ( $queue ) {
					// Removed from the queue BEFORE converting; marked "processing" so another
					// worker's refill never takes them and a crash is detected.
					$ids = array_slice( $queue, 0, $batch );
					self::set_queue( array_slice( $queue, $batch ) );
					foreach ( $ids as $id ) {
						if ( 'restore' !== $kind && 'done' !== get_post_meta( $id, '_patronis_io_status', true ) ) {
							update_post_meta( $id, '_patronis_io_status', 'processing' );
						}
					}
				}
			}
		);
		if ( 'upload' === $kind ) {
			foreach ( $ids as $id ) {
				if ( 'done' !== get_post_meta( $id, '_patronis_io_status', true ) ) {
					update_post_meta( $id, '_patronis_io_status', 'processing' );
				}
			}
		}

		$results = array();
		if ( $ids ) {
			$results = $this->convert_set( $kind, $ids, $batch, $t0, $budget, $via, $slot, $s );
		} elseif ( Patronis_IO_Optimizer::db_work_count() && $this->take_db_lock() ) {
			// 2. Nothing left to convert: update the database references of the run,
			// in one pass, a time-limited step per request.
			$this->current['phase'] = 'db';
			Patronis_IO_Optimizer::db_work( $deadline );
			delete_site_transient( self::DB_LOCK );
			self::touch();
		}

		$this->current = null;
		self::set_locked( false, $slot );
		Patronis_IO_Compat::flush(); // stores what must be cleared (deferred).

		// 3. Finished when nothing is left to convert, no other worker is busy and
		// the database is up to date.
		$self     = $this;
		$finished = ! $ids && self::mutex(
			function () use ( $self, $slot ) {
				$s = self::state();
				if ( 'running' === $s['status'] && ! self::get_queue() && ! self::others_locked( $slot ) && ! Patronis_IO_Optimizer::db_work_count() ) {
					$self->finish();
					return true;
				}
				return false;
			}
		);
		if ( $finished ) {
			if ( self::get_upload_queue() ) {
				self::init_async_conversion( $slot );
			}
			return;
		}
		$s = self::state();

		// 4. Next request of this worker.
		$more_images = 'running' === $s['status'] || self::get_upload_queue();
		if ( $ids && $more_images ) {
			self::init_async_conversion( $slot );
		} elseif ( Patronis_IO_Optimizer::db_work_count() && ! get_site_transient( self::DB_LOCK ) ) {
			self::init_async_conversion( $slot ); // database step(s) still to do.
		} elseif ( 'running' === $s['status'] && ! $ids && ! self::others_locked( $slot ) ) {
			self::init_async_conversion( $slot ); // e.g. the queue is refilled next time.
		}
	}

	/** Exclusive right to do the database step (one worker at a time). */
	private function take_db_lock() {
		return (bool) self::mutex(
			function () {
				if ( get_site_transient( self::DB_LOCK ) ) {
					return false;
				}
				set_site_transient( self::DB_LOCK, 'yes', self::LOCK_TTL );
				return true;
			}
		);
	}

	/** Activity time of the run (the admin page uses it to detect a broken chain). */
	private static function touch() {
		self::mutex(
			function () {
				$s         = self::state();
				$s['last'] = time();
				self::save( $s );
			}
		);
	}

	/**
	 * A background request that dies with a PHP fatal error (time limit, memory...)
	 * releases its worker and the run continues right away, instead of waiting for
	 * the lock to expire. The error is written to Diagnostics.
	 */
	public function shutdown() {
		if ( ! $this->current ) {
			return;
		}
		$c             = $this->current;
		$this->current = null;
		$e             = error_get_last();
		$fatal         = $e && in_array( (int) $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true );
		Patronis_IO_Logger::error(
			'bg_fatal',
			'A background request stopped before the end of its set; the run continues.',
			array(
				'error' => $fatal ? $e['message'] : 'request ended unexpectedly',
				'where' => $fatal ? wp_basename( (string) $e['file'] ) . ':' . (int) $e['line'] : '',
				'phase' => $c['phase'],
				'slot'  => $c['slot'],
				'ids'   => $c['ids'],
				'via'   => $c['via'],
			)
		);
		if ( 'db' === $c['phase'] ) {
			delete_site_transient( self::DB_LOCK );
		}
		self::set_locked( false, $c['slot'] );
		self::touch();
		if ( 'running' === self::state()['status'] || Patronis_IO_Optimizer::db_work_count() || self::get_upload_queue() ) {
			self::init_async_conversion( $c['slot'] );
		}
	}

	/** Convert (or restore) one set of images within the time budget. */
	private function convert_set( $kind, array $ids, $batch, $t0, $budget, $via, $slot, array $s ) {
		Patronis_IO_Logger::begin_operation( 'background_' . $kind . '_' . $via, array( 'ids' => $ids, 'slot' => $slot ) );
		$results = array();
		$done_n  = 0;
		Patronis_IO_Optimizer::begin_db_batch(); // references are updated later, for the whole run at once.
		while ( $ids ) {
			$id                       = (int) array_shift( $ids );
			$this->current['ids'][]   = $id;
			$ti                       = microtime( true );
			if ( 'upload' === $kind ) {
				// In replace mode the originals are deleted later, after a final DB check.
				$r = Patronis_IO_Optimizer::instance()->process(
					$id,
					array(
						'trigger'      => 'upload_background',
						'replace_db'   => true,
						'defer_delete' => true,
					)
				);
			} elseif ( 'restore' === $kind ) {
				$r = Patronis_IO_Optimizer::instance()->restore( $id );
				if ( 'restored' === $r['status'] ) {
					$r['status'] = 'done';
				}
			} else {
				$r = Patronis_IO_Optimizer::instance()->process(
					$id,
					array(
						'trigger' => 'background',
						'run'     => 'bulk-' . (int) $s['started'],
					)
				);
			}
			if ( 'processing' === get_post_meta( $id, '_patronis_io_status', true ) ) {
				delete_post_meta( $id, '_patronis_io_status' ); // not converted (e.g. locked): stays pending.
			}
			$results[] = array( $id, $r );
			$done_n++;
			// Progress bar and counters move together with every image, not per set.
			self::record( $kind, $id, $r, microtime( true ) - $ti );
			set_site_transient( self::slot_key( self::LOCK_TRANSIENT, $slot ), 'yes', self::LOCK_TTL ); // keep the lock alive.

			// Minimum reached and the set is still young: take one more image.
			if ( ! $ids && $done_n >= $batch && $done_n < self::SET_MAX ) {
				$elapsed = microtime( true ) - $t0;
				$avg     = $elapsed / $done_n;
				$slowest = max( $avg, microtime( true ) - $ti );
				if ( $elapsed + 1.5 * $slowest < $budget && ! self::memory_tight() && 'running' === self::state()['status'] ) {
					$ids = self::take_more( $kind );
				}
			}
		}
		Patronis_IO_Optimizer::finish_db_batch();
		Patronis_IO_Logger::end_operation();

		$progress = self::mutex(
			function () use ( $kind ) {
				$s = self::state();
				if ( 'upload' !== $kind ) {
					$s['requests'] = (int) $s['requests'] + 1;
					self::save( $s );
				}
				return $s;
			}
		);

		Patronis_IO_Logger::info(
			'bg_set',
			sprintf( 'Set of %d image(s) %s (%s, %s).', count( $results ), 'restore' === $kind ? 'restored' : 'converted', $kind, $via ),
			array(
				'kind'         => $kind,
				'via'          => $via,
				'slot'         => $slot,
				'ids'          => wp_list_pluck( $results, 0 ),
				'budget_s'     => $budget,
				'statuses'     => array_combine( wp_list_pluck( $results, 0 ), wp_list_pluck( wp_list_pluck( $results, 1 ), 'status' ) ),
				'seconds'      => round( microtime( true ) - $t0, 1 ),
				'memory_peak'  => size_format( memory_get_peak_usage( true ), 1 ),
				'processed'    => $progress['processed'],
				'total'        => $progress['total'],
				'queue_left'   => count( self::get_queue() ),
				'uploads_left' => count( self::get_upload_queue() ),
			)
		);
		return $results;
	}

	/**
	 * Seconds one request may spend converting: about half of PHP's
	 * max_execution_time (20 s when unlimited), between 8 and 25 s.
	 */
	private static function time_budget() {
		$max = (int) ini_get( 'max_execution_time' );
		$b   = $max > 0 ? $max * 0.5 : 20;
		return (float) apply_filters( 'patronis_io_set_time_budget', max( 8, min( 25, $b ) ) );
	}

	/** True when PHP memory is above 70% of its limit. */
	private static function memory_tight() {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		return $limit > 0 && memory_get_usage( true ) > 0.7 * $limit;
	}

	/**
	 * Save the result of one image in the run state right away (re-read first:
	 * the admin may have paused meanwhile), so the progress bar, the counters and
	 * "Latest activity" change at the same moment as the statistics above them.
	 */
	private static function record( $kind, $id, array $r, $seconds ) {
		self::mutex(
			function () use ( $kind, $id, $r, $seconds ) {
				self::record_now( $kind, $id, $r, $seconds );
			}
		);
	}

	private static function record_now( $kind, $id, array $r, $seconds ) {
		$s = self::state();
		if ( 'upload' !== $kind ) {
			$s['processed']++;
			if ( in_array( $r['status'], array( 'done', 'skipped', 'error' ), true ) ) {
				$s[ $r['status'] ]++;
			}
			if ( 'done' === $r['status'] && 'bulk' === $kind ) {
				$s['saved'] += max( 0, $r['before'] - $r['after'] );
			}
			$s['active'] = (float) $s['active'] + (float) $seconds;
			$s['last']   = time();
			$s['total']  = max( (int) $s['total'], (int) $s['processed'] );
		}
		array_unshift(
			$s['recent'],
			array(
				'id'      => $id,
				'title'   => get_the_title( $id ),
				'status'  => 'restore' === $kind && 'done' === $r['status'] ? 'restored' : $r['status'],
				'message' => $r['message'],
				'pct'     => $r['before'] ? (int) round( 100 - $r['after'] / $r['before'] * 100 ) : 0,
				'saved'   => $r['before'] ? size_format( max( 0, $r['before'] - $r['after'] ), 1 ) : '',
				'time'    => time(),
				'upload'  => 'upload' === $kind,
			)
		);
		$s['recent'] = array_slice( $s['recent'], 0, self::RECENT_MAX );
		self::save( $s );
	}

	/** One more image for the running set (removed from its queue and marked "processing"). */
	private static function take_more( $kind ) {
		return self::mutex(
			function () use ( $kind ) {
				return self::take_more_now( $kind );
			}
		);
	}

	private static function take_more_now( $kind ) {
		if ( 'upload' === $kind ) {
			$q = self::get_upload_queue();
			if ( ! $q ) {
				return array();
			}
			$id = (int) array_shift( $q );
			self::set_upload_queue( $q );
		} else {
			$q = self::get_queue();
			if ( ! $q ) {
				return array(); // the next request refills the queue (or finishes).
			}
			$id = (int) array_shift( $q );
			self::set_queue( $q );
		}
		if ( 'restore' !== $kind && 'done' !== get_post_meta( $id, '_patronis_io_status', true ) ) {
			update_post_meta( $id, '_patronis_io_status', 'processing' );
		}
		return array( $id );
	}

	public function finish() {
		$s             = self::state();
		$s['status']   = 'finished';
		$s['finished'] = time();
		$s['last']     = time();

		// Images left in "processing" crashed PHP (memory / timeout / fatal).
		$crashed = $this->mark_crashed();
		if ( $crashed ) {
			$s['error'] += count( $crashed );
		}
		self::save( $s );
		self::reset_request_id();

		Patronis_IO_Logger::info(
			'restore' === $s['job'] ? 'restore_bulk_finish' : 'bg_finish',
			'restore' === $s['job'] ? 'Background restore finished.' : 'Background optimization finished.',
			array(
				'processed' => $s['processed'],
				'done'      => $s['done'],
				'skipped'   => $s['skipped'],
				'error'     => $s['error'],
				'crashed'   => $crashed,
				'saved'     => size_format( $s['saved'], 1 ),
				'requests'  => $s['requests'],
				'minutes'   => round( ( time() - (int) $s['started'] ) / 60, 1 ),
			)
		);
		self::flush_caches();
	}

	private function mark_crashed() {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_patronis_io_status' AND meta_value = 'processing'" ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_patronis_io_status', 'error' );
			update_post_meta( $id, '_patronis_io_error', __( 'Conversion was interrupted (PHP crash, memory or timeout). See Diagnostics.', 'patronis-image-optimizer' ) );
		}
		if ( $ids ) {
			Patronis_IO_Logger::error( 'bg_crashed', 'Images whose conversion crashed PHP were marked as errors.', array( 'ids' => $ids ) );
		}
		return $ids;
	}

	private static function flush_caches() {
		Patronis_IO_Compat::flush();
		Patronis_IO_Compat::flush_pending();
	}

	/* ------------------------------------------------------------------ */
	/* For the admin UI                                                    */
	/* ------------------------------------------------------------------ */

	public static function public_state() {
		$s         = self::state();
		$remaining = max( 0, (int) $s['total'] - (int) $s['processed'] );
		$s['pct']  = $s['total'] ? min( 100, round( $s['processed'] / $s['total'] * 100, 1 ) ) : ( 'finished' === $s['status'] ? 100 : 0 );
		$s['eta']  = ( $s['processed'] > 0 && $s['active'] > 0 && 'running' === $s['status'] ) ? (int) round( $s['active'] / $s['processed'] * $remaining ) : null;
		$s['idle'] = $s['last'] ? time() - (int) $s['last'] : null;
		$s['saved_fmt']     = size_format( (int) $s['saved'], 1 ) ? size_format( (int) $s['saved'], 1 ) : '0 B';
		$s['cron_disabled'] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$s['locked']        = self::is_locked();
		$s['workers']       = self::workers();
		$s['db_left']       = Patronis_IO_Optimizer::db_work_count();
		$s['phase']         = ( $s['db_left'] && ( 'running' !== $s['status'] || ( ! self::get_queue() && (int) $s['processed'] >= (int) $s['total'] ) ) ) ? 'db' : '';
		$s['uploads_queue'] = count( self::get_upload_queue() );
		$s['delete_queue']  = Patronis_IO_Optimizer::delete_queue_count();
		return $s;
	}
}
