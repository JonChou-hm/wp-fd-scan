<?php
/**
 * Converts WooCommerce values to the format a Salesforce field expects.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Type-aware formatting based on describe metadata.
 */
class Value_Formatter {

	/**
	 * Format.
	 *
	 * @param mixed $value Value.
	 * @param array $field Describe field (type, length, picklist).
	 * @return mixed Null means "skip this field".
	 */
	public static function format( $value, array $field ) {
		if ( is_array( $value ) ) {
			$value = 'multipicklist' === $field['type'] ? implode( ';', array_map( 'strval', $value ) ) : implode( ', ', array_map( 'strval', $value ) );
		}
		if ( is_object( $value ) ) {
			$value = method_exists( $value, '__toString' ) ? (string) $value : wp_json_encode( $value );
		}
		if ( null === $value ) {
			return null;
		}

		switch ( $field['type'] ) {
			case 'boolean':
				$v = strtolower( trim( (string) $value ) );
				return ! in_array( $v, array( '', '0', 'no', 'false', 'off', 'n' ), true );

			case 'int':
				return '' === trim( (string) $value ) ? null : (int) $value;

			case 'double':
			case 'currency':
			case 'percent':
				$v = preg_replace( '/[^0-9.\-]/', '', (string) $value );
				return '' === $v || '-' === $v ? null : (float) $v;

			case 'date':
				$ts = self::timestamp( $value );
				return $ts ? gmdate( 'Y-m-d', $ts + (int) ( wc_timezone_offset() ) ) : null;

			case 'datetime':
				$ts = self::timestamp( $value );
				return $ts ? gmdate( 'Y-m-d\TH:i:s\Z', $ts ) : null;

			case 'multipicklist':
				$v = (string) $value;
				return '' === $v ? null : str_replace( array( ', ', ',' ), ';', $v );

			case 'email':
				$v = sanitize_email( (string) $value );
				return '' === $v ? null : $v;

			case 'reference':
			case 'id':
				$v = trim( (string) $value );
				return '' === $v ? null : $v;
		}

		$v = (string) $value;
		if ( '' === $v ) {
			return null;
		}
		$length = (int) ( $field['length'] ?? 0 );
		if ( $length > 0 && function_exists( 'mb_substr' ) && mb_strlen( $v ) > $length ) {
			$v = mb_substr( $v, 0, $length );
		}
		return $v;
	}

	/**
	 * Parse a date/time to a UTC timestamp.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	private static function timestamp( $value ) {
		if ( $value instanceof \DateTimeInterface ) {
			return $value->getTimestamp();
		}
		if ( is_numeric( $value ) && (int) $value > 100000000 ) {
			return (int) $value;
		}
		$v = trim( (string) $value );
		if ( '' === $v ) {
			return null;
		}
		try {
			// Values without timezone are interpreted in the store timezone.
			$dt = new \DateTime( $v, wp_timezone() );
			return $dt->getTimestamp();
		} catch ( \Exception $e ) {
			return null;
		}
	}
}
