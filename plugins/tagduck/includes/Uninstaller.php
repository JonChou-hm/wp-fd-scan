<?php
/**
 * Removes everything the plugin stored.
 *
 * @package TagDuck
 */

namespace TagDuck;

use TagDuck\Db\Schema;
use TagDuck\Queue\ActionCleanup;
use TagDuck\Queue\AttachmentStore;

defined( 'ABSPATH' ) || exit;

/**
 * Called from uninstall.php. Per-site data is removed for each site on
 * multisite.
 */
final class Uninstaller {

	/**
	 * Runs the uninstall.
	 *
	 * @return void
	 */
	public static function run(): void {
		if ( is_multisite() ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::clean_current_site();
				restore_current_blog();
			}
		} else {
			self::clean_current_site();
		}

		// User meta is global (per network on multisite).
		delete_metadata( 'user', 0, Options::DISMISSED_UPDATE, '', true );
		delete_metadata( 'user', 0, Options::DISMISSED_NUDGES, '', true );
	}

	/**
	 * Removes the jobs table, plugin post meta, scheduled actions, options and
	 * transients of the current site. Alt text, caption and description that
	 * were already written are never touched.
	 *
	 * @return void
	 */
	private static function clean_current_site(): void {
		AttachmentStore::delete_all();
		// The per-site user option of the Import screen (stored with the blog prefix on multisite).
		global $wpdb;
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . Options::IMPORT_PREFS, '', true );
		ActionCleanup::delete_group();
		Schema::drop();
		foreach ( Options::all_options() as $option ) {
			delete_option( $option );
		}
		foreach ( Options::all_transients() as $transient ) {
			delete_transient( $transient );
		}
		// Poll locks left behind by a crashed request (one option row per job / import).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of lock rows.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( Options::POLL_LOCK_PREFIX ) . '%' ) );
		// The per-job "context refused" markers (self-expiring transients, one per job at most).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of transient rows.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_tagduck_nocontext_' ) . '%', $wpdb->esc_like( '_transient_timeout_tagduck_nocontext_' ) . '%' ) );
		// Add-image locks of a crashed request and the selection tokens of the Start dialog (transients that nobody read again never expire on their own).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of lock and transient rows.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'tagduck_add_lock_' ) . '%', $wpdb->esc_like( '_transient_tagduck_start_' ) . '%', $wpdb->esc_like( '_transient_timeout_tagduck_start_' ) . '%' ) );
	}
}
