<?php
/**
 * Rate-limit storage contract.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Engine\RateLimit;

defined( 'ABSPATH' ) || exit;

/**
 * Stores counters by already-hashed keys.
 */
interface RateLimitStoreInterface {
	/**
	 * Increment a hashed key and return the new count.
	 *
	 * @param string $hashed_key     Already-hashed key.
	 * @param int    $window_seconds Window length.
	 * @param int    $timestamp      Current timestamp.
	 */
	public function increment( string $hashed_key, int $window_seconds, int $timestamp ): int;
}
