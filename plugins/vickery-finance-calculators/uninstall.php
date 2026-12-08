<?php
/**
 * Uninstall cleanup for Vickery Finance Calculators.
 *
 * Removes the plugin's option, settings and history table so no trace
 * is left behind. Runs only through WordPress's uninstall flow.
 *
 * @package VickeryFinanceCalculators
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'vickfica_settings' );
delete_option( 'vickfica_db_version' );
delete_transient( 'vickfica_history_notices' );

global $wpdb;
$table = $wpdb->prefix . 'vickfica_history';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS $table" );
