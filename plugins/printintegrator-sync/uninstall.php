<?php
/**
 * Uninstall PrintIntegrator Product Design Connector.
 *
 * @package PrintIntegrator
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$storecanvas_timestamp = wp_next_scheduled( 'storecanvas_cron_hook' );
if ( $storecanvas_timestamp ) {
	wp_unschedule_event( $storecanvas_timestamp, 'storecanvas_cron_hook' );
}

global $wpdb;

$storecanvas_tables = array(
	$wpdb->prefix . 'storecanvas_sync_log',
	$wpdb->prefix . 'odoo_sync_log',
);

foreach ( $storecanvas_tables as $storecanvas_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DROP TABLE IF EXISTS {$storecanvas_table}" );
}

$storecanvas_options = array(
	'storecanvas_settings',
	'storecanvas_store_id',
	'storecanvas_log_db_version',
	'storecanvas_auto_configured',
	'storecanvas_migrated_v16',
	'odoo_wc_sync_settings',
	'odoo_store_id',
	'odoo_wc_sync_log_db_version',
);

foreach ( $storecanvas_options as $storecanvas_option ) {
	delete_option( $storecanvas_option );
}
