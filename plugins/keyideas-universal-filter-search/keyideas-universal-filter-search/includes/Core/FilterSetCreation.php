<?php
/**
 * Manual filter set creation.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Persists new filter sets submitted through the manual editor.
 */
class FilterSetCreation {

	/**
	 * Insert a sanitized filter set after the caller verifies capability and nonce.
	 *
	 * @param array<string, mixed> $set_data Sanitized filter set fields.
	 * @return int Saved filter set ID, or zero on failure.
	 */
	public static function create( $set_data ) {
		global $wpdb;

		$tables                = Installer::get_table_names();
		$set_data['created_at'] = $set_data['updated_at'];
		$saved = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$tables['filter_sets'],
			$set_data,
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false === $saved ? 0 : (int) $wpdb->insert_id;
	}
}
