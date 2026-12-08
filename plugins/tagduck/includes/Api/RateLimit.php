<?php
/**
 * Rate-limit headers of a TagDuck response.
 *
 * @package TagDuck
 */

namespace TagDuck\Api;

defined( 'ABSPATH' ) || exit;

/**
 * `X-RateLimit-*` headers are omitted by the API when Redis is down, so every
 * field is nullable.
 */
final class RateLimit {

	/**
	 * Constructor.
	 *
	 * @param int|null $limit       Requests allowed per window.
	 * @param int|null $remaining   Requests left in the window.
	 * @param int|null $reset       Reset time as sent by the API (epoch seconds or seconds, unmodified).
	 * @param int|null $retry_after Seconds to wait (`Retry-After`, on 429).
	 */
	public function __construct(
		public readonly ?int $limit = null,
		public readonly ?int $remaining = null,
		public readonly ?int $reset = null,
		public readonly ?int $retry_after = null
	) {}
}
