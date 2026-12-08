<?php
/**
 * HTTP response value object.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Http;

defined( 'ABSPATH' ) || exit;

/**
 * One HTTP response, normalised.
 *
 * A response that arrived is a success at this layer, whatever its status code. A 500
 * is not a transport failure, it is an answer, and deciding what a 500 means belongs
 * to the code that knows what it asked for. Only a request that never completed is a
 * failure here.
 */
final class Response {

	/**
	 * HTTP status code.
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Raw response body.
	 *
	 * @var string
	 */
	private $body;

	/**
	 * Response headers, keyed by lowercase name.
	 *
	 * @var array<string, string>
	 */
	private $headers;

	/**
	 * Constructor.
	 *
	 * @param int                   $status  HTTP status code.
	 * @param string                $body    Raw response body.
	 * @param array<string, string> $headers Response headers, lowercase keys.
	 */
	public function __construct( int $status, string $body, array $headers = array() ) {
		$this->status  = $status;
		$this->body    = $body;
		$this->headers = $headers;
	}

	/**
	 * HTTP status code.
	 *
	 * @return int
	 */
	public function get_status(): int {
		return $this->status;
	}

	/**
	 * Raw response body.
	 *
	 * @return string
	 */
	public function get_body(): string {
		return $this->body;
	}

	/**
	 * Whether the status is in the 2xx range.
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		return $this->status >= 200 && $this->status < 300;
	}

	/**
	 * One header value.
	 *
	 * @param string $name Header name, case insensitive.
	 * @return string Empty string when absent.
	 */
	public function get_header( string $name ): string {
		return $this->headers[ strtolower( $name ) ] ?? '';
	}

	/**
	 * Decoded JSON body.
	 *
	 * @return array<mixed>|null Null when the body is not a JSON array or object.
	 */
	public function get_json(): ?array {
		$decoded = json_decode( $this->body, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Seconds to wait, from a Retry-After header.
	 *
	 * Salesforce sends this on a 429. The header may be a delay in seconds or an HTTP
	 * date; both are handled, because a server is free to send either.
	 *
	 * @return int|null Null when the header is absent or unintelligible.
	 */
	public function get_retry_after(): ?int {
		$value = trim( $this->get_header( 'retry-after' ) );

		if ( '' === $value ) {
			return null;
		}

		if ( ctype_digit( $value ) ) {
			return max( 0, (int) $value );
		}

		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			return null;
		}

		return max( 0, $timestamp - time() );
	}
}
