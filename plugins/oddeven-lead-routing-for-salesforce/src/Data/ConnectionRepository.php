<?php
/**
 * Connection storage.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

use OddevenLeadRouting\Contracts\EncryptionInterface;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Security\EncryptionException;
use OddevenLeadRouting\Support\Redactor;
use OddevenLeadRouting\Support\Result;
use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables have no core API, and connection rows are read once per dispatch rather than per page view.

/**
 * Reads and writes the connections table.
 *
 * This class is the encryption boundary for Salesforce credentials: it encrypts on
 * the way in and decrypts on the way out, so no other layer ever handles ciphertext.
 *
 * Two read paths exist deliberately:
 *
 * - {@see self::get()} returns a Connection with decrypted secrets and is the only
 *   method the auth providers use.
 * - {@see self::find_all()} and {@see self::find()} return Connections with empty
 *   secret fields, for list screens that have no business decrypting anything.
 */
final class ConnectionRepository {

	/**
	 * WordPress database handle.
	 *
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * Secret encryption service.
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
	 * Fetch one connection with its secrets decrypted.
	 *
	 * @param int $id Connection id.
	 * @return Result Success value is a Connection. Fails with `not_found` or
	 *                `decrypt_failed`.
	 */
	public function get( int $id ): Result {
		$row = $this->fetch_row( $id );

		if ( null === $row ) {
			return Result::fail( 'not_found', __( 'Connection not found.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		try {
			$row['client_secret'] = $this->decrypt_column( $row, 'client_secret_enc' ) ?? '';
			$row['access_token']  = $this->decrypt_column( $row, 'access_token_enc' );
			$row['refresh_token'] = $this->decrypt_column( $row, 'refresh_token_enc' );
		} catch ( EncryptionException $exception ) {
			// The reason becomes the error code so callers can tell a wrong key from a
			// corrupt row. The detail names key fingerprints, which are truncated
			// hashes rather than key material, and is redacted anyway as a backstop.
			return Result::fail(
				$exception->get_reason(),
				__( 'Stored Salesforce credentials could not be decrypted.', 'oddeven-lead-routing-for-salesforce' ),
				array(
					'connection_id' => $id,
					'detail'        => Redactor::redact_text( $exception->getMessage() ),
				)
			);
		}

		return Result::ok( new Connection( $row ) );
	}

	/**
	 * Fetch one connection by its portable id, with its secrets decrypted.
	 *
	 * This is the lookup feeds use, because a feed stores `connection_external_id`
	 * rather than an auto-increment id that means nothing on another site.
	 *
	 * @param string $external_id Portable connection id.
	 * @return Result Success value is a Connection. Fails with `not_found` or
	 *                `decrypt_failed`.
	 */
	public function get_by_external_id( string $external_id ): Result {
		$wpdb = $this->wpdb;

		$id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE external_id = %s',
				Schema::table( Schema::TABLE_CONNECTIONS ),
				$external_id
			)
		);

		if ( ! is_numeric( $id ) ) {
			return Result::fail( 'not_found', __( 'Connection not found.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		return $this->get( (int) $id );
	}

	/**
	 * Fetch one connection without decrypting its secrets.
	 *
	 * @param int $id Connection id.
	 * @return Connection|null Null when the row does not exist.
	 */
	public function find( int $id ): ?Connection {
		$row = $this->fetch_row( $id );

		return null === $row ? null : new Connection( $row );
	}

	/**
	 * List connections without decrypting their secrets.
	 *
	 * @param array<string, mixed> $args Optional `status`, `limit` and `offset`.
	 * @return array<int, Connection>
	 */
	public function find_all( array $args = array() ): array {
		$query = QueryBuilder::from( Schema::TABLE_CONNECTIONS );

		if ( isset( $args['status'] ) && is_string( $args['status'] ) && '' !== $args['status'] ) {
			$query->where( 'status', $args['status'] );
		}

		if ( isset( $args['environment'] ) && is_string( $args['environment'] ) && '' !== $args['environment'] ) {
			$query->where( 'environment', $args['environment'] );
		}

		$query->order_by(
			isset( $args['orderby'] ) && is_string( $args['orderby'] ) ? $args['orderby'] : 'label',
			isset( $args['order'] ) && is_string( $args['order'] ) ? $args['order'] : QueryBuilder::ASC,
			'label'
		);

		$query->limit( isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? (int) $args['limit'] : 100 );
		$query->offset( isset( $args['offset'] ) && is_numeric( $args['offset'] ) ? (int) $args['offset'] : 0 );

		return $this->hydrate_many( $query->get_rows( $this->wpdb ) );
	}

	/**
	 * Number of stored connections.
	 *
	 * @return int
	 */
	public function count(): int {
		return QueryBuilder::from( Schema::TABLE_CONNECTIONS )->count( $this->wpdb );
	}

	/**
	 * Insert or update a connection, encrypting its secrets.
	 *
	 * A connection using the client credentials flow never stores a refresh token,
	 * because that flow does not issue one. Any value present on the object is
	 * discarded rather than written.
	 *
	 * @param Connection $connection Connection to persist.
	 * @return Result Success value is the connection id as an int.
	 */
	public function save( Connection $connection ): Result {
		$wpdb = $this->wpdb;

		$now = gmdate( 'Y-m-d H:i:s' );

		// A connection keeps its portable id for life. It is generated here rather
		// than in the DTO so that an unsaved object cannot claim one.
		$external_id = '' === $connection->get_external_id() ? wp_generate_uuid4() : $connection->get_external_id();

		try {
			$data = array(
				'external_id'       => $external_id,
				'environment'       => $connection->get_environment(),
				// Taken from the encryption service rather than the object, because
				// what matters is the key these bytes were actually sealed with.
				'key_source'        => $this->encryption->get_key_source(),
				'key_fingerprint'   => $this->encryption->get_key_fingerprint(),
				'label'             => $connection->get_label(),
				'instance_url'      => $connection->get_instance_url(),
				'api_version'       => $connection->get_api_version(),
				'auth_flow'         => $connection->get_auth_flow(),
				'notify_email'      => $connection->get_notify_email(),
				'app_type'          => $connection->get_app_type(),
				'client_id'         => $connection->get_client_id(),
				'client_secret_enc' => $this->encryption->encrypt( $connection->get_client_secret() ),
				'access_token_enc'  => $this->encrypt_optional( $connection->get_access_token() ),
				'refresh_token_enc' => Connection::FLOW_CLIENT_CREDENTIALS === $connection->get_auth_flow()
					? null
					: $this->encrypt_optional( $connection->get_refresh_token() ),
				'token_expires_at'  => $connection->get_token_expires_at(),
				'org_id'            => $connection->get_org_id(),
				'status'            => $connection->get_status(),
				'last_verified_at'  => $connection->get_last_verified_at(),
				'updated_at'        => $now,
			);
		} catch ( EncryptionException $exception ) {
			return Result::fail(
				'encrypt_failed',
				__( 'Salesforce credentials could not be encrypted, so they were not saved.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$table = Schema::table( Schema::TABLE_CONNECTIONS );
		$id    = $connection->get_id();

		$formats = ColumnFormats::for_columns( Schema::TABLE_CONNECTIONS, $data );

		if ( null === $id ) {
			$data['created_at'] = $now;
			$formats[]          = '%s';

			if ( false === $wpdb->insert( $table, $data, $formats ) ) {
				return Result::fail( 'db_insert_failed', $wpdb->last_error );
			}

			return Result::ok( (int) $wpdb->insert_id, array( 'external_id' => $external_id ) );
		}

		if ( false === $wpdb->update( $table, $data, array( 'id' => $id ), $formats, array( '%d' ) ) ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok( $id, array( 'external_id' => $external_id ) );
	}

	/**
	 * Store a freshly issued access token.
	 *
	 * Used by the auth providers after a token exchange, so that a full save() with
	 * every credential is not needed on the hot path.
	 *
	 * Where Salesforce answers a refresh with a replacement refresh token -- it issues
	 * single-use grants under some org policies -- that replacement must be stored in
	 * the same write. Keeping the spent one leaves a connection that authenticates
	 * exactly once more and then fails permanently, reporting only that it needs
	 * reconnecting, which restarts the same short cycle.
	 *
	 * @param int         $id            Connection id.
	 * @param string      $access_token  Bearer token in plaintext.
	 * @param string|null $expires_at    Expiry as a UTC datetime string.
	 * @param string      $refresh_token Replacement refresh token, or empty to keep the stored one.
	 * @return Result Success value is null.
	 */
	public function store_access_token( int $id, string $access_token, ?string $expires_at, string $refresh_token = '' ): Result {
		$wpdb = $this->wpdb;

		try {
			$encrypted = $this->encryption->encrypt( $access_token );
			$rotated   = '' === $refresh_token ? null : $this->encryption->encrypt( $refresh_token );
		} catch ( EncryptionException $exception ) {
			return Result::fail(
				'encrypt_failed',
				__( 'The Salesforce access token could not be encrypted, so it was not stored.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$data = array(
			'access_token_enc' => $encrypted,
			'token_expires_at' => $expires_at,
			'updated_at'       => gmdate( 'Y-m-d H:i:s' ),
		);

		if ( null !== $rotated ) {
			$data['refresh_token_enc'] = $rotated;
		}

		$updated = $wpdb->update(
			Schema::table( Schema::TABLE_CONNECTIONS ),
			$data,
			array( 'id' => $id ),
			ColumnFormats::for_columns( Schema::TABLE_CONNECTIONS, $data ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok();
	}

	/**
	 * Discard a connection's stored access token.
	 *
	 * Called when Salesforce rejects a token that had not reached its assumed expiry.
	 * Since the flow issues no `expires_in`, the assumed lifetime is a guess, and a
	 * 401 is the authoritative correction: clearing the token makes the next attempt
	 * mint a fresh one rather than present the same rejected credential.
	 *
	 * @param string $external_id Portable connection id.
	 * @return Result Success value is null.
	 */
	public function invalidate_token( string $external_id ): Result {
		$wpdb = $this->wpdb;

		$data = array(
			'access_token_enc' => null,
			'token_expires_at' => null,
			'updated_at'       => gmdate( 'Y-m-d H:i:s' ),
		);

		$updated = $wpdb->update(
			Schema::table( Schema::TABLE_CONNECTIONS ),
			$data,
			array( 'external_id' => $external_id ),
			ColumnFormats::for_columns( Schema::TABLE_CONNECTIONS, $data ),
			array( '%s' )
		);

		if ( false === $updated ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok();
	}

	/**
	 * Record the outcome of a connection check.
	 *
	 * @param int         $id     Connection id.
	 * @param string      $status One of the Connection::STATUS_* constants.
	 * @param string|null $org_id Salesforce organisation id, when known.
	 * @return Result Success value is null.
	 */
	/**
	 * Record that delivery could not authenticate with this connection.
	 *
	 * Keyed by external id because that is what a feed carries, and separate from
	 * set_status() because that method stamps last_verified_at on success -- a
	 * delivery is not a connection check, and conflating the two would make the
	 * Dashboard's "Last confirmed" mean two different things.
	 *
	 * Unconditional: an unverified connection that cannot authenticate is broken in
	 * exactly the way an active one is, and only the error status is surfaced.
	 *
	 * @param string $external_id Connection external id.
	 * @return Result Success value is null.
	 */
	public function mark_broken( string $external_id ): Result {
		return $this->move_status( $external_id, Connection::STATUS_ERROR, null );
	}

	/**
	 * Record that delivery authenticated again.
	 *
	 * Only lifts the error state. A connection that was never verified stays
	 * unverified, because one delivery through it is not the check the administrator
	 * asked for and saying otherwise would overstate what we know.
	 *
	 * @param string $external_id Connection external id.
	 * @return Result Success value is null.
	 */
	public function clear_broken( string $external_id ): Result {
		return $this->move_status( $external_id, Connection::STATUS_ACTIVE, Connection::STATUS_ERROR );
	}

	/**
	 * Move a connection's status, optionally only from an expected one.
	 *
	 * @param string      $external_id Connection external id.
	 * @param string      $to          Status to write.
	 * @param string|null $from        Status to require, or null for any.
	 * @return Result Success value is null.
	 */
	private function move_status( string $external_id, string $to, ?string $from ): Result {
		$wpdb = $this->wpdb;

		$data = array(
			'status'     => $to,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		$where        = array( 'external_id' => $external_id );
		$where_format = array( '%s' );

		if ( null !== $from ) {
			$where['status'] = $from;
			$where_format[]  = '%s';
		}

		$updated = $wpdb->update(
			Schema::table( Schema::TABLE_CONNECTIONS ),
			$data,
			$where,
			ColumnFormats::for_columns( Schema::TABLE_CONNECTIONS, $data ),
			$where_format
		);

		if ( false === $updated ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok();
	}

	/**
	 * Store the API version discovered from the org.
	 *
	 * Separate from set_status() because discovery can fail while the credentials are
	 * perfectly good: an org that will not answer /services/data/ still authenticates,
	 * and marking the connection broken over that would be wrong.
	 *
	 * @param int    $id      Connection id.
	 * @param string $version Version string such as `64.0`.
	 * @return Result Success value is null.
	 */
	public function store_api_version( int $id, string $version ): Result {
		$wpdb = $this->wpdb;

		$updated = $wpdb->update(
			Schema::table( Schema::TABLE_CONNECTIONS ),
			array(
				'api_version' => $version,
				'updated_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id ),
			ColumnFormats::for_columns(
				Schema::TABLE_CONNECTIONS,
				array(
					'api_version' => '',
					'updated_at'  => '',
				)
			),
			array( '%d' )
		);

		return false === $updated
			? Result::fail( 'db_update_failed', $wpdb->last_error )
			: Result::ok( null );
	}

	/**
	 * Record the outcome of a connection test.
	 *
	 * @param int         $id     Connection id.
	 * @param string      $status One of the Connection STATUS_* constants.
	 * @param string|null $org_id Salesforce org id, when the test discovered one.
	 * @return Result Success value is null.
	 */
	public function set_status( int $id, string $status, ?string $org_id = null ): Result {
		$wpdb = $this->wpdb;

		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array(
			'status'     => $status,
			'updated_at' => $now,
		);

		if ( Connection::STATUS_ACTIVE === $status ) {
			$data['last_verified_at'] = $now;
		}

		if ( null !== $org_id ) {
			$data['org_id'] = $org_id;
		}

		$updated = $wpdb->update(
			Schema::table( Schema::TABLE_CONNECTIONS ),
			$data,
			array( 'id' => $id ),
			ColumnFormats::for_columns( Schema::TABLE_CONNECTIONS, $data ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok();
	}

	/**
	 * Delete a connection.
	 *
	 * Feeds referencing it keep their `connection_id`; the feed screen surfaces the
	 * dangling reference rather than silently rewriting configuration.
	 *
	 * @param int $id Connection id.
	 * @return Result Success value is the number of rows deleted.
	 */
	public function delete( int $id ): Result {
		$wpdb = $this->wpdb;

		$deleted = $wpdb->delete(
			Schema::table( Schema::TABLE_CONNECTIONS ),
			array( 'id' => $id ),
			array( '%d' )
		);

		if ( false === $deleted ) {
			return Result::fail( 'db_delete_failed', $wpdb->last_error );
		}

		return Result::ok( (int) $deleted );
	}

	/**
	 * Fetch one raw row.
	 *
	 * @param int $id Connection id.
	 * @return array<string, mixed>|null
	 */
	private function fetch_row( int $id ): ?array {
		$wpdb = $this->wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				Schema::table( Schema::TABLE_CONNECTIONS ),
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
	 * Build Connection objects from raw rows, without decrypting.
	 *
	 * @param mixed $rows Result of wpdb::get_results() with ARRAY_A.
	 * @return array<int, Connection>
	 */
	private function hydrate_many( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$connections = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				/** @var array<string, mixed> $row */
				$connections[] = new Connection( $row );
			}
		}

		return $connections;
	}

	/**
	 * Decrypt one ciphertext column of a row.
	 *
	 * @param array<string, mixed> $row    Raw row.
	 * @param string               $column Column name.
	 * @return string|null Null when the column is empty.
	 *
	 * @throws EncryptionException If the stored envelope cannot be opened.
	 */
	private function decrypt_column( array $row, string $column ): ?string {
		$value = $row[ $column ] ?? null;

		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		return $this->encryption->decrypt( $value );
	}

	/**
	 * Encrypt an optional secret.
	 *
	 * @param string|null $plaintext Secret to protect.
	 * @return string|null Null when there is nothing to store.
	 *
	 * @throws EncryptionException If no key material is available.
	 */
	private function encrypt_optional( ?string $plaintext ): ?string {
		if ( null === $plaintext || '' === $plaintext ) {
			return null;
		}

		return $this->encryption->encrypt( $plaintext );
	}
}
