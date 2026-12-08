<?php
/**
 * Pacing helper: should background work pause, and for how long?
 *
 * @package TagDuck
 */

namespace TagDuck\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Pure calculation on top of the rate-limit headers (budget: 120 req/min per
 * key, fixed window). Absent headers mean "no pacing".
 */
class RateLimiter {

	/** Pause when fewer requests than this are left in the window. */
	public const LOW_WATERMARK = 10;

	/** Window length used when `Reset` is missing but the budget is nearly spent. */
	public const WINDOW_SECONDS = 60;

	/** Sanity cap for any wait. */
	public const MAX_WAIT = 3600;

	/**
	 * Seconds to wait before the next request (0 = go ahead).
	 *
	 * - `Retry-After` (sent on 429) always wins.
	 * - `X-RateLimit-Remaining` < 10 waits until `X-RateLimit-Reset`
	 *   (epoch seconds; a small value is treated as seconds from now).
	 *
	 * @param RateLimit $rate_limit Headers of the last response.
	 * @param int|null  $now        Current epoch seconds (tests).
	 * @return int
	 */
	public function wait_seconds( RateLimit $rate_limit, ?int $now = null ): int {
		if ( null !== $rate_limit->retry_after && $rate_limit->retry_after > 0 ) {
			return min( $rate_limit->retry_after, self::MAX_WAIT );
		}

		if ( null === $rate_limit->remaining || $rate_limit->remaining >= self::LOW_WATERMARK ) {
			return 0;
		}

		if ( null === $rate_limit->reset ) {
			return self::WINDOW_SECONDS;
		}

		$now  = $now ?? time();
		$wait = $rate_limit->reset > 1000000000 ? $rate_limit->reset - $now : $rate_limit->reset;

		return max( 0, min( $wait, self::MAX_WAIT ) );
	}

	/**
	 * Whether to pause before the next request.
	 *
	 * @param RateLimit $rate_limit Headers of the last response.
	 * @param int|null  $now        Current epoch seconds (tests).
	 * @return bool
	 */
	public function should_pause( RateLimit $rate_limit, ?int $now = null ): bool {
		return $this->wait_seconds( $rate_limit, $now ) > 0;
	}
}
