<?php
/**
 * Explicit success or failure return type.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Support;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The return type of every pipeline boundary.
 *
 * Adapters, transports, auth providers and repositories return a Result rather than
 * throwing. A failed Result always carries a stable machine readable error code,
 * because the retry policy branches on the code, not on the message.
 *
 * Error codes are lowercase snake_case and stable across releases, for example
 * `auth_failed`, `http_timeout`, `sf_validation_error`, `decrypt_failed`.
 */
final class Result {

	/**
	 * Whether the operation succeeded.
	 *
	 * @var bool
	 */
	private $ok;

	/**
	 * Success value, null for a failure.
	 *
	 * @var mixed
	 */
	private $value;

	/**
	 * Machine readable error code, empty for a success.
	 *
	 * @var string
	 */
	private $error_code;

	/**
	 * Human readable, translated error message, empty for a success.
	 *
	 * @var string
	 */
	private $error_message;

	/**
	 * Extra diagnostic data such as the HTTP status or the Salesforce error body.
	 *
	 * @var array<string, mixed>
	 */
	private $context;

	/**
	 * Constructor.
	 *
	 * Use the ok() and fail() factories instead.
	 *
	 * @param bool                 $ok            Whether the operation succeeded.
	 * @param mixed                $value         Success value.
	 * @param string               $error_code    Machine readable error code.
	 * @param string               $error_message Human readable error message.
	 * @param array<string, mixed> $context       Extra diagnostic data.
	 */
	private function __construct( bool $ok, $value, string $error_code, string $error_message, array $context ) {
		$this->ok            = $ok;
		$this->value         = $value;
		$this->error_code    = $error_code;
		$this->error_message = $error_message;
		$this->context       = $context;
	}

	/**
	 * Successful result.
	 *
	 * @param mixed                $value   Success value.
	 * @param array<string, mixed> $context Extra diagnostic data.
	 * @return self
	 */
	public static function ok( $value = null, array $context = array() ): self {
		return new self( true, $value, '', '', $context );
	}

	/**
	 * Failed result.
	 *
	 * @param string               $code    Machine readable error code.
	 * @param string               $message Human readable, translated error message.
	 * @param array<string, mixed> $context Extra diagnostic data.
	 * @return self
	 */
	public static function fail( string $code, string $message = '', array $context = array() ): self {
		return new self( false, null, $code, $message, $context );
	}

	/**
	 * Failed result built from a WP_Error, as returned by the HTTP API.
	 *
	 * @param WP_Error             $error   Error to convert.
	 * @param array<string, mixed> $context Extra diagnostic data.
	 * @return self
	 */
	public static function from_wp_error( WP_Error $error, array $context = array() ): self {
		$code = $error->get_error_code();

		return self::fail(
			'' === $code ? 'wp_error' : (string) $code,
			$error->get_error_message(),
			$context
		);
	}

	/**
	 * Whether the operation succeeded.
	 *
	 * @return bool
	 */
	public function is_ok(): bool {
		return $this->ok;
	}

	/**
	 * Whether the operation failed.
	 *
	 * @return bool
	 */
	public function is_error(): bool {
		return ! $this->ok;
	}

	/**
	 * Success value, null for a failure.
	 *
	 * @return mixed
	 */
	public function get_value() {
		return $this->value;
	}

	/**
	 * Machine readable error code, empty for a success.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}

	/**
	 * Human readable error message, empty for a success.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->error_message;
	}

	/**
	 * Extra diagnostic data.
	 *
	 * @return array<string, mixed>
	 */
	public function get_context(): array {
		return $this->context;
	}

	/**
	 * Convert a failure into a WP_Error, for the REST API and admin notices.
	 *
	 * @return WP_Error|null Null when the result is a success.
	 */
	public function to_wp_error(): ?WP_Error {
		if ( $this->ok ) {
			return null;
		}

		return new WP_Error( $this->error_code, $this->error_message, $this->context );
	}
}
