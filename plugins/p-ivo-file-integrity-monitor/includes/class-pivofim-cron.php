<?php
defined( 'ABSPATH' ) || exit;

class Pivofim_Cron {

	const SCAN_HOOK          = 'pivofim_scan_event';
	const SCAN_CONTINUE_HOOK = 'pivofim_scan_continue_event';
	const BASELINE_HOOK      = 'pivofim_initial_baseline_scan';
	const LOCK_KEY           = 'pivofim_scan_lock';

	const LAST_SCAN_STARTED_OPTION = 'pivofim_last_scan_started_at';

	/** Seconds after the last "Scan now" batch before the automatic chain takes over (longer than the scan heartbeat of the browser loop). */
	const AUTOMATIC_RESUME_DELAY = 100;

	/** Value this request wrote into the scan lock ('' = this request holds no lock). */
	private static $lock_token = '';

	private static $shutdown_registered = false;

	/**
	 * Called from Pivofim_Plugin::run() on 'plugins_loaded'. Must run on every
	 * request (not just activation) so the custom interval names in
	 * Pivofim_Activator::register_cron_schedules() resolve when wp-cron.php
	 * itself executes the event, not only when it was first scheduled.
	 */
	public static function register() {
		add_filter( 'cron_schedules', array( 'Pivofim_Activator', 'register_cron_schedules' ) );

		add_action( self::SCAN_HOOK, array( __CLASS__, 'run_scan' ) );
		add_action( self::SCAN_CONTINUE_HOOK, array( __CLASS__, 'run_scan_continuation' ) );
		add_action( self::BASELINE_HOOK, array( __CLASS__, 'run_initial_baseline_scan' ) );

		add_action( 'update_option_pivofim_settings', array( __CLASS__, 'maybe_reschedule' ), 10, 2 );

		self::maybe_self_heal_schedule();
	}

	/**
	 * Runs on every request. WP-Cron keeps re-using whatever interval an
	 * event was originally scheduled with until something explicitly
	 * reschedules it -- so after the scan-interval choice changes (or the
	 * stored interval no longer matches the scheduled event for any other
	 * reason, for instance the plugin was deactivated and its files replaced),
	 * the event would otherwise keep running at the old interval forever, since
	 * nothing else touches pivofim_settings to trigger maybe_reschedule().
	 */
	private static function maybe_self_heal_schedule() {
		$scheduled = wp_get_scheduled_event( self::SCAN_HOOK );

		if ( ! $scheduled ) {
			return;
		}

		if ( $scheduled->schedule !== Pivofim_Activator::get_scan_interval_key() ) {
			self::reschedule();
			return;
		}

		// A schedule with a fixed time of day: the interval math keeps every
		// future occurrence at a constant number of seconds after the first
		// one, so the local time of day drifts by an hour across a
		// daylight-saving change. Re-anchor when that happens.
		$fixed_start = Pivofim_Scan_Schedule::get_fixed_start_time();

		if ( '' !== $fixed_start && $fixed_start !== wp_date( 'H:i', $scheduled->timestamp ) ) {
			self::reschedule();
		}
	}

	/**
	 * Where a freshly (re)scheduled recurring event should start counting
	 * from.
	 */
	public static function get_scan_schedule_start_time() {
		return Pivofim_Scan_Schedule::get_start_time();
	}

	/**
	 * A scan cycle is "in progress" from the moment its first batch has run
	 * until its last one finishes: scan_offset holds the file it will resume
	 * from, and is cleared when the pass completes.
	 */
	private static function is_cycle_in_progress() {
		return (int) get_option( 'pivofim_scan_offset', 0 ) > 0;
	}

	/**
	 * A cycle in progress that something is still carrying forward: the next
	 * step is already scheduled, or a batch ran moments ago (the heartbeat --
	 * which also covers a "Scan now" loop running in a browser tab). A cycle
	 * that is in progress but has neither was abandoned and may be resumed.
	 */
	private static function is_cycle_active() {
		return self::is_cycle_in_progress()
			&& ( (bool) wp_next_scheduled( self::SCAN_CONTINUE_HOOK ) || Pivofim_Scanner::is_scan_in_progress() );
	}

	/**
	 * The recurring scan event. Starts a new scan cycle, unless one is already
	 * under way: then it does nothing while that cycle is being carried
	 * forward, and resumes it (instead of starting another) if it was
	 * abandoned. So two cycles can never run side by side, whatever the
	 * interval.
	 */
	public static function run_scan() {
		if ( ! get_option( 'pivofim_baseline_ready' ) ) {
			return;
		}

		if ( self::is_cycle_active() ) {
			return;
		}

		self::run_scan_step();
	}

	/**
	 * One step of a scan that did not finish in a single batch, run as a
	 * single event scheduled by the previous step (the same way the baseline
	 * build chains its batches). Only ever continues a cycle that is in
	 * progress -- a step that fires after "Scan now" already finished the
	 * cycle finds nothing to do and never starts a new one.
	 */
	public static function run_scan_continuation() {
		if ( ! get_option( 'pivofim_baseline_ready' ) || ! self::is_cycle_in_progress() ) {
			return;
		}

		self::run_scan_step();
	}

