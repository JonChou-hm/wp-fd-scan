<?php
/**
 * WP-Cron integration: recurring scans, chained batches, health checks.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Cron;

use Linkastra\BrokenLinkScanner\Database\JobRepository;
use Linkastra\BrokenLinkScanner\Database\UrlRepository;
use Linkastra\BrokenLinkScanner\Jobs\BatchRunner;
use Linkastra\BrokenLinkScanner\Jobs\JobManager;
use Linkastra\BrokenLinkScanner\Jobs\Lease;
use Linkastra\BrokenLinkScanner\Keys;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Background scheduling (ADR-011).
 *
 * - linkastra_bls_scheduled_scan: recurring (daily / weekly / monthly at the
 *   preferred hour, site time zone). Starts a scan unless one is active —
 *   a scan paused by an admin stays paused.
 * - linkastra_bls_run_batch: single event that runs one tick and, while work
 *   remains, schedules the next one. When nothing is running it is scheduled
 *   for the next time a link becomes due (e.g. a 1-hour confirmation recheck).
 *
 * WP-Cron only runs when the site gets visits. health() detects when it is
 * not running (disabled, overdue events, stalled scans) so the admin screen
 * can say so and show how to set up a real cron job or use WP-CLI.
 */
final class Scheduler {

	/** Recurrence name for the custom monthly schedule. */
	const MONTHLY = 'linkastra_bls_monthly';

	/** Option with a summary of the last tick (not autoloaded). */
	const OPTION_LAST_TICK = 'linkastra_bls_last_tick';

	/** Seconds before retrying when another worker holds the lock. */
	const LOCKED_RETRY = 60;

	/** Longest wait before the next idle check (keeps confirmations timely). */
	const MAX_IDLE_WAIT = 21600;

	/** A running scan with no tick for this long is reported as stalled. */
	const STALL_AFTER = 3600;

	/**
	 * Register hooks (called from Plugin::boot()).
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Monthly interval is intentional.
		add_action( Keys::CRON_SCHEDULED_SCAN, array( __CLASS__, 'on_scheduled_scan' ) );
		add_action( Keys::CRON_RUN_BATCH, array( __CLASS__, 'run_batch_event' ) );
		add_action( 'update_option_' . Keys::OPTION_SETTINGS, array( __CLASS__, 'on_settings_saved' ), 10, 0 );
		add_action( 'add_option_' . Keys::OPTION_SETTINGS, array( __CLASS__, 'on_settings_saved' ), 10, 0 );
		add_action( 'linkastra_bls_job_started', array( __CLASS__, 'kick' ) );
	}

	/**
	 * WP-Cron callback for the batch event (actions return nothing).
	 *
	 * @return void
	 */
	public static function run_batch_event() {
		self::on_run_batch();
	}

	/**
	 * Add the monthly recurrence (core has hourly, twicedaily, daily, weekly).
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function add_schedules( $schedules ) {
		$schedules[ self::MONTHLY ] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Once a month (Linkastra)', 'linkastra-broken-link-scanner' ),
		);

		return $schedules;
	}

	/**
	 * Make sure the recurring scan event matches the settings (idempotent).
	 *
	 * @return void
	 */
	public static function ensure() {
		$recurrence = self::recurrence( (string) Settings::get( 'scan_frequency' ) );

		if ( null === $recurrence ) {
			wp_clear_scheduled_hook( Keys::CRON_SCHEDULED_SCAN );
			return;
		}

		$event = wp_get_scheduled_event( Keys::CRON_SCHEDULED_SCAN );

		// Already scheduled as configured: keep it (rescheduling would shift the next run).
		if ( $event && $event->schedule === $recurrence && (int) wp_date( 'G', $event->timestamp ) === (int) Settings::get( 'scan_hour' ) ) {
			return;
		}

		wp_clear_scheduled_hook( Keys::CRON_SCHEDULED_SCAN );
		wp_schedule_event( self::next_run( (int) Settings::get( 'scan_hour' ), time(), wp_timezone() ), $recurrence, Keys::CRON_SCHEDULED_SCAN );
	}

	/**
	 * WP-Cron recurrence for a frequency setting.
	 *
	 * @param string $frequency off|daily|weekly|monthly.
	 * @return string|null Null for "off".
	 */
	public static function recurrence( $frequency ) {
		$map = array(
			'daily'   => 'daily',
			'weekly'  => 'weekly',
			'monthly' => self::MONTHLY,
		);

		return isset( $map[ $frequency ] ) ? $map[ $frequency ] : null;
	}

