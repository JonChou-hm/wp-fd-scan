<?php
/**
 * Structured result of a Connect API request.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable API response / error.
 */
final class Response {

	/**
	 * HTTP status (0 for transport errors).
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Decoded JSON body.
	 *
	 * @var array<string, mixed>
	 */
	private $data;

	/**
	 * Error message (empty on success).
	 *
	 * @var string
	 */
	private $error;

	/**
	 * Validation errors keyed by field.
	 *
	 * @var array<string, string[]>
	 */
	private $errors;

	/**
	 * Retry-After header in seconds (0 when absent).
	 *
	 * @var int
	 */
	private $retry_after;

	/**
	 * Constructor.
	 *
	 * @param int                     $status      HTTP status (0 = transport error).
	 * @param array<string, mixed>    $data        Decoded body.
	 * @param string                  $error       Error message.
	 * @param array<string, string[]> $errors      Validation errors.
	 * @param int                     $retry_after Retry-After seconds.
	 */
	public function __construct( int $status, array $data = array(), string $error = '', array $errors = array(), int $retry_after = 0 ) {
		$this->status      = $status;
		$this->data        = $data;
		$this->error       = $error;
		$this->errors      = $errors;
		$this->retry_after = $retry_after;
	}

	/**
	 * Transport-level failure (DNS, timeout, TLS…).
	 *
	 * @param string $message Message.
	 */
	public static function transport_error( string $message ): self {
		return new self( 0, array(), $message );
	}

	/**
	 * Whether the request succeeded (2xx).
	 */
	public function ok(): bool {
		return $this->status >= 200 && $this->status < 300;
	}

	/**
	 * HTTP status code.
	 */
	public function status(): int {
		return $this->status;
	}

	/**
	 * Decoded response body.
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		return $this->data;
	}

	/**
	 * Error message, or empty string on success.
	 */
	public function error(): string {
		return $this->error;
	}

	/**
	 * Validation errors (422).
	 *
	 * @return array<string, string[]>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Seconds the server asked us to wait.
	 */
	public function retry_after(): int {
		return $this->retry_after;
	}

	/**
	 * Whether the source token was rejected.
	 */
	public function is_unauthorized(): bool {
		return 401 === $this->status || 403 === $this->status;
	}

	/**
	 * Whether a retry could succeed (transport errors, 408, 409 lock, 425, 429, 5xx).
	 */
	public function is_retryable(): bool {
		if ( 0 === $this->status ) {
			return true;
		}
		return in_array( $this->status, array( 408, 425, 429 ), true ) || $this->status >= 500;
	}

	/**
	 * Human-readable summary including the first few validation errors.
	 */
	public function summary(): string {
		if ( $this->ok() ) {
			return 'OK';
		}
		$summary = $this->status > 0 ? sprintf( 'HTTP %d: %s', $this->status, $this->error ) : $this->error;
		$details = array();
		foreach ( $this->errors as $field => $messages ) {
			$details[] = $field . ': ' . implode( ' ', (array) $messages );
			if ( count( $details ) >= 3 ) {
				break;
			}
		}
		return $details ? $summary . ' (' . implode( '; ', $details ) . ')' : $summary;
	}
}
