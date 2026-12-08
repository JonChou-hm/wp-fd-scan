<?php
/**
 * Uninstall: remove every option, transient, cron event and local gallery
 * image created by the plugin.
 *
 * @package AstroBlob_Banners
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete plugin data for the current site.
 *
 * @return void
 */
function astroblob_banners_uninstall_site() {
	$astroblob_lists = get_option( 'astroblob_gallery_lists', array() );
	if ( is_array( $astroblob_lists ) ) {
		foreach ( array_keys( $astroblob_lists ) as $astroblob_hash ) {
			delete_transient( 'astroblob_gallery_' . $astroblob_hash );
		}
	}

	delete_option( 'astroblob_settings' );
	delete_option( 'astroblob_clubs_last_good' );
	delete_option( 'astroblob_gallery_lists' );
	delete_transient( 'astroblob_clubs_cache' );
	delete_transient( 'astroblob_api_error' );

	wp_clear_scheduled_hook( 'astroblob_gallery_cron' );
	wp_unschedule_hook( 'astroblob_gallery_refresh' );

	// Local copies of the gallery images.
	$astroblob_uploads = wp_upload_dir( null, false );
	if ( empty( $astroblob_uploads['error'] ) && ! empty( $astroblob_uploads['basedir'] ) ) {
		$astroblob_dir = trailingslashit( $astroblob_uploads['basedir'] ) . 'astroblob-gallery';
		if ( is_dir( $astroblob_dir ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$astroblob_fs = new WP_Filesystem_Direct( null );
			$astroblob_fs->rmdir( $astroblob_dir, true );
		}
	}
}

if ( is_multisite() ) {
	$astroblob_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $astroblob_site_ids as $astroblob_site_id ) {
		switch_to_blog( (int) $astroblob_site_id );
		astroblob_banners_uninstall_site();
		restore_current_blog();
	}
} else {
	astroblob_banners_uninstall_site();
}
