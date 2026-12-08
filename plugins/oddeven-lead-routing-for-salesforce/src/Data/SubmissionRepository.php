<?php
/**
 * Submission queue and result store.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

use OddevenLeadRouting\Contracts\EncryptionInterface;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Security\EncryptionException;
use OddevenLeadRouting\Security\IdentityKey;
use OddevenLeadRouting\Support\Result;
use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables have no core API, and queue state must never be served from a cache.

/**
 * Reads and writes the submissions table, which is both the queue and the result
 * store.
 *
 * The pipeline's central invariant lives here: {@see self::enqueue()} writes the row
 * with status `pending` before anything is dispatched, so a submission survives a
 * Salesforce outage, a fatal error in a worker, or a deploy. Salesforce is never
 * called from the request that captured the form.
 *
 * Rows are keyed by two unique columns. `uuid` identifies the submission for logs
 * and support. `idempotency_key` is derived from the feed and the submission content
 * so that a double POST cannot create two Salesforce records.
 */
final class SubmissionRepository {

	/**
	 * Statuses that a worker may pick up.
	 */
	private const RETRYABLE_STATUSES = array( Submission::STATUS_PENDING, Submission::STATUS_FAILED );

	/**
	 * WordPress database handle.
	 *
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * Secret encryption service, used for the optional payload column.
	 *
	 * @var EncryptionInterface
	 */
	private $encryption;

	/**
	 * Constructor.
	 *
	 * @param wpdb                $wpdb       WordPress database handle.
	 * @param EncryptionInterface $encryption Secret encryption service.
	 */
	public function __construct( wpdb $wpdb, EncryptionInterface $encryption ) {
		$this->wpdb       = $wpdb;
		$this->encryption = $encryption;
	}

