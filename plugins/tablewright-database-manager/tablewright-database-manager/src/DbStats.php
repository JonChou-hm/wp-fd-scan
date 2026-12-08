<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

/**
 * MySQL 8 caches INFORMATION_SCHEMA table statistics for a day by default, so sizes can read 0 right after
 * a bulk insert, even after ANALYZE TABLE. Ask for live numbers on our own connection only. MariaDB has no such setting.
 */
final class DbStats {
	public static function fresh(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		$wpdb->query( 'SET SESSION information_schema_stats_expiry = 0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $previous );
	}
}