	/**
	 * Runs one batch under the scan mutex (the same transient "Scan now" and
	 * the baseline build use), then, while the cycle is still not finished,
	 * schedules the next step. The last batch of a cycle clears any pending
	 * step itself (see Pivofim_Scanner::run_scan_batch()).
	 */
	private static function run_scan_step() {
		if ( get_transient( self::LOCK_KEY ) ) {
			// Another batch is running right now (a manual "Scan now" or the
			// previous step still finishing): check back shortly, but only for
			// a cycle that is actually under way.
			if ( self::is_cycle_in_progress() ) {
				self::schedule_continuation( 30 );
			}

			return;
		}

		self::acquire_lock();

		try {
			$result = class_exists( 'Pivofim_Scanner' ) ? Pivofim_Scanner::run_scan_batch() : array( 'complete' => true );
		} finally {
			self::release_lock();
		}

		if ( empty( $result['complete'] ) ) {
			self::schedule_continuation( 10 );
		}
	}

	/**
	 * At most one pending step at any time.
	 */
	private static function schedule_continuation( $delay_seconds ) {
		if ( ! wp_next_scheduled( self::SCAN_CONTINUE_HOOK ) ) {
			wp_schedule_single_event( time() + $delay_seconds, self::SCAN_CONTINUE_HOOK );
		}
	}

	/**
	 * Called after every batch that "Scan now" runs while the cycle is not finished: the one pending
	 * step is (re)placed AUTOMATIC_RESUME_DELAY seconds ahead. While the browser keeps driving the scan,
	 * each batch moves it forward again, so it never fires next to the browser's own loop; if the page
	 * is closed, it fires once and the automatic chain carries the cycle to its end. Still at most
	 * one pending step.
	 */
	public static function hand_over_to_cron() {
		wp_clear_scheduled_hook( self::SCAN_CONTINUE_HOOK );
		wp_schedule_single_event( time() + self::AUTOMATIC_RESUME_DELAY, self::SCAN_CONTINUE_HOOK );
	}

	/**
	 * Takes the scan mutex for this request. The value is a token that belongs to this request only,
	 * and a shutdown function lets go of the lock if the request ends before it did (a fatal error,
	 * the PHP time limit), so a dead batch does not block the next one for the full five minutes.
	 */
	public static function acquire_lock() {
		self::$lock_token = bin2hex( random_bytes( 8 ) );

		set_transient( self::LOCK_KEY, self::$lock_token, 5 * MINUTE_IN_SECONDS );

		if ( ! self::$shutdown_registered ) {
			self::$shutdown_registered = true;
			register_shutdown_function( array( __CLASS__, 'release_lock' ) );
		}
	}

	/**
	 * Lets go of the lock, but only when this request still owns it: a lock that has expired and
	 * been taken by another request in the meantime is never touched.
	 */
	public static function release_lock() {
		if ( '' === self::$lock_token ) {
			return;
		}

		// Without a persistent object cache, get_transient() would answer from this request's own
		// copy of the option and never see a lock another request has written since, so the stored
		// copy is dropped first.
		if ( ! wp_using_ext_object_cache() ) {
			wp_cache_delete( '_transient_' . self::LOCK_KEY, 'options' );
			wp_cache_delete( '_transient_timeout_' . self::LOCK_KEY, 'options' );
		}

		if ( get_transient( self::LOCK_KEY ) === self::$lock_token ) {
			delete_transient( self::LOCK_KEY );
		}

		self::$lock_token = '';
	}

	/**
	 * Builds the baseline in chunks so activation on a large site doesn't
	 * time out. Each run processes one batch; if the pass isn't finished it
	 * re-schedules itself as a single event, otherwise it flips
	 * pivofim_baseline_ready so the recurring scan can start diffing.
	 */
	public static function run_initial_baseline_scan() {
		if ( get_option( 'pivofim_baseline_ready' ) ) {
			return;
		}

		if ( get_transient( self::LOCK_KEY ) ) {
			wp_schedule_single_event( time() + 30, self::BASELINE_HOOK );
			return;
		}

		self::acquire_lock();

		try {
			$result = class_exists( 'Pivofim_Scanner' ) ? Pivofim_Scanner::run_baseline_batch() : array( 'complete' => true );
		} finally {
			self::release_lock();
		}

		if ( $result['complete'] ) {
			update_option( 'pivofim_baseline_ready', true );
			return;
		}

		wp_schedule_single_event( time() + 10, self::BASELINE_HOOK );
	}

	public static function maybe_reschedule( $old_value, $new_value ) {
		$old_interval = isset( $old_value['scan_interval'] ) ? $old_value['scan_interval'] : '';
		$new_interval = isset( $new_value['scan_interval'] ) ? $new_value['scan_interval'] : '';

		if ( $old_interval === $new_interval ) {
			return;
		}

		self::reschedule();
	}

	public static function reschedule() {
		wp_clear_scheduled_hook( self::SCAN_HOOK );
		wp_schedule_event( self::get_scan_schedule_start_time(), Pivofim_Activator::get_scan_interval_key(), self::SCAN_HOOK );
	}
}
