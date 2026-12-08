<?php
/**
 * Removes data only when the user chose "Also delete all hotspot images and settings".
 *
 * @package SpotThemes\Hotspots
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Deletes this site's hotspot images and settings when the site owner asked for it. */
function spotthemes_hs_uninstall_site() {
	$settings = get_option( 'spotthemes_hs_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['remove_data'] ) ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'spotthemes_hotspot',
			'post_status'    => array_keys( get_post_stati() ), // Also trash and auto-drafts.
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	delete_option( 'spotthemes_hs_settings' );
	delete_metadata( 'user', 0, 'spotthemes_hs_hide_pro', '', true );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $spotthemes_hs_site ) {
		switch_to_blog( $spotthemes_hs_site );
		spotthemes_hs_uninstall_site();
		restore_current_blog();
	}
} else {
	spotthemes_hs_uninstall_site();
}
