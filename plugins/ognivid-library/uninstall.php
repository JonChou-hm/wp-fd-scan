<?php
/**
 * Remove OGNIVID Library options and cached data on uninstall.
 *
 * @package OgnividLibrary
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'ognivid_lib_license_key', 'ognivid_lib_license_status', 'ognivid_lib_license_data', 'ognivid_lib_license_error', 'ognivid_lib_license_checked' ) as $ognivid_lib_option ) {
	delete_option( $ognivid_lib_option );
}
delete_transient( 'ognivid_lib_library_cache' );
delete_transient( 'ognivid_lib_library_cache_v2' );
