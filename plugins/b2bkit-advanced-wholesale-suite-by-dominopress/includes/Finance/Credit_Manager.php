<?php
/**
 * Credit Manager
 *
 * @package B2BKit\Finance
 */

namespace B2BKit\Finance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Credit_Manager {

	public function init() {
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_credit_gateway' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'process_credit_payment' ), 10, 3 );
	}

	public function register_credit_gateway( $gateways ) {
		require_once B2BKIT_PLUGIN_DIR . 'includes/Finance/B2BKit_Gateway_Pay_On_Credit.php';
		$gateways[] = 'B2BKit\Finance\B2BKit_Gateway_Pay_On_Credit';
		return $gateways;
	}

	public function process_credit_payment( $order_id, $posted_data, $order ) {
		if ( 'b2bkit_credit' !== $order->get_payment_method() ) {
			return;
		}

		// Security Check: Verify available balance against order total
		$company_id = get_user_meta( $order->get_customer_id(), 'b2bkit_company_id', true );
		if ( ! $company_id ) return;

		global $wpdb;
		$credit = $wpdb->get_row( $wpdb->prepare( "SELECT credit_limit, balance FROM {$wpdb->prefix}b2bkit_credit_accounts WHERE company_id = %d", $company_id ) );

		if ( $credit && ( $credit->credit_limit - $credit->balance ) >= $order->get_total() ) {
			// Debit the account
			$wpdb->query( $wpdb->prepare( 
				"UPDATE {$wpdb->prefix}b2bkit_credit_accounts SET balance = balance + %f WHERE company_id = %d", 
				$order->get_total(), 
				$company_id 
			) );

			// Insert transaction
			$wpdb->insert( 
				"{$wpdb->prefix}b2bkit_credit_transactions", 
				array(
					'company_id' => $company_id,
					'order_id'   => $order_id,
					'amount'     => $order->get_total(),
					'type'       => 'debit',
				)
			);
			
			$order->payment_complete();
			$order->add_order_note( __( 'Payment securely debited from B2B Credit Account.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		} else {
			$order->update_status( 'failed', __( 'Insufficient B2B Credit balance.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		}
	}
}
