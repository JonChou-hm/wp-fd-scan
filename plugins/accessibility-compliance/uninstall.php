<?php
/**
 * Removes the plugin's settings when the plugin is deleted from the Plugins screen.
 *
 * @package accessibility-compliance
 */

// Only WordPress may run this file, and only while it uninstalls the plugin.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'acachecks_connection_key_setting' );

// Settings are stored per site, so on a network remove them from every site.
if ( is_multisite() ) {
	$acachecks_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $acachecks_site_ids as $acachecks_site_id ) {
		switch_to_blog( $acachecks_site_id );
		delete_option( 'acachecks_connection_key_setting' );
		restore_current_blog();
	}
}
