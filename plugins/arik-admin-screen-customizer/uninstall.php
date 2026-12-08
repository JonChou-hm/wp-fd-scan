<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Settings are only removed when the site owner enabled
 * "Delete all settings on uninstall" on the General tab.
 *
 * @since   2.0.2
 * @package Arik_Admin_Screen_Customizer
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$arikasc_option_name = 'arikasc_options';

/**
 * Removes the plugin data for a single site.
 *
 * @since 2.0.2
 * @param string $option_name The options key.
 */
function arikasc_uninstall_site( $option_name ) {
	$options = get_option( $option_name, [] );

	if ( ! is_array( $options ) || empty( $options['delete_data_on_uninstall'] ) ) {
		return;
	}

	delete_option( $option_name );
	delete_option( 'arikasc_version' );
}

if ( is_multisite() ) {
	$arikasc_sites = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( $arikasc_sites as $arikasc_site_id ) {
		switch_to_blog( $arikasc_site_id );
		arikasc_uninstall_site( $arikasc_option_name );
		restore_current_blog();
	}
} else {
	arikasc_uninstall_site( $arikasc_option_name );
}
