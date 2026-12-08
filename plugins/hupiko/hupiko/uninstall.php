<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/scheduled-hooks.php';

function hupiko_uninstall_cleanup_site() {
	if ( 'yes' !== get_option( 'hupiko_general_remove_data_on_uninstall', 'no' ) ) {
		return false;
	}

	global $wpdb;

	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'hupiko\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_hupiko\_%' OR option_name LIKE '\_transient\_timeout\_hupiko\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	delete_option( 'woocommerce_hupiko_shipped_settings' );

	hupiko_clear_scheduled_hooks();

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hupiko_order_index" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	foreach ( array( '_discount_percentage', '_weekly_sales_count', '_monthly_sales_count' ) as $meta_key ) {
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
			 WHERE pm.meta_key = %s AND p.post_type = 'product'",
			$meta_key
		) );
	}

	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_hupiko_batch'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	return true;
}

function hupiko_uninstall_change_log_site() {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hupiko_change_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( array( 'hupiko_change_log_db_version', 'hupiko_change_log_read_at', 'hupiko_change_log_high_water', 'hupiko_change_log_install_lock' ) as $hupiko_option ) {
		delete_option( $hupiko_option );
	}
	delete_transient( 'hupiko_change_log_install_failed' );
	wp_clear_scheduled_hook( 'hupiko_change_log_prune' );
}

$hupiko_cleaned_any = false;

if ( is_multisite() ) {

	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $hupiko_site_id ) {
		switch_to_blog( $hupiko_site_id );
		hupiko_uninstall_change_log_site();
		if ( hupiko_uninstall_cleanup_site() ) {
			$hupiko_cleaned_any = true;
		}
		restore_current_blog();
	}
} else {
	hupiko_uninstall_change_log_site();
	$hupiko_cleaned_any = hupiko_uninstall_cleanup_site();
}

if ( $hupiko_cleaned_any ) {
	global $wpdb;
	foreach ( array( 'billing_tax_number', 'billing_tax_office', 'billing_invoice_type', 'billing_neighborhood', 'shipping_neighborhood' ) as $hupiko_meta_key ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", $hupiko_meta_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	wp_cache_flush();
}
