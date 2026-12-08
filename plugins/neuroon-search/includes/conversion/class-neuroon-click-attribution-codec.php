<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Click_Attribution_Codec {

	const MAX_RAW_BYTES       = 4096;
	const MAX_ENTRIES         = 50;
	const KEY_PREFIX          = 'c';
	const SEARCH_LOG_ID_REGEX = '/^[a-zA-Z0-9_\-]{1,128}$/';

	public static function decode( $raw ) {
		$result = self::decode_result( $raw );
		return $result['clicks'];
	}

	public static function decode_result( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return self::failure( 'not_string' );
		}

		if ( strlen( $raw ) > self::MAX_RAW_BYTES ) {
			return self::failure( 'too_large' );
		}

		$decoded = json_decode( $raw, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return self::failure( 'invalid_json' );
		}

		if ( ! is_array( $decoded ) ) {
			return self::failure( 'not_object' );
		}

		$clicks  = array();
		$dropped = 0;

		foreach ( $decoded as $key => $value ) {
			$product_id = self::normalize_product_key( (string) $key );

			if ( null === $product_id || ! self::is_valid_search_log_id( $value ) ) {
				$dropped++;
				continue;
			}

			$clicks[ $product_id ] = $value;
		}

		if ( count( $clicks ) > self::MAX_ENTRIES ) {
			$dropped += count( $clicks ) - self::MAX_ENTRIES;
			$clicks   = array_slice( $clicks, -self::MAX_ENTRIES, null, true );
		}

		return array(
			'clicks'  => $clicks,
			'error'   => null,
			'dropped' => $dropped,
		);
	}

	public static function encode( $clicks ) {
		$prefixed = array();

		foreach ( (array) $clicks as $product_id => $search_log_id ) {
			$prefixed[ self::KEY_PREFIX . $product_id ] = $search_log_id;
		}

		return (string) wp_json_encode( $prefixed );
	}

	public static function is_valid_search_log_id( $id ) {
		return is_string( $id ) && 1 === preg_match( self::SEARCH_LOG_ID_REGEX, $id );
	}

	private static function normalize_product_key( $key ) {
		if ( self::KEY_PREFIX === substr( $key, 0, 1 ) && 1 === preg_match( '/^\d+$/', substr( $key, 1 ) ) ) {
			$key = substr( $key, 1 );
		}

		if ( 1 !== preg_match( '/^[1-9]\d*$/', $key ) ) {
			return null;
		}

		return $key;
	}

	private static function failure( $error ) {
		return array(
			'clicks'  => array(),
			'error'   => $error,
			'dropped' => 0,
		);
	}
}
