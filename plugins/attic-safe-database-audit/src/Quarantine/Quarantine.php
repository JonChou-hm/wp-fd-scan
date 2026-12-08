<?php
namespace Attic\Quarantine;

use Attic\Scan\Finding;
use Attic\Support\Sql;

defined( 'ABSPATH' ) || exit;

/**
 * Quarantine, never delete. Every action is reversible until purge.
 *
 * Per target type:
 *   option    full row to payload JSON, then delete_option()
 *   transient value + timeout rows together
 *   cron      full schedule to restore_hint, then wp_unschedule_hook()
 *   table     RENAME to wp_attic_quarantined_* — never DROP (purge only,
 *             typed confirmation)
 */
final class Quarantine {

	private const TABLE_PREFIX = 'attic_quarantined_';

	/**
	 * Quarantine open findings by id. Returns [quarantined, skipped] counts.
	 *
	 * @return array{batch_id:int, quarantined:int, skipped:int}
	 */
	public static function quarantine_finding_ids( array $ids, string $note = '' ): array {
		global $wpdb;

		$ids = array_map( 'absint', $ids );
		$ids = array_filter( $ids );
		if ( ! $ids ) {
			return [ 'batch_id' => 0, 'quarantined' => 0, 'skipped' => 0 ];
		}

		sort( $ids );
		$in = implode( ',', $ids ); // Values are absint'd above; safe to inline.

		$sql = "SELECT * FROM {$wpdb->prefix}attic_findings WHERE id IN ($in) AND state = %s";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- own tables; id list built from absint'd ints; unique scan data is not cacheable.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, Finding::STATE_OPEN ) );

		if ( ! is_array( $rows ) ) {
			return [ 'batch_id' => 0, 'quarantined' => 0, 'skipped' => 0 ];
		}

		$batch_id    = Batch::create( count( $rows ), $note );
		$quarantined = 0;
		$skipped     = 0;

		foreach ( $rows as $row ) {
			switch ( $row->target_type ) {
				case Finding::TYPE_OPTION:
					$result = self::option( $row );
					break;
				case Finding::TYPE_TRANSIENT:
					$result = self::transient( $row );
					break;
				case Finding::TYPE_CRON:
					$result = self::cron( $row );
					break;
				case Finding::TYPE_TABLE:
					$result = self::table( $row );
					break;
				case Finding::TYPE_META:
					$result = self::meta( $row );
					break;
				default:
					$result = null;
			}

			if ( null === $result ) {
				++$skipped;
				continue;
			}

			Batch::add_item(
				$batch_id,
				$row->target_type,
				$row->target_key,
				$result['payload'],
				$result['restore_hint']
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$wpdb->update(
				"{$wpdb->prefix}attic_findings",
				[
					'state'     => Finding::STATE_QUARANTINED,
					'evidence'  => wp_json_encode( array_merge(
						(array) json_decode( (string) $row->evidence, true ),
						[ 'quarantined_in_batch' => $batch_id ]
					) ),
				],
				[ 'id' => (int) $row->id ]
			);

			++$quarantined;
		}

		// Remove the batch if nothing was actually quarantined.
		if ( 0 === $quarantined ) {
			Batch::delete( $batch_id );
			$batch_id = 0;
		}

		return [
			'batch_id'    => $batch_id,
			'quarantined' => $quarantined,
			'skipped'     => $skipped,
		];
	}

	private static function option( object $row ): ?array {
		global $wpdb;

		$name = $row->target_key;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- capturing the raw row exactly as stored; core APIs return processed values.
		$raw = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s",
				$name
			)
		);

		if ( ! $raw ) {
			return null; // Already gone; nothing to quarantine.
		}

		delete_option( $name );
		self::flush_option_cache( $name );

