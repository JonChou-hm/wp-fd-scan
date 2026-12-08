<?php
/**
 * Remove the plugin's settings and cached answers when it is deleted.
 *
 * @package Astro96_API
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'astro96_settings' );

global $wpdb;
// Cached API answers and rate-limit counters (transients named astro96_*).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_astro96\\_%' OR option_name LIKE '\\_transient\\_timeout\\_astro96\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// WooCommerce report fulfilment: the pending list and its poller. Delivered files stay: buyers' links keep working
// until the shop owner deletes wp-content/uploads/astro96-reports.
delete_option( 'astro96_pending_reports' );
wp_clear_scheduled_hook( 'astro96_poll_reports' );
