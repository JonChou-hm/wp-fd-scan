<?php
/**
 * Uninstall NXT Affiliate.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

wp_clear_scheduled_hook( 'nxtaf_cleanup_trashed_affiliates' );
wp_clear_scheduled_hook( 'nxtaf_pro_license_validate_event' );

$nxtaf_settings    = get_option( 'nxtaf_settings', array() );
$nxtaf_delete_data = is_array( $nxtaf_settings ) && ! empty( $nxtaf_settings['delete_all_data_on_uninstall'] );

if ( ! $nxtaf_delete_data ) {
	return;
}

$nxtaf_tables = array(
	$wpdb->prefix . 'nxtaf_applications',
	$wpdb->prefix . 'nxtaf_affiliates',
	$wpdb->prefix . 'nxtaf_coupon_mappings',
	$wpdb->prefix . 'nxtaf_tracking',
	$wpdb->prefix . 'nxtaf_commissions',
	$wpdb->prefix . 'nxtaf_payments',
	$wpdb->prefix . 'nxtaf_payment_items',
	$wpdb->prefix . 'nxtaf_notifications',
	$wpdb->prefix . 'nxtaf_licenses',
	$wpdb->prefix . 'nxtaf_referral_url_assignments',
	$wpdb->prefix . 'nxtaf_referral_visits',
);

foreach ( $nxtaf_tables as $nxtaf_table_name ) {
	$nxtaf_drop_query = $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $nxtaf_table_name );

	if ( ! is_string( $nxtaf_drop_query ) || '' === $nxtaf_drop_query ) {
		continue;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup must remove plugin-owned tables directly.
	$wpdb->query( $nxtaf_drop_query );
}

$nxtaf_option_names = array(
	'nxtaf_settings',
	'nxtaf_db_version',
	'nxtaf_pro_db_version',
	'nxtaf_pro_referral_url_rewrite_signature',
);

foreach ( $nxtaf_option_names as $nxtaf_option_name ) {
	delete_option( $nxtaf_option_name );
}

$nxtaf_meta_key_like = $wpdb->esc_like( 'nxtaf_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup must remove plugin-owned user meta directly.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
		$nxtaf_meta_key_like
	)
);
