<?php
/**
 * Time-based notice scheduling (date windows, yearly recur, days since install).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluate notice visibility windows in the site timezone.
 */
class WPEXT_Dealpulse_Notice_Schedule {

	const ACTIVATED_OPTION = 'wpext_dealpulse_first_activated_at';

	/**
	 * Store first activation timestamp once.
	 *
	 * @return void
	 */
	public static function touch_activation_time() {
		if ( ! get_option( self::ACTIVATED_OPTION ) ) {
			update_option( self::ACTIVATED_OPTION, time(), false );
		}
	}

	/**
	 * Whole days since the plugin was first activated.
	 *
	 * @return int
	 */
	public static function get_days_since_install() {
		$activated = (int) get_option( self::ACTIVATED_OPTION, 0 );
		if ( $activated <= 0 ) {
			return 0;
		}

		return (int) floor( ( time() - $activated ) / DAY_IN_SECONDS );
	}

	/**
	 * Whether a schedule definition is currently active.
	 *
	 * Schedule keys:
	 * - start (string): absolute start, site timezone, e.g. 2026-11-24 00:00:00
	 * - end (string): absolute end datetime
	 * - recur (string): yearly|monthly — repeat using month/day or day_of_month
	 * - month (int): 1–12 for yearly recur
	 * - day_start (int): first day (yearly or monthly window)
	 * - day_end (int): last day of window (yearly or monthly)
	 * - min_days_since_install (int): show only after N days since first activation
	 * - max_days_since_install (int): hide after N days since first activation
	 *
	 * @param array<string, mixed>|null $schedule Schedule definition.
	 * @return bool
	 */
	public static function is_active( $schedule ) {
		if ( empty( $schedule ) || ! is_array( $schedule ) ) {
			return true;
		}

		if ( isset( $schedule['min_days_since_install'] ) ) {
			$min = max( 0, (int) $schedule['min_days_since_install'] );
			if ( self::get_days_since_install() < $min ) {
				return false;
			}
		}

		if ( isset( $schedule['max_days_since_install'] ) ) {
			$max = max( 0, (int) $schedule['max_days_since_install'] );
			if ( self::get_days_since_install() > $max ) {
				return false;
			}
		}

		if ( ! empty( $schedule['recur'] ) && 'yearly' === $schedule['recur'] ) {
			return self::yearly_active( $schedule );
		}

		if ( ! empty( $schedule['recur'] ) && 'monthly' === $schedule['recur'] ) {
			return self::monthly_active( $schedule );
		}

		if ( ! empty( $schedule['start'] ) || ! empty( $schedule['end'] ) ) {
			return self::absolute_window_active( $schedule );
		}

		return true;
	}

	/**
	 * Summary.
	 *
	 * @param array<string, mixed> $schedule Schedule with month/day_start/day_end.
	 * @return bool
	 */
	private static function yearly_active( $schedule ) {
		$month     = (int) ( $schedule['month'] ?? 0 );
		$day_start = max( 1, (int) ( $schedule['day_start'] ?? 1 ) );
		$day_end   = max( $day_start, (int) ( $schedule['day_end'] ?? $day_start ) );

		if ( $month < 1 || $month > 12 ) {
			return false;
		}

		$tz   = wp_timezone();
		$now  = new DateTime( 'now', $tz );
		$year = (int) $now->format( 'Y' );

		$start = DateTime::createFromFormat( 'Y-n-j H:i:s', "$year-$month-$day_start 00:00:00", $tz );
		$end   = DateTime::createFromFormat( 'Y-n-j H:i:s', "$year-$month-$day_end 23:59:59", $tz );

		if ( ! $start || ! $end ) {
			return false;
		}

		return $now >= $start && $now <= $end;
	}

	/**
	 * Summary.
	 *
	 * @param array<string, mixed> $schedule Schedule with day_start/day_end.
	 * @return bool
	 */
	private static function monthly_active( $schedule ) {
		$day_start = max( 1, (int) ( $schedule['day_start'] ?? 1 ) );
		$day_end   = max( $day_start, (int) ( $schedule['day_end'] ?? $day_start ) );

		$tz  = wp_timezone();
		$now = new DateTime( 'now', $tz );
		$day = (int) $now->format( 'j' );

		return $day >= $day_start && $day <= $day_end;
	}

	/**
	 * Summary.
	 *
	 * @param array<string, mixed> $schedule Schedule with start/end strings.
	 * @return bool
	 */
	private static function absolute_window_active( $schedule ) {
		$tz  = wp_timezone();
		$now = new DateTime( 'now', $tz );

		if ( ! empty( $schedule['start'] ) ) {
			$start = date_create( (string) $schedule['start'], $tz );
			if ( $start instanceof DateTime && $now < $start ) {
				return false;
			}
		}

		if ( ! empty( $schedule['end'] ) ) {
			$end = date_create( (string) $schedule['end'], $tz );
			if ( $end instanceof DateTime && $now > $end ) {
				return false;
			}
		}

		return true;
	}
}
