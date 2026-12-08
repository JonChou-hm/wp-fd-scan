<?php
/**
 * Shared sanitization helpers.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Sanitizer
 */
class NXTAF_Sanitizer {


	/**
	 * Sanitize a text value.
	 *
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	public static function clean_text( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize a textarea value.
	 *
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	public static function clean_textarea( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		return sanitize_textarea_field( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize an email address.
	 *
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	public static function clean_email( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		return sanitize_email( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize a URL value.
	 *
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	public static function clean_url( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		return esc_url_raw( wp_unslash( (string) $value ) );
	}

	/**
	 * Normalize a website or profile URL.
	 *
	 * Accepts valid domains with or without an http/https scheme and stores
	 * them as a full public URL for consistent validation and rendering.
	 *
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	public static function clean_website_url( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		$value = trim( wp_unslash( (string) $value ) );

		if ( '' === $value ) {
			return '';
		}

		if ( 0 === strpos( $value, '//' ) ) {
			$value = 'https:' . $value;
		} elseif ( ! preg_match( '#^[a-z][a-z0-9+\-.]*://#i', $value ) ) {
			$value = 'https://' . $value;
		}

		$value = esc_url_raw( $value, array( 'http', 'https' ) );

		if ( '' === $value || ! wp_http_validate_url( $value ) ) {
			return '';
		}

		$parsed_url = wp_parse_url( $value );
		$host       = isset( $parsed_url['host'] ) ? strtolower( (string) $parsed_url['host'] ) : '';
		$scheme     = isset( $parsed_url['scheme'] ) ? strtolower( (string) $parsed_url['scheme'] ) : '';

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		if ( '' === $host || false === strpos( $host, '.' ) ) {
			return '';
		}

		if ( ! preg_match( '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/i', $host ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Sanitize a Y-m-d date value.
	 *
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	public static function clean_date( $value ) {
		$date = self::clean_text( $value );

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return $date;
		}

		return '';
	}

	/**
	 * Sanitize an array of keys.
	 *
	 * @param  mixed $values Raw values.
	 * @return string[]
	 */
	public static function clean_key_array( $values ) {
		if ( ! is_array( $values ) ) {
			return array();
		}

		$sanitized = array();

		foreach ( $values as $value ) {
			$key = sanitize_key( wp_unslash( (string) $value ) );

			if ( '' !== $key ) {
				$sanitized[] = $key;
			}
		}

		return array_values( array_unique( $sanitized ) );
	}

	/**
	 * Normalize a checkbox value to boolean.
	 *
	 * @param  mixed $value Raw value.
	 * @return bool
	 */
	public static function clean_bool( $value ) {
		return ! empty( $value );
	}

	/**
	 * Normalize an affiliate username identity value.
	 *
	 * @param  mixed $username Raw username.
	 * @return string
	 */
	public static function clean_affiliate_username( $username ) {
		if ( is_array( $username ) || is_object( $username ) ) {
			return '';
		}

		$username = sanitize_user( wp_unslash( (string) $username ), true );

		return strtolower( trim( $username ) );
	}

	/**
	 * Normalize an affiliate referral code value.
	 *
	 * @param  mixed $referral_code Raw referral code.
	 * @return string
	 */
	public static function clean_referral_code( $referral_code ) {
		if ( is_array( $referral_code ) || is_object( $referral_code ) ) {
			return '';
		}

		$referral_code = sanitize_text_field( wp_unslash( (string) $referral_code ) );
		$referral_code = strtolower( $referral_code );
		$referral_code = preg_replace( '/[^a-z0-9-]+/', '-', $referral_code );
		$referral_code = preg_replace( '/-+/', '-', (string) $referral_code );

		return trim( (string) $referral_code, '-' );
	}
}
