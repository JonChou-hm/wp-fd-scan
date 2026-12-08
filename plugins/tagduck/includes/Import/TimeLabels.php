<?php
/**
 * Date and time labels in the site's timezone and formats.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Timestamps are stored as UTC Unix time. `wp_date()` converts them to the site timezone (Settings > General)
 * and the site's date and time formats, like the Media Library does. The browser's locale is never used.
 */
final class TimeLabels {

	/**
	 * Date part, e.g. "22 October 2026".
	 *
	 * @param int $timestamp Unix time (UTC).
	 * @return string
	 */
	public static function date( int $timestamp ): string {
		$format = get_option( 'date_format' );
		$out    = wp_date( is_string( $format ) && '' !== $format ? $format : 'F j, Y', $timestamp );

		return is_string( $out ) ? $out : '';
	}

	/**
	 * Time part, e.g. "14:32".
	 *
	 * @param int $timestamp Unix time (UTC).
	 * @return string
	 */
	public static function time( int $timestamp ): string {
		$format = get_option( 'time_format' );
		$out    = wp_date( is_string( $format ) && '' !== $format ? $format : 'g:i a', $timestamp );

		return is_string( $out ) ? $out : '';
	}

	/**
	 * Date and time together.
	 *
	 * @param int $timestamp Unix time (UTC).
	 * @return string
	 */
	public static function label( int $timestamp ): string {
		/* translators: 1: date in the site's date format, 2: time in the site's time format. */
		return sprintf( __( '%1$s, %2$s', 'tagduck' ), self::date( $timestamp ), self::time( $timestamp ) );
	}
}
