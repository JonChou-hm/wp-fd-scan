<?php
/**
 * Data removal.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Empties the hit tables and the plugin's transients. Used by the "delete all data" button and by uninstall.
 */
final class Data_Eraser {

	/**
	 * Removes every recorded hit and the counters that depend on them. Settings are kept.
	 *
	 * @return void
	 */
	public static function erase_all() {
		global $wpdb;

		// Table names come from $wpdb->prefix plus constants, never from input.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( 'TRUNCATE TABLE `' . Schema::bot_hits_table() . '`' );
		$wpdb->query( 'TRUNCATE TABLE `' . Schema::referrals_table() . '`' );
		// phpcs:enable

		self::delete_transients();
	}

	/**
	 * Deletes the plugin's transients (daily new-row counter, beacon rate limit).
	 *
	 * @return void
	 */
	public static function delete_transients() {
		global $wpdb;

		// Find the names with SQL, then delete through the API so WordPress's own caches stay consistent.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_nabitrix_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_nabitrix_' ) . '%'
			)
		);
		// phpcs:enable

		foreach ( (array) $names as $name ) {
			delete_transient( preg_replace( '/^_transient_(timeout_)?/', '', $name ) );
		}
	}
}
