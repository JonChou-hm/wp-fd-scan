<?php
/**
 * AuctionVibe for WooCommerce - Uninstall Script
 *
 * Removes all plugin data when the plugin is completely uninstalled from WordPress.
 * This file is automatically executed by WordPress when a plugin is deleted.
 *
 * @link       https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/
 * @package    AuctionVibe
 * @subpackage AuctionVibe/uninstall
 * @since      1.0.1
 */

// Prevent direct file access.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

/**
 * Delete custom database table.
 *
 * Note: Table names cannot be passed as %s placeholders. We use esc_sql()
 * on the WordPress-controlled prefix and a hardcoded suffix — there is no
 * user input here, so this is safe.
 */
$auctvibe_table_name = esc_sql( $wpdb->prefix . 'auctvibe_bids' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- DROP TABLE required on uninstall; table name is escaped.
$wpdb->query( "DROP TABLE IF EXISTS `{$auctvibe_table_name}`" );

/**
 * Delete plugin options.
 *
 * Removes all options starting with 'auctvibe_' prefix.
 */
$auctvibe_option_names = array(
	// General Defaults.
	'auctvibe_default_start_price',
	'auctvibe_default_reserve_price',
	'auctvibe_default_bid_increment',
	'auctvibe_default_duration',

	// System Settings.
	'auctvibe_countdown_format',
	'auctvibe_show_badges',
	'auctvibe_show_timer_single',
	'auctvibe_show_timer_listing',
	'auctvibe_enable_auto_order',

	// Bidding Rules.
	'auctvibe_enable_bid_confirmation',
	'auctvibe_allow_admin_bidding',

	// Strings.
	'auctvibe_string_bid_now',
	'auctvibe_string_buy_now',
	'auctvibe_string_auction_ended',

	// Colors.
	'auctvibe_color_primary',
	'auctvibe_color_accent',
	'auctvibe_color_success',
	'auctvibe_color_danger',

	// Internal Flags.
	'auctvibe_my_bids_flushed',
	'auctvibe_my_bids_endpoint_version',
	'auctvibe_samples_imported',
	'auctvibe_welcome_notice_shown',
	'auctvibe_cron_secret_key',
	'auctvibe_cron_method',
);

foreach ( $auctvibe_option_names as $auctvibe_option_name ) {
	delete_option( $auctvibe_option_name );
	// Also delete site option for multisite installations.
	delete_site_option( $auctvibe_option_name );
}

/**
 * Delete product post metadata.
 *
 * Removes all post meta starting with '_auctvibe_' prefix from auction products.
 */
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required uninstall cleanup; no caching needed.
$wpdb->query(
	$wpdb->prepare( "DELETE FROM {$wpdb->prefix}postmeta WHERE meta_key LIKE %s", '_auctvibe_%' )
);

/**
 * Clear WordPress object cache.
 */
wp_cache_flush();

/**
 * Clear scheduled cron events.
 */
wp_clear_scheduled_hook( 'auctvibe_hourly_cron' );

/**
 * Delete transients.
 */
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required uninstall cleanup.
$wpdb->query(
	$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '_transient_auctvibe_%', '_transient_timeout_auctvibe_%' )
);
