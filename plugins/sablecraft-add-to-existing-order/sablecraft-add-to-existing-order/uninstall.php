<?php
/**
 * Removes Sablecraft Add to Existing Order's settings when the plugin is deleted.
 *
 * Links stored on past orders (_ateo_parent_order / _ateo_child_orders) are deliberately
 * kept so order history still makes sense.
 *
 * @package Sablecraft_Add_To_Existing_Order
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Shipping method instances in zones.
$sablecraft_ateo_instances = $wpdb->get_col( $wpdb->prepare( "SELECT instance_id FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id = %s", 'add_to_existing_order' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( $sablecraft_ateo_instances as $sablecraft_ateo_instance ) {
	delete_option( 'woocommerce_add_to_existing_order_' . absint( $sablecraft_ateo_instance ) . '_settings' );
}
$wpdb->delete( $wpdb->prefix . 'woocommerce_shipping_zone_methods', array( 'method_id' => 'add_to_existing_order' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Per-user "setup notice dismissed" flag.
delete_metadata( 'user', 0, 'sablecraft_ateo_setup_notice_dismissed', '', true );

// Shipping rates are cached per session; clear WooCommerce's shipping cache version.
delete_transient( 'shipping-transient-version' );
