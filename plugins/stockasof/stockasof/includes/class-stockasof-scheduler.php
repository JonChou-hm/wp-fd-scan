<?php
/**
 * Scheduling through Action Scheduler, which ships with WooCommerce.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * The daily check is one single action at the store's chosen time, scheduled again after each
 * run, so a change of time zone, of summer time or of the setting takes effect the next day.
 * Batches are async actions. All in the group "stockasof", visible in WooCommerce, Status,
 * Scheduled Actions.
 */
class StockAsOf_Scheduler {

	const GROUP = 'stockasof';
	const DAILY = 'stockasof_daily_check';
	const BATCH = 'stockasof_check_batch';

	/** Option set on activation: the first check to start once Action Scheduler is ready. */
	const PENDING_OPTION = 'stockasof_pending_run';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( self::DAILY, array( __CLASS__, 'run_daily' ) );
		add_action( self::BATCH, array( 'StockAsOf_Checker', 'batch' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'start_pending' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'ensure' ) );
	}

	/**
	 * Whether Action Scheduler's functions are there.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'as_schedule_single_action' ) && function_exists( 'as_next_scheduled_action' ) && function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Starts the first check after activation (the option is autoloaded, so this costs nothing otherwise).
	 */
	public static function start_pending() {
		$pending = get_option( self::PENDING_OPTION );
		if ( ! $pending || ! self::available() ) {
			return;
		}
		// Kept (empty) rather than deleted: an autoloaded option costs no query; a missing one costs one on every request.
		update_option( self::PENDING_OPTION, '', true );
		StockAsOf_Checker::start( 'start' === $pending ? 'start' : 'check' );
		self::ensure();
	}

	/**
	 * Makes sure the next daily check is scheduled.
	 */
	public static function ensure() {
		if ( ! self::available() ) {
			return;
		}
		if ( false === as_next_scheduled_action( self::DAILY, array(), self::GROUP ) ) {
			self::schedule_daily();
		}
	}

	/**
	 * Schedules the next daily check at the chosen store time.
	 *
	 * @param int|null $now Unix time (tests).
	 * @return int|null When it will run.
	 */
	public static function schedule_daily( $now = null ) {
		if ( ! self::available() ) {
			return null;
		}
		$settings = StockAsOf_Settings::get();
		$at       = StockAsOf_Dates::next_daily( null === $now ? StockAsOf_Dates::now() : (int) $now, wp_timezone(), $settings['check_time'] );
		as_schedule_single_action( $at, self::DAILY, array(), self::GROUP );
		return $at;
	}

	/**
	 * After the check time changes: drops the scheduled check and schedules it again.
	 */
	public static function reschedule() {
		if ( ! self::available() ) {
			return;
		}
		as_unschedule_all_actions( self::DAILY );
		self::schedule_daily();
	}

	/**
	 * The daily action: schedule tomorrow's, then check every product.
	 */
	public static function run_daily() {
		self::schedule_daily();
		StockAsOf_Checker::start( 'check' );
	}

	/**
	 * Queues one batch of a check.
	 *
	 * @param string $run_id Run id.
	 * @param int    $after  Last product id done.
	 */
	public static function enqueue_batch( $run_id, $after ) {
		if ( self::available() ) {
			as_enqueue_async_action( self::BATCH, array( (string) $run_id, (int) $after ), self::GROUP );
		}
	}

	/**
	 * When the next daily check runs, or null.
	 *
	 * @return int|null
	 */
	public static function next_daily() {
		if ( ! self::available() ) {
			return null;
		}
		$next = as_next_scheduled_action( self::DAILY, array(), self::GROUP );
		return is_int( $next ) ? $next : null;
	}

	/**
	 * Drops everything StockAsOf scheduled (deactivation and uninstall).
	 */
	public static function unschedule_all() {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		as_unschedule_all_actions( self::DAILY );
		as_unschedule_all_actions( self::BATCH );
	}
}
