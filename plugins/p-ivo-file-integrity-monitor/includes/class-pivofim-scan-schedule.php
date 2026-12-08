<?php
defined( 'ABSPATH' ) || exit;

/**
 * Scan schedule: which WP-Cron intervals the automatic scan may use, when it
 * starts, and how the Settings page labels them. The scan can run every 15
 * minutes, every 30 minutes, hourly, twice daily or once a day; the default
 * is once a day at a fixed time of day (site time).
 */
class Pivofim_Scan_Schedule {

	/**
	 * Time of day (site time, 24h) the daily automatic scan runs. Early
	 * morning, when sites are typically quiet.
	 */
	const START_TIME = '03:00';

	public static function get_allowed_intervals() {
		return array( 'pivofim_15min', 'pivofim_30min', 'hourly', 'twicedaily', 'daily' );
	}

	public static function get_default_interval() {
		return 'daily';
	}

	public static function get_interval_label( $key ) {
		$labels = array(
			'pivofim_15min' => __( 'Every 15 minutes', 'p-ivo-file-integrity-monitor' ),
			'pivofim_30min' => __( 'Every 30 minutes', 'p-ivo-file-integrity-monitor' ),
			'hourly'        => __( 'Every hour', 'p-ivo-file-integrity-monitor' ),
			'twicedaily'    => __( 'Twice daily', 'p-ivo-file-integrity-monitor' ),
			'daily'         => __( 'Once daily', 'p-ivo-file-integrity-monitor' ),
		);

		return isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
	}

	/**
	 * Adds the 15 and 30 minute schedules; hourly, twicedaily and daily are
	 * WP-Cron's own.
	 */
	public static function register_custom_schedules( array $schedules ) {
		$schedules['pivofim_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 Minutes (P-ivo File Integrity Monitor)', 'p-ivo-file-integrity-monitor' ),
		);

		$schedules['pivofim_30min'] = array(
			'interval' => 30 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 30 Minutes (P-ivo File Integrity Monitor)', 'p-ivo-file-integrity-monitor' ),
		);

		return $schedules;
	}

	/**
	 * Time of day (site time, "H:i") the recurring event must stay anchored
	 * to, or '' when there is none. Only the daily interval has one: a plain
	 * 86400-second WP-Cron interval drifts by an hour across a daylight-saving
	 * change, so Pivofim_Cron re-anchors the event whenever its local time of
	 * day stops matching. The other intervals have no meaningful time of day.
	 */
	public static function get_fixed_start_time() {
		return self::is_daily() ? self::START_TIME : '';
	}

	/**
	 * Where a freshly (re)scheduled recurring event starts counting from: the
	 * next START_TIME in the site's timezone (today's if it hasn't passed yet,
	 * otherwise tomorrow's) for the daily interval, right now for the others.
	 */
	public static function get_start_time() {
		if ( ! self::is_daily() ) {
			return time();
		}

		$now   = new DateTimeImmutable( 'now', wp_timezone() );
		list( $hour, $minute ) = array_map( 'intval', explode( ':', self::START_TIME ) );
		$start = $now->setTime( $hour, $minute, 0 );

		if ( $start <= $now ) {
			$start = $start->modify( '+1 day' );
		}

		return $start->getTimestamp();
	}

	private static function is_daily() {
		return 'daily' === Pivofim_Activator::get_scan_interval_key();
	}
}
