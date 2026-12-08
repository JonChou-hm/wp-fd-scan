<?php
/**
 * Fires only on "Delete" from the Plugins screen (never on deactivation).
 * Respects the user's "keep data on uninstall" choice from Settings —
 * per TZ §7.5, activation/deactivation/removal must never leave orphaned
 * data without explicit user consent, but also must not silently delete
 * it when the user asked to keep it.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Runs the uninstall routine. Wrapped in a properly prefixed function
 * (rather than left as top-level script code) so its working variables
 * are genuine function-locals, not "global" ones flagged by
 * WordPress.NamingConventions.PrefixAllGlobals.
 */
function abds_seo_uninstall(): void {
	require_once __DIR__ . '/includes/class-abds-seo-db-installer.php';
	require_once __DIR__ . '/includes/migration/class-abds-seo-migration-manager.php';

	$settings  = get_option( ABDS_SEO_Migration_Manager::SETTINGS_OPTION, array() );
	$keep_data = ! empty( $settings['keep_data_on_uninstall'] );

	if ( $keep_data ) {
		return;
	}

	ABDS_SEO_DB_Installer::drop_tables();

	delete_option( ABDS_SEO_Migration_Manager::SETTINGS_OPTION );
	delete_option( 'abds_seo_db_version' );

	global $wpdb;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- {$wpdb->postmeta} is WP core's own table-name property, never user input; the LIKE pattern is built via $wpdb->esc_like() and passed through $wpdb->prepare(). Runs once on explicit "Delete" from the Plugins screen, not a cacheable read path.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_abds_seo_' ) . '%' ) );

	remove_role( 'seo_manager' );

	$admin_role = get_role( 'administrator' );
	if ( $admin_role ) {
		$admin_role->remove_cap( 'manage_abds_seo' );
	}

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'abds_seo_run_site_scan', array(), 'abds-seo' );
		as_unschedule_all_actions( 'abds_seo_scan_batch', array(), 'abds-seo' );
	}
}
abds_seo_uninstall();
