<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
delete_option( 'tysync_settings' );
delete_option( 'tysync_last_batches' );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tysync_logs" ); // phpcs:ignore
