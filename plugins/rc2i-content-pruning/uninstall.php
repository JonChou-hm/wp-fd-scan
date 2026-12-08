<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package    Outbound_Links_Manager
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop plugin tables
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}contpr_outbound_links" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}contpr_outbound_links_history" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}contpr_page_traffic" );

// Delete plugin options
$wpdb->query( "DELETE FROM {$wpdb->prefix}options WHERE option_name LIKE 'contpr_%'" );
