<?php
/**
 * Queue persistence.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Queue;

use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;
use IaraNativeAISocialMediaAutoPoster\Support\Diagnostics;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Repository {
	/**
	 * Queue table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'inaismap_jobs';
	}

	/**
	 * Insert a unique job.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $network      Network key.
	 * @param string $version_seed Post version marker.
	 * @param bool   $force        Make a distinct manual job.
	 * @return bool True if inserted.
	 */
	public function enqueue( $post_id, $network, $version_seed, $force = false ) {
		global $wpdb;
		$now   = current_time( 'mysql', true );
		$seed  = $force ? $version_seed . '|' . wp_generate_uuid4() : $version_seed;
		$hash  = hash( 'sha256', $post_id . '|' . $network . '|' . $seed );
		$table = self::table_name();

		$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This atomic queue insert must use the custom queue table.
			$wpdb->prepare(
				"INSERT IGNORE INTO %i (post_id, network, status, attempts, next_attempt_gmt, payload_hash, created_gmt, updated_gmt) VALUES (%d, %s, 'pending', 0, %s, %s, %s, %s)",
				$table,
				(int) $post_id,
				sanitize_key( $network ),
				$now,
				$hash,
				$now,
				$now
			)
		);
		return 1 === $result;
	}

	/**
	 * Recover stale jobs and atomically claim the next runnable item.
	 *
	 * @return array|null
	 */
	public function claim_next() {
		global $wpdb;
		$table        = self::table_name();
		$now          = current_time( 'mysql', true );
		$stale_before = gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS );

		// A confirmed remote ID is a durable receipt, so finalize it before considering retries.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recover confirmed receipts after interrupted local completion.
			$wpdb->prepare(
				"UPDATE %i SET status = 'success', last_error = NULL, updated_gmt = %s WHERE status = 'processing' AND remote_id IS NOT NULL AND remote_id <> '' AND updated_gmt < %s",
				$table,
				$now,
				$stale_before
			)
		);

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recover abandoned queue claims atomically.
			$wpdb->prepare(
				"UPDATE %i SET status = 'uncertain', next_attempt_gmt = %s, last_error = %s, updated_gmt = %s WHERE status = 'processing' AND updated_gmt < %s",
				$table,
				$now,
				__( 'Interrupted worker: publication might already have occurred. Review the network before requeuing.', 'iara-native-ai-social-media-auto-poster' ),
				$now,
				$stale_before
			)
		);

		$job = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the next job from the private queue table.
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status IN ('pending','retry') AND next_attempt_gmt <= %s ORDER BY id ASC LIMIT 1",
				$table,
				$now
			),
			ARRAY_A
		);
		if ( ! is_array( $job ) ) {
			return null;
		}

		$updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap claim on the custom queue table.
			$wpdb->prepare(
				"UPDATE %i SET status = 'processing', attempts = attempts + 1, updated_gmt = %s WHERE id = %d AND status IN ('pending','retry')",
				$table,
				$now,
				(int) $job['id']
			)
		);
		return 1 === $updated ? $job : null;
	}

	/**
	 * Record a provider-confirmed receipt before finalizing a job.
	 * A restart can then finalize the already-published item without re-posting it.
	 *
	 * @param int    $id        Queue job ID.
	 * @param string $remote_id Provider-confirmed remote ID or AT URI.
	 * @return void
	 */
	public function record_receipt( $id, $remote_id ) {
		global $wpdb;
		if ( '' === (string) $remote_id ) {
			return;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Durable local acknowledgment for crash-safe publishing.
			self::table_name(),
			array( 'remote_id' => sanitize_text_field( (string) $remote_id ), 'updated_gmt' => current_time( 'mysql', true ) ),
			array( 'id' => (int) $id, 'status' => 'processing' ),
			array( '%s', '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Mark successful.
	 *
	 * @param int    $id        Job ID.
	 * @param string $remote_id Remote post ID.
	 * @return void
	 */
	public function succeed( $id, $remote_id ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table_name(),
			array(
				'status'      => 'success',
				'remote_id'   => $remote_id,
				'last_error'  => null,
				'updated_gmt' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark a job as intentionally skipped.
	 *
	 * @param int    $id     Job ID.
	 * @param string $reason Human-readable reason.
	 * @return void
	 */
	public function skip( $id, $reason ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table_name(),
			array(
				'status'      => 'skipped',
				'last_error'  => sanitize_text_field( $reason ),
				'updated_gmt' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark a processing failure, with retry when applicable.
	 *
	 * @param int       $id           Job ID.
	 * @param int       $attempts     Attempt count including current attempt.
	 * @param Throwable $error        Exception.
	 * @param int       $max_attempts Maximum attempts.
	 * @return void
	 */
	public function fail( $id, $attempts, $error, $max_attempts ) {
		global $wpdb;
		$uncertain = $error instanceof RemoteException && $error->is_uncertain();
		$retryable = ! ( $error instanceof RemoteException ) || $error->is_retryable();
		$final     = ! $retryable || $attempts >= $max_attempts;
		$delay     = min( 6 * HOUR_IN_SECONDS, pow( 2, max( 0, $attempts - 1 ) ) * MINUTE_IN_SECONDS );
		if ( $error instanceof RemoteException ) {
			$delay = max( $delay, $error->retry_after() );
		}
		$message = Diagnostics::failure( $error );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table_name(),
			array(
				'status'           => $uncertain ? 'uncertain' : ( $final ? 'failed' : 'retry' ),
				'attempts'         => (int) $attempts,
				'next_attempt_gmt' => gmdate( 'Y-m-d H:i:s', time() + (int) $delay ),
				'last_error'       => $message,
				'updated_gmt'      => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Retry a failed job immediately.
	 *
	 * @param int $id Job ID.
	 * @return bool
	 */
	public function retry_now( $id, $reviewed = false ) {
		global $wpdb;
		$table = self::table_name();
		$now   = current_time( 'mysql', true );
		$states = $reviewed ? "'failed','retry','uncertain'" : "'failed','retry'";
		$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Status-constrained manual retry of the plugin's own job table.
			$wpdb->prepare(
				"UPDATE %i SET status = 'retry', attempts = 0, next_attempt_gmt = %s, last_error = NULL, updated_gmt = %s WHERE id = %d AND status IN ({$states})",
				$table,
				$now,
				$now,
				(int) $id
			)
		);
		return 1 === $result;
	}

	/**
	 * Check whether another runnable job needs its own background cron tick.
	 * Future retries are handled by the existing five-minute recovery event.
	 *
	 * @return bool
	 */
	public function has_due() {
		global $wpdb;
		$due = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Small indexed lookup on the private queue table.
			$wpdb->prepare(
				"SELECT id FROM %i WHERE status IN ('pending','retry') AND next_attempt_gmt <= %s LIMIT 1",
				self::table_name(),
				current_time( 'mysql', true )
			)
		);
		return null !== $due;
	}

	/**
	 * Recent queue entries.
	 *
	 * @param int $limit Number of jobs.
	 * @return array
	 */
	public function recent( $limit = 50 ) {
		global $wpdb;
		$table = self::table_name();
		$limit = max( 1, min( 100, (int) $limit ) );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recent private queue entries, bounded to 100 rows.
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, $limit ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
