<?php
/**
 * Retry schedule.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Decides when a failed delivery is tried again, and when it stops.
 *
 * The schedule is 1 minute, 5 minutes, 30 minutes, 2 hours, 12 hours, then dead. It
 * spans roughly fifteen hours, which is chosen to survive the two outages that
 * actually happen: a brief API blip, and a Salesforce maintenance window that starts
 * in the evening and is over by morning.
 *
 * A `Retry-After` from Salesforce always wins when it asks for longer. Salesforce
 * knows when it will accept traffic again and we do not, so ignoring it in favour of
 * our own backoff is how a rate limit becomes a ban.
 */
final class RetryPolicy {

	/**
	 * Delay in seconds before each attempt after the first failure.
	 */
	public const INTERVALS = array( 60, 300, 1800, 7200, 43200 );

	/**
	 * Attempts allowed before a submission is dead-lettered.
	 */
	public const MAX_ATTEMPTS = 5;

	/**
	 * Maximum attempts, filterable.
	 *
	 * @return int
	 */
	public static function max_attempts(): int {
		/**
		 * Filters how many delivery attempts are made before dead-lettering.
		 *
		 * @param int $attempts Maximum attempts.
		 */
		$attempts = apply_filters( 'lbsf_max_attempts', self::MAX_ATTEMPTS );

		return max( 1, (int) $attempts );
	}

	/**
	 * Whether a submission has used up its attempts.
	 *
	 * @param int $attempts Attempts already made.
	 * @return bool
	 */
	public static function is_exhausted( int $attempts ): bool {
		return $attempts >= self::max_attempts();
	}

	/**
	 * Seconds to wait before the next attempt.
	 *
	 * @param int      $attempts    Attempts already made. The first failure is 1.
	 * @param int|null $retry_after Seconds Salesforce asked us to wait, if it did.
	 * @return int
	 */
	public static function delay_for( int $attempts, ?int $retry_after = null ): int {
		$index = max( 0, $attempts - 1 );

		/**
		 * Filters the backoff schedule.
		 *
		 * @param array<int, int> $intervals Delays in seconds, one per attempt.
		 */
		$intervals = apply_filters( 'lbsf_retry_intervals', self::INTERVALS );

		if ( ! is_array( $intervals ) || array() === $intervals ) {
			$intervals = self::INTERVALS;
		}

		$intervals = array_values( array_map( 'intval', $intervals ) );
		$backoff   = $intervals[ $index ] ?? (int) end( $intervals );

		// Salesforce knows when it will start accepting traffic again; we are only
		// guessing. Whichever wait is longer is the one to honour.
		if ( null !== $retry_after && $retry_after > 0 ) {
			return max( $backoff, $retry_after );
		}

		return $backoff;
	}

	/**
	 * When the next attempt is due, as a UTC datetime string.
	 *
	 * @param int      $attempts    Attempts already made.
	 * @param int|null $retry_after Seconds Salesforce asked us to wait, if it did.
	 * @return string
	 */
	public static function next_attempt_at( int $attempts, ?int $retry_after = null ): string {
		return gmdate( 'Y-m-d H:i:s', time() + self::delay_for( $attempts, $retry_after ) );
	}

	/**
	 * Unix timestamp of the next attempt.
	 *
	 * @param int      $attempts    Attempts already made.
	 * @param int|null $retry_after Seconds Salesforce asked us to wait, if it did.
	 * @return int
	 */
	public static function next_attempt_timestamp( int $attempts, ?int $retry_after = null ): int {
		return time() + self::delay_for( $attempts, $retry_after );
	}
}
