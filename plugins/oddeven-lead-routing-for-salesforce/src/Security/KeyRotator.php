<?php
/**
 * Encryption key rotation.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

use OddevenLeadRouting\Data\ColumnFormats;
use OddevenLeadRouting\Data\QueryBuilder;
use OddevenLeadRouting\Data\Schema;
use OddevenLeadRouting\Support\Result;
use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rewrites the plugin's own tables; a cached read during a rotation would be actively wrong.

/**
 * Re-encrypts every stored secret from one key to another.
 *
 * Rotation is the operation people get wrong once and remember forever, so this class
 * is built around four properties:
 *
 * 1. **Resumable.** Each value is examined before it is touched. A row already
 *    carrying the new key's fingerprint is skipped, so a rotation interrupted halfway
 *    can simply be run again.
 * 2. **Countable before it runs.** {@see self::plan()} reports what will change and
 *    what cannot be read, without writing anything. `--dry-run` is that plan.
 * 3. **Honest about what it cannot do.** A value encrypted under some third key is
 *    reported, not skipped silently and not destroyed.
 * 4. **Identity preserving.** The identity key is re-wrapped, never replaced, so
 *    every `subject_hash` still matches afterwards and erasure requests keep working.
 *
 * What gets rotated: the three secret columns on connections, and the retained
 * payloads on submissions.
 */
final class KeyRotator {

	/**
	 * Rows fetched per batch.
	 */
	private const BATCH = 100;

	/**
	 * Connection columns holding an envelope.
	 */
	private const CONNECTION_SECRETS = array( 'client_secret_enc', 'access_token_enc', 'refresh_token_enc' );

	/**
	 * WordPress database handle.
	 *
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * Service holding the key the data is currently encrypted with.
	 *
	 * @var Encryption
	 */
	private $old;

	/**
	 * Service holding the key the data should end up encrypted with.
	 *
	 * @var Encryption
	 */
	private $new_key;

	/**
	 * Constructor.
	 *
	 * @param wpdb       $wpdb    WordPress database handle.
	 * @param Encryption $old     Service holding the previous key.
	 * @param Encryption $new_key Service holding the new key.
	 */
	public function __construct( wpdb $wpdb, Encryption $old, Encryption $new_key ) {
		$this->wpdb    = $wpdb;
		$this->old     = $old;
		$this->new_key = $new_key;
	}