	/**
	 * Next timestamp at the given hour (site time zone), strictly in the future.
	 *
	 * @param int           $hour 0–23.
	 * @param int           $now  Unix time.
	 * @param \DateTimeZone $tz   Site time zone.
	 * @return int
	 */
	public static function next_run( $hour, $now, \DateTimeZone $tz ) {
		$hour = max( 0, min( 23, (int) $hour ) );
		$date = ( new \DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz )->setTime( $hour, 0, 0 );

		if ( $date->getTimestamp() <= $now ) {
			$date = $date->modify( '+1 day' )->setTime( $hour, 0, 0 );
		}

		return $date->getTimestamp();
	}

	/**
	 * Settings saved (added or updated): reschedule the recurring scan.
	 *
	 * @return void
	 */
	public static function on_settings_saved() {
		self::ensure();
	}

	/**
	 * Recurring event: start a scan (unless one is active), then run a first batch.
	 *
	 * @return void
	 */
	public static function on_scheduled_scan() {
		$manager = new JobManager();
		$active  = $manager->active();

		if ( ! $active ) {
			$manager->start( 'cron' );
		}

		self::on_run_batch();
	}

	/**
	 * Batch event: run one tick and schedule the next one.
	 *
	 * Also used by WP-CLI, so cron, CLI and the admin screen share one code path.
	 *
	 * @param BatchRunner|mixed $runner Runner (CLI/tests); anything else (WP passes '') = default.
	 * @param array             $limits Tick limits (CLI): posts, urls, seconds, per_host.
	 * @return array Tick result.
	 */
	public static function on_run_batch( $runner = null, $limits = array() ) {
		$runner = $runner instanceof BatchRunner ? $runner : new BatchRunner();
		$result = $runner->tick( is_array( $limits ) ? $limits : array() );

		update_option(
			self::OPTION_LAST_TICK,
			array(
				'time'   => time(),
				'status' => $result['status'],
				'posts'  => $result['posts'],
				'urls'   => $result['urls'],
				'job_id' => $result['job_id'],
			),
			false
		);

		self::schedule_next( $result );

		return $result;
	}

	/**
	 * Schedule the next batch event based on a tick result.
	 *
	 * @param array $result Tick result.
	 * @return void
	 */
	public static function schedule_next( array $result ) {
		if ( 'locked' === $result['status'] ) {
			self::schedule_tick( time() + self::LOCKED_RETRY );
			return;
		}

		// More work: due now, so it runs on the next cron spawn.
		if ( 'running' === $result['status'] || ! empty( $result['more'] ) ) {
			self::schedule_tick( time() );
			return;
		}

		// Idle, paused, completed or cancelled: wake up when the next link is due.
		$next = self::next_due_time();

		if ( null !== $next ) {
			self::schedule_tick( min( max( $next, time() + 60 ), time() + self::MAX_IDLE_WAIT ) );
		}
	}

	/**
	 * Ask WP-Cron to run a batch soon (e.g. right after a scan was started).
	 *
	 * @return void
	 */
	public static function kick() {
		self::schedule_tick( time() );

		if ( function_exists( 'spawn_cron' ) && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			spawn_cron();
		}
	}

	/**
	 * Schedule the batch event at $timestamp unless one is already due earlier.
	 *
	 * @param int $timestamp Unix time.
	 * @return void
	 */
	private static function schedule_tick( $timestamp ) {
		$existing = wp_next_scheduled( Keys::CRON_RUN_BATCH );

		if ( false !== $existing && $existing <= $timestamp ) {
			return;
		}

		if ( false !== $existing ) {
			wp_unschedule_event( $existing, Keys::CRON_RUN_BATCH );
		}

		wp_schedule_single_event( (int) $timestamp, Keys::CRON_RUN_BATCH );
	}

