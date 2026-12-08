<?php
/**
 * Remove plugin settings across this WordPress installation on uninstall.
 *
 * @package Consentory_CMP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	$consentory_offset = 0;
	do {
		$consentory_sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $consentory_offset ) );
		foreach ( $consentory_sites as $consentory_site_id ) {
			switch_to_blog( $consentory_site_id );
			delete_option( 'consentory_cmp_settings' );
			restore_current_blog();
		}
		$consentory_offset += 100;
	} while ( 100 === count( $consentory_sites ) );
} else {
	delete_option( 'consentory_cmp_settings' );
}
