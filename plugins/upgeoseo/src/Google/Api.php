<?php
/**
 * Client for the UPGeoSEO API.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Google;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Calls the UPGeoSEO API, contract v1: https://app.upgeoseo.com/v1 unless the UPGEOSEO_API_BASE constant or the
 * upgeoseo_api_base filter says otherwise.
 *
 * Requests send JSON. The site token is sent only as a Bearer header, and only while the connection is usable.
 * Redirects are not followed, so the token never goes to another host.
 *
 * A 2xx answer comes back as array{status, body}. Anything else comes back as a WP_Error whose data holds the HTTP
 * status and Retry-After. A 401 also marks the connection unauthorized.
 */
final class Api {

	/**
	 * The production API.
	 */
	const DEFAULT_BASE = 'https://app.upgeoseo.com/v1';

	/**
	 * Request timeout, in seconds.
	 */
	const TIMEOUT = 15;

	/**
	 * Seconds to wait after a failure that gave no Retry-After.
	 */
	const DEFAULT_RETRY = 300;

	/**
	 * The API base URL, without a trailing slash.
	 */
	public static function base(): string {
		$base = defined( 'UPGEOSEO_API_BASE' ) ? (string) constant( 'UPGEOSEO_API_BASE' ) : self::DEFAULT_BASE;
		/**
		 * Filters the UPGeoSEO API base URL, for development and staging.
		 *
		 * @param string $base The base URL, such as https://app.upgeoseo.com/v1.
		 */
		return untrailingslashit( (string) apply_filters( 'upgeoseo_api_base', $base ) );
	}

