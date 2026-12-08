<?php
/**
 * Removes settings and server rules when the plugin is deleted.
 *
 * @package Jmwsh
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-hotlink.php';
require_once __DIR__ . '/includes/class-reports.php';

/**
 * Deletes this plugin's data for the current site.
 *
 * @return void
 */
function jmwsh_uninstall_current_site() {
	\Jmwsh\Hotlink::remove_rules();
	delete_option( 'jmwsh_settings' );
	\Jmwsh\Reports::delete_storage();
}

if ( is_multisite() ) {
	$jmwsh_offset = 0;

	do {
		$jmwsh_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $jmwsh_offset,
			)
		);

		if ( ! is_array( $jmwsh_ids ) || array() === $jmwsh_ids ) {
			break;
		}

		foreach ( $jmwsh_ids as $jmwsh_id ) {
			switch_to_blog( (int) $jmwsh_id );
			jmwsh_uninstall_current_site();
			restore_current_blog();
		}

		$jmwsh_offset += 100;
	} while ( 100 === count( $jmwsh_ids ) );
} else {
	jmwsh_uninstall_current_site();
}

delete_metadata( 'user', 0, 'jmwsh_seen_settings', '', true );
