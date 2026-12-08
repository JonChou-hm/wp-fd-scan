<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\DbStats;
use Tablewright\DatabaseManager\OwnerResolver;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * Manual table maintenance for this site's tables: check, optimize, repair, and convert MyISAM to InnoDB.
 *
 * These change a table in place, so there is no trash for them. Every action re-reads the table first,
 * refuses what it should not touch, and needs the table name typed when the change is big or can't be walked back.
 */
final class TableMaintenance {
	public const OPTION       = 'tablewright_dm_check';
	public const MIN_FREE     = 10485760;   // 10 MB reclaimable.
	public const MIN_RATIO    = 0.2;        // And at least 20% of the table's size.
	public const MAX_BYTES    = 1073741824; // 1 GB: a rebuild can lock a bigger table for too long.
	public const TYPED_ABOVE  = 104857600;  // Typed name for an optimize above 100 MB.
	private const ENGINES_OPT = array( 'innodb', 'myisam', 'aria' );
	private const ENGINES_FIX = array( 'myisam', 'aria', 'archive', 'csv' );

	/**
	 * This site's tables with engine, size and reclaimable space. Ours (trash, snapshots) are left out.
	 *
	 * @return list<array{name:string,engine:string,rows:int,bytes:int,free:int,collation:string}>
	 */
	public static function tables(): array {
		global $wpdb;
		DbStats::fresh();
		// On a network the users, usermeta and site tables serve every site. Only a super admin may maintain them.
		$shared = is_multisite() && ! is_super_admin() ? array_map( 'strtolower', array_values( $wpdb->tables( 'global' ) ) ) : array();
		$out    = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ), ARRAY_A ) as $r ) {
			$name = (string) $r['Name'];
			if ( empty( $r['Engine'] ) || ! ScanRun::belongsToThisSite( $name ) || self::isOurs( $name ) || in_array( strtolower( $name ), $shared, true ) ) {
				continue; // Views have no engine.
			}
			$out[] = array(
				'name'      => $name,
				'engine'    => (string) $r['Engine'],
				'rows'      => (int) $r['Rows'],
				'bytes'     => (int) $r['Data_length'] + (int) $r['Index_length'],
				'free'      => (int) $r['Data_free'],
				'collation' => (string) ( $r['Collation'] ?? '' ),
			);
		}
		return $out;
	}

	private static function isOurs( string $name ): bool {
		global $wpdb;
		foreach ( array( $wpdb->base_prefix, $wpdb->prefix ) as $prefix ) {
			if ( str_starts_with( $name, $prefix ) && OwnerResolver::isOwn( substr( $name, strlen( $prefix ) ) ) ) {
				return true;
			}
		}
		return Trash::isTrashTableName( $name );
	}

	public static function filePerTable(): bool {
		global $wpdb;
		return 1 === (int) $wpdb->get_var( 'SELECT @@innodb_file_per_table' );
	}

	/**
	 * Optimize pays off for a table with a lot of free space inside it. With one shared InnoDB tablespace
	 * the free space is the whole tablespace's, not this table's, so it can't be trusted.
	 *
	 * @param array{engine:string,bytes:int,free:int} $row
	 */
	public static function optimizeOk( array $row, bool $filePerTable ): bool {
		$engine = strtolower( $row['engine'] );
		if ( ! in_array( $engine, self::ENGINES_OPT, true ) || $row['bytes'] > self::MAX_BYTES || ( 'innodb' === $engine && ! $filePerTable ) ) {
			return false;
		}
		return $row['free'] >= self::MIN_FREE && $row['free'] >= self::MIN_RATIO * max( 1, $row['bytes'] );
	}

	/** @param array{engine:string,bytes:int} $row */
	public static function convertOk( array $row, bool $fulltextOk ): bool {
		return 'myisam' === strtolower( $row['engine'] ) && $row['bytes'] <= self::MAX_BYTES && $fulltextOk;
	}

	/** FULLTEXT indexes on InnoDB need MySQL 5.6 or MariaDB 10.0. */
	public static function fulltextSupported( string $version, bool $maria ): bool {
		return version_compare( $version, $maria ? '10.0' : '5.6', '>=' );
	}

	public static function needsTyped( string $op, int $bytes ): bool {
		return 'optimize' !== $op || $bytes >= self::TYPED_ABOVE;
	}

	/** @return array{time:int,results:array<string,string>} */
	public static function lastCheck(): array {
		$v = get_option( self::OPTION, array() );
		$v = is_array( $v ) ? $v : array();
		return array(
			'time'    => (int) ( $v['time'] ?? 0 ),
			'results' => array_map( 'strval', (array) ( $v['results'] ?? array() ) ),
		);
	}

	/** True when the last check flagged this table. A table nobody checked is not offered a repair. */
	public static function flagged( string $table ): bool {
		$r = self::lastCheck()['results'];
		return isset( $r[ $table ] ) && 'OK' !== $r[ $table ];
	}

	/** @return array{checked:int,problems:int,total:int} Stops when the time budget ends. */
	public static function check( float $seconds = 12.0 ): array {
		global $wpdb;
		$deadline = microtime( true ) + $seconds;
		$tables   = self::tables();
		$results  = array();
		foreach ( $tables as $t ) {
			if ( microtime( true ) > $deadline ) {
				break;
			}
			if ( $t['bytes'] > self::MAX_BYTES ) {
				continue;
			}
			$status = 'Could not be checked';
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'CHECK TABLE %i QUICK', $t['name'] ), ARRAY_A ) as $row ) {
				$text = (string) ( $row['Msg_text'] ?? '' );
				if ( 'status' === ( $row['Msg_type'] ?? '' ) ) {
					$status = in_array( $text, array( 'OK', 'Table is already up to date' ), true ) ? 'OK' : $text;
				} elseif ( 'OK' === $status || 'Could not be checked' === $status ) {
					$status = $text; // An error or warning row before a status row is the real news.
				}
			}
			$results[ $t['name'] ] = mb_strimwidth( $status, 0, 120, '…' );
		}
		update_option(
			self::OPTION,
			array(
				'time'    => time(),
				'results' => $results,
			),
			false
		);
		return array(
			'checked'  => count( $results ),
			'problems' => count( array_filter( $results, static fn( string $s ): bool => 'OK' !== $s ) ),
			'total'    => count( $tables ),
		);
	}

	/** @return array<string,mixed>|null This table's live row, if it is one of ours to maintain. */
	private static function live( string $table ): ?array {
		foreach ( self::tables() as $t ) {
			if ( $t['name'] === $table ) {
				return $t;
			}
		}
		return null;
	}

	private static function fulltextOk( string $table ): bool {
		global $wpdb;
		$has = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = %s AND index_type = %s', $table, 'FULLTEXT' ) ) > 0;
		return ! $has || self::fulltextSupported( (string) $wpdb->db_version(), false !== stripos( (string) $wpdb->db_server_info(), 'mariadb' ) );
	}

	/** @return array{ok:bool,reason?:string} */
	public static function apply( string $op, string $table, string $typed ): array {
		global $wpdb;
		if ( 'optimize' === $op && null !== self::live( $table ) ) {
			// Engine statistics lag after big changes. Refresh this one table so the decision uses real numbers.
			$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i', $table ) );
		}
		$row = self::live( $table );
		if ( null === $row || ! in_array( $op, array( 'optimize', 'convert', 'repair' ), true ) ) {
			return array(
				'ok'     => false,
				'reason' => 'not_eligible',
			);
		}
		$allowed = match ( $op ) {
			'optimize' => self::optimizeOk( $row, self::filePerTable() ),
			'convert'  => self::convertOk( $row, self::fulltextOk( $table ) ),
			default    => in_array( strtolower( $row['engine'] ), self::ENGINES_FIX, true ) && self::flagged( $table ),
		};
		if ( ! $allowed ) {
			return array(
				'ok'     => false,
				'reason' => 'not_eligible',
			);
		}
		if ( self::needsTyped( $op, $row['bytes'] ) && $typed !== $table ) {
			return array(
				'ok'     => false,
				'reason' => 'confirm',
			);
		}
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A rebuild can outlast the default limit.
		}
		$rowsBefore = 'convert' === $op && $row['rows'] <= 2000000 ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) : -1;
		$failed     = false;
		if ( 'convert' === $op ) {
			$failed = false === $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ENGINE=InnoDB', $table ) );
		} else {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'optimize' === $op ? 'OPTIMIZE TABLE %i' : 'REPAIR TABLE %i', $table ), ARRAY_A ) as $r ) {
				$failed = $failed || 'error' === ( $r['Msg_type'] ?? '' );
			}
		}
		$after = self::live( $table );
		if ( $failed || null === $after || ( 'convert' === $op && 'innodb' !== strtolower( $after['engine'] ) ) ) {
			return array(
				'ok'     => false,
				'reason' => 'db_failed',
			);
		}
		self::log( $op, $table, $row, $after, $rowsBefore );
		return array( 'ok' => true );
	}

	/** @param array<string,mixed> $before @param array<string,mixed> $after */
	private static function log( string $op, string $table, array $before, array $after, int $rowsBefore ): void {
		global $wpdb;
		$size = static fn( int $b ): string => (string) size_format( $b, 1 );
		if ( 'optimize' === $op ) {
			ActionLog::add( 'optimize', 1, sprintf( 'Optimized %1$s: %2$s to %3$s on disk.', $table, $size( $before['bytes'] + $before['free'] ), $size( $after['bytes'] + $after['free'] ) ) );
		} elseif ( 'repair' === $op ) {
			ActionLog::add( 'repair', 1, sprintf( 'Repaired %s.', $table ) );
			$r = self::lastCheck();
			unset( $r['results'][ $table ] );
			update_option(
				self::OPTION,
				$r,
				false
			);
		} else {
			$rowsAfter = -1 !== $rowsBefore ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) : -1;
			$note      = -1 === $rowsBefore ? 'rows not counted' : ( $rowsBefore === $rowsAfter ? sprintf( '%d rows before and after', $rowsAfter ) : sprintf( 'WARNING: %1$d rows before, %2$d after', $rowsBefore, $rowsAfter ) );
			ActionLog::add( 'convert', 1, sprintf( 'Converted %1$s from %2$s to InnoDB (%3$s).', $table, $before['engine'], $note ) );
		}
	}
}