	/**
	 * Starts the connect handshake. Needs no token.
	 *
	 * @param array<string, string> $body Request body (contract v1).
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function connect_start( array $body ) {
		return self::request( 'POST', '/sites/connect', $body, array(), false );
	}

	/**
	 * Exchanges a connect code for the site token. Needs no token.
	 *
	 * @param string $code     Code from the return URL.
	 * @param string $verifier PKCE code verifier.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function connect_token( string $code, string $verifier ) {
		return self::request(
			'POST',
			'/sites/connect/token',
			array(
				'code'          => $code,
				'code_verifier' => $verifier,
			),
			array(),
			false
		);
	}

	/**
	 * The site: property, Search Console health, plan, budget and counts.
	 *
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function site() {
		return self::request( 'GET', self::site_path( '' ) );
	}

	/**
	 * Pushes URLs to the inventory.
	 *
	 * @param array<int, array<string, mixed>> $urls Items: url, modified_at, post_type, deleted.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function push_urls( array $urls ) {
		return self::request( 'POST', self::site_path( '/urls' ), array( 'urls' => array_values( $urls ) ) );
	}

	/**
	 * Statuses that changed after a time, one page.
	 *
	 * @param string $since  ISO 8601 time, or '' for everything.
	 * @param string $cursor Page cursor, or '' for the first page.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function statuses( string $since, string $cursor ) {
		return self::request(
			'GET',
			self::site_path( '/urls/status' ),
			null,
			array_filter(
				array(
					'since'  => $since,
					'cursor' => $cursor,
					'limit'  => '500',
				)
			)
		);
	}

	/**
	 * Asks for inspections: now (one URL, answered inline when the budget allows) or queued.
	 *
	 * @param string[] $urls URLs, 20 at most.
	 * @param string   $mode "now" or "queue".
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function inspect( array $urls, string $mode ) {
		return self::request(
			'POST',
			self::site_path( '/inspect' ),
			array(
				'urls' => array_values( array_slice( $urls, 0, 20 ) ),
				'mode' => $mode,
			)
		);
	}

	/**
	 * Change events after a time.
	 *
	 * @param string $since ISO 8601 time, or '' for the latest.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function events( string $since ) {
		return self::request( 'GET', self::site_path( '/events' ), null, array_filter( array( 'since' => $since ) ) );
	}

	/**
	 * Revokes the site token.
	 *
	 * @param int $timeout Seconds.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function revoke( int $timeout = self::TIMEOUT ) {
		return self::request( 'DELETE', self::site_path( '/token' ), null, array(), true, $timeout );
	}

	/**
	 * Asks for an AI visibility snapshot: 202 queued run, or 200 with a cached run of the last 7 days.
	 *
	 * @param bool $force Pro: skip the 7-day cache.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function visibility_snapshot( bool $force = false ) {
		return self::request( 'POST', self::site_path( '/visibility/snapshot' ), $force ? array( 'force' => true ) : array() );
	}

	/**
	 * One AI visibility run, with its results.
	 *
	 * @param string $run_id Run ID.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function visibility_run( string $run_id ) {
		return self::request( 'GET', self::site_path( '/visibility/runs/' . rawurlencode( $run_id ) ) );
	}

	/**
	 * The latest finished AI visibility run and the next run or snapshot date.
	 *
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function visibility_latest() {
		return self::request( 'GET', self::site_path( '/visibility' ) );
	}

	/**
	 * The weekly AI visibility history (Pro).
	 *
	 * @param int $weeks Weeks back.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function visibility_history( int $weeks = 12 ) {
		return self::request( 'GET', self::site_path( '/visibility/history' ), null, array( 'weeks' => (string) max( 1, min( 52, $weeks ) ) ) );
	}

	/**
	 * The site's alert channels (Pro).
	 *
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function alerts() {
		return self::request( 'GET', self::site_path( '/alerts' ) );
	}

	/**
	 * Adds an alert channel: email or slack with a target, or telegram.
	 *
	 * @param string $type   email, slack or telegram.
	 * @param string $target The address or webhook URL; empty for telegram.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function add_alert_channel( string $type, string $target ) {
		$body = array( 'type' => $type );
		if ( 'telegram' !== $type ) {
			$body['target'] = $target;
		}
		return self::request( 'POST', self::site_path( '/alerts/channels' ), $body );
	}

	/**
	 * Removes an alert channel.
	 *
	 * @param string $channel_id Channel ID.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function delete_alert_channel( string $channel_id ) {
		return self::request( 'DELETE', self::site_path( '/alerts/channels/' . rawurlencode( $channel_id ) ) );
	}

	/**
	 * Sends a test message to every active channel.
	 *
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function test_alerts() {
		return self::request( 'POST', self::site_path( '/alerts/test' ), array() );
	}

	/**
	 * Calls the API.
	 *
	 * @param string                    $method  HTTP method.
	 * @param string                    $path    Path under the base, starting with a slash.
	 * @param array<string, mixed>|null $body    JSON body.
	 * @param array<string, string>     $query   Query arguments.
	 * @param bool                      $auth    Whether to send the site token.
	 * @param int                       $timeout Seconds.
	 * @return array{status: int, body: array<string, mixed>}|WP_Error
	 */
	public static function request( string $method, string $path, ?array $body = null, array $query = array(), bool $auth = true, int $timeout = self::TIMEOUT ) {
		$headers = array( 'Accept' => 'application/json' );
		if ( $auth ) {
			$connection = Connection::get();
			if ( null === $connection || ! Connection::is_usable() ) {
				return new WP_Error( 'upgeoseo_not_connected', __( 'The site is not connected to UPGeoSEO.', 'upgeoseo' ) );
			}
			$headers['Authorization'] = 'Bearer ' . $connection['token'];
		}
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body );
		}
		$url = self::base() . $path;
		if ( $query ) {
			$url .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'upgeoseo_api_unreachable',
				/* translators: %s: the error message from WordPress's HTTP API. */
				sprintf( __( 'UPGeoSEO could not be reached: %s', 'upgeoseo' ), $response->get_error_message() ),
				array(
					'status'      => 0,
					'retry_after' => self::DEFAULT_RETRY,
				)
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : array();
		if ( $status >= 200 && $status < 300 ) {
			return array(
				'status' => $status,
				'body'   => $decoded,
			);
		}
		if ( 401 === $status && $auth ) {
			Connection::mark_unauthorized();
		}
		$error = isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : array();
		$code  = isset( $error['code'] ) && is_string( $error['code'] ) ? sanitize_key( $error['code'] ) : 'http_' . $status;
		return new WP_Error(
			'upgeoseo_api_' . $code,
			isset( $error['message'] ) && is_string( $error['message'] )
				? sanitize_text_field( $error['message'] )
				/* translators: %d: HTTP status code. */
				: sprintf( __( 'UPGeoSEO answered HTTP %d.', 'upgeoseo' ), $status ),
			array(
				'status'      => $status,
				'retry_after' => self::retry_after( $response ),
				'details'     => isset( $error['details'] ) && is_array( $error['details'] ) ? self::details( $error['details'] ) : array(),
			)
		);
	}

	/**
	 * The error's details (contract v1: error.details), scalars only, one level of lists.
	 *
	 * @param array<string, mixed> $details Details.
	 * @return array<string, mixed>
	 */
	private static function details( array $details ): array {
		$out = array();
		foreach ( $details as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( is_string( $value ) ) {
				$out[ $key ] = 'upgrade_url' === $key ? ( Plans::is_upgrade_url( $value ) ? esc_url_raw( $value ) : '' ) : sanitize_text_field( $value );
			}
		}
		return $out;
	}

	/**
	 * The details of an error from request(): an empty array when there are none.
	 *
	 * @param WP_Error $error Error from request().
	 * @return array<string, mixed>
	 */
	public static function error_details( WP_Error $error ): array {
		$data = $error->get_error_data();
		return is_array( $data ) && isset( $data['details'] ) && is_array( $data['details'] ) ? $data['details'] : array();
	}

	/**
	 * Seconds to wait before the next attempt after an error: the error's Retry-After, or the default.
	 *
	 * @param WP_Error $error Error from request().
	 */
	public static function retry_delay( WP_Error $error ): int {
		$data = $error->get_error_data();
		$wait = is_array( $data ) && isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 0;
		return $wait > 0 ? $wait : self::DEFAULT_RETRY;
	}

	/**
	 * The HTTP status of an error from request(), 0 when the API was not reached.
	 *
	 * @param WP_Error $error Error from request().
	 */
	public static function error_status( WP_Error $error ): int {
		$data = $error->get_error_data();
		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	}

	/**
	 * A path under the connected site.
	 *
	 * @param string $suffix Path after /sites/{id}.
	 */
	private static function site_path( string $suffix ): string {
		$connection = Connection::get();
		return '/sites/' . rawurlencode( null === $connection ? '' : $connection['site_id'] ) . $suffix;
	}

	/**
	 * Retry-After in seconds: a number of seconds or an HTTP date; 0 when absent.
	 *
	 * @param array<string, mixed> $response Response from wp_remote_request().
	 */
	private static function retry_after( $response ): int {
		$header = wp_remote_retrieve_header( $response, 'retry-after' );
		$header = is_array( $header ) ? (string) reset( $header ) : (string) $header;
		if ( '' === $header ) {
			return 0;
		}
		if ( ctype_digit( $header ) ) {
			return (int) $header;
		}
		$time = strtotime( $header );
		return false === $time ? 0 : max( 0, $time - time() );
	}
}
