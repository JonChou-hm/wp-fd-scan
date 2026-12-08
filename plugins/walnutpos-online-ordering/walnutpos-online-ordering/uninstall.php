<?php
/**
 * Deletes the plugin's one option when the plugin is deleted.
 *
 * @package WalnutPOS_Online_Ordering
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	$walnutpos_ordering_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $walnutpos_ordering_site_ids as $walnutpos_ordering_site_id ) {
		switch_to_blog( $walnutpos_ordering_site_id );
		delete_option( 'walnutpos_ordering_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'walnutpos_ordering_settings' );
}
