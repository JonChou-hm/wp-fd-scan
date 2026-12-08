<?php
/**
 * Persisted ACF media values, distinct from formatted get_field() results.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Exact scalar IDs and ordered gallery lists only. */
final class Acf_Writer {
	const VERSION = 1;

	/**
	 * Replace attachment IDs while preserving numeric types, order and duplicates.
	 *
	 * @param mixed  $value Safely decoded persisted value.
	 * @param string $type Live media field type.
	 * @param array  $ids Approved ID map.
	 * @return mixed
	 * @throws \RuntimeException Unknown persisted format.
	 */
	public static function rewrite( $value, string $type, array $ids ) {
		if ( ! in_array( $type, array( 'image', 'file', 'gallery' ), true ) ) {
			throw new \RuntimeException( 'acf_unsupported_type' );
		}
		if ( 'gallery' !== $type ) {
			return self::id( $value, $ids );
		}
		if ( ! is_array( $value ) || count( $value ) > 1000 || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
			throw new \RuntimeException( 'acf_unsupported_storage' );
		}
		return array_map(
			static function ( $id ) use ( $ids ) {
				return self::id( $id, $ids );
			},
			$value
		);
	}

	/**
	 * Canonical positive integer, without coercing labels, floats or URLs.
	 *
	 * @param mixed $value Stored ID.
	 * @param array $ids Replacement map.
	 * @return mixed
	 * @throws \RuntimeException Unknown persisted format.
	 */
	private static function id( $value, array $ids ) {
		if ( ! ( is_int( $value ) || is_string( $value ) ) || ! preg_match( '/^[1-9][0-9]*$/D', (string) $value ) || (string) (int) $value !== (string) $value ) {
			throw new \RuntimeException( 'acf_unsupported_storage' );
		}
		return isset( $ids[ (int) $value ] ) ? ( is_int( $value ) ? $ids[ $value ] : (string) $ids[ (int) $value ] ) : $value;
	}
}
