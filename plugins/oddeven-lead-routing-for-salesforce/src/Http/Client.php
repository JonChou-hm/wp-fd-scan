<?php
/**
 * HTTP client.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Http;

use OddevenLeadRouting\Support\Redactor;
use OddevenLeadRouting\Support\Result;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The only place this plugin makes an outbound request.
 *
 * Built on `wp_remote_post()` and `wp_remote_get()`, deliberately. A bundled HTTP
 * client would ignore the site's proxy configuration, its certificate bundle, and
 * every filter a host applies to outbound traffic, and would add a dependency where
 * the platform already provides one.
 *
 * The boundary this class draws matters for retries: **a response that arrived is a
 * success here, whatever its status.** A 500 is an answer, and what a 500 means
 * depends on what was asked. Only a request that never completed at all -- DNS,
 * connection refused, timeout -- fails at this layer, and that failure is marked so
 * the retry policy can tell a timeout from a refusal.
 */
final class Client implements ClientInterface {

	/**
	 * Default request timeout in seconds.
	 *
	 * Deliberately short. This runs inside a background worker, where a slow response
	 * should become a retry rather than a held connection.
	 */
	public const DEFAULT_TIMEOUT = 15;

	/**
	 * POST a form encoded body.
	 *
	 * @param string                $url     Absolute url.
	 * @param array<string, string> $body    Form fields.
	 * @param array<string, string> $headers Request headers.
	 * @param int                   $timeout Timeout in seconds.
	 * @return Result Success value is a {@see Response}.
	 */
	public function post_form( string $url, array $body, array $headers = array(), int $timeout = self::DEFAULT_TIMEOUT ): Result {
		$headers['Content-Type'] = 'application/x-www-form-urlencoded';

		return $this->request(
			$url,
			array(
				'method'  => 'POST',
				'headers' => $headers,
				'body'    => $body,
				'timeout' => $timeout,
			)
		);
	}

	/**
	 * POST a JSON body.
	 *
	 * @param string                $url     Absolute url.
	 * @param array<string, mixed>  $body    Payload to encode.
	 * @param array<string, string> $headers Request headers.
	 * @param int                   $timeout Timeout in seconds.
	 * @return Result Success value is a {@see Response}.
	 */
	public function post_json( string $url, array $body, array $headers = array(), int $timeout = self::DEFAULT_TIMEOUT ): Result {
		$encoded = wp_json_encode( $body );

		if ( ! is_string( $encoded ) ) {
			return Result::fail(
				'payload_not_encodable',
				__( 'The request payload could not be encoded as JSON.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$headers['Content-Type'] = 'application/json';

		return $this->request(
			$url,
			array(
				'method'  => 'POST',
				'headers' => $headers,
				'body'    => $encoded,
				'timeout' => $timeout,
			)
		);
	}

	/**
	 * GET a url.
	 *
	 * @param string                $url     Absolute url.
	 * @param array<string, string> $headers Request headers.
	 * @param int                   $timeout Timeout in seconds.
	 * @return Result Success value is a {@see Response}.
	 */
	public function get( string $url, array $headers = array(), int $timeout = self::DEFAULT_TIMEOUT ): Result {
		return $this->request(
			$url,
			array(
				'method'  => 'GET',
				'headers' => $headers,
				'timeout' => $timeout,
			)
		);
	}

	/**
	 * Perform the request.
	 *
	 * @param string               $url  Absolute url.
	 * @param array<string, mixed> $args Arguments for the WordPress HTTP API.
	 * @return Result Success value is a {@see Response}.
	 */
	private function request( string $url, array $args ): Result {
		if ( ! wp_http_validate_url( $url ) ) {
			return Result::fail(
				'invalid_url',
				__( 'The request url is not valid.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$args['redirection'] = 0;
		$args['sslverify']   = true;
		$args['user-agent']  = 'Oddeven Lead Routing/' . ( defined( 'LBSF_VERSION' ) ? (string) constant( 'LBSF_VERSION' ) : '0' ) . '; ' . home_url();

		$response = wp_remote_request( $url, $args );

		if ( $response instanceof WP_Error ) {
			$message = $response->get_error_message();

			return Result::fail(
				'http_transport_error',
				// The message can echo back a url carrying a token, so it is redacted
				// before it can reach a log or a screen.
				Redactor::redact_text( $message ),
				array(
					'is_timeout' => self::looks_like_timeout( $message ),
					'wp_error'   => $response->get_error_code(),
				)
			);
		}

		// wp_remote_retrieve_headers() usually returns a case-insensitive dictionary, but
		// returns a plain array whenever something short-circuited the request through
		// the pre_http_request filter -- which caching, mocking and request-interception
		// plugins do routinely on managed hosts. Assuming the object fatals the worker
		// on those sites, so both shapes are accepted.
		$raw     = wp_remote_retrieve_headers( $response );
		$headers = array();

		if ( is_object( $raw ) && method_exists( $raw, 'getAll' ) ) {
			$raw = $raw->getAll();
		}

		foreach ( (array) $raw as $name => $value ) {
			$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? (string) reset( $value ) : (string) $value;
		}

		return Result::ok(
			new Response(
				(int) wp_remote_retrieve_response_code( $response ),
				(string) wp_remote_retrieve_body( $response ),
				$headers
			)
		);
	}

	/**
	 * Whether a transport error was a timeout rather than a refusal.
	 *
	 * The distinction changes the retry decision: a timeout usually means the far end
	 * is slow and will answer later, while a refusal often means it is not there at
	 * all. WordPress flattens both into one error code, so the message is all there
	 * is to go on.
	 *
	 * @param string $message Error message from WP_Error.
	 * @return bool
	 */
	private static function looks_like_timeout( string $message ): bool {
		foreach ( array( 'timed out', 'timeout', 'Operation too slow' ) as $needle ) {
			if ( false !== stripos( $message, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}
