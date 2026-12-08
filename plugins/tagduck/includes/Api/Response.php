<?php
/**
 * Successful TagDuck API response.
 *
 * @package TagDuck
 */

namespace TagDuck\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable success result.
 */
final class Response {

	/**
	 * Constructor.
	 *
	 * @param int                 $status     HTTP status.
	 * @param array<string,mixed> $data       Decoded JSON body.
	 * @param RateLimit           $rate_limit Rate-limit headers (fields may be null).
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $data,
		public readonly RateLimit $rate_limit
	) {}
}
