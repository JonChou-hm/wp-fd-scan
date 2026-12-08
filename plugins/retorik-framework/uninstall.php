<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

global $wpdb;
$retorik_table_name = $wpdb->prefix . 'retorik_config';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $retorik_table_name ) );

delete_option('retorik_access_token_option');
delete_option('retorik_refresh_token_option');
delete_option('retorik_username_option');
