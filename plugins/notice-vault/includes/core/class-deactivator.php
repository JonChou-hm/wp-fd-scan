<?php
/**
 * Deactivator Class
 *
 * Handles plugin deactivation tasks.
 *
 * @package Notice_Vault
 * @subpackage Core
 */

namespace Notice_Vault\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivator Class
 *
 * Runs on plugin deactivation.
 *
 * @since 1.0.0
 */
class Deactivator {

	/**
	 * Deactivate the plugin.
	 *
	 * @since 1.0.0
	 * @param bool $network_wide True when the plugin was network-deactivated.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		// On a network-wide deactivation this hook fires once for the whole
		// network, so every subsite's cron event has to be unscheduled explicitly.
		// Otherwise each subsite kept a live daily event pointing at a callback
		// that no longer exists.
		if ( $network_wide && is_multisite() ) {
			foreach ( \Notice_Vault\Core\Activator::network_blog_ids() as $blog_id ) {
				switch_to_blog( $blog_id );
				self::clear_scheduled_events();
				self::clear_transients();
				restore_current_blog();
			}

			return;
		}

		// Clear scheduled events.
		self::clear_scheduled_events();

		// Clear transients.
		self::clear_transients();

		// Note: We don't delete options or database tables on deactivation.
		// This preserves user settings if they reactivate.
		// Use uninstall.php for complete cleanup.
	}

	/**
	 * Clear scheduled cron events.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private static function clear_scheduled_events() {
		// Clear notice cleanup cron.
		$timestamp = wp_next_scheduled( 'notice_vault_cleanup_notices' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'notice_vault_cleanup_notices' );
		}
	}

	/**
	 * Clear plugin transients.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private static function clear_transients() {
		global $wpdb;

		delete_transient( 'notice_vault_activation_redirect' );

		// The unread-count cache is per user (`notice_vault_notice_count_{ID}`),
		// so the un-suffixed key deleted previously never existed and the real
		// per-user transients were left behind. Sweep them by prefix instead.
		// Skipped when a persistent object cache is active: transients then live
		// in the cache rather than the options table, so the scan finds nothing.
		if ( wp_using_ext_object_cache() ) {
			return;
		}

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_notice_vault_notice_count_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_notice_vault_notice_count_' ) . '%'
			)
		);
	}
}
