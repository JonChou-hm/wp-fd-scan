<?php
/**
 * JSON helper methods.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Json_Helper
 */
class NXTAF_Json_Helper {


	/**
	 * Encode data as JSON.
	 *
	 * @param  mixed  $value    Data to encode.
	 * @param  string $fallback Fallback JSON string.
	 * @return string
	 */
	public static function encode( $value, $fallback = '{}' ) {
		$json = wp_json_encode( $value );

		if ( false === $json || null === $json ) {
			return $fallback;
		}

		return $json;
	}

	/**
	 * Decode JSON as an array.
	 *
	 * @param  mixed $json     JSON string.
	 * @param  array $fallback Fallback array.
	 * @return array
	 */
	public static function decode( $json, $fallback = array() ) {
		if ( empty( $json ) || ! is_scalar( $json ) ) {
			return $fallback;
		}

		$decoded = json_decode( (string) $json, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return $fallback;
		}

		return $decoded;
	}

	/**
	 * Build a short JSON preview string.
	 *
	 * @param  mixed $json       JSON string.
	 * @param  int   $max_length Maximum preview length.
	 * @return string
	 */
	public static function preview( $json, $max_length = 120 ) {
		$preview = self::encode( self::decode( $json, array() ), '{}' );

		if ( strlen( $preview ) > $max_length ) {
			return substr( $preview, 0, $max_length - 3 ) . '...';
		}

		return $preview;
	}
}
