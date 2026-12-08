<?php
/**
 * Uninstall Nextrays Bulk Product Manager.
 *
 * Removes all nxtbpm_* options and nxtbpm_* transients — but ONLY when
 * the "Delete data on uninstall" setting is on
 * (nxtbpm_settings['delete_data_on_uninstall']). The setting defaults
 * to OFF, so deleting the free plugin during an upgrade to Pro never
 * wipes data; an admin must explicitly turn the setting on for
 * uninstall to remove data.
 *
 * The free version owns no other data: it creates no custom table and
 * no per-user meta. A Pro install's history table and column
 * preferences belong to Pro and are removed by Pro's own uninstaller,
 * never by this file.
 *
 * Brand terms are user content and are NOT deleted (same decision as
 * Smart Product Filter).
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Gate: only remove data when the admin explicitly opted in. Absent or
// OFF (the default) means delete nothing and return early.
$settings    = get_option( 'nxtbpm_settings', array() );
$delete_data = false;
if ( is_array( $settings ) && array_key_exists( 'delete_data_on_uninstall', $settings ) ) {
	$delete_data = (bool) $settings['delete_data_on_uninstall'];
}

if ( ! $delete_data ) {
	return;
}

global $wpdb;

// Delete all nxtbpm_* options.
$option_names = $wpdb->get_col(
	"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'nxtbpm\\_%'"
);
foreach ( (array) $option_names as $option_name ) {
	delete_option( $option_name );
}

// Delete all nxtbpm_* transients (stored as _transient_nxtbpm_* options).
$transient_names = $wpdb->get_col(
	"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nxtbpm\\_%' OR option_name LIKE '\\_transient\\_timeout\\_nxtbpm\\_%'"
);
foreach ( (array) $transient_names as $transient_name ) {
	$transient = str_replace( array( '_transient_timeout_', '_transient_' ), '', $transient_name );
	delete_transient( $transient );
}
