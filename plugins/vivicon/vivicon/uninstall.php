<?php
/**
 * Removes Vivicon data when the plugin is deleted.
 *
 * @package Vivicon
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	$vivicon_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $vivicon_site_ids as $vivicon_site_id ) {
		switch_to_blog( $vivicon_site_id );
		delete_option( 'vivicon_options' );
		restore_current_blog();
	}
} else {
	delete_option( 'vivicon_options' );
}
