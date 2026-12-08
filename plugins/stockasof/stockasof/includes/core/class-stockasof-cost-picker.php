<?php
/**
 * Cost picker: the first usable unit cost from the sources, in order.
 *
 * Pure logic, no WordPress: tested in tests/unit/cost-picker-test.php.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce treats a zero cost the same as no cost, so zero, empty, negative and
 * unreadable values are skipped and the next source is tried.
 */
class StockAsOf_Cost_Picker {

	/**
	 * Picks the first usable cost.
	 *
	 * @param array $candidates Ordered list of array( source, value ).
	 * @return array unit_cost (float|null) and source (string, empty when none).
	 */
	public static function pick( array $candidates ) {
		foreach ( $candidates as $candidate ) {
			$value = self::number( $candidate[1] );
			if ( null !== $value && $value > 0 ) {
				return array(
					'unit_cost' => $value,
					'source'    => (string) $candidate[0],
				);
			}
		}
		return array(
			'unit_cost' => null,
			'source'    => '',
		);
	}

	/**
	 * A number from a stored value: 12, "12.50", "12,50", " 3 ". Null when it is not one.
	 *
	 * @param mixed $value Stored value.
	 * @return float|null
	 */
	public static function number( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return is_finite( (float) $value ) ? (float) $value : null;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$text = trim( $value );
		if ( preg_match( '/^-?\d+(?:[.,]\d+)?$/', $text ) ) {
			return (float) str_replace( ',', '.', $text );
		}
		if ( preg_match( '/^-?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/', $text ) ) {
			return (float) str_replace( ',', '', $text );
		}
		return null;
	}

	/**
	 * Whether a product field name is safe to read (letters, digits, underscore and hyphen).
	 *
	 * @param string $key Field name.
	 * @return bool
	 */
	public static function valid_meta_key( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9_\-]{1,100}$/', $key );
	}
}
