<?php
/**
 * Remove Free settings only when WordPress uninstalls the Free plugin.
 * Deactivation never removes configuration. Pro records are not changed here.
 *
 * @package SSF_Chat_Connect
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	$ssfcc_offset = 0;
	do {
		$ssfcc_site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $ssfcc_offset,
			)
		);
		foreach ( $ssfcc_site_ids as $ssfcc_site_id ) {
			switch_to_blog( (int) $ssfcc_site_id );
			try {
				delete_option( 'ssfcc_settings' );
			} finally {
				restore_current_blog();
			}
		}
		$ssfcc_offset += 100;
	} while ( 100 === count( $ssfcc_site_ids ) );
} else {
	delete_option( 'ssfcc_settings' );
}
