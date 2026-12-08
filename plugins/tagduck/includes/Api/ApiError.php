<?php
/**
 * Failed TagDuck API call.
 *
 * @package TagDuck
 */

namespace TagDuck\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Typed error: either an API error body (`{ error: { code, message, ... } }`)
 * or a transport problem (code `network_error`, status 0).
 */
final class ApiError {

	public const NETWORK_ERROR       = 'network_error';
	public const INVALID_RESPONSE    = 'invalid_response';
	public const UNEXPECTED_REDIRECT = 'unexpected_redirect';

	/** Local problems with a file to upload (status 0, but not a transport error). */
	public const FILE_UNREADABLE = 'file_unreadable';
	public const FILE_TOO_LARGE  = 'file_too_large_local';

	/** A request argument failed local validation (nothing was sent). */
	public const INVALID_ARGUMENT = 'invalid_argument';

	/**
	 * Constructor.
	 *
	 * @param string              $code       Machine code, e.g. `site_mismatch`.
	 * @param int                 $status     HTTP status (0 for transport errors).
	 * @param string              $message    Message from the API or a generic one. Never contains the key.
	 * @param array<string,mixed> $extra      Extra fields of the error object (`available`, `latestVersion`, ...).
	 * @param RateLimit           $rate_limit Rate-limit headers.
	 */
	public function __construct(
		public readonly string $code,
		public readonly int $status,
		public readonly string $message,
		public readonly array $extra = array(),
		public readonly RateLimit $rate_limit = new RateLimit()
	) {}

	/**
	 * Seconds to wait before retrying, if the API said so.
	 *
	 * @return int|null
	 */
	public function retry_after(): ?int {
		return $this->rate_limit->retry_after;
	}

	/**
	 * Whether this error is a transport / server problem worth retrying later.
	 *
	 * @return bool
	 */
	public function is_transient(): bool {
		if ( self::FILE_UNREADABLE === $this->code || self::FILE_TOO_LARGE === $this->code ) {
			return false;
		}

		return 0 === $this->status || $this->status >= 500;
	}
}
