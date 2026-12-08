<?php
/**
 * Versioned schema migrations.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Migration DDL for the plugin's own tables; no core API exists and caching a schema read would be wrong.

/**
 * Applies schema changes that dbDelta cannot make on its own.
 *
 * Only dbDelta-proof changes belong here. dbDelta adds columns and creates tables,
 * but it does not drop columns, and it will not
 * rebuild an index whose meaning changed while its SQL stayed the same. Those steps
 * live here, keyed by the version that introduced them.
 *
 * Three properties this class guarantees, in order of how expensive they are to get
 * wrong:
 *
 * 1. **Re-runnable.** Every step checks the state it is about to change. Running the
 *    whole set twice is a no-op, so a half-finished upgrade can simply be run again.
 * 2. **Single-flight.** Two administrators loading wp-admin during an upgrade would
 *    otherwise both migrate. The lock is `add_option()`, whose atomicity comes from
 *    the unique index on `option_name` and therefore does not depend on an object
 *    cache being present.
 * 3. **Ordered.** Steps run oldest first, and the version option is only advanced
 *    after every step has completed.
 */
final class Migrations {

	/**
	 * Option used as a mutex while migrating.
	 */
	public const OPTION_LOCK = 'lbsf_migration_lock';

	/**
	 * Seconds after which a held lock is assumed to belong to a dead request.
	 */
	private const LOCK_TTL = 300;

	/**
	 * Migration steps, oldest first, as version => method name.
	 */
	private const STEPS = array(
		'1.1.0' => 'to_1_1_0',
		'1.2.0' => 'to_1_2_0',
		'1.3.0' => 'to_1_3_0',
		'1.4.0' => 'to_1_4_0',
		'1.5.0' => 'to_1_5_0',
		'1.6.1' => 'to_1_6_1',
	);

	/**
	 * Run any pending migrations, then bring the schema up to date.
	 *
	 * Cheap to call on every admin_init: it returns immediately once the recorded
	 * version matches the code.
	 *
	 * @return bool True when work was performed.
	 */
	public static function maybe_run(): bool {
		if ( ! Schema::needs_upgrade() ) {
			return false;
		}

		if ( ! self::acquire_lock() ) {
			// Another request is migrating. Do nothing rather than race it.
			return false;
		}

		try {
			self::run();
		} finally {
			self::release_lock();
		}

		return true;
	}

	/**
	 * Apply every pending step, then run dbDelta and record the new version.
	 *
	 * @return void
	 */
	public static function run(): void {
		global $wpdb;

		$installed = Schema::installed_version();

		foreach ( self::STEPS as $version => $method ) {
			// A fresh install has no version yet; dbDelta creates the current schema
			// directly, so the steps are skipped rather than replayed against tables
			// that never had the old shape.
			if ( '' === $installed ) {
				continue;
			}

			if ( version_compare( $installed, $version, '>=' ) ) {
				continue;
			}

			/** @var callable(wpdb): void $callable */
			$callable = array( self::class, $method );
			$callable( $wpdb );
		}

		Schema::install();
	}

	/**
	 * Schema 1.6.1.
	 *
	 * No shape change. A data move: Web-to-Lead feeds stop supplying their own org id
	 * once they name a connection, so any org id such a feed carried is copied to a
	 * connection that has none, before the rule takes effect.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return void
	 */
	private static function to_1_6_1( wpdb $wpdb ): void {
		self::move_feed_org_ids_to_connections( $wpdb );
	}

