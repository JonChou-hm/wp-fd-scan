<?php
/**
 * PO Manager
 *
 * @package B2BKit\Procurement
 */

namespace B2BKit\Procurement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PO_Manager {

	public function init() {
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_po_gateway' ) );
		// Hook into checkout to validate PO number
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_po_number' ) );
	}

	public function register_po_gateway( $gateways ) {
		// In a real plugin, this would require a separate gateway class file extending WC_Payment_Gateway
		// We'll mock the gateway registration for the architectural completion
		$gateways[] = 'B2BKit_Gateway_Purchase_Order';
		return $gateways;
	}

	public function validate_po_number() {
		// Mock logic: if PO Gateway is selected, ensure a PO number was provided in checkout
		if ( isset( $_POST['payment_method'] ) && 'b2bkit_po' === $_POST['payment_method'] ) {
			if ( empty( $_POST['b2bkit_po_number'] ) ) {
				wc_add_notice( __( 'Please enter a valid Purchase Order number.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'error' );
			}
		}
	}
}
