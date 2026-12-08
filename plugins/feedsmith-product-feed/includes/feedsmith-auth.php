<?php
/**
 * Connection key: generation, verification and failed-attempt throttle.
 *
 * @package Feedsmith_Product_Feed
 */

defined( 'ABSPATH' ) || exit;

const FEEDSMITH_FAIL_LIMIT  = 20;
const FEEDSMITH_FAIL_WINDOW = 600;

/**
 * Stored SHA-256 hash of the connection key, or '' when none exists.
 *
 * @return string
 */
function feedsmith_key_hash() {
	$hash = get_option( FEEDSMITH_KEY_OPTION, '' );
	return is_string( $hash ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $hash ) ? $hash : '';
}

/**
 * Create a new key, store only its hash and return the key for one-time display.
 *
 * @return string Empty string if the system has no secure random source.
 */
function feedsmith_generate_key() {
	try {
		$key = bin2hex( random_bytes( 32 ) );
	} catch ( Exception $e ) {
		return '';
	}
	update_option( FEEDSMITH_KEY_OPTION, hash( 'sha256', $key ), false );
	return $key;
}

/**
 * Key presented in the request headers. Never read from the query string or body.
 *
 * @param WP_REST_Request $request Request.
 * @return string
 */
function feedsmith_presented_key( $request ) {
	$key = $request->get_header( 'x_feedsmith_key' );
	if ( is_string( $key ) && '' !== $key ) {
		return trim( $key );
	}

	$auth = (string) $request->get_header( 'authorization' );
	if ( preg_match( '/^Bearer\s+(\S+)$/i', $auth, $match ) ) {
		return $match[1];
	}
	if ( preg_match( '/^Basic\s+(\S+)$/i', $auth, $match ) ) {
		// Standard HTTP Basic credentials; the result is only ever hashed and compared.
		$decoded = base64_decode( $match[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$colon   = false === $decoded ? false : strpos( $decoded, ':' );
		return false === $colon ? '' : substr( $decoded, $colon + 1 );
	}

	// Apache mod_php exposes Basic auth here and not as a header. Only hashed and compared.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return isset( $_SERVER['PHP_AUTH_PW'] ) && is_string( $_SERVER['PHP_AUTH_PW'] ) ? wp_unslash( $_SERVER['PHP_AUTH_PW'] ) : '';
}

/**
 * REST permission callback.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function feedsmith_check_key( $request ) {
	$hash = feedsmith_key_hash();
	if ( '' === $hash ) {
		return new WP_Error( 'feedsmith_not_connected', __( 'This store is not connected.', 'feedsmith-product-feed' ), array( 'status' => 403 ) );
	}

	$key = feedsmith_presented_key( $request );
	if ( 1 === preg_match( '/^[a-f0-9]{64}$/', $key ) && hash_equals( $hash, hash( 'sha256', $key ) ) ) {
		return true;
	}

	// Core re-runs this callback to build the Allow header; that pass must not count a second failure.
	if ( doing_filter( 'rest_post_dispatch' ) ) {
		return new WP_Error( 'feedsmith_unauthorized', __( 'Unauthorized.', 'feedsmith-product-feed' ), array( 'status' => 401 ) );
	}

	if ( feedsmith_record_failure() ) {
		return new WP_Error( 'feedsmith_too_many_requests', __( 'Too many requests.', 'feedsmith-product-feed' ), array( 'status' => 429 ) );
	}
	return new WP_Error( 'feedsmith_unauthorized', __( 'Unauthorized.', 'feedsmith-product-feed' ), array( 'status' => 401 ) );
}

/**
 * Count a failed attempt for the connecting address.
 *
 * Uses REMOTE_ADDR only; forwarded headers are client-controlled. A valid key is
 * never throttled, so a third party sharing the address cannot lock the feed out.
 *
 * @return bool True when the address is over the limit.
 */
function feedsmith_record_failure() {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false;
	$bin = $ip ? (string) inet_pton( $ip ) : '';
	if ( 16 === strlen( $bin ) ) {
		// One bucket per IPv6 /64, so rotating addresses inside a prefix does not help.
		$bin = substr( $bin, 0, 8 );
	}

	$name  = 'feedsmith_fail_' . md5( $bin );
	$now   = time();
	$state = get_transient( $name );
	if ( ! is_array( $state ) || ! isset( $state['count'], $state['start'] ) || $now - (int) $state['start'] >= FEEDSMITH_FAIL_WINDOW ) {
		$state = array(
			'count' => 0,
			'start' => $now,
		);
	}
	if ( (int) $state['count'] >= FEEDSMITH_FAIL_LIMIT ) {
		return true;
	}

	$state['count'] = (int) $state['count'] + 1;
	set_transient( $name, $state, FEEDSMITH_FAIL_WINDOW - ( $now - (int) $state['start'] ) );
	return false;
}

/**
 * Whether the current request targets the feed route.
 *
 * @return bool
 */
function feedsmith_is_feed_request() {
	global $wp;
	$route = isset( $wp->query_vars['rest_route'] ) && is_string( $wp->query_vars['rest_route'] ) ? $wp->query_vars['rest_route'] : '';
	return FEEDSMITH_ROUTE === untrailingslashit( $route );
}

/**
 * Keep WordPress application passwords out of the feed route.
 *
 * Core treats any Basic auth header as an application password login and rejects
 * the whole request with 401 before the route runs. The feed route does not use
 * WordPress users, so core's check is skipped there and nowhere else.
 *
 * @param bool $is_api_request Whether core will try application passwords.
 * @return bool
 */
function feedsmith_skip_application_passwords( $is_api_request ) {
	return $is_api_request && ! feedsmith_is_feed_request();
}
add_filter( 'application_password_is_api_request', 'feedsmith_skip_application_passwords' );