	/**
	 * Give each Web-to-Lead connection that has no org id the one its feeds carry.
	 *
	 * From 1.6.1 the org id a Web-to-Lead feed posts to is the connection's alone,
	 * governed by `lbsf_edit_connections`; a feed-level value is no longer honoured
	 * when a connection is named. Before that, a connection could be saved without an
	 * org id and the feed supplied it, and such a pair was working. Copying the value
	 * up once keeps every such setup delivering, and the new rule then holds. An
	 * administrator already accepted these values by activating the feeds; where two
	 * feeds disagree, the first by id wins and the rest are left for a person, since
	 * the transport will name the connection in its refusal.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return int Connections updated.
	 */
	public static function move_feed_org_ids_to_connections( wpdb $wpdb ): int {
		$feeds       = Schema::table( Schema::TABLE_FEEDS );
		$connections = Schema::table( Schema::TABLE_CONNECTIONS );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT connection_external_id, org_id FROM %i WHERE transport = %s AND connection_external_id <> %s AND org_id IS NOT NULL AND org_id <> %s ORDER BY id ASC',
				$feeds,
				'web_to_lead',
				'',
				''
			),
			ARRAY_A
		);

		$moved = 0;
		$done  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$external_id = isset( $row['connection_external_id'] ) ? (string) $row['connection_external_id'] : '';
			$org_id      = isset( $row['org_id'] ) ? trim( (string) $row['org_id'] ) : '';

			if ( '' === $external_id || '' === $org_id || isset( $done[ $external_id ] ) ) {
				continue;
			}

			$done[ $external_id ] = true;

			$updated = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET org_id = %s WHERE external_id = %s AND auth_flow = %s AND ( org_id IS NULL OR org_id = %s )',
					$connections,
					$org_id,
					$external_id,
					'web_to_lead',
					''
				)
			);

			if ( is_int( $updated ) && $updated > 0 ) {
				$moved += $updated;
			}
		}

		return $moved;
	}

	/**
	 * Schema 1.5.0.
	 *
	 * Feeds gain `external_id`, the portable identifier connections have had since
	 * 1.0. Without one there is no stable way to say "this exported feed is that
	 * stored feed", and an import has to guess from the name and the form -- which
	 * makes renaming a feed silently create a duplicate on the next deploy.
	 *
	 * Existing rows are backfilled, and the unique index is added afterwards rather
	 * than with the column, because every existing row would otherwise collide on the
	 * empty default at the moment the column appears.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return void
	 */
	private static function to_1_5_0( wpdb $wpdb ): void {
		$feeds = Schema::table( Schema::TABLE_FEEDS );

		if ( ! Schema::column_exists( $wpdb, Schema::TABLE_FEEDS, 'external_id' ) ) {
			$wpdb->query(
				$wpdb->prepare( 'ALTER TABLE %i ADD COLUMN external_id char(36) NOT NULL DEFAULT %s', $feeds, '' )
			);
		}

		self::backfill_feed_external_ids( $wpdb );
	}

	/**
	 * Give every feed lacking a portable id one.
	 *
	 * Separate and public for the same reason the connection backfill is: it is the
	 * part worth testing, and re-running it must be harmless.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return int How many rows were filled.
	 */
	public static function backfill_feed_external_ids( wpdb $wpdb ): int {
		$table = Schema::table( Schema::TABLE_FEEDS );

		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT id FROM %i WHERE external_id = %s OR external_id IS NULL', $table, '' )
		);

		$filled = 0;

		foreach ( $ids as $id ) {
			$updated = $wpdb->update(
				$table,
				array( 'external_id' => wp_generate_uuid4() ),
				array( 'id' => (int) $id ),
				array( '%s' ),
				array( '%d' )
			);

			if ( false !== $updated ) {
				++$filled;
			}
		}

		return $filled;
	}

	/**
	 * Schema 1.4.0.
	 *
	 * Connections gain `app_type`: which kind of Salesforce app the credentials came
	 * from, so the health view can warn about a legacy Connected App.
	 *
	 * It defaults to `unknown` and is not guessed. Nothing on the wire distinguishes a
	 * Connected App from an External Client App -- the consumer key looks the same, the
	 * token response is the same -- so a backfill would be an invention, and inventing
	 * this particular value would mean telling an administrator their setup is
	 * future-proof when we have no idea whether it is. `unknown` is reported as unknown
	 * and says what to check.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return void
	 */
	private static function to_1_4_0( wpdb $wpdb ): void {
		if ( ! Schema::column_exists( $wpdb, Schema::TABLE_CONNECTIONS, 'app_type' ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN app_type varchar(32) NOT NULL DEFAULT %s',
					Schema::table( Schema::TABLE_CONNECTIONS ),
					'unknown'
				)
			);
		}
	}

	/**
	 * Schema 1.3.0.
	 *
	 * Connections gain `notify_email`, and their credential columns become nullable.
	 *
	 * Both exist for the same reason: a Web-to-Lead connection has no credentials. It
	 * carries the org id, the environment, and an address for Salesforce's failure
	 * notifications, and nothing else. Until now Web-to-Lead feeds referenced no
	 * connection at all, which left the environment with nowhere to live -- so every
	 * post went to the production endpoint whatever the feed said, and a sandbox org id
	 * sent to the production endpoint fails silently, which is the one failure mode
	 * this plugin exists to remove.
	 *
	 * `notify_email` is the only way to learn why Salesforce rejected a Web-to-Lead
	 * post. It is deliberately on the connection rather than the feed, so that setting
	 * it requires `lbsf_edit_connections` and no mapping row can reach it.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return void
	 */
	private static function to_1_3_0( wpdb $wpdb ): void {
		$connections = Schema::table( Schema::TABLE_CONNECTIONS );

		if ( ! Schema::column_exists( $wpdb, Schema::TABLE_CONNECTIONS, 'notify_email' ) ) {
			$wpdb->query(
				$wpdb->prepare( 'ALTER TABLE %i ADD COLUMN notify_email varchar(191) NULL DEFAULT NULL', $connections )
			);
		}

		// dbDelta will not relax NOT NULL on its own, and a connection without
		// credentials cannot be written while it stands.
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY client_id text NULL', $connections ) );
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY client_secret_enc text NULL', $connections ) );
	}

	/**
	 * Schema 1.2.0.
	 *
	 * Submissions gain `subject_label_enc`: a short, encrypted, human-recognisable
	 * label for whoever submitted the form -- their email, or failing that their name.
	 *
	 * The Activity screen has to show who a submission came from, and until now there
	 * was nothing to show. The payload holds that information but is cleared the moment
	 * a submission is delivered, which is most of them, so the column would have been
	 * empty exactly where it is read most.
	 *
	 * Encrypted rather than plain, because an email address is the visitor's personal
	 * data whether or not it sits beside a payload, and it is purged on the same
	 * retention clock as payloads for the same reason. Storing it in clear would have
	 * quietly undone the setting that keeps payloads off by default.
	 *
	 * No backfill. Existing rows have no payload left to derive a label from, and
	 * inventing one would be worse than an honest blank on historical rows.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return void
	 */
	private static function to_1_2_0( wpdb $wpdb ): void {
		if ( ! Schema::column_exists( $wpdb, Schema::TABLE_SUBMISSIONS, 'subject_label_enc' ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN subject_label_enc text NULL DEFAULT NULL',
					Schema::table( Schema::TABLE_SUBMISSIONS )
				)
			);
		}
	}

	/**
	 * Schema 1.1.0.
	 *
	 * - Connections gain a portable `external_id`. Feeds reference connections by it
	 *   rather than by auto-increment id, so exported feed JSON can be imported on
	 *   another site.
	 * - The submissions unique index on `idempotency_key` is dropped so dbDelta
	 *   recreates it. The column definition is unchanged, but its meaning is about to
	 *   be: W1 replaces the content-hash-for-all-time key with a windowed HMAC, so
	 *   that a visitor legitimately resubmitting next month is not swallowed as a
	 *   duplicate. Rows written under the old scheme must not survive into the new
	 *   one. `SubmissionRepository::enqueue()` still derives the old key today; this
	 *   step exists so the index is rebuilt cleanly ahead of that change, because
	 *   dbDelta compares SQL text and would otherwise leave it untouched.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return void
	 */
	private static function to_1_1_0( wpdb $wpdb ): void {
		$connections = Schema::table( Schema::TABLE_CONNECTIONS );
		$feeds       = Schema::table( Schema::TABLE_FEEDS );

		// The column must exist and be populated before dbDelta adds the unique index,
		// otherwise every pre-existing row collides on the empty-string default.
		if ( ! Schema::column_exists( $wpdb, Schema::TABLE_CONNECTIONS, 'external_id' ) ) {
			$wpdb->query(
				$wpdb->prepare( 'ALTER TABLE %i ADD COLUMN external_id char(36) NOT NULL DEFAULT %s', $connections, '' )
			);
		}

		self::backfill_external_ids( $wpdb );

		// Feeds move from connection_id to connection_external_id.
		if ( ! Schema::column_exists( $wpdb, Schema::TABLE_FEEDS, 'connection_external_id' ) ) {
			$wpdb->query(
				$wpdb->prepare( 'ALTER TABLE %i ADD COLUMN connection_external_id char(36) NULL DEFAULT NULL', $feeds )
			);
		}

		if ( Schema::column_exists( $wpdb, Schema::TABLE_FEEDS, 'connection_id' ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i f INNER JOIN %i c ON c.id = f.connection_id SET f.connection_external_id = c.external_id WHERE f.connection_external_id IS NULL',
					$feeds,
					$connections
				)
			);

			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN connection_id', $feeds ) );
		}

		if ( Schema::index_exists( $wpdb, Schema::TABLE_SUBMISSIONS, 'idempotency_key' ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i DROP INDEX idempotency_key',
					Schema::table( Schema::TABLE_SUBMISSIONS )
				)
			);
		}
	}

	/**
	 * Give every connection lacking one a UUIDv4 external id.
	 *
	 * Public and wpdb-injected so it can be exercised against a seeded table. A
	 * backfill first run on someone's production site is a backfill nobody has
	 * tested.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return int Number of rows given an id.
	 */
	public static function backfill_external_ids( wpdb $wpdb ): int {
		$table = Schema::table( Schema::TABLE_CONNECTIONS );

		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT id FROM %i WHERE external_id = %s OR external_id IS NULL', $table, '' )
		);

		$filled = 0;

		foreach ( $ids as $id ) {
			$updated = $wpdb->update(
				$table,
				array( 'external_id' => wp_generate_uuid4() ),
				array( 'id' => (int) $id ),
				array( '%s' ),
				array( '%d' )
			);

			if ( false !== $updated ) {
				++$filled;
			}
		}

		return $filled;
	}

	/**
	 * Take the migration lock.
	 *
	 * Uses add_option(), which fails when the option already exists. That failure is atomic
	 * because option_name is uniquely indexed. A lock older than the TTL belonged to
	 * a request that died mid-migration and is taken over.
	 *
	 * @return bool True when this request owns the lock.
	 */
	private static function acquire_lock(): bool {
		if ( add_option( self::OPTION_LOCK, (string) time(), '', false ) ) {
			return true;
		}

		$held_since = get_option( self::OPTION_LOCK );

		if ( is_numeric( $held_since ) && ( time() - (int) $held_since ) > self::LOCK_TTL ) {
			update_option( self::OPTION_LOCK, (string) time(), false );

			return true;
		}

		return false;
	}

	/**
	 * Release the migration lock.
	 *
	 * @return void
	 */
	private static function release_lock(): void {
		delete_option( self::OPTION_LOCK );
	}
}
