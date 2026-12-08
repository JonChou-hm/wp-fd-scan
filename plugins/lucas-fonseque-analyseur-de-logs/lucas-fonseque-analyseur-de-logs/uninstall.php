<?php
/**
 * Uninstall: removes the plugin options (all named lfalogs_*), the pending messages and the scheduled tasks.
 * Nothing is sent to the dashboard here: the site and its figures stay in the dashboard account.
 *
 * @package AnalyseurDeLogs
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'conn', 'pending', 'state', 'log', 'summary', 'logname', 'loghome', 'lock', 'version' ) as $lfalogs_name ) {
	delete_option( 'lfalogs_' . $lfalogs_name );
}
delete_metadata( 'user', 0, 'lfalogs_notice', '', true );
wp_clear_scheduled_hook( 'lfalogs_hourly' );
wp_clear_scheduled_hook( 'lfalogs_more' );
