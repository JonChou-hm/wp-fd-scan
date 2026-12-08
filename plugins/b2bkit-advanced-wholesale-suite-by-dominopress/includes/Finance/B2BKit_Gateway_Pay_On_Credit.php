<?php
/**
 * Pay on Credit Gateway
 *
 * @package B2BKit\Finance
 */

namespace B2BKit\Finance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom WooCommerce Payment Gateway for B2B Credit
 */
class B2BKit_Gateway_Pay_On_Credit extends \WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'b2bkit_credit';
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'B2B Pay on Credit', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
		$this->method_description = __( 'Allows B2B customers to check out using their pre-approved company credit limit.', 'b2bkit-advanced-wholesale-suite-by-dominopress' );

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables
		$this->title        = $this->get_option( 'title' );
		$this->description  = $this->get_option( 'description' );

		// Actions
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Initialize Gateway Settings Form Fields
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable/Disable', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable B2B Pay on Credit', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'default' => 'yes'
			),
			'title' => array(
				'title'       => __( 'Title', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'default'     => __( 'Pay on Credit (Net 30)', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'desc_tip'    => true,
			),
			'description' => array(
				'title'       => __( 'Description', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'default'     => __( 'Pay using your company\'s approved credit balance.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			),
		);
	}

	/**
	 * Check if this gateway is available for use.
	 *
	 * @return bool
	 */
	public function is_available() {
		$is_available = parent::is_available();

		if ( ! $is_available ) {
			return false;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		$user_id    = get_current_user_id();
		$company_id = get_user_meta( $user_id, 'b2bkit_company_id', true );

		if ( ! $company_id ) {
			return false; // Not a B2B company user
		}

		// Check if company has sufficient credit
		global $wpdb;
		$credit = $wpdb->get_row( $wpdb->prepare( "SELECT credit_limit, balance, status FROM {$wpdb->prefix}b2bkit_credit_accounts WHERE company_id = %d", $company_id ) );

		if ( ! $credit || 'active' !== $credit->status ) {
			return false;
		}

		$available_credit = (float) $credit->credit_limit - (float) $credit->balance;
		$cart_total       = WC()->cart ? WC()->cart->get_total( 'edit' ) : 0;

		if ( $available_credit < $cart_total ) {
			return false;
		}

		return true;
	}

	/**
	 * Process the payment and return the result.
	 *
	 * @param int $order_id
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		// Mark as on-hold (we're awaiting the net 30 payment)
		// Or completed/processing depending on workflow. 
		// Actually, let's mark it as processing and let the Credit_Manager handle the deduction.
		$order->update_status( 'processing', __( 'Awaiting B2B Credit settlement.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );

		// Reduce stock levels
		wc_reduce_stock_levels( $order_id );

		// Remove cart
		WC()->cart->empty_cart();

		// Return thank you redirect
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order )
		);
	}
}
