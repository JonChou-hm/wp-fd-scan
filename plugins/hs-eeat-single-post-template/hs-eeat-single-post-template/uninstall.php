<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Settings, the E-E-A-T details of posts and the author profile fields are
 * deleted only when "Delete data on uninstall" is ticked on the settings page.
 *
 * The plugin is NOT loaded here, so its classes and constants are not available;
 * keep the names below in sync with src/Data.php and src/Api.php.
 *
 * @package HelloSatya\EEATPostTemplate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove the plugin's settings and post data from the current site.
 *
 * @return void
 */
function eeat_pt_uninstall_site() {
	$settings = get_option( 'eeat_pt_settings', array() ); // Api::OPTION.
	if ( empty( $settings['delete_data'] ) ) {
		return;
	}

	// Post meta (Data::META_*), on every post.
	$meta_keys = array( '_eeat_pt_quick_answer', '_eeat_pt_disclosure', '_eeat_pt_faq', '_eeat_pt_sources', '_eeat_pt_reviewer', '_eeat_pt_disabled' );
	foreach ( $meta_keys as $meta_key ) {
		delete_metadata( 'post', 0, $meta_key, '', true );
	}

	delete_option( 'eeat_pt_settings' );
}

/**
 * Remove the author profile fields (Data::USER_*). Users are shared by every
 * site of a network, so this runs once.
 *
 * @return void
 */
function eeat_pt_uninstall_users() {
	foreach ( array( 'eeat_pt_job_title', 'eeat_pt_credentials', 'eeat_pt_expertise', 'eeat_pt_profiles' ) as $meta_key ) {
		delete_metadata( 'user', 0, $meta_key, '', true );
	}
}

$eeat_pt_delete_users = false;

if ( is_multisite() ) {
	$eeat_pt_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $eeat_pt_site_ids as $eeat_pt_site_id ) {
		switch_to_blog( $eeat_pt_site_id );
		$eeat_pt_settings     = get_option( 'eeat_pt_settings', array() );
		$eeat_pt_delete_users = $eeat_pt_delete_users || ! empty( $eeat_pt_settings['delete_data'] );
		eeat_pt_uninstall_site();
		restore_current_blog();
	}
} else {
	$eeat_pt_settings     = get_option( 'eeat_pt_settings', array() );
	$eeat_pt_delete_users = ! empty( $eeat_pt_settings['delete_data'] );
	eeat_pt_uninstall_site();
}

if ( $eeat_pt_delete_users ) {
	eeat_pt_uninstall_users();
}
