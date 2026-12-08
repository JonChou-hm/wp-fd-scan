<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables and table maintenance need direct queries.

use Tablewright\DatabaseManager\DbStats;
use Tablewright\DatabaseManager\ScanRun;

/**
 * Table sizes come from the database's own statistics, which can read 0 right after a bulk insert.
 * ANALYZE TABLE brings them up to date. We can't pick "the biggest tables" because the stale numbers are
 * exactly what is wrong, so every table of this site is refreshed, within a time limit.
 */
final class SizeRefresh {
	/** @return int Tables refreshed. */
	public static function run( float $seconds = 15.0 ): int {
		global $wpdb;
		DbStats::fresh();
		$deadline = microtime( true ) + $seconds;
		$n        = 0;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE %s ORDER BY table_name', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) ) as $name ) {
			if ( microtime( true ) > $deadline ) {
				break;
			}
			if ( ScanRun::belongsToThisSite( (string) $name ) ) {
				$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i', (string) $name ) );
				++$n;
			}
		}
		return $n;
	}
}
