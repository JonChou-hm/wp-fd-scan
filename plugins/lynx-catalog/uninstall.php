<?php
/**
 * Remove everything the plugin stored.
 *
 * @package LynxCatalog
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'lynx_catalog_settings' );
delete_option( 'lynx_catalog_exports' );
delete_option( 'lynx_catalog_service' );
delete_option( 'lynx_catalog_published' );
wp_clear_scheduled_hook( 'lynx_catalog_daily' );
foreach ( array( 'lynx_catalog_unspsc', 'lynx_catalog_eclass', 'lynx_catalog_unit' ) as $lynx_catalog_key ) {
	delete_metadata( 'term', 0, $lynx_catalog_key, '', true );
	delete_metadata( 'post', 0, $lynx_catalog_key, '', true );
}
