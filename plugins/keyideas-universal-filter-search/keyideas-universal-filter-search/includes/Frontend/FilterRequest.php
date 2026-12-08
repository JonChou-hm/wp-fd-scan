<?php
/**
 * Filter request values.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Single, read-only access point for public filter parameters.
 *
 * Values come from the page URL, or from the verified AJAX filter request once it has been loaded.
 * Every value is unslashed and sanitized exactly once.
 */
class FilterRequest {

	/**
	 * Values loaded from the AJAX filter request, or null on a normal page load.
	 *
	 * @var array<string,string|array<int,string>>|null
	 */
	private static $ajax_values = null;

	/**
	 * Load the named values from the AJAX filter request. Call only after its nonce was verified.
	 *
	 * @param array<int,string> $keys Parameter keys.
	 * @return void
	 */
	public static function load_ajax_values( $keys ) {
		self::$ajax_values = array();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in FrontendController::handle_ajax_apply_filters().
		foreach ( $keys as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				self::$ajax_values[ $key ] = self::flatten( map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}
/**
	 * Return a sanitized value, or null when the request does not have it.
	 *
	 * @param string $key Parameter key.
	 * @return string|array<int,string>|null
	 */
	public static function get( $key ) {
		if ( null !== self::$ajax_values ) {
			return isset( self::$ajax_values[ $key ] ) ? self::$ajax_values[ $key ] : null;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only, public filter parameters.
		if ( ! isset( $_GET[ $key ] ) ) {
			return null;
		}

		return self::flatten( map_deep( wp_unslash( $_GET[ $key ] ), 'sanitize_text_field' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Whether the request has a value for a key.
	 *
	 * @param string $key Parameter key.
	 * @return bool
	 */
	public static function has( $key ) {
		return null !== self::get( $key );
	}

	/**
	 * Return a value as text. Missing values and lists return an empty string.
	 *
	 * @param string $key Parameter key.
	 * @return string
	 */
	public static function get_string( $key ) {
		$value = self::get( $key );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Return a value as a non-negative integer. Missing values and lists return the fallback.
	 *
	 * @param string   $key      Parameter key.
	 * @param int|null $fallback Fallback.
	 * @return int|null
	 */
	public static function get_int( $key, $fallback = 0 ) {
		$value = self::get( $key );

		return is_string( $value ) ? absint( $value ) : $fallback;
	}

	/**
	 * Reduce a sanitized value to a string or a plain list of strings.
	 *
	 * Filters only send single values or lists, so request-supplied array keys and nested arrays are dropped.
	 *
	 * @param mixed $value Sanitized value.
	 * @return string|array<int,string>
	 */
	private static function flatten( $value ) {
		if ( ! is_array( $value ) ) {
			return (string) $value;
		}

		return array_map( 'strval', array_values( array_filter( $value, 'is_scalar' ) ) );
	}
}
