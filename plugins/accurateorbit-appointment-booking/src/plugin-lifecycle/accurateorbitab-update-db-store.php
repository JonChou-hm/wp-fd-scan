<?php
/**
 * Versioned database and settings upgrades.
 *
 * Included by accurateorbitab_Plugin::accurateorbitab_run_updates() on activation and, for administrators,
 * whenever the stored version differs from ACCURATEORBITAB_VERSION. Each block runs once per site
 * when upgrading past its version, so every step must be idempotent (safe to run again).
 *
 * To ship a new release: bump the plugin header, ACCURATEORBITAB_VERSION and the readme stable tag,
 * then append a block below, for example:
 *
 *     if ( version_compare( $accurateorbitab_old_version, '1.0.1', '<' ) ) {
 *         // dbDelta adds new columns and indexes without touching existing data.
 *         $accurateorbitab_result = accurateorbitab_Database::accurateorbitab_install();
 *     }
 *
 * The file returns true, or a WP_Error when a step fails; the stored version is only advanced
 * after every step succeeds, so a failed upgrade is retried on the next admin request.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

$accurateorbitab_old_version = (string) accurateorbitab_Database::accurateorbitab_get_db_store( 'db_version', '0.0.0' );

if ( version_compare( $accurateorbitab_old_version, '1.0', '<' ) ) {
	// 1.0: create or update every table, seed defaults and the booking pages.
	$accurateorbitab_result = accurateorbitab_Database::accurateorbitab_install();
	if ( is_wp_error( $accurateorbitab_result ) ) {
		return $accurateorbitab_result;
	}
	accurateorbitab_Frontend::accurateorbitab_install_pages();
	// The version store replaces the pre-1.0 schema counter.
	delete_option( 'ACCURATEORBITAB_db_version' );
}

if ( version_compare( $accurateorbitab_old_version, '1.1', '<' ) ) {
	// 1.1: add settings introduced since 1.0 (form colors, hide duration and description, and any other
	// missing default) without changing saved values, and keep the default form fields in place.
	accurateorbitab_Database::accurateorbitab_form_defaults();
	accurateorbitab_Database::accurateorbitab_slot_default();
	accurateorbitab_Database::accurateorbitab_settings_defaults();
	// One switch for the customer Cancel button: fold the retired "Hide Cancel Button" setting.
	accurateorbitab_Database::accurateorbitab_fold_cancel_setting();
}

if ( version_compare( $accurateorbitab_old_version, '1.2', '<' ) ) {
	// 1.2: orders keep the Stripe payment ID (dbDelta adds the column and its unique index).
	$accurateorbitab_result = accurateorbitab_Order_Repository::accurateorbitab_install();
	if ( is_wp_error( $accurateorbitab_result ) ) {
		return $accurateorbitab_result;
	}
}

if ( version_compare( $accurateorbitab_old_version, '1.4', '<' ) ) {
	// 1.4: orders keep the amount paid (dbDelta adds the column); orders already paid in full record their total.
	$accurateorbitab_result = accurateorbitab_Order_Repository::accurateorbitab_install();
	if ( is_wp_error( $accurateorbitab_result ) ) {
		return $accurateorbitab_result;
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time upgrade of this plugin's own table.
	$accurateorbitab_filled = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET accurateorbitab_paid_amount = accurateorbitab_total WHERE accurateorbitab_payment_status = %s AND accurateorbitab_paid_amount IS NULL', accurateorbitab_Database::accurateorbitab_table( 'orders' ), 'paid' ) );
	if ( false === $accurateorbitab_filled ) {
		return accurateorbitab_Service_Repository::accurateorbitab_db_error();
	}
	// 1.4: order status follows the payment, so orders already paid or part-paid move from Pending to Processing.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time upgrade of this plugin's own table.
	$accurateorbitab_moved = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET accurateorbitab_status = %s WHERE accurateorbitab_status = %s AND accurateorbitab_payment_status IN (%s, %s)', accurateorbitab_Database::accurateorbitab_table( 'orders' ), 'processing', 'pending', 'paid', 'partial' ) );
	if ( false === $accurateorbitab_moved ) {
		return accurateorbitab_Service_Repository::accurateorbitab_db_error();
	}
}

if ( version_compare( $accurateorbitab_old_version, '1.5', '<' ) ) {
	// 1.5: payment history of orders (card payments, refunds and payment links).
	$accurateorbitab_result = accurateorbitab_Order_Payments::accurateorbitab_install();
	if ( is_wp_error( $accurateorbitab_result ) ) {
		return $accurateorbitab_result;
	}
}

if ( version_compare( $accurateorbitab_old_version, '2.0', '<' ) ) {
	// 2.0: notifications shown in the admin header bell.
	$accurateorbitab_result = accurateorbitab_Admin_Notifications::accurateorbitab_install();
	if ( is_wp_error( $accurateorbitab_result ) ) {
		return $accurateorbitab_result;
	}
}

if ( version_compare( $accurateorbitab_old_version, '2.1', '<' ) ) {
	// 2.1: day services (dbDelta adds the services "skip days off" column and the appointments "all day" column).
	$accurateorbitab_result = accurateorbitab_Database::accurateorbitab_install();
	if ( is_wp_error( $accurateorbitab_result ) ) {
		return $accurateorbitab_result;
	}
}

// Record the version and when this site reached it; reactivating the same version keeps the original date.
if ( ACCURATEORBITAB_VERSION !== $accurateorbitab_old_version ) {
	accurateorbitab_Database::accurateorbitab_update_db_store( 'db_version', ACCURATEORBITAB_VERSION );
	accurateorbitab_Database::accurateorbitab_update_db_store( 'updated_date_' . ACCURATEORBITAB_VERSION, current_time( 'mysql' ) );
}

return true;