		return [
			'payload'      => [
				'raw_row' => [
					'option_name'  => $raw->option_name,
					'option_value' => $raw->option_value,
					'autoload'     => is_scalar( $raw->autoload ) ? (string) $raw->autoload : 'auto',
				],
			],
			'restore_hint' => [
				'autoload' => is_scalar( $raw->autoload ) ? (string) $raw->autoload : 'auto',
			],
		];
	}

	private static function transient( object $row ): ?array {
		global $wpdb;

		$key = $row->target_key;

		$is_site   = 0 === strncmp( $key, '_site_transient_', strlen( '_site_transient_' ) );
		$timeout   = ( $is_site ? '_site_transient_timeout_' : '_transient_timeout_' )
			. substr( $key, strlen( $is_site ? '_site_transient_' : '_transient_' ) );

		$value_row   = get_option( $key, null );
		$timeout_row = get_option( $timeout, null );

		if ( null === $value_row && null === $timeout_row ) {
			return null;
		}

		delete_option( $key );
		delete_option( $timeout );
		self::flush_option_cache( $key );
		self::flush_option_cache( $timeout );

		return [
			'payload'      => [
				'value'   => $value_row,
				'timeout' => $timeout_row,
				'scope'   => $is_site ? 'site' : 'blog',
			],
			'restore_hint' => [
				'timeout_key' => $timeout,
				'scope'       => $is_site ? 'site' : 'blog',
			],
		];
	}

	private static function cron( object $row ): ?array {
		$hook = $row->target_key;

		$cron_array = _get_cron_array();
		$schedule   = [];

		foreach ( $cron_array as $timestamp => $hooks ) {
			if ( isset( $hooks[ $hook ] ) ) {
				foreach ( $hooks[ $hook ] as $instance ) {
					$schedule[] = [
						'timestamp' => $timestamp,
						'schedule'  => $instance['schedule'] ?? false,
						'interval'  => $instance['interval'] ?? 0,
						'args'      => $instance['args'] ?? [],
					];
				}
			}
		}

		if ( ! $schedule ) {
			return null;
		}

		wp_unschedule_hook( $hook );

		return [
			'payload'      => [ 'events' => $schedule ],
			'restore_hint' => [ 'hook' => $hook ],
		];
	}

	/**
	 * Meta tables Attic will touch, and the column names they use. Anything
	 * not in this list is refused outright — the table name must never come
	 * from the stored finding.
	 *
	 * @return array<string,array{table:string, pk:string, fk:string}>
	 */
	private static function meta_tables(): array {
		global $wpdb;

		return [
			'postmeta'    => [ 'table' => $wpdb->postmeta, 'pk' => 'meta_id', 'fk' => 'post_id' ],
			'commentmeta' => [ 'table' => $wpdb->commentmeta, 'pk' => 'meta_id', 'fk' => 'comment_id' ],
			'usermeta'    => [ 'table' => $wpdb->usermeta, 'pk' => 'umeta_id', 'fk' => 'user_id' ],
			'termmeta'    => [ 'table' => $wpdb->termmeta, 'pk' => 'meta_id', 'fk' => 'term_id' ],
		];
	}

	/**
	 * Capture an orphaned meta row verbatim, then delete it. Restore
	 * re-inserts the row with its original id.
	 */
	private static function meta( object $row ): ?array {
		global $wpdb;

		// target_key is "<label>:<meta_id>"; both halves are validated here.
		[ $label, $meta_id ] = array_pad( explode( ':', (string) $row->target_key, 2 ), 2, '' );

		$spec    = self::meta_tables()[ $label ] ?? null;
		$meta_id = (int) $meta_id;

		if ( null === $spec || $meta_id <= 0 ) {
			return null;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- identifiers quoted by Sql::id() (%i needs WordPress 6.2); values stay bound by prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- capturing the raw row for restore; core meta APIs cannot address a parentless row.
		$raw = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Sql::id( $spec['table'] ) . ' WHERE ' . Sql::id( $spec['pk'] ) . ' = %d', $meta_id ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

		if ( ! $raw ) {
			return null; // Already gone.
		}

		// Re-check that the parent is still missing. A restored post between
		// scan and action must not lose its meta.
		if ( self::meta_parent_exists( $label, (int) ( $raw[ $spec['fk'] ] ?? 0 ) ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- targeted delete of one parentless row.
		$deleted = $wpdb->delete( $spec['table'], [ $spec['pk'] => $meta_id ] );

		if ( false === $deleted || 0 === $deleted ) {
			return null;
		}

		return [
			'payload'      => [ 'raw_row' => $raw ],
			'restore_hint' => [ 'meta_table' => $label, 'meta_id' => $meta_id ],
		];
	}

	/** Does the parent row a meta entry points at still exist? */
	private static function meta_parent_exists( string $label, int $parent_id ): bool {
		global $wpdb;

		if ( $parent_id <= 0 ) {
			return false;
		}

		$parents = [
			'postmeta'    => [ $wpdb->posts, 'ID' ],
			'commentmeta' => [ $wpdb->comments, 'comment_ID' ],
			'usermeta'    => [ $wpdb->users, 'ID' ],
			'termmeta'    => [ $wpdb->terms, 'term_id' ],
		];

		if ( ! isset( $parents[ $label ] ) ) {
			return true; // Unknown table: assume present and refuse to act.
		}

		[ $table, $pk ] = $parents[ $label ];

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- identifiers quoted by Sql::id() (%i needs WordPress 6.2); values stay bound by prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- existence check immediately before a destructive action; a cached answer would defeat the point.
		return (bool) $wpdb->get_var(
			$wpdb->prepare( 'SELECT 1 FROM ' . Sql::id( $table ) . ' WHERE ' . Sql::id( $pk ) . ' = %d LIMIT 1', $parent_id )
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @return bool|string True on success, false on failure, or "conflict". */
	private static function restore_meta( string $key, ?array $payload, ?array $hint ) {
		global $wpdb;

		$raw   = $payload['raw_row'] ?? null;
		$label = (string) ( $hint['meta_table'] ?? '' );
		$spec  = self::meta_tables()[ $label ] ?? null;

		if ( ! is_array( $raw ) || null === $spec ) {
			return false;
		}

		$meta_id = (int) ( $raw[ $spec['pk'] ] ?? 0 );
		if ( $meta_id <= 0 ) {
			return false;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- identifiers quoted by Sql::id() (%i needs WordPress 6.2); values stay bound by prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- restore path; the row is addressed by primary key.
		$exists = $wpdb->get_var(
			$wpdb->prepare( 'SELECT 1 FROM ' . Sql::id( $spec['table'] ) . ' WHERE ' . Sql::id( $spec['pk'] ) . ' = %d LIMIT 1', $meta_id )
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		if ( $exists ) {
			return 'conflict'; // The id was reused since quarantine.
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- re-inserting the captured row verbatim, original id included.
		$inserted = $wpdb->insert( $spec['table'], $raw );

		if ( false === $inserted ) {
			return false;
		}

		self::flush_meta_cache( $label, (int) ( $raw[ $spec['fk'] ] ?? 0 ) );

		return true;
	}

	private static function flush_meta_cache( string $label, int $parent_id ): void {
		$types = [
			'postmeta'    => 'post',
			'commentmeta' => 'comment',
			'usermeta'    => 'user',
			'termmeta'    => 'term',
		];
		if ( isset( $types[ $label ] ) && $parent_id > 0 ) {
			wp_cache_delete( $parent_id, $types[ $label ] . '_meta' );
		}
	}

	private static function table( object $row ): ?array {
		global $wpdb;

		$name = $row->target_key;

		$suffix = 0 === strncmp( $name, $wpdb->prefix, strlen( $wpdb->prefix ) )
			? substr( $name, strlen( $wpdb->prefix ) )
			: $name;

		$renamed = $wpdb->prefix . self::TABLE_PREFIX . $suffix;

		// Unique rename target even if the same name was quarantined before.
		$n = 1;
		while ( self::table_exists( $renamed ) ) {
			$renamed = $wpdb->prefix . self::TABLE_PREFIX . $suffix . '_' . $n++;
		}

		// RENAME is effectively instant regardless of size and fully intact.
		// NOTE: DDL reports 0 affected rows, so query() returns 0 — check
		// against false, not truthiness, or a successful rename looks broken.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- identifiers quoted by Sql::id() (%i needs WordPress 6.2); values stay bound by prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL has no core API.
		$ok = $wpdb->query( 'RENAME TABLE ' . Sql::id( $name ) . ' TO ' . Sql::id( $renamed ) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

		if ( false === $ok ) {
			return null;
		}

		return [
			'payload'      => [ 'original_name' => $name ],
			'restore_hint' => [ 'original' => $name, 'renamed_to' => $renamed ],
		];
	}

	/**
	 * Restore a whole batch in one click. Idempotent: already-restored items
	 * are skipped, because someone will double-click it.
	 *
	 * @return array{restored:int, skipped:int, errors:string[]}
	 */
	public static function restore_batch( int $batch_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}attic_quarantine
				WHERE batch_id = %d AND restored_at IS NULL",
				$batch_id
			)
		);

		$result = [ 'restored' => 0, 'skipped' => 0, 'errors' => [] ];

		foreach ( (array) $items as $item ) {
			$payload = json_decode( (string) $item->payload, true );
			$hint    = json_decode( (string) $item->restore_hint, true );
			switch ( $item->target_type ) {
				case Finding::TYPE_OPTION:
					$ok = self::restore_option( $item->target_key, $payload, $hint );
					break;
				case Finding::TYPE_TRANSIENT:
					$ok = self::restore_transient( $item->target_key, $payload, $hint );
					break;
				case Finding::TYPE_CRON:
					$ok = self::restore_cron( $item->target_key, $payload, $hint );
					break;
				case Finding::TYPE_TABLE:
					$ok = self::restore_table( $item->target_key, $payload, $hint );
					break;
				case Finding::TYPE_META:
					$ok = self::restore_meta( $item->target_key, $payload, $hint );
					break;
				default:
					$ok = false;
			}

			if ( 'conflict' === $ok ) {
				++$result['skipped'];
				continue;
			}
			if ( true !== $ok ) {
				$result['errors'][] = sprintf( '%s: %s', $item->target_type, $item->target_key );
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$wpdb->update(
				"{$wpdb->prefix}attic_quarantine",
				[ 'restored_at' => current_time( 'mysql' ) ],
				[ 'id' => (int) $item->id ]
			);
			++$result['restored'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$wpdb->update(
			"{$wpdb->prefix}attic_quarantine_batches",
			[ 'restored_at' => current_time( 'mysql' ) ],
			[ 'id' => $batch_id ]
		);

		return $result;
	}

	/** @return bool|string True on success, false on failure, or "conflict". */
	private static function restore_option( string $key, ?array $payload, ?array $hint ) {
		$raw = $payload['raw_row'] ?? null;
		if ( ! $raw || empty( $raw['option_name'] ) ) {
			return false;
		}
		if ( get_option( $raw['option_name'], null ) !== null ) {
			return 'conflict'; // Re-created since quarantine; report, don't overwrite.
		}

		add_option(
			$raw['option_name'],
			maybe_unserialize( $raw['option_value'] ),
			'',
			(string) ( $hint['autoload'] ?? 'yes' )
		);
		self::flush_option_cache( $raw['option_name'] );
		return true;
	}

	/** @return bool|string True on success, false on failure, or "conflict". */
	private static function restore_transient( string $key, ?array $payload, ?array $hint ) {
		if ( ! $payload ) {
			return false;
		}

		if ( get_option( $key, null ) !== null ) {
			return 'conflict';
		}

		if ( null !== $payload['value'] ) {
			add_option( $key, $payload['value'], '', 'no' );
		}
		if ( null !== $payload['timeout'] && ! empty( $hint['timeout_key'] ) ) {
			add_option( (string) $hint['timeout_key'], $payload['timeout'], '', 'no' );
		}
		self::flush_option_cache( $key );
		return true;
	}

	/** @return bool|string True on success, false on failure, or "conflict". */
	private static function restore_cron( string $key, ?array $payload, ?array $hint ) {
		if ( empty( $payload['events'] ) || empty( $hint['hook'] ) ) {
			return false;
		}

		foreach ( $payload['events'] as $event ) {
			if ( ! empty( $event['schedule'] ) ) {
				wp_schedule_event(
					(int) $event['timestamp'],
					(string) $event['schedule'],
					(string) $hint['hook'],
					(array) $event['args']
				);
			} else {
				wp_schedule_single_event(
					(int) $event['timestamp'],
					(string) $hint['hook'],
					(array) $event['args']
				);
			}
		}

		return true;
	}

	/** @return bool|string True on success, false on failure, or "conflict". */
	private static function restore_table( string $key, ?array $payload, ?array $hint ) {
		global $wpdb;

		$original = (string) ( $hint['original'] ?? $payload['original_name'] ?? '' );
		$renamed  = (string) ( $hint['renamed_to'] ?? '' );
		if ( '' === $original || '' === $renamed ) {
			return false;
		}
		if ( self::table_exists( $original ) ) {
			return 'conflict';
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- identifiers quoted by Sql::id() (%i needs WordPress 6.2); values stay bound by prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL reversal; 0-rows-affected is success for RENAME, hence !== false.
		return false !== $wpdb->query( 'RENAME TABLE ' . Sql::id( $renamed ) . ' TO ' . Sql::id( $original ) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Purge batches past their undo window. Table items are actually dropped
	 * here — the only code path in the plugin that drops anything.
	 *
	 * @param int|null $batch_id explicit batch requires no age check
	 */
	public static function purge_batch( ?int $batch_id = null ): int {
		global $wpdb;

		if ( null !== $batch_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$batches = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}attic_quarantine_batches
					WHERE id = %d AND restored_at IS NULL",
					$batch_id
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$batches = $wpdb->get_results(
				"SELECT id FROM {$wpdb->prefix}attic_quarantine_batches
				WHERE restored_at IS NULL AND purge_after IS NOT NULL AND purge_after <= NOW()"
			);
		}

		$purged = 0;

		foreach ( (array) $batches as $batch ) {
			// Drop any renamed tables in this batch.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$table_items = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT restore_hint FROM {$wpdb->prefix}attic_quarantine
					WHERE batch_id = %d AND target_type = %s AND restored_at IS NULL",
					$batch->id,
					Finding::TYPE_TABLE
				)
			);
			foreach ( (array) $table_items as $item ) {
				$hint    = json_decode( (string) $item->restore_hint, true );
				$renamed = (string) ( $hint['renamed_to'] ?? '' );
				if ( '' !== $renamed && self::table_exists( $renamed ) ) {
					// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- identifiers quoted by Sql::id() (%i needs WordPress 6.2); values stay bound by prepare().
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- final irreversible drop behind a 30-day window and typed confirmation.
					$wpdb->query( 'DROP TABLE IF EXISTS ' . Sql::id( $renamed ) );
					// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$wpdb->delete( "{$wpdb->prefix}attic_quarantine", [ 'batch_id' => $batch->id ] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$wpdb->delete( "{$wpdb->prefix}attic_quarantine_batches", [ 'id' => $batch->id ] );
			++$purged;
		}

		return $purged;
	}

	private static function table_exists( string $name ): bool {
		global $wpdb;

		// esc_like matters here: table names are full of underscores, and in
		// a LIKE pattern '_' matches any character. Unescaped, the uniqueness
		// loop and the restore conflict check could both match a DIFFERENT
		// table and refuse a legitimate restore.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection; no core API.
		return (bool) $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) )
		);
	}

	/**
	 * Cache invalidation is where this silently breaks: after ANY direct
	 * option write or delete, clear both the per-option cache AND alloptions,
	 * or a stale blob keeps serving an option you just removed.
	 */
	private static function flush_option_cache( string $name ): void {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}
}
