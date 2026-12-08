<?php
/**
 * Removes the plugin's options, transients and post meta on uninstall (every site on multisite).
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans one site.
 */
function gk360_uninstall_site() {
	foreach ( array( 'gk360_settings', 'gk360_service', 'gk360_session', 'gk360_session_wait', 'gk360_challenge', 'gk360_notice_show', 'gk360_notice_done', 'gk360_indexnow_key', 'gk360_indexnow_log', 'gk360_activated_at', 'gk360_review' ) as $gk360_opt ) {
		delete_option( $gk360_opt );
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup of this plugin's per-user / per-post transients.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_gk360_' ) . '%', $wpdb->esc_like( '_transient_timeout_gk360_' ) . '%' ) );
	delete_transient( 'gk360_session_err' );
	delete_post_meta_by_key( '_gk360_geo' );
	delete_post_meta_by_key( '_gk360_style' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $gk360_site ) {
		switch_to_blog( $gk360_site );
		gk360_uninstall_site();
		restore_current_blog();
	}
} else {
	gk360_uninstall_site();
}
