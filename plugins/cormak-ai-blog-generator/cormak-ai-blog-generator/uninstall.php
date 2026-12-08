<?php
/**
 * Removes the plugin's options. Posts created from articles stay: they belong to the site.
 *
 * @package CormakBlog
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cormak_blog_connection' );
delete_option( 'cormak_blog_client' );
delete_option( 'cormak_blog_settings' );
delete_option( 'cormak_blog_jobs' );
delete_option( 'cormak_blog_last_slot' );
delete_option( 'cormak_blog_token_refresh' );
delete_transient( 'cormak_blog_account' );
wp_clear_scheduled_hook( 'cormak_blog_sync' );
