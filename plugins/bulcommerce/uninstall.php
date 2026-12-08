<?php
/**
 * Uninstall: removes settings, courier credentials and data, and transient state.
 *
 * Issued invoices and credit notes are accounting records the merchant must
 * retain (10 years under Bulgarian accounting law), so the documents and
 * numbering tables are deliberately left in place (activating the plugin again
 * checks the tables and keeps them; dbDelta only adds what is missing).
 * The company details buyers saved in their accounts are theirs and stay too,
 * like the rest of their WooCommerce account. So do the NRA audit file's
 * e-shop data and the record of the files built (bulcom_nra, bulcom_nra_history)
 * and the fiscal receipts of deleted orders (bulcom_fiscal_kept): records a shop
 * must be able to show later.
 *
 * @package BulCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Every copy shares the settings (the free and the paid edition, or a copy in another folder such
// as "bulcommerce-1"): keep everything while another one is still installed.
foreach ( (array) glob( WP_PLUGIN_DIR . '/*/bulcommerce.php' ) as $bulcommerce_main ) {
	if ( realpath( dirname( (string) $bulcommerce_main ) ) !== realpath( __DIR__ ) && is_file( dirname( (string) $bulcommerce_main ) . '/src/Install/Schema.php' ) ) {
		return;
	}
}

/**
 * Everything one site stored: options, caches, scheduled work and the users' own view state.
 *
 * The shop's configuration - company details, courier credentials, add-on settings and the delivery
 * methods with their prices - is kept unless the merchant asked for a clean removal in Settings
 * ("Also delete all settings when the plugin is deleted"). Deleting a plugin is one click next to
 * "Deactivate", and losing an API key or a price table to a mis-click is not recoverable from the
 * plugin. Caches and scheduled jobs are pointless once the files are gone, so those always go.
 */
function bulcommerce_forget_site(): void {
	global $wpdb;

	$bulcommerce_stored = get_option( 'bulcom_settings', array() );
	$bulcommerce_purge  = is_array( $bulcommerce_stored ) && 'yes' === ( $bulcommerce_stored['delete_data_on_uninstall'] ?? 'no' );

	// Always: scheduled work for files that no longer exist.
	foreach ( array( 'bulcom_courier_status_sync', 'bulcom_courier_nomenclature_sync', 'bulcom_courier_nomenclature_sync_weekly', 'bulcom_courier_nomenclature_sync_daily', 'bulcom_courier_nomenclature_sync_monthly', 'bulcom_create_waybill', 'bulcom_risk_report_shipment', 'bulcom_pro_license_check', 'bulcom_pro_license_check_now', 'bulcom_guard_report_scan', 'bulcom_accountant_digest', 'bulcom_accountant_document_copy', 'bulcom_fiscal_auto_print', 'bulcom_borica_reconcile', 'bulcom_dsk_reconcile', 'bulcom_eu_distance_recheck' ) as $bulcommerce_hook ) {
		wp_unschedule_hook( $bulcommerce_hook );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $bulcommerce_hook );
		}
	}

	// Always: access tokens, price caches and admin notices - all rebuilt if the plugin returns.
	delete_site_transient( 'bulcom_pro_update' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_bulcom_' ) . '%', $wpdb->esc_like( '_transient_timeout_bulcom_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.

	if ( ! $bulcommerce_purge ) {
		return; // the setup stays, so reinstalling picks up exactly where the shop left off
	}

	foreach ( array( 'bulcom_settings', 'bulcom_alerts', 'bulcom_setup_done', 'bulcom_risk', 'bulcom_microinvest', 'bulcom_fiscal', 'bulcom_accountant', 'bulcom_settings_saved_at', 'bulcom_cache_version', 'bulcom_setup_tests', 'bulcom_pro_license', 'bulcom_prefix_migration', 'bulcom_db_version', 'bulcom_dash_generation', 'bulcom_upgrade_lock', 'bulcom_abroad', 'bulcom_cod_rules', 'bulcom_min_order', 'bulcom_cart_drawer', 'bulcom_checkout_form', 'bulcom_paused_jobs', 'bulcom_numbering_check', 'bulcommerce_backup_site_token', 'bulcom_account', 'bulcom_store_pickup', 'bulcom_guard', 'bulcom_guard_reported', 'bulcom_customer_notes', 'bulcom_tracking', 'bulcom_delivery_date', 'bulcom_withdrawal', 'bulcom_eu_distance_checked' ) as $bulcommerce_option ) {
		delete_option( $bulcommerce_option );
	}

	// Courier settings (including API credentials) and downloaded localities / offices, per environment.
	foreach ( array( 'courier', 'econt', 'speedy', 'pigeon', 'boxnow', 'sameday', 'eushipments' ) as $bulcommerce_prefix ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'bulcom_' . $bulcommerce_prefix . '_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
	}

	// The couriers' localities and offices: downloaded again whenever the plugin returns.
	$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'bulcom_places`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own table.

	// The plugin's delivery methods in WooCommerce's shipping zones, with their prices.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'woocommerce_bulcom_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own rows; values are prepared.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'woocommerce_shipping_zone_methods' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only whether WooCommerce's table exists.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id LIKE %s", $wpdb->esc_like( 'bulcom_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's zone methods table has no API for this; values are prepared.
	}

	// Which admins hid the dashboard's attention box: interface state, not records.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", 'bulcom_attention_hidden' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own rows; values are prepared.
}

// On a network every site has its own settings, courier credentials and caches.
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $bulcommerce_site ) {
		switch_to_blog( (int) $bulcommerce_site );
		bulcommerce_forget_site();
		restore_current_blog();
	}
	return;
}

bulcommerce_forget_site();
