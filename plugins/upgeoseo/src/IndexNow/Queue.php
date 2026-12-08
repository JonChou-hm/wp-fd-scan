<?php
/**
 * The IndexNow queue.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\IndexNow;

defined( 'ABSPATH' ) || exit;

/**
 * De-duplicates URLs and sends them in batches from one delayed WP-Cron event, so a bulk edit of 100 posts makes
 * one request, not 100. The queue maps each URL to what it came from:
 *   > 0  a post ID, re-checked at flush time (SEO plugins save their noindex after the post itself);
 *   < 0  minus the ID of a post that left `publish`: sent as is, so engines recrawl it and drop it;
 *   = 0  any other URL of this site, such as a term link.
 */
final class Queue {

	/**
	 * Option holding the queue: URL => origin.
	 */
	const OPTION = 'upgeoseo_indexnow_queue';

	/**
	 * Option counting consecutive retries.
	 */
	const ATTEMPTS_OPTION = 'upgeoseo_indexnow_attempts';

	/**
	 * WP-Cron hook that flushes the queue.
	 */
	const EVENT = 'upgeoseo_indexnow_flush';

	/**
	 * Seconds between the first queued URL and the flush.
	 */
	const DELAY = 10;

	/**
	 * Attempts before a batch that keeps failing is dropped.
	 */
	const MAX_ATTEMPTS = 4;

	/**
	 * Hooks the flush to its event.
	 */
	public static function register(): void {
		add_action( self::EVENT, array( self::class, 'run' ) );
	}

	/**
	 * The WP-Cron callback: flushes the queue.
	 */
	public static function run(): void {
		self::flush();
	}

	/**
	 * Queues URLs of this site and schedules the flush. Returns how many were new.
	 *
	 * @param array<string, int> $urls URL => origin (see the class comment).
	 */
	public static function add( array $urls ): int {
		if ( ! Eligibility::enabled() ) {
			return 0;
		}
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$queue = self::all();
		$added = 0;
		foreach ( $urls as $url => $origin ) {
			$url = esc_url_raw( (string) $url );
			if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== $host || isset( $queue[ $url ] ) ) {
				continue;
			}
			$queue[ $url ] = (int) $origin;
			++$added;
		}
		if ( $added > 0 ) {
			update_option( self::OPTION, $queue, false );
			self::schedule( self::DELAY );
		}
		return $added;
	}

	/**
	 * The queue: URL => origin.
	 *
	 * @return array<string, int>
	 */
	public static function all(): array {
		$queue = get_option( self::OPTION, array() );
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Schedules the flush unless one is already scheduled.
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function schedule( int $delay ): void {
		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_single_event( time() + $delay, self::EVENT );
		}
	}

	/**
	 * Sends the queue in batches of at most 10,000 URLs (filter upgeoseo_indexnow_batch_size). Posts that stopped
	 * being indexable since they were queued are skipped. Batches that hit 429, 5xx or no response go back into the
	 * queue with a backoff of 5, 15, 45 and 135 minutes, then are dropped.
	 *
	 * @return Result[]
	 */
	public static function flush(): array {
		$queue = self::all();
		if ( ! $queue ) {
			return array();
		}
		if ( ! Eligibility::enabled() ) {
			delete_option( self::OPTION );
			return array();
		}
		$send = array();
		foreach ( $queue as $url => $origin ) {
			if ( $origin > 0 ) {
				$post = get_post( $origin );
				if ( ! $post || ! Eligibility::post_is_indexable( $post ) ) {
					continue;
				}
			}
			$send[ $url ] = $origin;
		}

		$size    = max( 1, (int) apply_filters( 'upgeoseo_indexnow_batch_size', 10000 ) );
		$results = array();
		$retry   = array();
		foreach ( array_chunk( $send, $size, true ) as $batch ) {
			$result = Client::submit( array_keys( $batch ) );
			Log::record( $result, $batch );
			$results[] = $result;
			if ( $result->retryable() ) {
				$retry += $batch;
			}
		}

		// URLs queued by other requests during the flush stay; the sent ones leave.
		$current = array_diff_key( self::all(), $queue );
		$retry   = self::retry_or_drop( $retry );
		update_option( self::OPTION, $current + $retry, false );
		if ( $current ) {
			self::schedule( self::DELAY );
		} elseif ( ! $retry ) {
			// A manual flush (REST, WP-CLI, row action) leaves no pending event behind for an empty queue.
			wp_clear_scheduled_hook( self::EVENT );
		}
		return $results;
	}

	/**
	 * Decides whether failed URLs get another try, and schedules it.
	 *
	 * @param array<string, int> $retry URLs whose batch failed in a retryable way.
	 * @return array<string, int> The URLs to keep in the queue.
	 */
	private static function retry_or_drop( array $retry ): array {
		if ( ! $retry ) {
			delete_option( self::ATTEMPTS_OPTION );
			return array();
		}
		$attempts = (int) get_option( self::ATTEMPTS_OPTION, 0 ) + 1;
		if ( $attempts >= self::MAX_ATTEMPTS ) {
			delete_option( self::ATTEMPTS_OPTION );
			Log::note(
				/* translators: 1: number of URLs, 2: number of attempts. */
				sprintf( __( 'Dropped %1$d URLs after %2$d failed attempts.', 'upgeoseo' ), count( $retry ), $attempts )
			);
			return array();
		}
		update_option( self::ATTEMPTS_OPTION, $attempts, false );
		$backoff = 5 * MINUTE_IN_SECONDS * (int) pow( 3, $attempts - 1 );
		wp_clear_scheduled_hook( self::EVENT );
		wp_schedule_single_event( time() + $backoff, self::EVENT );
		return $retry;
	}
}
