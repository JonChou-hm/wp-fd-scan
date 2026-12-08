<?php
/**
 * Retry schedule for transient failures.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * 1 / 2 / 5 / 15 minutes, then 15 minutes again.
 */
final class Backoff {

	/** Wait used when TagDuck says "later" without a number (429 without Retry-After, no quota left right now). */
	public const DEFAULT_WAIT = 60;

	/**
	 * Seconds to wait after the n-th consecutive failure.
	 *
	 * @param int $failures Consecutive failures (1 = first).
	 * @return int
	 */
	public static function delay( int $failures ): int {
		$steps = array( 60, 120, 300, 900 );

		return $steps[ max( 0, min( $failures, count( $steps ) ) - 1 ) ];
	}
}
