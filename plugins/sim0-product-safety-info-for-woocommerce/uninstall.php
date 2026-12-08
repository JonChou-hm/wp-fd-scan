<?php
/**
 * Uninstall: removes data only when the store owner opted in under Settings.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( 'yes' !== get_option( 'psigpsr_remove_data', 'no' ) ) {
	return;
}

$psigpsr_field_keys = array(
	'manufacturer_name',
	'manufacturer_address',
	'manufacturer_contact',
	'rp_name',
	'rp_address',
	'rp_contact',
	'product_identifier',
	'warnings',
	'safety_document_url',
);

foreach ( $psigpsr_field_keys as $psigpsr_key ) {
	delete_post_meta_by_key( '_psigpsr_' . $psigpsr_key );
	delete_option( 'psigpsr_default_' . $psigpsr_key );
}

delete_option( 'psigpsr_tab_title' );
delete_option( 'psigpsr_remove_data' );
delete_metadata( 'user', 0, 'psigpsr_dismissed_setup', '', true );
