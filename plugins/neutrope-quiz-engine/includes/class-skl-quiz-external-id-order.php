<?php
/**
 * External-ID ordering for unshuffled question selections.
 *
 * Questions are ordered by their `ql_external_id` when shuffling is off.
 * A plain string comparison puts `item-10` before `item-2`, because `1` sorts
 * before `2` character by character. Authors who number questions without
 * zero padding therefore see an order they did not intend, and canonical
 * positions — which group minimums can be keyed to — follow the same order.
 *
 * This comparator reads digits as numbers, but only where that is the whole
 * difference between two IDs: when the two IDs are identical apart from their
 * digit runs, the runs are compared as numbers. In every other case the
 * previous case-insensitive string comparison is used unchanged, so IDs that
 * differ in their text — `wh-b1-01` and `wh4-committee-01`, say — keep the
 * order they have today. A general natural sort would reorder those too,
 * because it compares `wh-b` against `wh` instead of `-` against `4`.
 *
 * @package Neutrope\QuizEngine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compares external IDs, reading digits as numbers where that is the only
 * difference between them.
 */
class ExternalIdOrder {

	/**
	 * Compares two external IDs.
	 *
	 * @param string $left  First external ID.
	 * @param string $right Second external ID.
	 * @return int Negative, zero or positive, like strcmp().
	 */
	public static function compare( $left, $right ) {
		$left  = (string) $left;
		$right = (string) $right;

		if ( $left === $right ) {
			return 0;
		}

		$numeric = self::compare_digit_runs( $left, $right );
		if ( null !== $numeric ) {
			return $numeric;
		}

		// Unchanged from the comparison this method replaced.
		$text = strcasecmp( $left, $right );

		return ( 0 === $text ) ? 0 : ( ( $text < 0 ) ? -1 : 1 );
	}

	/**
	 * Compares two IDs that are identical apart from their digit runs.
	 *
	 * @param string $left  First external ID.
	 * @param string $right Second external ID.
	 * @return int|null Ordering, or null when the IDs differ in their text and
	 *                  the caller should fall back to a string comparison.
	 */
	private static function compare_digit_runs( $left, $right ) {
		$left_parts  = self::split( $left );
		$right_parts = self::split( $right );

		if ( count( $left_parts ) !== count( $right_parts ) ) {
			return null;
		}

		$order = 0;
		foreach ( $left_parts as $i => $a ) {
			$b           = $right_parts[ $i ];
			$a_is_number = ( '' !== $a && ctype_digit( $a ) );
			$b_is_number = ( '' !== $b && ctype_digit( $b ) );

			if ( $a_is_number !== $b_is_number ) {
				return null;
			}

			if ( ! $a_is_number ) {
				if ( 0 !== strcasecmp( $a, $b ) ) {
					return null;
				}
				continue;
			}

			if ( 0 !== $order ) {
				continue;
			}

			$order = self::compare_numbers( $a, $b );
		}

		if ( 0 === $order ) {
			// Every number is equal, so the IDs differ only in padding or
			// case. Keep the previous comparison so the result is stable.
			return null;
		}

		return $order;
	}

	/**
	 * Compares two runs of digits by value, without converting to int.
	 *
	 * @param string $left  Digits.
	 * @param string $right Digits.
	 * @return int Negative, zero or positive.
	 */
	private static function compare_numbers( $left, $right ) {
		$left  = ltrim( $left, '0' );
		$right = ltrim( $right, '0' );

		if ( strlen( $left ) !== strlen( $right ) ) {
			return ( strlen( $left ) < strlen( $right ) ) ? -1 : 1;
		}

		$digits = strcmp( $left, $right );

		return ( 0 === $digits ) ? 0 : ( ( $digits < 0 ) ? -1 : 1 );
	}

	/**
	 * Splits an external ID into alternating text and digit runs.
	 *
	 * @param string $value External ID.
	 * @return string[] Runs, in order.
	 */
	private static function split( $value ) {
		if ( '' === $value ) {
			return array();
		}

		$parts = preg_split( '/(\d+)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		return ( false === $parts ) ? array( $value ) : $parts;
	}
}
