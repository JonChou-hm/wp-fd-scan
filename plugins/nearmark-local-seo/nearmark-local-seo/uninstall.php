<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Data is removed only
 * if "Delete all Nearmark settings when the plugin is deleted" was switched on.
 *
 * @package NearmarkLocalSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$nearmark_settings = get_option( 'nearmark_options', array() );
if ( empty( $nearmark_settings['delete_data'] ) ) {
	return;
}

delete_option( 'nearmark_options' );
delete_option( 'nearmark_findable_checked' );
delete_option( 'nearmark_legacy_shortcodes' );
delete_metadata( 'user', 0, 'nearmark_setup_dismissed', '', true );
foreach ( array( 'title', 'desc', 'image', 'noindex', 'decorative' ) as $nearmark_key ) {
	delete_metadata( 'post', 0, '_nearmark_' . $nearmark_key, '', true );
}
