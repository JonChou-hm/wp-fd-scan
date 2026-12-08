<?php
namespace B2BKit\Procurement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

class WC_Gateway_B2B_PO extends \WC_Payment_Gateway {
	public function __construct() {
		$this->id                 = 'b2bkit_po';
		$this->icon               = '';
		$this->has_fields         = true;
		$this->method_title       = __( 'Purchase Order (B2BKit)', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
		$this->method_description = __( 'Allows B2B customers to pay via Purchase Order.', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
		
		$this->init_form_fields();
		$this->init_settings();
		
		$this->title       = $this->get_option( 'title', __( 'Purchase Order', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		$this->description = $this->get_option( 'description', __( 'Please enter your PO Number.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_po_number' ), 10, 2 );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable/Disable', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Purchase Order payment', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'default' => 'yes'
			),
			'title' => array(
				'title'       => __( 'Title', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'default'     => __( 'Purchase Order', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'desc_tip'    => true,
			),
		);
	}

	public function payment_fields() {
		echo wpautop( wp_kses_post( $this->description ) );
		woocommerce_form_field( 'b2bkit_po_number', array(
			'type'     => 'text',
			'class'    => array('b2bkit-po-number-field form-row-wide'),
			'label'    => __( 'PO Number', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'required' => true,
		) );
	}

	public function validate_fields() {
		if ( empty( $_POST['b2bkit_po_number'] ) ) {
			wc_add_notice( __( 'Purchase Order Number is required.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'error' );
			return false;
		}
		return true;
	}

	public function save_po_number( $order_id, $data ) {
		if ( isset( $_POST['b2bkit_po_number'] ) ) {
			update_post_meta( $order_id, '_b2bkit_po_number', sanitize_text_field( $_POST['b2bkit_po_number'] ) );
		}
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		
		// Mark as on-hold (awaiting payment/invoice generation)
		$order->update_status( 'on-hold', __( 'Awaiting B2B invoice generation.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		
		// Reduce stock levels
		wc_reduce_stock_levels( $order_id );
		
		// Remove cart
		WC()->cart->empty_cart();
		
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order )
		);
	}
}
