<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Growth;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\DbStats;
use Tablewright\DatabaseManager\Trash\Schema;

/** One small row per day, so growth can be shown. Cheap totals daily; group sizes whenever a scan finishes. */
final class Snapshots {
	public const KEEP_DAYS = 400;
	private const TOP      = 30;

	/** @return array{db_bytes:int,autoload_bytes:int,autoload_count:int} */
	public static function totals(): array {
		global $wpdb;
		DbStats::fresh();
		$values = wp_autoload_values_to_autoload();
		$marks  = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		$auto   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(option_value)),0) AS bytes FROM {$wpdb->options} WHERE autoload IN ($marks)", $values ) );
		$db     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(data_length + index_length),0) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		return array(
			'db_bytes'       => $db,
			'autoload_bytes' => (int) ( $auto->bytes ?? 0 ),
			'autoload_count' => (int) ( $auto->n ?? 0 ),
		);
	}

	/** Daily cron: totals only. Never runs the full scan. Keeps any group sizes already stored today. */
	public static function record(): void {
		Schema::ensure();
		global $wpdb;
		$t = self::totals();
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, db_bytes, autoload_bytes, autoload_count) VALUES (%s, %d, %d, %d) ON DUPLICATE KEY UPDATE db_bytes = VALUES(db_bytes), autoload_bytes = VALUES(autoload_bytes), autoload_count = VALUES(autoload_count)',
				Schema::table( 'snapshots' ),
				gmdate( 'Y-m-d' ),
				$t['db_bytes'],
				$t['autoload_bytes'],
				$t['autoload_count']
			)
		);
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', Schema::table( 'snapshots' ), gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
	}

	/** @param array<string,mixed> $report A finished scan report. */
	public static function recordScan( array $report ): void {
		Schema::ensure();
		global $wpdb;
		$groups = array();
		foreach ( array_slice( (array) ( $report['options'] ?? array() ), 0, self::TOP ) as $g ) {
			$groups[ $g['prefix'] ] = (int) $g['bytes'];
		}
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, db_bytes, autoload_bytes, autoload_count, groups_json) VALUES (%s, %d, %d, %d, %s) ON DUPLICATE KEY UPDATE db_bytes = VALUES(db_bytes), autoload_bytes = VALUES(autoload_bytes), autoload_count = VALUES(autoload_count), groups_json = VALUES(groups_json)',
				Schema::table( 'snapshots' ),
				gmdate( 'Y-m-d' ),
				(int) $report['db_bytes'],
				(int) $report['autoload_bytes'],
				(int) $report['autoload_count'],
				(string) wp_json_encode( $groups )
			)
		);
	}

	/** @return list<array{day:string,db_bytes:int,autoload_bytes:int,autoload_count:int}> Oldest first. */
	public static function series( int $days = 90 ): array {
		Schema::ensure();
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, db_bytes, autoload_bytes, autoload_count FROM %i WHERE day >= %s ORDER BY day ASC', Schema::table( 'snapshots' ), gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A );
		return array_map(
			static fn( array $r ): array => array(
				'day'            => $r['day'],
				'db_bytes'       => (int) $r['db_bytes'],
				'autoload_bytes' => (int) $r['autoload_bytes'],
				'autoload_count' => (int) $r['autoload_count'],
			),
			$rows
		);
	}

	/**
	 * What grew between the two most recent scans that stored group sizes.
	 *
	 * @return array{from:string,to:string,rows:list<array{prefix:string,delta:int}>}|null
	 */
	public static function growth(): ?array {
		Schema::ensure();
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, groups_json FROM %i WHERE groups_json IS NOT NULL ORDER BY day DESC LIMIT 2', Schema::table( 'snapshots' ) ), ARRAY_A );
		if ( count( $rows ) < 2 ) {
			return null;
		}
		$new   = (array) json_decode( (string) $rows[0]['groups_json'], true );
		$old   = (array) json_decode( (string) $rows[1]['groups_json'], true );
		$delta = array();
		foreach ( $new as $prefix => $bytes ) {
			$d = (int) $bytes - (int) ( $old[ $prefix ] ?? 0 );
			if ( 0 !== $d ) {
				$delta[] = array(
					'prefix' => (string) $prefix,
					'delta'  => $d,
				);
			}
		}
		usort( $delta, static fn( array $a, array $b ): int => $b['delta'] <=> $a['delta'] );
		return array(
			'from' => (string) $rows[1]['day'],
			'to'   => (string) $rows[0]['day'],
			'rows' => array_slice( $delta, 0, 10 ),
		);
	}
}
