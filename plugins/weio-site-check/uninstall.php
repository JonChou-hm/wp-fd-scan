<?php
/**
 * Uninstall: remove every option, transient and scheduled event the plugin created.
 *
 * @package WeioSiteCheck
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete this plugin's data for the current site.
 */
function weio_sc_uninstall_site() {
	foreach ( array( 'weio_sc_results', 'weio_sc_settings', 'weio_sc_api_key', 'weio_sc_activation_notice' ) as $weio_sc_option ) {
		delete_option( $weio_sc_option );
	}
	delete_transient( 'weio_sc_lock' );
	delete_transient( 'weio_sc_outside_cache' );
	// Per-user message transients expire after five minutes and are removed by WordPress's own cleanup.
	wp_clear_scheduled_hook( 'weio_sc_daily_check' );
}

if ( is_multisite() ) {
	$weio_sc_offset = 0;
	do {
		$weio_sc_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $weio_sc_offset,
			)
		);
		foreach ( $weio_sc_sites as $weio_sc_site_id ) {
			switch_to_blog( (int) $weio_sc_site_id );
			weio_sc_uninstall_site();
			restore_current_blog();
		}
		$weio_sc_offset += 100;
	} while ( count( $weio_sc_sites ) === 100 );
} else {
	weio_sc_uninstall_site();
}