	/**
	 * When the earliest linked URL becomes due (Unix time), or null if none.
	 *
	 * @return int|null
	 */
	public static function next_due_time() {
		global $wpdb;
		$urls  = esc_sql( $wpdb->prefix . 'linkastra_bls_urls' );
		$links = esc_sql( $wpdb->prefix . 'linkastra_bls_links' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables; next_check_at index.
		$next = $wpdb->get_var( "SELECT u.next_check_at FROM `{$urls}` u WHERE u.next_check_at IS NOT NULL AND u.ignored = 0 AND EXISTS (SELECT 1 FROM `{$links}` l WHERE l.url_id = u.id) ORDER BY u.next_check_at ASC LIMIT 1" );

		return null === $next ? null : (int) strtotime( $next . ' UTC' );
	}

	/**
	 * Background processing health, for the admin screen.
	 *
	 * @param array $env Overrides (tests): disable_wp_cron (bool), now (int).
	 * @return array{ok:bool, issues:array<int, array{code:string, message:string}>, next_scan:int|null, next_batch:int|null, last_tick:array|null}
	 */
	public static function health( array $env = array() ) {
		$now      = isset( $env['now'] ) ? (int) $env['now'] : time();
		$disabled = array_key_exists( 'disable_wp_cron', $env ) ? (bool) $env['disable_wp_cron'] : ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
		$issues   = array();
		$last     = get_option( self::OPTION_LAST_TICK, null );
		$last     = is_array( $last ) ? $last : null;
		$next_run = wp_next_scheduled( Keys::CRON_RUN_BATCH );
		$active   = ( new JobManager() )->active();

		if ( $disabled ) {
			$issues[] = array(
				'code'    => 'wp_cron_disabled',
				'message' => __( 'WP-Cron is disabled on this site (DISABLE_WP_CRON). Scans only progress if a real cron job runs WordPress\' scheduled tasks, or while this screen is open.', 'linkastra-broken-link-scanner' ),
			);
		}

		if ( false !== $next_run && $next_run < $now - self::STALL_AFTER ) {
			$issues[] = array(
				'code'    => 'cron_overdue',
				'message' => __( 'Background tasks are more than an hour overdue. WP-Cron runs only when someone visits the site, and some hosts block it. Set up a real cron job (see below) for reliable scanning.', 'linkastra-broken-link-scanner' ),
			);
		}

		if ( $active && JobRepository::STATUS_RUNNING === $active->status && ( null === $last || (int) $last['time'] < $now - self::STALL_AFTER ) && ! ( new Lease() )->is_held() ) {
			$issues[] = array(
				'code'    => 'scan_stalled',
				'message' => __( 'A scan is running but has made no progress for over an hour. It will continue when WP-Cron next runs; a real cron job or WP-CLI avoids the wait.', 'linkastra-broken-link-scanner' ),
			);
		}

		$curl_ready = array_key_exists( 'curl_ready', $env ) ? (bool) $env['curl_ready'] : \Linkastra\BrokenLinkScanner\Http\LinkChecker::curl_ready();

		if ( ! $curl_ready ) {
			$issues[] = array(
				'code'    => 'curl_missing',
				'message' => __( 'Links to other websites cannot be checked: this server\'s PHP has no cURL extension, which Linkastra needs to check them safely. Ask your host to enable PHP cURL. Links to your own site are still checked.', 'linkastra-broken-link-scanner' ),
			);
		}

		$own_unreachable = array_key_exists( 'own_site_unreachable', $env ) ? (int) $env['own_site_unreachable'] : ( new UrlRepository() )->count_own_site_unreachable();

		if ( $own_unreachable > 0 ) {
			$issues[] = array(
				'code'    => 'own_site_unreachable',
				'message' => sprintf(
					/* translators: %d: number of links. */
					_n( '%d link to your own site could not be checked: this server cannot connect to its own address (a "loopback request"). Ask your host to allow loopback requests; Tools → Site Health shows the same problem.', '%d links to your own site could not be checked: this server cannot connect to its own address (a "loopback request"). Ask your host to allow loopback requests; Tools → Site Health shows the same problem.', $own_unreachable, 'linkastra-broken-link-scanner' ),
					$own_unreachable
				),
			);
		}

		$next_scan = wp_next_scheduled( Keys::CRON_SCHEDULED_SCAN );

		return array(
			'ok'         => array() === $issues,
			'issues'     => $issues,
			'next_scan'  => false === $next_scan ? null : (int) $next_scan,
			'next_batch' => false === $next_run ? null : (int) $next_run,
			'last_tick'  => $last,
		);
	}
}
