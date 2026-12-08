<?php
/**
 * The ONLY file that calls out. One constant host, no redirects, TLS checked,
 * every request signed. No filters or actions here, so another plugin cannot
 * redirect or rewrite what is sent. Failures are values, never exceptions.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Client {

	const TIMEOUT       = 15;
	const MAX_RESPONSE  = 262144;
	const MAX_SKEW_JUMP = 86400;

	/**
	 * A test-only base address, or '' when it is not acceptable. Only https://
	 * or a plain-http address on this machine (127.0.0.1, ::1, localhost) passes,
	 * with no user info, query or fragment. Anything else is ignored as if the
	 * constant were not set, so a cleartext address can never carry a signed
	 * request or a spoofed answer.
	 *
	 * @param mixed $value The constant's value.
	 * @return string The address without a trailing slash, or ''.
	 */
	public static function safe_base( $value ) {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 200 || preg_match( '/[^!-~]/', $value ) || false !== strpos( $value, chr( 92 ) ) ) {
			return '';
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || false !== strpos( $value, '?' ) || false !== strpos( $value, '#' ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( $parts['host'] );
		if ( 'http' === $scheme ) {
			if ( ! in_array( $host, array( '127.0.0.1', '[::1]', '::1', 'localhost' ), true ) ) {
				return '';
			}
		} elseif ( 'https' !== $scheme ) {
			return '';
		}
		return rtrim( $value, '/' );
	}

	/**
	 * The base address. The wp-config constant ALALVERA_WC_API_BASE exists for
	 * tests only (see safe_base()); while it is in use the settings page shows
	 * a permanent warning.
	 *
	 * @return string
	 */
	public static function base() {
		if ( self::override_active() ) {
			return self::safe_base( ALALVERA_WC_API_BASE );
		}
		return ALALVERA_WC_API;
	}

	/**
	 * Is the test-only API address in use?
	 *
	 * @return bool
	 */
	public static function override_active() {
		return defined( 'ALALVERA_WC_API_BASE' ) && '' !== self::safe_base( ALALVERA_WC_API_BASE );
	}

	/**
	 * Is the test-only approval-page address in use?
	 *
	 * @return bool
	 */
	public static function site_override_active() {
		return defined( 'ALALVERA_WC_SITE_BASE' ) && '' !== self::safe_base( ALALVERA_WC_SITE_BASE );
	}

	/**
	 * The approval page's address (the test-only constant when acceptable).
	 *
	 * @return string
	 */
	public static function site_base() {
		if ( self::site_override_active() ) {
			return self::safe_base( ALALVERA_WC_SITE_BASE );
		}
		return ALALVERA_WC_SITE;
	}

	/**
	 * Why the stored link may not be used right now, or '' when it may.
	 * Nothing is sent without a link, and not from a copy of the site.
	 *
	 * @return string '', 'not_connected' or 'site_changed'.
	 */
	public static function link_problem() {
		if ( ! Alalvera_WC_Options::connected() ) {
			return 'not_connected';
		}
		$link = Alalvera_WC_Options::get_array( Alalvera_WC_Options::LINK );
		if ( empty( $link['home_hash'] ) || ! hash_equals( (string) $link['home_hash'], hash( 'sha256', (string) home_url() ) ) ) {
			return 'site_changed';
		}
		return '';
	}

	/**
	 * Send a request signed with the stored link's key.
	 *
	 * @param string     $method POST or GET.
	 * @param string     $path   Path and query.
	 * @param array|null $body   Body (array or object) or null.
	 * @param array      $opts   Optional: timeout.
	 * @return array See result().
	 */
	public static function signed( $method, $path, $body, array $opts = array() ) {
		$problem = self::link_problem();
		if ( '' !== $problem ) {
			return self::result( false, 0, null, $problem );
		}
		$link   = Alalvera_WC_Options::get_array( Alalvera_WC_Options::LINK );
		$secret = Alalvera_WC_Keys::unseal( isset( $link['sealed'] ) ? $link['sealed'] : '' );
		if ( '' === $secret ) {
			return self::result( false, 0, null, 'key_unreadable' );
		}
		return self::signed_with( $method, $path, $body, (string) $link['key_id'], $secret, null, $opts );
	}

	/**
	 * Send a request signed with a given key. A fixed counter is used for the
	 * connect exchange (key id 'new', counter 0); otherwise the counter is
	 * increased and SAVED BEFORE the request goes out (contract 2.4).
	 *
	 * @param string     $method        POST or GET.
	 * @param string     $path          Path and query exactly as sent.
	 * @param array|null $body          Body or null.
	 * @param string     $key_id        Key id.
	 * @param string     $secret        Raw private key.
	 * @param int|null   $fixed_counter A counter to use as is, or null.
	 * @param array      $opts          Optional: timeout.
	 * @return array See result().
	 */
	public static function signed_with( $method, $path, $body, $key_id, $secret, $fixed_counter, array $opts = array() ) {
		$json = '';
		if ( null !== $body ) {
			$encoded = wp_json_encode( $body );
			if ( ! is_string( $encoded ) ) {
				return self::result( false, 0, null, 'encode' );
			}
			$json = $encoded;
		}
		$timeout = isset( $opts['timeout'] ) ? max( 1, (int) $opts['timeout'] ) : self::TIMEOUT;
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$state     = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
			$offset    = isset( $state['clock_offset'] ) ? (int) $state['clock_offset'] : 0;
			$timestamp = time() + $offset;
			$counter   = null === $fixed_counter ? self::next_counter() : (int) $fixed_counter;
			$delivery  = Alalvera_WC_Keys::delivery_id();
			$signature = Alalvera_WC_Keys::sign(
				Alalvera_WC_Keys::request_string( $key_id, $timestamp, $counter, $delivery, $method, $path, $json ),
				$secret
			);
			if ( '' === $delivery || '' === $signature ) {
				return self::result( false, 0, null, 'sign_failed' );
			}
			$res = self::dispatch(
				$method,
				$path,
				$json,
				array(
					'x-alalvera-key'       => $key_id,
					'x-alalvera-timestamp' => (string) $timestamp,
					'x-alalvera-counter'   => (string) $counter,
					'x-alalvera-delivery'  => $delivery,
					'x-alalvera-signature' => 'ed1=' . $signature,
				),
				$timeout
			);
			// A wrong clock: the server tells us its time after a valid signature.
			// We may keep the offset and retry once; the server still judges by its own clock.
			if ( 0 === $attempt && 401 === $res['status'] && 'clock_skew' === $res['error'] && isset( $res['data']['server_time'] ) && is_int( $res['data']['server_time'] ) ) {
				$jump = $res['data']['server_time'] - time();
				if ( abs( $jump ) <= self::MAX_SKEW_JUMP ) {
					Alalvera_WC_Options::state_merge( array( 'clock_offset' => $jump ) );
					continue;
				}
			}
			return $res;
		}
		return self::result( false, 0, null, 'clock_skew' );
	}

	/**
	 * The next counter, saved before it is used: the larger of the stored
	 * counter plus one and the unix time in milliseconds. The time makes two
	 * processes that read the same stored value need the same millisecond to
	 * collide, and it lifts a counter that a restored backup left behind. It
	 * only rises, even when the clock goes backwards (the stored value wins),
	 * and stays digits only and at most 15 of them (the server's header rule).
	 *
	 * @return int
	 */
	public static function next_counter() {
		$state   = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		$stored  = isset( $state['counter'] ) ? (int) $state['counter'] : 0;
		$counter = max( $stored + 1, (int) floor( microtime( true ) * 1000 ) );
		Alalvera_WC_Options::state_merge( array( 'counter' => $counter ) );
		return $counter;
	}

	/**
	 * The one outside call.
	 *
	 * @param string $method  POST or GET.
	 * @param string $path    Path and query.
	 * @param string $json    Raw body.
	 * @param array  $headers Signature headers.
	 * @param int    $timeout Seconds.
	 * @return array See result().
	 */
	private static function dispatch( $method, $path, $json, array $headers, $timeout ) {
		$headers['accept'] = 'application/json';
		if ( '' !== $json ) {
			$headers['content-type'] = 'application/json';
		}
		$args = array(
			'timeout'             => $timeout,
			'redirection'         => 0,
			'sslverify'           => true,
			'user-agent'          => 'Alalvera-for-WooCommerce/' . ( defined( 'ALALVERA_WC_VERSION' ) ? ALALVERA_WC_VERSION : '0' ),
			'headers'             => $headers,
			'limit_response_size' => self::MAX_RESPONSE,
		);
		$url = self::base() . $path;
		if ( 'GET' === strtoupper( $method ) ) {
			$response = wp_remote_get( $url, $args );
		} else {
			$args['body'] = $json;
			$response     = wp_remote_post( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return self::result( false, 0, null, 'transport' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$retry  = (int) wp_remote_retrieve_header( $response, 'retry-after' );
		$out         = self::result( $status >= 200 && $status < 300, $status, is_array( $data ) ? $data : null, '', $retry, $data );
		$out['base'] = self::base();
		return $out;
	}

	/**
	 * One answer shape for every call. The error is a fixed code (lower-case
	 * letters and underscores) or ''. Server text is never kept.
	 *
	 * @param bool       $ok          Success (2xx).
	 * @param int        $status      HTTP status, 0 when nothing came back.
	 * @param array|null $data        Decoded JSON object, or null.
	 * @param string     $local_error A code we set ourselves.
	 * @param int        $retry_after Seconds from retry-after, or 0.
	 * @param mixed      $raw         Decoded body as is (to read the error key).
	 * @return array
	 */
	private static function result( $ok, $status, $data, $local_error, $retry_after = 0, $raw = null ) {
		$error = $local_error;
		if ( '' === $error && is_array( $raw ) && isset( $raw['error'] ) && is_string( $raw['error'] ) && preg_match( '/^[a-z_]{1,40}$/', $raw['error'] ) ) {
			$error = $raw['error'];
		}
		return array(
			'ok'          => (bool) $ok,
			'status'      => (int) $status,
			'data'        => null === $data ? array() : $data,
			'error'       => $error,
			'retry_after' => max( 0, (int) $retry_after ),
		);
	}
}
