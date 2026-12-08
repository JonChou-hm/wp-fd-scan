<?php
/**
 * DS Mobile Menu — Uninstall
 *
 * Runs when the plugin is deleted via the WordPress admin Plugins screen.
 * Only removes data when the user has explicitly opted in via the
 * "Delete Data on Uninstall" setting to prevent accidental data loss.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

// Must be called by WordPress uninstall system.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * All option keys registered by this plugin.
 *
 * @var string[]
 */
$dsmm_option_keys = array(
	'dsmm_version',
	'dsmm_db_version',
	'dsmm_activation_date',
	'dsmm_active_layout',
	'dsmm_menu_items',
	'dsmm_style_settings',
	'dsmm_visibility_rules',
	'dsmm_wc_settings',
	'dsmm_general_settings',
);

// Read the general settings to check the user's data-deletion preference.
$dsmm_general = get_option( 'dsmm_general_settings', array() );

if ( ! empty( $dsmm_general['delete_data_on_uninstall'] ) ) {
	// Remove all plugin options.
	foreach ( $dsmm_option_keys as $dsmm_key ) {
		delete_option( $dsmm_key );
	}

	// Remove the generated CSS file.
	$dsmm_generated_css = plugin_dir_path( __FILE__ ) . 'generated/dsmm-dynamic.css';
	if ( file_exists( $dsmm_generated_css ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		unlink( $dsmm_generated_css );
	}

	// Multisite: remove options from all sites.
	if ( is_multisite() ) {
		$dsmm_sites = get_sites( array( 'fields' => 'ids' ) );
		foreach ( $dsmm_sites as $dsmm_site_id ) {
			switch_to_blog( $dsmm_site_id );
			foreach ( $dsmm_option_keys as $dsmm_key ) {
				delete_option( $dsmm_key );
			}
			restore_current_blog();
		}
	}
}
