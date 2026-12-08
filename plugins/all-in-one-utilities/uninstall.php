<?php
/**
 * Uninstall handler.
 *
 * Runs only when a user deliberately deletes the plugin (not on
 * deactivation). What happens to the plugin's data is the user's choice,
 * asked in a dialog on the Plugins screen (Admin\UninstallChoice) and saved
 * in the `aiou_uninstall_data` option:
 *
 * - 'keep' (the default, also when no choice was ever made, e.g. deleting
 *   with WP-CLI): every setting and all data stay, so reinstalling picks
 *   up where the site left off. Only scheduled tasks are cleared, since
 *   their code is gone.
 * - 'delete': everything this plugin stored is removed -- listed below by
 *   name, so the add-ons' own data (Pro, Woo, Tools, Chat share the
 *   `aiou_` prefix) is never touched.
 *
 * Defining AIOU_UNINSTALL_DELETE_DATA as true in wp-config.php always deletes.
 *
 * @package WordTenance\AllInOneUtilities
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Modules/EmailLog/LogRepository.php';

/**
 * Remove (or keep) this plugin's data on the current site.
 *
 * @param bool $delete Whether to delete the data.
 * @return void
 */
function aiou_uninstall_site( bool $delete ): void {

	global $wpdb;

	foreach ( array( 'aiou_empty_trash_cron', 'aiou_email_log_cleanup_cron', 'aiou_duplicate_posts_scan_cron' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	delete_option( 'aiou_uninstall_data' );

	if ( ! $delete ) {
		return;
	}

	// Settings: one option per Settings tab this plugin registers. Settings
	// that add-ons save on these tabs live in the same options.
	foreach ( array( 'users', 'login', 'security', 'media', 'admin', 'performance', 'content', 'duplicates', 'custom_code', 'emails', 'woocommerce' ) as $tab ) {
		delete_option( 'aiou_settings_' . $tab );
	}

	foreach (
		array(
			'aiou_version',
			'aiou_installed_at',
			'aiou_login_lockouts',
			'aiou_login_tracking_since',
			'aiou_duplicate_posts_log',
			'aiou_tools_reset_snapshot',
			'aiou_dashboard_widgets_seen',
			'aiou_require_featured_image_window_start',
			'aiou_v1_migrated',
		) as $option
	) {
		delete_option( $option );
	}

	// The Email Log table and its version option.
	\WordTenance\AllInOneUtilities\Modules\EmailLog\LogRepository::uninstall();

	// Per-user data: login tracking, avatars, switch-back state, the review
	// notice, and the plugin Dashboard's layout.
	foreach (
		array(
			'aiou_last_login',
			'aiou_login_count',
			'aiou_user_avatar_id',
			'aiou_switch_back',
			'aiou_promo_notice',
			'meta-box-order_toplevel_page_aiou',
			'metaboxhidden_toplevel_page_aiou',
			'closedpostboxes_toplevel_page_aiou',
			'screen_layout_toplevel_page_aiou',
		) as $key
	) {
		delete_metadata( 'user', 0, $key, '', true );
	}

	// Duplicate Posts & Pages: the "copied from" note on copies.
	delete_post_meta_by_key( '_aiou_duplicated_from' );

	// Short-lived notices (transients) this plugin sets.
	foreach (
		array(
			'aiou_database_cleanup_notice_',
			'aiou_duplicate_menu_notice_',
			'aiou_duplicate_posts_notice_',
			'aiou_email_log_notice_',
			'aiou_import_export_notice_',
			'aiou_settings_notice_',
			'aiou_support_notice_',
			'aiou_tools_notice_',
			'aiou_username_updater_',
		) as $prefix
	) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: transients by prefix have no API.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			)
		);
	}
}

$aiou_delete = ( defined( 'AIOU_UNINSTALL_DELETE_DATA' ) && AIOU_UNINSTALL_DELETE_DATA ) || 'delete' === get_option( 'aiou_uninstall_data' );

if ( is_multisite() ) {
	// The choice is made on one site's Plugins screen; apply it network-wide.
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $aiou_site ) {
		switch_to_blog( (int) $aiou_site );
		aiou_uninstall_site( $aiou_delete );
		restore_current_blog();
	}
} else {
	aiou_uninstall_site( $aiou_delete );
}
