<?php
/**
 * Strict positive-ID parsing.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Positive integer IDs only.
 *
 * WordPress's absint() turns -3 into 3, so a request for "-3" would act on row 3.
 * These helpers reject anything that is not a plain positive integer instead.
 */
final class Ids {

	/**
	 * One ID, or 0 if the value is not a positive integer.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function one( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}

		if ( is_string( $value ) && 1 === preg_match( '/\A[0-9]{1,19}\z/', trim( $value ) ) ) {
			$id = (int) trim( $value );
			return $id > 0 ? $id : 0;
		}

		return 0;
	}

	/**
	 * Unique positive IDs from a list (invalid entries dropped), in order.
	 *
	 * @param mixed $values List.
	 * @param int   $max    Maximum number of IDs kept.
	 * @return int[]
	 */
	public static function many( $values, $max = 5000 ) {
		$ids = array();

		foreach ( (array) $values as $value ) {
			$id = self::one( $value );
			if ( $id ) {
				$ids[ $id ] = $id;
			}
			if ( count( $ids ) >= $max ) {
				break;
			}
		}

		return array_values( $ids );
	}
}
