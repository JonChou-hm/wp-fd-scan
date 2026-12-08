<?php
namespace B2BKit\Finance;

use B2BKit\Rules\Context;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

class WC_Gateway_B2B_Credit extends \WC_Payment_Gateway {
	public function __construct() {
		$this->id                 = 'b2bkit_credit';
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'Pay on Credit (B2BKit)', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
		$this->method_description = __( 'Allows B2B customers to pay using their authorized company credit line.', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
		
		$this->init_form_fields();
		$this->init_settings();
		
		$this->title       = $this->get_option( 'title', __( 'Pay on Credit', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		$this->description = $this->get_option( 'description', __( 'Pay using your company credit line. Subject to available balance.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable/Disable', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Credit payment', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'default' => 'yes'
			),
			'title' => array(
				'title'       => __( 'Title', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'default'     => __( 'Pay on Credit', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'desc_tip'    => true,
			),
		);
	}

	public function is_available() {
		$is_available = parent::is_available();
		if ( ! $is_available ) {
			return false;
		}

		// Only available if user has a company and credit account
		$context = Context::from_globals();
		$company_id = $context->get_company_id();
		
		if ( ! $company_id ) {
			return false;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'b2bkit_credit_accounts';
		$account = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE company_id = %d AND status = 'active'", $company_id ) );

		return $account ? true : false;
	}

	public function payment_fields() {
		$context = Context::from_globals();
		$company_id = $context->get_company_id();
		
		global $wpdb;
		$table = $wpdb->prefix . 'b2bkit_credit_accounts';
		$account = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE company_id = %d", $company_id ) );
		
		if ( $account ) {
			$available = $account->credit_limit - $account->balance;
			echo wpautop( wp_kses_post( $this->description ) );
			echo '<p><strong>' . esc_html__( 'Available Credit: ', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) . wc_price( $available ) . '</strong></p>';
		}
	}

	public function validate_fields() {
		$context = Context::from_globals();
		$company_id = $context->get_company_id();
		
		global $wpdb;
		$table = $wpdb->prefix . 'b2bkit_credit_accounts';
		$account = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE company_id = %d", $company_id ) );
		
		if ( ! $account ) {
			wc_add_notice( __( 'Credit account not found.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'error' );
			return false;
		}

		$available = $account->credit_limit - $account->balance;
		$cart_total = WC()->cart->get_total( 'edit' );

		if ( $cart_total > $available ) {
			wc_add_notice( __( 'Insufficient credit balance for this transaction.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'error' );
			return false;
		}

		return true;
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$context = Context::from_globals();
		$company_id = $context->get_company_id();
		
		global $wpdb;
		$account_table = $wpdb->prefix . 'b2bkit_credit_accounts';
		$tx_table = $wpdb->prefix . 'b2bkit_credit_transactions';

		$account = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$account_table} WHERE company_id = %d", $company_id ) );
		
		if ( $account ) {
			// Add to balance (debt)
			$new_balance = $account->balance + $order->get_total();
			$wpdb->update(
				$account_table,
				array( 'balance' => $new_balance ),
				array( 'id' => $account->id ),
				array( '%f' ),
				array( '%d' )
			);

			// Log transaction
			$wpdb->insert(
				$tx_table,
				array(
					'account_id' => $account->id,
					'type'       => 'debit',
					'amount'     => $order->get_total(),
					'reference'  => 'Order #' . $order_id,
				),
				array( '%d', '%s', '%f', '%s' )
			);
		}
		
		// Mark as processing (since credit acts as payment)
		$order->update_status( 'processing', __( 'Paid on B2B Credit.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		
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
