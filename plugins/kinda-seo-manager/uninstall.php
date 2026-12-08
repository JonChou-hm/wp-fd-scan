<?php
/**
 * Fired when the plugin is deleted (not just deactivated) via the WordPress admin.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete options
delete_option( 'kinda_seo_general_settings' );
delete_option( 'kinda_seo_general_submenu_settings' );
delete_option( 'kinda_seo_social_settings' );
delete_option( 'kinda_seo_advanced_settings' );
delete_option( 'kinda_seo_config_settings' );
delete_option( 'kinda_seo_blog_ideas' );
delete_option( 'kinda_seo_new_pages' );
delete_option( 'kinda_seo_activated' );
delete_option( 'kinda_seo_version' );

// Drop plugin database tables
global $wpdb;
$table_name = $wpdb->prefix . 'kinda_seo_applicable_data';
// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is derived from $wpdb->prefix, not user input.
$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );
