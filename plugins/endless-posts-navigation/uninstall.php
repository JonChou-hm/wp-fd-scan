<?php
/**
 * Fired when the plugin is deleted: removes the options saved by the plugin.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function epn_uninstall_site() {

	delete_option( 'epn_settings' );
	delete_option( 'epn_qrcode_hash' );
	delete_option( 'epn_app_keys' );
	delete_transient( 'epn_auth_fails' );

}

if ( is_multisite() ) {

	$epn_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );

	foreach ( $epn_sites as $epn_site_id ) {
		switch_to_blog( $epn_site_id );
		epn_uninstall_site();
		restore_current_blog();
	}

} else {

	epn_uninstall_site();

}
