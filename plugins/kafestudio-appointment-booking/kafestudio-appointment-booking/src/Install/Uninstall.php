<?php
/**
 * Removal of all data, only when the practitioner asked for it in the settings
 * (« Delete all data when the plugin is deleted »). By default bookings are kept:
 * they may be needed for accounting.
 */

namespace KafeStudio\BookingDeposit\Install;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables ($wpdb->prefix . 'ksbd_…', never user input); every value goes through $wpdb->prepare(), insert() or update(). No object cache on purpose: bookings are always read fresh, so two clients never get the same time.

final class Uninstall {

	public static function run(): void {
		$settings = get_option( 'ksbd_settings', [] );
		if ( empty( $settings['delete_data'] ) ) {
			return;
		}
		global $wpdb;
		$tables = (array) apply_filters( 'ksbd_uninstall_tables', [ 'bookings', 'closures', 'hours', 'services', 'staff' ] );
		foreach ( $tables as $t ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . Schema::table( $t ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ksbd\\_%'" );
		$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'ksbd\\_%'" );
		wp_clear_scheduled_hook( 'ksbd_cron' );
	}
}
