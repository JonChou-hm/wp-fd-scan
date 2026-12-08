<?php
/**
 * Shared serialization for bulk recovery data in Free and Premium builds.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

use RuntimeException;

final class BulkOperationLock {
	/** @param callable(): void $operation Serialized batch or cleanup operation. */
	public static function locked( callable $operation ): void {
		global $wpdb;
		// Share the lock with pre-rebrand requests that may still be completing.
		$name = 'wctt_bulk_' . md5( (string) $wpdb->dbname . ':' . $wpdb->prefix );
		// Advisory locks are connection-scoped and released on connection loss.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No product/order tables are accessed.
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) );
		if ( '1' !== (string) $locked ) {
			throw new RuntimeException( 'Another batch is running.' );
		}
		try {
			wp_cache_delete( 'wctt_bulk_kdv_journal', 'options' );
			$operation();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release our advisory lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}
}