	/**
	 * Persist a captured submission as pending work.
	 *
	 * Called synchronously from the form request; it performs one INSERT and nothing
	 * else. Dispatch is scheduled by the caller afterwards, through Action Scheduler.
	 *
	 * The payload is **always** stored, encrypted. It is not a diagnostic copy at this
	 * point, it is the work: the row is all the worker will have when it runs minutes
	 * or hours later, and the original request is long gone. The
	 * payload-logging setting governs how long the payload is *kept after delivery*,
	 * not whether it exists while the submission is pending, and
	 * {@see self::clear_payload()} is what enforces that once the row reaches a
	 * terminal state.
	 *
	 * Failing to encrypt therefore fails the enqueue. Storing a row that can never be
	 * delivered would be worse than telling the caller now.
	 *
	 * @param Submission $submission      Captured submission.
	 * @param int        $feed_id         Feed that matched.
	 * @param string     $payload         JSON payload to deliver.
	 * @param string     $idempotency_key Windowed key identifying this submission event.
	 * The row gets its own uuid rather than the submission's. One submission can match
	 * several feeds -- create a Lead and a custom object from the same form -- and each
	 * match is a separate delivery with its own status, attempts and retry schedule.
	 * Reusing the submission's uuid across those rows collides on the unique index, so
	 * only the first feed was ever queued and the rest failed with a database error
	 * that surfaced nowhere the administrator would look.
	 *
	 * @return Result Success value is the submission id as an int. Context carries the
	 *                row `uuid`, which is what the queue schedules on. When the same
	 *                event was already queued, the existing id is returned and the
	 *                context carries `duplicate => true`.
	 */
	public function enqueue( Submission $submission, int $feed_id, string $payload, string $idempotency_key ): Result {
		$wpdb = $this->wpdb;

		$existing = $this->find_id_by_idempotency_key( $idempotency_key );

		if ( null !== $existing ) {
			return Result::ok( $existing, array( 'duplicate' => true ) );
		}

		try {
			$payload_enc = $this->encryption->encrypt( $payload );
		} catch ( EncryptionException $exception ) {
			return Result::fail(
				'encrypt_failed',
				__( 'The submission could not be encrypted, so it was not queued.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$now  = gmdate( 'Y-m-d H:i:s' );
		$uuid = wp_generate_uuid4();

		// Failing to encrypt the label must not fail the enqueue. It is a convenience
		// for a listing screen; the submission is the thing that matters.
		$label = $submission->get_subject_label();

		try {
			$label_enc = '' === $label ? null : $this->encryption->encrypt( $label );
		} catch ( EncryptionException $exception ) {
			$label_enc = null;
		}

		// subject_hash has existed since 1.1.0 and was never written, which quietly
		// meant erasure could not find anything. It is keyed with the identity key
		// precisely so it survives an encryption key rotation, and it is what makes an
		// encrypted label searchable at all: the column cannot be matched with LIKE,
		// but an exact address can be hashed and compared.
		$email = $submission->get_subject_email();

		try {
			$subject_hash = '' === $email ? null : IdentityKey::hash( $email, $this->encryption );
		} catch ( EncryptionException $exception ) {
			$subject_hash = null;
		}

		$data = array(
			'uuid'              => $uuid,
			'feed_id'           => $feed_id,
			'status'            => Submission::STATUS_PENDING,
			'attempts'          => 0,
			'next_attempt_at'   => $now,
			'payload_enc'       => $payload_enc,
			'idempotency_key'   => $idempotency_key,
			'subject_label_enc' => $label_enc,
			'subject_hash'      => $subject_hash,
			'created_at'        => $now,
			'updated_at'        => $now,
		);

		$inserted = $wpdb->insert(
			Schema::table( Schema::TABLE_SUBMISSIONS ),
			$data,
			ColumnFormats::for_columns( Schema::TABLE_SUBMISSIONS, $data )
		);

		if ( false === $inserted ) {
			// A concurrent identical POST can win the race on the unique key.
			$existing = $this->find_id_by_idempotency_key( $idempotency_key );

			if ( null !== $existing ) {
				return Result::ok( $existing, array( 'duplicate' => true ) );
			}

			return Result::fail( 'db_insert_failed', $wpdb->last_error );
		}

		return Result::ok( (int) $wpdb->insert_id, array( 'uuid' => $uuid ) );
	}

	/**
	 * Fetch one submission row.
	 *
	 * Returns the raw row rather than a DTO: the queue row is storage state, not a
	 * domain object, and every consumer needs a different subset of it.
	 *
	 * @param int $id Submission id.
	 * @return array<string, mixed>|null Null when the row does not exist.
	 */
	public function find( int $id ): ?array {
		$wpdb = $this->wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				$id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		/** @var array<string, mixed> $row */
		return $row;
	}

	/**
	 * Fetch one submission row by uuid.
	 *
	 * @param string $uuid Submission uuid.
	 * @return array<string, mixed>|null Null when the row does not exist.
	 */
	public function find_by_uuid( string $uuid ): ?array {
		$wpdb = $this->wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE uuid = %s',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				$uuid
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		/** @var array<string, mixed> $row */
		return $row;
	}

	/**
	 * List submission rows for an admin screen.
	 *
	 * @param array<string, mixed> $args Optional `status`, `feed_id`, `limit`, `offset`.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_all( array $args = array() ): array {
		$query = QueryBuilder::from( Schema::TABLE_SUBMISSIONS );

		if ( isset( $args['status'] ) && is_string( $args['status'] ) && '' !== $args['status'] ) {
			$query->where( 'status', $args['status'] );
		}

		if ( isset( $args['feed_id'] ) && is_numeric( $args['feed_id'] ) ) {
			$query->where( 'feed_id', (int) $args['feed_id'] );
		}

		if ( isset( $args['since'] ) && is_string( $args['since'] ) && '' !== $args['since'] ) {
			$query->where( 'created_at', $args['since'], '>=' );
		}

		// Matching an exact address rather than a substring is not a shortcut: the
		// label is encrypted, so LIKE has nothing to match against. The hash is what
		// makes any lookup possible at all.
		if ( isset( $args['subject_hash'] ) && is_string( $args['subject_hash'] ) && '' !== $args['subject_hash'] ) {
			$query->where( 'subject_hash', $args['subject_hash'] );
		}

		$query->order_by(
			isset( $args['orderby'] ) && is_string( $args['orderby'] ) ? $args['orderby'] : 'id',
			isset( $args['order'] ) && is_string( $args['order'] ) ? $args['order'] : QueryBuilder::DESC,
			'id'
		);

		$query->limit( isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? (int) $args['limit'] : 50 );
		$query->offset( isset( $args['offset'] ) && is_numeric( $args['offset'] ) ? (int) $args['offset'] : 0 );

		return $query->get_rows( $this->wpdb );
	}

	/**
	 * Ids of submissions that are due for an attempt.
	 *
	 * Covered by the `status_next` index. Used by the scheduled sweeper that
	 * recovers work whose scheduled action was lost.
	 *
	 * @param int $limit Maximum number of ids to return.
	 * @return array<int, int>
	 */
	public function find_due( int $limit = 50 ): array {
		$ids = QueryBuilder::from( Schema::TABLE_SUBMISSIONS )
			->where_in( 'status', self::RETRYABLE_STATUSES )
			->where_null( 'next_attempt_at', false )
			->where( 'next_attempt_at', gmdate( 'Y-m-d H:i:s' ), '<=' )
			->order_by( 'next_attempt_at' )
			->limit( $limit )
			->get_column( $this->wpdb, 'id' );

		return array_map( 'intval', $ids );
	}

	/**
	 * Atomically take ownership of a submission for one attempt.
	 *
	 * The status guard in the WHERE clause is what makes this safe when two workers
	 * pick up the same submission: exactly one UPDATE affects a row.
	 *
	 * @param int $id Submission id.
	 * @return bool True when this caller owns the submission.
	 */
	public function claim( int $id ): bool {
		$wpdb = $this->wpdb;

		$claimed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, attempts = attempts + 1, next_attempt_at = NULL, updated_at = %s WHERE id = %d AND status IN ( %s, %s )',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				Submission::STATUS_PROCESSING,
				gmdate( 'Y-m-d H:i:s' ),
				$id,
				self::RETRYABLE_STATUSES[0],
				self::RETRYABLE_STATUSES[1]
			)
		);

		return is_numeric( $claimed ) && (int) $claimed > 0;
	}

	/**
	 * Record a successful delivery.
	 *
	 * @param int         $id           Submission id.
	 * @param string|null $sf_record_id Salesforce record id, when the protocol returns one.
	 * @param string|null $response     Response body to retain, already redacted.
	 * @return Result Success value is null.
	 */
	public function mark_success( int $id, ?string $sf_record_id = null, ?string $response = null ): Result {
		$now = gmdate( 'Y-m-d H:i:s' );

		return $this->update_row(
			$id,
			array(
				'status'          => Submission::STATUS_SUCCESS,
				'sf_record_id'    => $sf_record_id,
				'response'        => $response,
				'error_code'      => null,
				'error_message'   => null,
				'next_attempt_at' => null,
				'completed_at'    => $now,
				'updated_at'      => $now,
			)
		);
	}

	/**
	 * Record a submission that Test Mode processed but did not send.
	 *
	 * The preview is the wire payload, so it is the visitor's personal data rearranged
	 * into Salesforce's field names, and it is encrypted for the same reason the
	 * submission payload is. Nothing about Test Mode makes that data less personal.
	 *
	 * `payload_enc` is deliberately left intact: switching the feed to live and
	 * replaying is how a validated mapping goes into production, and that needs the
	 * original submission.
	 *
	 * @param int                  $id      Submission id.
	 * @param array<string, mixed> $preview Wire payload the transport would have sent.
	 * @return Result Success value is null.
	 */
	public function mark_test( int $id, array $preview ): Result {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$json = wp_json_encode( $preview );

		try {
			$stored = is_string( $json ) ? $this->encryption->encrypt( $json ) : null;
		} catch ( EncryptionException $exception ) {
			// A preview that cannot be encrypted is simply not stored. The run still
			// counts as a test, because the transport did its work and sent nothing --
			// which is the guarantee that matters.
			$stored = null;
		}

		return $this->update_row(
			$id,
			array(
				'status'          => Submission::STATUS_TEST,
				'response'        => $stored,
				'error_code'      => null,
				'error_message'   => null,
				'next_attempt_at' => null,
				'completed_at'    => $now,
				'updated_at'      => $now,
			)
		);
	}

	/**
	 * Decrypt the display label for a submission row.
	 *
	 * Takes the row rather than an id because the Activity screen has already loaded
	 * every row it is about to render, and a query per row to decrypt a table cell
	 * would be a listing screen that gets slower the more it shows.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return string Empty when there is nothing readable.
	 */
	public function subject_label( array $row ): string {
		if ( ! isset( $row['subject_label_enc'] ) || ! is_string( $row['subject_label_enc'] ) || '' === $row['subject_label_enc'] ) {
			return '';
		}

		try {
			return $this->encryption->decrypt( $row['subject_label_enc'] );
		} catch ( EncryptionException $exception ) {
			// A label written under a key we no longer hold is not worth an error on a
			// listing screen. The row still shows everything else it knows.
			return '';
		}
	}

	/**
	 * Decrypt the Test Mode preview for one submission.
	 *
	 * @param int $id Submission id.
	 * @return array<string, mixed>|null Null when there is no readable preview.
	 */
	public function get_test_preview( int $id ): ?array {
		$row = $this->find( $id );

		if ( null === $row || ! isset( $row['response'] ) || ! is_string( $row['response'] ) || '' === $row['response'] ) {
			return null;
		}

		try {
			$decoded = json_decode( $this->encryption->decrypt( $row['response'] ), true );
		} catch ( EncryptionException $exception ) {
			return null;
		}

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Record a failed attempt that will be retried.
	 *
	 * The attempt counter is incremented by {@see self::claim()}, not here, so that
	 * a worker that dies mid attempt still counts.
	 *
	 * @param int         $id              Submission id.
	 * @param string      $error_code      Stable machine readable code.
	 * @param string      $error_message   Human readable message.
	 * @param string|null $next_attempt_at When to retry, as a UTC datetime string.
	 * @return Result Success value is null.
	 */
	public function mark_failed( int $id, string $error_code, string $error_message, ?string $next_attempt_at ): Result {
		return $this->update_row(
			$id,
			array(
				'status'          => Submission::STATUS_FAILED,
				'error_code'      => $error_code,
				'error_message'   => $error_message,
				'next_attempt_at' => $next_attempt_at,
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Move a submission to the dead letter state.
	 *
	 * Terminal: no further automatic attempt is made. An administrator can requeue it
	 * from the submissions screen.
	 *
	 * @param int    $id            Submission id.
	 * @param string $error_code    Stable machine readable code.
	 * @param string $error_message Human readable message.
	 * @return Result Success value is null.
	 */
	public function mark_dead( int $id, string $error_code, string $error_message ): Result {
		$now = gmdate( 'Y-m-d H:i:s' );

		return $this->update_row(
			$id,
			array(
				'status'          => Submission::STATUS_DEAD,
				'error_code'      => $error_code,
				'error_message'   => $error_message,
				'next_attempt_at' => null,
				'completed_at'    => $now,
				'updated_at'      => $now,
			)
		);
	}

	/**
	 * Return a failed or dead submission to the queue.
	 *
	 * @param int $id Submission id.
	 * @return Result Success value is null.
	 */
	public function requeue( int $id ): Result {
		$now = gmdate( 'Y-m-d H:i:s' );

		return $this->update_row(
			$id,
			array(
				'status'          => Submission::STATUS_PENDING,
				'next_attempt_at' => $now,
				'completed_at'    => null,
				'updated_at'      => $now,
			)
		);
	}

	/**
	 * Decrypt the retained payload of one submission.
	 *
	 * @param int $id Submission id.
	 * @return Result Success value is the payload JSON string. Fails with
	 *                `not_found`, `no_payload` or `decrypt_failed`.
	 */
	public function get_payload( int $id ): Result {
		$row = $this->find( $id );

		if ( null === $row ) {
			return Result::fail( 'not_found', __( 'Submission not found.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$payload_enc = $row['payload_enc'] ?? null;

		if ( ! is_string( $payload_enc ) || '' === $payload_enc ) {
			return Result::fail( 'no_payload', __( 'No payload was retained for this submission.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		try {
			return Result::ok( $this->encryption->decrypt( $payload_enc ) );
		} catch ( EncryptionException $exception ) {
			return Result::fail(
				'decrypt_failed',
				__( 'The retained payload could not be decrypted. The encryption key has changed.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'submission_id' => $id )
			);
		}
	}

	/**
	 * Row counts grouped by status.
	 *
	 * @return array<string, int>
	 */
	/**
	 * Row counts by status, limited to a recent window.
	 *
	 * Separate from {@see self::count_by_status()} because the dashboard question is
	 * not "how many have ever failed" but "is this working today". A lifetime total
	 * that includes a mapping fixed three weeks ago reports a problem that no longer
	 * exists, and an indicator that cries wolf gets ignored.
	 *
	 * @param int $hours Window length in hours.
	 * @return array<string, int>
	 */
	public function count_by_status_since( int $hours = 24 ): array {
		$wpdb = $this->wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT status, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY status',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				gmdate( 'Y-m-d H:i:s', time() - ( max( 1, $hours ) * HOUR_IN_SECONDS ) )
			),
			ARRAY_A
		);

		$counts = array();

		if ( ! is_array( $rows ) ) {
			return $counts;
		}

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['status'], $row['total'] ) && is_scalar( $row['status'] ) ) {
				$counts[ (string) $row['status'] ] = is_numeric( $row['total'] ) ? (int) $row['total'] : 0;
			}
		}

		return $counts;
	}

	/**
	 * Hash an address the same way {@see self::enqueue()} does, for lookup.
	 *
	 * @param string $email Address to look for.
	 * @return string Empty when it could not be hashed.
	 */
	public function subject_hash_for( string $email ): string {
		$email = strtolower( trim( $email ) );

		if ( '' === $email ) {
			return '';
		}

		try {
			return IdentityKey::hash( $email, $this->encryption );
		} catch ( EncryptionException $exception ) {
			return '';
		}
	}

	/**
	 * Delivery statistics per feed over a recent window.
	 *
	 * One query for the whole Forms screen rather than a handful per row. A listing
	 * that issues queries per row gets slower the more it has to show, which is
	 * precisely backwards.
	 *
	 * The window matters as much as the numbers. "How many have ever failed" includes
	 * a mapping fixed three weeks ago and reports a problem that no longer exists; a
	 * screen that cries wolf is one nobody reads.
	 *
	 * @param int $days Window length in days.
	 * @return array<int, array<string, int>> Feed id to status counts.
	 */
	public function stats_by_feed_since( int $days = 7 ): array {
		$wpdb = $this->wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT feed_id, status, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY feed_id, status',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				gmdate( 'Y-m-d H:i:s', time() - ( max( 1, $days ) * DAY_IN_SECONDS ) )
			),
			ARRAY_A
		);

		$stats = array();

		if ( ! is_array( $rows ) ) {
			return $stats;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['feed_id'], $row['status'], $row['total'] ) ) {
				continue;
			}

			$stats[ (int) $row['feed_id'] ][ (string) $row['status'] ] = (int) $row['total'];
		}

		return $stats;
	}

	/**
	 * When each feed last delivered something.
	 *
	 * Separate from the counts because "nothing in seven days" and "never" are
	 * different states, and a form that has not fired since March is worth noticing
	 * even when the window is empty.
	 *
	 * @return array<int, string> Feed id to UTC datetime.
	 */
	public function last_delivery_by_feed(): array {
		$wpdb = $this->wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT feed_id, MAX(completed_at) AS last_at FROM %i WHERE status = %s AND completed_at IS NOT NULL GROUP BY feed_id',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				Submission::STATUS_SUCCESS
			),
			ARRAY_A
		);

		$last = array();

		if ( ! is_array( $rows ) ) {
			return $last;
		}

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['feed_id'], $row['last_at'] ) && is_string( $row['last_at'] ) ) {
				$last[ (int) $row['feed_id'] ] = $row['last_at'];
			}
		}

		return $last;
	}

	/**
	 * Row counts grouped by status, over all time.
	 *
	 * @return array<string, int>
	 */
	public function count_by_status(): array {
		$wpdb = $this->wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT status, COUNT(*) AS total FROM %i GROUP BY status',
				Schema::table( Schema::TABLE_SUBMISSIONS )
			),
			ARRAY_A
		);

		$counts = array();

		if ( ! is_array( $rows ) ) {
			return $counts;
		}

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['status'], $row['total'] ) && is_scalar( $row['status'] ) ) {
				$counts[ (string) $row['status'] ] = is_numeric( $row['total'] ) ? (int) $row['total'] : 0;
			}
		}

		return $counts;
	}

	/**
	 * Dead rows that still hold a payload, and are therefore actually replayable.
	 *
	 * Distinct from the dead count in {@see self::count_by_status()} on purpose. Once
	 * the retention sweep clears a payload the row stays in the dead-letter queue as
	 * history, but there is nothing left to send. Counting those as replayable is how
	 * a bulk control ends up promising work it cannot do.
	 *
	 * @return int
	 */
	public function count_replayable_dead(): int {
		$wpdb = $this->wpdb;

		$total = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE status = %s AND payload_enc IS NOT NULL AND payload_enc <> %s',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				Submission::STATUS_DEAD,
				''
			)
		);

		return is_numeric( $total ) ? (int) $total : 0;
	}

	/**
	 * Drop retained payloads older than the retention window.
	 *
	 * Rows are kept, only the encrypted payload column is cleared, so delivery
	 * history and troubleshooting metadata survive the purge.
	 *
	 * Restricted to terminal rows for the same reason
	 * {@see self::delete_completed_before()} is: a payload is not a copy of the work,
	 * it *is* the work, and clearing it from a submission still waiting to be
	 * delivered would leave a row that can never succeed.
	 *
	 * @param string $before_utc Cut off as a UTC datetime string.
	 * @return int Number of rows cleared.
	 */
	public function purge_payloads_before( string $before_utc ): int {
		$wpdb = $this->wpdb;

		$purged = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET payload_enc = NULL, subject_label_enc = NULL WHERE ( payload_enc IS NOT NULL OR subject_label_enc IS NOT NULL ) AND created_at < %s AND status IN ( %s, %s )',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				$before_utc,
				Submission::STATUS_SUCCESS,
				Submission::STATUS_DEAD
			)
		);

		return is_numeric( $purged ) ? (int) $purged : 0;
	}

	/**
	 * Strip the personal data from named submissions.
	 *
	 * Erasure rather than deletion, and deliberately. The row itself is the record
	 * that a delivery happened, which the site operator needs for their own audit and
	 * which is not the data subject's to remove -- but everything in it that identifies
	 * a person goes: the payload, the label shown on the Activity screen, and the
	 * subject hash that makes the row findable by email at all.
	 *
	 * Clearing the hash last is the point. Once it is gone the row cannot be linked
	 * back to a person by anyone holding the identity key, including us.
	 *
	 * @param array<int, int> $ids Submission ids.
	 * @return int Number of rows changed.
	 */
	public function erase_subject_data( array $ids ): int {
		$wpdb = $this->wpdb;

		$erased = 0;

		foreach ( $ids as $id ) {
			$updated = $wpdb->update(
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				array(
					'payload_enc'       => null,
					'subject_label_enc' => null,
					'subject_hash'      => null,
				),
				array( 'id' => (int) $id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);

			if ( false !== $updated ) {
				++$erased;
			}
		}

		return $erased;
	}

	/**
	 * Delete finished submissions older than the retention window.
	 *
	 * Only terminal rows are removed. Pending, processing and failed work is never
	 * deleted by a retention sweep.
	 *
	 * @param string $before_utc Cut off as a UTC datetime string.
	 * @param int    $limit      Maximum rows per sweep, to keep the query bounded.
	 * @return int Number of rows deleted.
	 */
	public function delete_completed_before( string $before_utc, int $limit = 500 ): int {
		return QueryBuilder::from( Schema::TABLE_SUBMISSIONS )
			->where_in( 'status', array( Submission::STATUS_SUCCESS, Submission::STATUS_DEAD ) )
			->where( 'created_at', $before_utc, '<' )
			->limit( $limit )
			->delete( $this->wpdb );
	}

	/**
	 * Whether a different submission already delivered this exact event.
	 *
	 * Belt and braces. The unique index on `idempotency_key` means only one row can
	 * hold a given key, so today this can only ever match the row being dispatched --
	 * which is why it takes an id to exclude. It is checked anyway because it is one
	 * cheap query standing between a relaxed index, a hand-edited row, or a restored
	 * backup and a duplicate record in somebody's CRM.
	 *
	 * @param string $idempotency_key Key to look for.
	 * @param int    $exclude_id      Submission being dispatched.
	 * @return bool
	 */
	public function has_successful_duplicate( string $idempotency_key, int $exclude_id ): bool {
		$wpdb = $this->wpdb;

		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE idempotency_key = %s AND status = %s AND id <> %d LIMIT 1',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				$idempotency_key,
				Submission::STATUS_SUCCESS,
				$exclude_id
			)
		);

		return is_numeric( $found );
	}

	/**
	 * Drop the stored payload for one submission.
	 *
	 * Called once a submission reaches a terminal state and the site has not opted in
	 * to payload retention. The row, its timestamps and its Salesforce record id
	 * remain; only the personal data goes.
	 *
	 * @param int $id Submission id.
	 * @return Result Success value is null.
	 */
	public function clear_payload( int $id ): Result {
		return $this->update_row( $id, array( 'payload_enc' => null ) );
	}

	/**
	 * Look up an existing submission by its idempotency key.
	 *
	 * @param string $idempotency_key Derived key.
	 * @return int|null
	 */
	private function find_id_by_idempotency_key( string $idempotency_key ): ?int {
		$wpdb = $this->wpdb;

		$id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE idempotency_key = %s',
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				$idempotency_key
			)
		);

		return is_numeric( $id ) ? (int) $id : null;
	}

	/**
	 * Apply a partial update to one row.
	 *
	 * @param int                  $id   Submission id.
	 * @param array<string, mixed> $data Column values to write.
	 * @return Result Success value is null.
	 */
	private function update_row( int $id, array $data ): Result {
		$wpdb = $this->wpdb;

		$updated = $wpdb->update(
			Schema::table( Schema::TABLE_SUBMISSIONS ),
			$data,
			array( 'id' => $id ),
			ColumnFormats::for_columns( Schema::TABLE_SUBMISSIONS, $data ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok();
	}
}
