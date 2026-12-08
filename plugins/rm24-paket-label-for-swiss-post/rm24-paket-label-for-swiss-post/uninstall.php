<?php
/**
 * Remove the settings on uninstall (also those of version 1.0).
 *
 * @package RM24_Paket_Label_For_Swiss_Post
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'rm24_spl_options' );
foreach ( array( 'install_time', 'license_key', 'license_status', 'license_expires', 'api_mode', 'frankierlizenz', 'client_id', 'client_secret', 'sender_company', 'sender_name', 'sender_street', 'sender_postcode', 'sender_city', 'sender_email', 'sender_phone', 'default_sheet_parcel', 'default_sheet_bulky' ) as $rm24_spl_key ) {
	delete_option( 'rm24_sp_' . $rm24_spl_key );
}
