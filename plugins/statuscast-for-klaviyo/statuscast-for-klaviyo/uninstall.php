<?php
/**
 * Runs when the plugin is deleted from the Plugins screen (not on deactivation).
 *
 * Settings are removed only when "Delete these settings when the plugin is
 * deleted" is on, so a delete and reinstall keeps the chosen statuses.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function scfk_uninstall_site() {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'statuscast-for-klaviyo' );
	}

	$settings = (array) get_option( 'scfk_settings', array() );
	if ( ! empty( $settings['remove_data'] ) ) {
		delete_option( 'scfk_settings' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $scfk_site_id ) {
		switch_to_blog( $scfk_site_id );
		scfk_uninstall_site();
		restore_current_blog();
	}
} else {
	scfk_uninstall_site();
}
