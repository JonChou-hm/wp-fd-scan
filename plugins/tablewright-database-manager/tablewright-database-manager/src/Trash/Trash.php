<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Trash;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables and table maintenance need direct queries.

use Tablewright\DatabaseManager\DbStats;
use Tablewright\DatabaseManager\ScanRun;

/**
 * Everything we remove goes here first, so it can be put back.
 *
 * Kinds: `option` and `meta` keep rows as JSON. `table` keeps a renamed table.
 */
final class Trash {
	public const OPTION_DAYS  = 'tablewright_dm_trash_days';
	public const DEFAULT_DAYS = 30;

	public static function days(): int {
		return max( 7, min( 90, (int) get_option( self::OPTION_DAYS, self::DEFAULT_DAYS ) ) );
	}

	/** @param array<string,mixed> $payload @return int New row id, or 0 if it could not be stored. */
	public static function add( string $kind, string $label, string $groupKey, int $items, array $payload, string $renamedTo = '' ): int {
		Schema::ensure();
		global $wpdb;
		$json = wp_json_encode( $payload );
		if ( false === $json ) {
			return 0; // Not valid UTF-8 or too deep. Refuse rather than store a lossy copy.
		}
		$now = time();
		$ok  = $wpdb->insert(
			Schema::table( 'trash' ),
			array(
				'kind'       => $kind,
				'label'      => substr( $label, 0, 191 ),
				'group_key'  => $groupKey,
				'items'      => $items,
				'bytes'      => strlen( $json ),
				'payload'    => $json,
				'renamed_to' => $renamedTo,
				'user_id'    => get_current_user_id(),
				'created_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', $now + self::days() * DAY_IN_SECONDS ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function setRenamed( int $id, string $name ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'trash' ), array( 'renamed_to' => $name ), array( 'id' => $id ) );
	}

	public static function remove( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'trash' ), array( 'id' => $id ) );
	}

	/** @return list<array<string,mixed>> One entry per removed group, newest first. No payloads. */
	public static function groups(): array {
		Schema::ensure();
		global $wpdb;
		$t = Schema::table( 'trash' );
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT group_key, kind, MIN(label) AS label, SUM(items) AS items, SUM(bytes) AS bytes, MIN(created_at) AS created_at, MIN(expires_at) AS expires_at FROM %i GROUP BY group_key, kind ORDER BY MIN(created_at) DESC LIMIT 100', $t ), ARRAY_A );
	}

	/** @return list<array<string,mixed>> Full rows of one group, payload decoded. */
	public static function rows( string $groupKey ): array {
		Schema::ensure();
		global $wpdb;
		$t    = Schema::table( 'trash' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE group_key = %s ORDER BY id ASC', $t, $groupKey ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['payload'] = json_decode( (string) $r['payload'], true );
		}
		return $rows;
	}

	/** Size of what the trash holds right now, in bytes. */
	public static function bytes(): int {
		Schema::ensure();
		global $wpdb;
		DbStats::fresh();
		$t     = Schema::table( 'trash' );
		$bytes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(bytes) FROM %i WHERE kind <> 'table'", $t ) );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT renamed_to FROM %i WHERE kind = 'table' AND renamed_to <> ''", $t ) ) as $name ) {
			$bytes += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT data_length + index_length FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s', $name ) );
		}
		return $bytes;
	}

	public static function isEmpty(): bool {
		global $wpdb;
		$t = Schema::table( 'trash' );
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t || 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) );
	}

	/** A renamed table may only ever be a name this site made itself, never another site's. */
	public static function isTrashTableName( string $name ): bool {
		global $wpdb;
		return 1 === preg_match( '/^' . preg_quote( $wpdb->prefix, '/' ) . 'tablewright_trash_[0-9a-f]{8}$/', $name );
	}

	/** Permanently removes a group. @return int Number of parts removed. */
	public static function purgeGroup( string $groupKey ): int {
		$n = 0;
		global $wpdb;
		foreach ( self::rows( $groupKey ) as $row ) {
			if ( 'table' === $row['kind'] && '' !== $row['renamed_to'] ) {
				if ( ! self::isTrashTableName( $row['renamed_to'] ) ) {
					continue; // Never drop anything we did not name.
				}
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $row['renamed_to'] ) );
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $row['renamed_to'] ) ) ) === $row['renamed_to'] ) {
					continue; // The drop did not happen. Keep the record, so the table is not left behind unlisted.
				}
			}
			self::remove( (int) $row['id'] );
			++$n;
		}
		return $n;
	}

	public static function purgeExpired(): int {
		Schema::ensure();
		global $wpdb;
		$t    = Schema::table( 'trash' );
		$keys = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT group_key FROM %i WHERE expires_at < %s', $t, gmdate( 'Y-m-d H:i:s' ) ) );
		$n    = 0;
		foreach ( $keys as $key ) {
			$n += self::purgeGroup( (string) $key );
		}
		return $n;
	}

	/** @return array{ok:bool,restored:int,skipped:int,reason?:string} */
	public static function restoreGroup( string $groupKey ): array {
		$rows = self::rows( $groupKey );
		if ( ! $rows ) {
			return array(
				'ok'       => false,
				'restored' => 0,
				'skipped'  => 0,
				'reason'   => 'missing',
			);
		}
		$restored = 0;
		$skipped  = 0;
		$kept     = 0;
		foreach ( $rows as $row ) {
			$result = match ( $row['kind'] ) {
				'option' => self::restoreOptions( (array) ( $row['payload']['rows'] ?? array() ) ),
				'meta'   => self::restoreMeta( (array) ( $row['payload']['rows'] ?? array() ) ),
				'cron'   => self::restoreCron( (array) ( $row['payload']['rows'] ?? array() ) ),
				'table'  => self::restoreTable( $row ),
				default  => array( 0, 0, 'unknown_kind' ),
			};
			$restored += $result[0];
			$skipped  += $result[1];
			if ( isset( $result[2] ) ) {
				// Leave the trash row as it is. Running the restore again skips what is back already.
				return array(
					'ok'       => false,
					'restored' => $restored,
					'skipped'  => $skipped,
					'reason'   => $result[2],
				);
			}
			$keep = $result[3] ?? array();
			if ( $keep && self::keepOnly( (int) $row['id'], $keep ) ) {
				$kept += count( $keep );
				continue;
			}
			self::remove( (int) $row['id'] );
		}
		return array(
			'ok'       => true,
			'restored' => $restored,
			'skipped'  => $skipped,
			'kept'     => $kept,
		);
	}

	/**
	 * Shrinks a trash row to the rows that could not be put back, so what the site holds now can not cost the saved copy.
	 *
	 * @param list<array<string,mixed>> $rows
	 */
	private static function keepOnly( int $id, array $rows ): bool {
		global $wpdb;
		$json = wp_json_encode( array( 'rows' => $rows ) );
		if ( false === $json ) {
			return false;
		}
		return false !== $wpdb->update(
			Schema::table( 'trash' ),
			array(
				'items'   => count( $rows ),
				'bytes'   => strlen( $json ),
				'payload' => $json,
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Puts options back. A row is dropped from the trash only when it is back, or the site already holds the same value.
	 * A row the site holds a different value for stays in the trash, so the saved copy is not lost.
	 *
	 * @param list<array{name:string,value:string,autoload:string}> $rows
	 * @return array{0:int,1:int}|array{0:int,1:int,2:?string,3:list<array<string,mixed>>}|array{0:int,1:int,2:string}
	 */
	private static function restoreOptions( array $rows ): array {
		global $wpdb;
		$done = 0;
		$skip = 0;
		$keep = array();
		foreach ( $rows as $r ) {
			$live = self::liveOptionValue( (string) $r['name'] );
			if ( null === $live ) {
				$on = in_array( $r['autoload'], array( 'yes', 'on', 'auto-on', 'auto' ), true );
				if ( add_option( $r['name'], maybe_unserialize( $r['value'] ), '', $on ) ) {
					// add_option() writes 'on' where the row said 'yes'. Put back the exact flag, so a restore changes nothing.
					if ( in_array( $r['autoload'], array( 'yes', 'no', 'on', 'off', 'auto', 'auto-on', 'auto-off' ), true ) ) {
						$wpdb->update( $wpdb->options, array( 'autoload' => $r['autoload'] ), array( 'option_name' => $r['name'] ) );
						wp_cache_delete( $r['name'], 'options' );
					}
					++$done;
					continue;
				}
				$live = self::liveOptionValue( (string) $r['name'] );
				if ( null === $live ) {
					wp_cache_delete( 'alloptions', 'options' );
					return array( $done, $skip, 'write_failed' ); // The write did not happen. The saved copy stays in the trash.
				}
			}
			++$skip; // Something recreated it meanwhile. Keep the newer one.
			if ( $live !== (string) $r['value'] ) {
				$keep[] = $r; // The saved value differs from the live one. Do not throw it away.
			}
		}
		wp_cache_delete( 'alloptions', 'options' );
		return array( $done, $skip, null, $keep );
	}

	/** @return string|null The stored value, or null when no row has this name. */
	private static function liveOptionValue( string $name ): ?string {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ), ARRAY_A );
		return is_array( $row ) ? (string) $row['option_value'] : null;
	}

	/**
	 * Puts cron events back in one write. An event that exists again is kept as it is.
	 * A saved event that differs from the one there now stays in the trash.
	 *
	 * @param list<array{ts:int,hook:string,key:string,entry:array<mixed>}> $rows
	 * @return array{0:int,1:int}|array{0:int,1:int,2:?string,3:list<array<string,mixed>>}|array{0:int,1:int,2:string}
	 */
	private static function restoreCron( array $rows ): array {
		if ( ! function_exists( '_get_cron_array' ) || ! function_exists( '_set_cron_array' ) ) {
			return array( 0, 0, 'unavailable' );
		}
		$cron = _get_cron_array();
		$cron = is_array( $cron ) ? $cron : array();
		$done = 0;
		$skip = 0;
		$keep = array();
		foreach ( $rows as $r ) {
			$ts = (int) $r['ts'];
			if ( ! is_array( $r['entry'] ?? null ) ) {
				++$skip;
				continue; // Nothing usable to put back.
			}
			if ( isset( $cron[ $ts ][ (string) $r['hook'] ][ (string) $r['key'] ] ) ) {
				++$skip;
				if ( wp_json_encode( $cron[ $ts ][ (string) $r['hook'] ][ (string) $r['key'] ] ) !== wp_json_encode( $r['entry'] ) ) {
					$keep[] = $r;
				}
				continue;
			}
			$cron[ $ts ][ (string) $r['hook'] ][ (string) $r['key'] ] = $r['entry'];
			++$done;
		}
		if ( $done > 0 && true !== _set_cron_array( $cron, true ) ) {
			return array( 0, $skip, 'write_failed' );
		}
		return array( $done, $skip, null, $keep );
	}

	/**
	 * Puts meta rows back. A row stays in the trash when the site holds a different row under its id now, or the insert fails.
	 *
	 * @param list<array{table:string,row:array<string,string>}> $rows
	 * @return array{0:int,1:int}|array{0:int,1:int,2:?string,3:list<array<string,mixed>>}|array{0:int,1:int,2:string}
	 */
	private static function restoreMeta( array $rows ): array {
		global $wpdb;
		$done    = 0;
		$skip    = 0;
		$keep    = array();
		$ok      = array(
			$wpdb->postmeta    => 'meta_id',
			$wpdb->commentmeta => 'meta_id',
			$wpdb->usermeta    => 'umeta_id',
			$wpdb->termmeta    => 'meta_id',
		);
		$byTable = array();
		foreach ( $rows as $r ) {
			$table = (string) $r['table'];
			if ( ! isset( $ok[ $table ] ) ) {
				++$skip;
				$keep[] = $r;
				continue;
			}
			$byTable[ $table ][] = $r;
		}
		foreach ( $byTable as $table => $list ) {
			$pk  = $ok[ $table ];
			$ids = array_map( static fn( array $r ): int => (int) $r['row'][ $pk ], $list );
			// One query to find rows that exist already (something recreated them), instead of one per row.
			$have = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $table, $pk ), $ids ) ), ARRAY_A ) as $live ) {
				$have[ (int) $live[ $pk ] ] = $live;
			}
			foreach ( $list as $r ) {
				$row = $r['row'];
				$id  = (int) $row[ $pk ];
				if ( isset( $have[ $id ] ) ) {
					++$skip;
					if ( array_map( 'strval', $have[ $id ] ) !== array_map( 'strval', $row ) ) {
						$keep[] = $r; // A different row sits under this id now. Do not throw the saved one away.
					}
					continue;
				}
				if ( ! $wpdb->insert( $table, $row ) ) {
					return array( $done, $skip, 'write_failed' ); // The saved copy stays in the trash.
				}
				++$done;
			}
		}
		return array( $done, $skip, null, $keep );
	}

	/** @param array<string,mixed> $row @return array{0:int,1:int,2?:string} */
	private static function restoreTable( array $row ): array {
		global $wpdb;
		$from = (string) $row['renamed_to'];
		$to   = (string) ( $row['payload']['original'] ?? '' );
		if ( ! self::isTrashTableName( $from ) || '' === $to || 0 !== strpos( $to, $wpdb->base_prefix ) || ! ScanRun::belongsToThisSite( $to ) ) {
			return array( 0, 0, 'bad_record' );
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $to ) ) ) === $to ) {
			return array( 0, 0, 'name_taken' );
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $from ) ) ) !== $from ) {
			return array( 0, 0, 'table_gone' );
		}
		$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $from, $to ) );
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $to ) ) ) === $to ? array( 1, 0 ) : array( 0, 0, 'rename_failed' );
	}
}
