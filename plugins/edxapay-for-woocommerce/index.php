<?php
/**
 * Plugin Name: Edxapay For WooCommerce
 * Description: Integrate Edxapay payment gateway to Woocommerce to start accepting FPX, VISA/Mastercard and eWallet Payment
 * Version: 1.0.3
 * Author: Edxapay
 * Author URI: https://edxapay.com
 * WC tested up to: 7.5.1
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

# Include Edxapay Class and register Payment Gateway with WooCommerce
add_action( 'plugins_loaded', 'edxapay_init', 0 );

function edxapay_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	include_once('src/edxapay.php');

	add_filter( 'woocommerce_payment_gateways', 'add_edxapay_to_woocommerce' );
	function add_edxapay_to_woocommerce( $methods ) {
		$methods[] = 'edxaPay';

		return $methods;
	}
}

# Add custom action links
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'edxapay_links' );

function edxapay_links( $links ) {
	$plugin_links = array(
		'<a href="' . admin_url( 'admin.php?page=wc-settings&tab=checkout&section=edxapay' ) . '">' . __( 'Settings', 'edxapay' ) . '</a>',
	);

	# Merge our new link with the default ones
	return array_merge( $plugin_links, $links );
}

add_action( 'init', 'edxapay_check_response', 15 );

function edxapay_check_response() {
	# If the parent WC_Payment_Gateway class doesn't exist it means WooCommerce is not installed on the site, so do nothing
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	include_once('src/edxapay.php');

	$edxapay = new edxapay();
	$edxapay->check_edxapay_response();

}

