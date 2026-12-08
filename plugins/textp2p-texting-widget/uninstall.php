<?php
// Runs when the plugin is deleted from the Plugins screen.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'textp2p_logs' ); // phpcs:ignore
delete_option( 'imtextp2p_log_db_version' );
wp_clear_scheduled_hook( 'imtextp2p_purge_logs' );
