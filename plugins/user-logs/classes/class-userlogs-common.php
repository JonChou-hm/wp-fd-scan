<?php
/**
 * Common class
 *
 * @package USERLOGS
 */

// Prohibit direct script loading.
defined( 'ABSPATH' ) || die( 'No direct script access allowed!' );

/**
 * Class Userlogs_Common
 *
 * @package USERLOGS
 */
class Userlogs_Common {

	/**
	 * Return %d,%d,.. format for an array.
	 *
	 * @param array $array array list of ids.
	 * @return string
	 */
	public static function get_format( $array ) {
		if ( empty( $array ) || ! is_array( $array ) ) {
			return '';
		}

		$array          = array_filter( array_map( 'intval', $array ) );
		$total_elements = count( $array );
		$placeholders   = array_fill( 0, $total_elements, '%d' );
		$format         = implode( ', ', $placeholders );

		return $format;
	}

	/** Format a stored UTC datetime in the site's configured timezone. */
	public static function format_date( $datetime, $format = 'd M y, h:i a' ) {
		$timestamp = strtotime( $datetime . ' UTC' );
		return $timestamp ? wp_date( $format, $timestamp ) : '';
	}

	/** Normalize an admin-entered date to the site's local calendar date. */
	public static function normalize_local_date( $date ) {
		$date = trim( (string) $date );
		if ( '' === $date ) {
			return '';
		}
		$date_object = date_create( $date, wp_timezone() );
		return $date_object ? $date_object->format( 'Y-m-d' ) : '';
	}
}
