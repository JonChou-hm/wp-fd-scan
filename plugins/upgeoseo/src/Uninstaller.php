<?php
/**
 * Removes all plugin data. Called by uninstall.php only.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO;

use UPGeoSEO\Google\Api;
use UPGeoSEO\Google\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes every option, transient, post meta and WP-Cron event whose name starts with upgeoseo_, on every site of
 * a network, and the network options with that prefix. Data without the prefix is never touched.
 */
final class Uninstaller {

	/**
	 * Runs the cleanup on the current site, or on every site of the network.
	 */
	public static function run(): void {
		if ( ! is_multisite() ) {
			self::clean_site();
			return;
		}
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::clean_site();
			restore_current_blog();
		}
		self::clean_network();
	}

	/**
	 * Option name prefixes that belong to the plugin: its options and its (site) transients.
	 *
	 * @return string[]
	 */
	private static function option_prefixes(): array {
		$prefix = Lifecycle::PREFIX;
		return array(
			$prefix,
			'_transient_' . $prefix,
			'_transient_timeout_' . $prefix,
			'_site_transient_' . $prefix,
			'_site_transient_timeout_' . $prefix,
		);
	}

	/**
	 * Cleans the current site.
	 */
	private static function clean_site(): void {
		global $wpdb;

		self::revoke_connection();

		foreach ( self::option_prefixes() as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall cleanup; no API lists options by prefix.
			$names = $wpdb->get_col(
				$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' )
			);
			foreach ( $names as $name ) {
				delete_option( $name );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall cleanup; no API lists meta keys by prefix.
		$meta_keys = $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( Lifecycle::PREFIX ) . '%' )
		);
		foreach ( $meta_keys as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}

		foreach ( Lifecycle::scheduled_hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/**
	 * Revokes the site's UPGeoSEO token when the connection works: one request, 5 seconds at most. A stale
	 * connection (made for another home URL, such as the production site a staging copy came from) is not revoked.
	 * Whatever the answer, the sweep that follows removes the connection.
	 */
	private static function revoke_connection(): void {
		if ( class_exists( Connection::class ) && Connection::is_usable() ) {
			Api::revoke( 5 );
		}
	}

	/**
	 * Cleans the network options and network transients of a multisite network.
	 */
	private static function clean_network(): void {
		global $wpdb;

		foreach ( self::option_prefixes() as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall cleanup; no API lists network options by prefix.
			$keys = $wpdb->get_col(
				$wpdb->prepare( "SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wpdb->esc_like( $prefix ) . '%' )
			);
			foreach ( $keys as $key ) {
				delete_network_option( null, $key );
			}
		}
	}
}
