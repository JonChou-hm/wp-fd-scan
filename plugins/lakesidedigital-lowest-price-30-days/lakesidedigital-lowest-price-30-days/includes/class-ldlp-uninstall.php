<?php
/**
 * Uninstall cleanup, run via the Freemius `after_uninstall` action.
 *
 * @package LowestPrice30Days
 */

defined( 'ABSPATH' ) || exit;

/**
 * Removes plugin data when the shop opted in via the settings.
 */
class LDLP_Uninstall {

	/**
	 * Drop the history table and delete options if `ldlp_delete_on_uninstall` is set.
	 */
	public static function cleanup() {
		wp_clear_scheduled_hook( 'ldlp_seed' );
		wp_clear_scheduled_hook( 'ldlp_prune' );
		if ( 'yes' !== get_option( 'ldlp_delete_on_uninstall', 'no' ) ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'ldlp_price_history';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- own table on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		$options = array( 'ldlp_db_version', 'ldlp_seed_offset', 'ldlp_enabled', 'ldlp_days', 'ldlp_text', 'ldlp_on_product', 'ldlp_on_loop', 'ldlp_always', 'ldlp_fallback', 'ldlp_keep_days', 'ldlp_delete_on_uninstall' );
		foreach ( $options as $option ) {
			delete_option( $option );
		}
	}
}