	/**
	 * Check that a rotation is possible before attempting one.
	 *
	 * @return Result Success value is null; failures explain what to fix.
	 */
	public function check(): Result {
		if ( ! $this->old->is_available() ) {
			return Result::fail(
				'old_key_invalid',
				__( 'The supplied old key is not a valid 32 byte key.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( ! $this->new_key->is_available() ) {
			return Result::fail(
				'new_key_invalid',
				__( 'No usable current key. Define LBSF_ENCRYPTION_KEY in wp-config.php first.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( hash_equals( $this->old->get_key_fingerprint(), $this->new_key->get_key_fingerprint() ) ) {
			return Result::fail(
				'keys_identical',
				__( 'The old and current keys are the same, so there is nothing to rotate.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		return Result::ok();
	}

	/**
	 * Report what a rotation would do, without changing anything.
	 *
	 * @return array<string, int>
	 */
	public function plan(): array {
		return $this->run( true );
	}

	/**
	 * Re-encrypt everything from the old key to the new one.
	 *
	 * @return Result Success value is a counts array. Fails only when the keys
	 *                themselves are unusable.
	 */
	public function rotate(): Result {
		$check = $this->check();

		if ( $check->is_error() ) {
			return $check;
		}

		$counts = $this->run( false );

		try {
			$counts['identity_key_rewrapped'] = IdentityKey::rewrap( $this->old, $this->new_key ) ? 1 : 0;
		} catch ( EncryptionException $exception ) {
			// The secrets are rotated; the identity key is not. Say so rather than
			// reporting a clean run, because every subject_hash now depends on a key
			// that can no longer be unwrapped.
			return Result::fail(
				'identity_key_rewrap_failed',
				__( 'Secrets were rotated, but the identity key could not be re-wrapped. GDPR erasure lookups will fail until this is resolved.', 'oddeven-lead-routing-for-salesforce' ),
				$counts
			);
		}

		return Result::ok( $counts );
	}

	/**
	 * Walk every encrypted value, optionally without writing.
	 *
	 * @param bool $dry_run Whether to leave the data untouched.
	 * @return array<string, int>
	 */
	private function run( bool $dry_run ): array {
		$counts = array(
			'connections_total'      => 0,
			'connections_rotated'    => 0,
			'connections_skipped'    => 0,
			'connections_unreadable' => 0,
			'secrets_rotated'        => 0,
			'payloads_total'         => 0,
			'payloads_rotated'       => 0,
			'payloads_skipped'       => 0,
			'payloads_unreadable'    => 0,
		);

		$this->rotate_connections( $counts, $dry_run );
		$this->rotate_payloads( $counts, $dry_run );

		return $counts;
	}

	/**
	 * Re-encrypt the secret columns of every connection.
	 *
	 * @param array<string, int> $counts  Running totals, modified in place.
	 * @param bool               $dry_run Whether to leave the data untouched.
	 * @return void
	 */
	private function rotate_connections( array &$counts, bool $dry_run ): void {
		foreach ( $this->each_row( Schema::TABLE_CONNECTIONS ) as $row ) {
			++$counts['connections_total'];

			$id = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;

			if ( 0 === $id ) {
				continue;
			}

			$update     = array();
			$unreadable = false;

			foreach ( self::CONNECTION_SECRETS as $column ) {
				$value = $row[ $column ] ?? null;

				if ( ! is_string( $value ) || '' === $value ) {
					continue;
				}

				$rewritten = $this->reencrypt( $value );

				if ( 'unreadable' === $rewritten['state'] ) {
					$unreadable = true;
					continue;
				}

				if ( 'rotated' === $rewritten['state'] ) {
					$update[ $column ] = $rewritten['value'];
					++$counts['secrets_rotated'];
				}
			}

			if ( $unreadable ) {
				++$counts['connections_unreadable'];
				continue;
			}

			if ( array() === $update ) {
				++$counts['connections_skipped'];
				continue;
			}

			++$counts['connections_rotated'];

			if ( $dry_run ) {
				continue;
			}

			$update['key_source']      = $this->new_key->get_key_source();
			$update['key_fingerprint'] = $this->new_key->get_key_fingerprint();
			$update['updated_at']      = gmdate( 'Y-m-d H:i:s' );

			$this->wpdb->update(
				Schema::table( Schema::TABLE_CONNECTIONS ),
				$update,
				array( 'id' => $id ),
				ColumnFormats::for_columns( Schema::TABLE_CONNECTIONS, $update ),
				array( '%d' )
			);
		}
	}

	/**
	 * Re-encrypt every retained submission payload.
	 *
	 * @param array<string, int> $counts  Running totals, modified in place.
	 * @param bool               $dry_run Whether to leave the data untouched.
	 * @return void
	 */
	private function rotate_payloads( array &$counts, bool $dry_run ): void {
		foreach ( $this->each_row( Schema::TABLE_SUBMISSIONS, 'payload_enc' ) as $row ) {
			$id      = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;
			$payload = $row['payload_enc'] ?? null;

			if ( 0 === $id || ! is_string( $payload ) || '' === $payload ) {
				continue;
			}

			++$counts['payloads_total'];

			$rewritten = $this->reencrypt( $payload );

			if ( 'unreadable' === $rewritten['state'] ) {
				++$counts['payloads_unreadable'];
				continue;
			}

			if ( 'skipped' === $rewritten['state'] ) {
				++$counts['payloads_skipped'];
				continue;
			}

			++$counts['payloads_rotated'];

			if ( $dry_run ) {
				continue;
			}

			$update = array( 'payload_enc' => $rewritten['value'] );

			$this->wpdb->update(
				Schema::table( Schema::TABLE_SUBMISSIONS ),
				$update,
				array( 'id' => $id ),
				ColumnFormats::for_columns( Schema::TABLE_SUBMISSIONS, $update ),
				array( '%d' )
			);
		}
	}

	/**
	 * Decide what should happen to one stored envelope.
	 *
	 * @param string $envelope Stored ciphertext.
	 * @return array{state: string, value: string} State is `rotated`, `skipped` or
	 *                                             `unreadable`.
	 */
	private function reencrypt( string $envelope ): array {
		$fingerprint = Encryption::fingerprint_in_envelope( $envelope );

		// Already on the new key. This is what makes an interrupted rotation safe to
		// re-run: the second pass is a no-op over everything the first pass finished.
		if ( '' !== $fingerprint && hash_equals( $this->new_key->get_key_fingerprint(), $fingerprint ) ) {
			return array(
				'state' => 'skipped',
				'value' => $envelope,
			);
		}

		try {
			return array(
				'state' => 'rotated',
				'value' => $this->new_key->encrypt( $this->old->decrypt( $envelope ) ),
			);
		} catch ( EncryptionException $exception ) {
			// Encrypted under neither key, or corrupt. Reported and left exactly as it
			// is: overwriting it would destroy the only copy.
			return array(
				'state' => 'unreadable',
				'value' => $envelope,
			);
		}
	}

	/**
	 * Yield every row of a table in batches.
	 *
	 * Paged by offset, and stopped as soon as a page yields no row it has not already
	 * seen. Without that guard a handle that ignores the offset would loop forever.
	 *
	 * @param string      $table        Unprefixed table name.
	 * @param string|null $not_null_column Only rows where this column is set.
	 * @return \Generator<int, array<string, mixed>>
	 */
	private function each_row( string $table, ?string $not_null_column = null ): \Generator {
		$offset = 0;
		$seen   = array();

		while ( true ) {
			$query = QueryBuilder::from( $table )->order_by( 'id' )->limit( self::BATCH )->offset( $offset );

			if ( null !== $not_null_column ) {
				$query->where_null( $not_null_column, false );
			}

			$rows     = $query->get_rows( $this->wpdb );
			$progress = false;

			foreach ( $rows as $row ) {
				$id = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;

				if ( isset( $seen[ $id ] ) ) {
					continue;
				}

				$seen[ $id ] = true;
				$progress    = true;

				yield $row;
			}

			if ( ! $progress || count( $rows ) < self::BATCH ) {
				return;
			}

			$offset += self::BATCH;
		}
	}
}
