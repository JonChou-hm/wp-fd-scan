<?php
/**
 * WordPress transient rate-limit store.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Engine\RateLimit;

defined( 'ABSPATH' ) || exit;

/**
 * Stores counters in transients without custom tables.
 */
final class WordPressTransientRateLimitStore implements RateLimitStoreInterface {
	/**
	 * Transient key prefix.
	 */
	private const PREFIX = 'twootwocode_zsf_rl_';

	/**
	 * Increment a hashed key and return the new count.
	 *
	 * @param string $hashed_key     Already-hashed key.
	 * @param int    $window_seconds Window length.
	 * @param int    $timestamp      Current timestamp.
	 */
	public function increment( string $hashed_key, int $window_seconds, int $timestamp ): int {
		unset( $timestamp );

		if ( ! function_exists( 'get_transient' ) || ! function_exists( 'set_transient' ) ) {
			return 1;
		}

		$key   = self::PREFIX . substr( preg_replace( '/[^a-f0-9]/', '', strtolower( $hashed_key ) ) ?? '', 0, 64 );
		$count = get_transient( $key );

		if ( is_string( $count ) && 1 === preg_match( '/^\d+$/', $count ) ) {
			$count = (int) $count;
		}

		if ( ! is_int( $count ) || $count < 0 ) {
			$count = 0;
		}

		$count = min( $count, PHP_INT_MAX - 1 );

		++$count;

		set_transient( $key, $count, max( 1, $window_seconds ) );

		return $count;
	}
}
