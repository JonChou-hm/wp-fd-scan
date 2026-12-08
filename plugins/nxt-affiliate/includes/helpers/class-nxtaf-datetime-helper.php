<?php
/**
 * Datetime helper utilities.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Datetime_Helper
 */
class NXTAF_Datetime_Helper {


	/**
	 * Get the current UTC datetime in MySQL format.
	 *
	 * @return string
	 */
	public static function get_current_utc_mysql() {
		return current_time( 'mysql', true );
	}

	/**
	 * Convert a site-local date to a UTC datetime boundary.
	 *
	 * @param  string $date     Y-m-d date string.
	 * @param  string $boundary Boundary type. Accepts start or end.
	 * @return string
	 */
	public static function local_date_to_utc_boundary( $date, $boundary = 'start' ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}

		$time     = 'end' === $boundary ? '23:59:59' : '00:00:00';
		$timezone = wp_timezone();
		$date_obj = date_create_immutable_from_format( 'Y-m-d H:i:s', $date . ' ' . $time, $timezone );

		if ( false === $date_obj ) {
			return '';
		}

		return $date_obj->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Format a stored UTC MySQL datetime for the site timezone.
	 *
	 * @param  string $datetime UTC datetime string.
	 * @param  string $format   Optional display format.
	 * @return string
	 */
	public static function format_utc_datetime_for_site( $datetime, $format = '' ) {
		$timestamp = self::get_utc_timestamp( $datetime );

		if ( false === $timestamp ) {
			return (string) $datetime;
		}

		if ( '' === $format ) {
			$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		}

		return wp_date( $format, $timestamp, wp_timezone() );
	}

	/**
	 * Convert a stored UTC MySQL datetime to a Unix timestamp.
	 *
	 * @param  string $datetime UTC datetime string.
	 * @return int|false
	 */
	protected static function get_utc_timestamp( $datetime ) {
		if ( ! is_string( $datetime ) || '' === $datetime ) {
			return false;
		}

		$date_obj = date_create_immutable_from_format( 'Y-m-d H:i:s', $datetime, new DateTimeZone( 'UTC' ) );

		if ( false === $date_obj ) {
			return false;
		}

		return $date_obj->getTimestamp();
	}
}
