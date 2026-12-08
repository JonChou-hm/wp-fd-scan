<?php
/**
 * Remove the plugin's settings when it is deleted.
 *
 * @package TalkieonLiveChat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	$talkieon_lc_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $talkieon_lc_sites as $talkieon_lc_site_id ) {
		switch_to_blog( $talkieon_lc_site_id );
		delete_option( 'talkieon_lc_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'talkieon_lc_settings' );
}
