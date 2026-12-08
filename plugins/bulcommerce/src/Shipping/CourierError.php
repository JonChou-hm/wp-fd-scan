<?php
/**
 * A courier call that did not succeed. The kind always says which of the
 * distinct failure modes happened, so no caller can mistake one for another
 * (or for success).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class CourierError extends \RuntimeException {

	/** The request never got a usable HTTP answer (network, timeout, 5xx without body). */
	public const TRANSPORT = 'transport';
	/** The courier understood the request and said no (validation, business rule, credentials). */
	public const REFUSED = 'refused';
	/** The courier answered, but not in its documented success or error shape. */
	public const UNEXPECTED = 'unexpected';
	/** Detail marking an error that happened before the actual request was sent (e.g. getting a token). */
	public const NOT_SENT = 'not-sent';

	/** The plugin is not configured well enough to make the call. */
	public const CONFIG = 'config';

	public function __construct( public string $kind, string $message, public string $detail = '' ) {
		parent::__construct( $message );
	}

	public static function transport( string $message, string $detail = '' ): self {
		return new self( self::TRANSPORT, $message, $detail );
	}

	public static function refused( string $message, string $detail = '' ): self {
		return new self( self::REFUSED, $message, $detail );
	}

	public static function unexpected( string $message, string $detail = '' ): self {
		return new self( self::UNEXPECTED, $message, $detail );
	}

	public static function config( string $message ): self {
		return new self( self::CONFIG, $message );
	}

	/**
	 * The failure kind for an HTTP status with no readable error body. A server error (5xx) or a
	 * retryable status - 408 request timeout, 425 too early, 429 too many requests - is transient;
	 * anything else is an unexpected answer.
	 */
	public static function kind_for_status( int $status ): string {
		return $status >= 500 || in_array( $status, array( 408, 425, 429 ), true ) ? self::TRANSPORT : self::UNEXPECTED;
	}
}
