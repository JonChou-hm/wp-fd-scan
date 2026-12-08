<?php
/**
 * Plugin Name: EasySheet – Bulk Product Editor for WooCommerce
 * Description: Edit WooCommerce products in a fast, Excel-like spreadsheet interface. Bulk update prices, stock, SKUs, and details effortlessly.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Dharmendra Patidar
 * Author URI: https://www.linkedin.com/in/dharmendra-patidar/
 * License: GPL v2 or later
 * Text Domain: easysheet-bulk-product-editor-for-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EASYSHEET_VERSION', '1.0.0' );
define( 'EASYSHEET_PATH', plugin_dir_path( __FILE__ ) );
define( 'EASYSHEET_URL', plugin_dir_url( __FILE__ ) );

function easysheet_declare_hpos_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'easysheet_declare_hpos_compatibility' );

function easysheet_add_plugin_settings_link( $easysheet_links ) {
	if ( current_user_can( 'manage_woocommerce' ) ) {
		$easysheet_settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=easysheet-bulk-product-editor' ) ),
			esc_html__( 'Settings', 'easysheet-bulk-product-editor-for-woocommerce' )
		);
		array_unshift( $easysheet_links, $easysheet_settings_link );
	}

	return $easysheet_links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'easysheet_add_plugin_settings_link' );

function easysheet_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'EasySheet – Bulk Product Editor for WooCommerce requires WooCommerce to be installed and active.', 'easysheet-bulk-product-editor-for-woocommerce' )
	);
}

function easysheet_initialize_plugin() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'easysheet_woocommerce_missing_notice' );
		return;
	}

	require_once EASYSHEET_PATH . 'includes/class-easysheet-query.php';
	require_once EASYSHEET_PATH . 'includes/class-easysheet-admin.php';
	require_once EASYSHEET_PATH . 'includes/class-easysheet-ajax.php';

	$easysheet_admin = new EasySheet_Admin();
	$easysheet_ajax  = new EasySheet_Ajax();

	$easysheet_admin->easysheet_init();
	$easysheet_ajax->easysheet_init();
}
add_action( 'plugins_loaded', 'easysheet_initialize_plugin' );