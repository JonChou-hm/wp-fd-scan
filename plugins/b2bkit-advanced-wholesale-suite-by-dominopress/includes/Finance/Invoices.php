<?php
/**
 * Invoices
 *
 * @package B2BKit\Finance
 */

namespace B2BKit\Finance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Invoices {

	public function init() {
		// Listen for completed B2B checkout events to automatically generate invoices
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'generate_invoice_on_checkout' ), 20, 3 );
	}

	public function generate_invoice_on_checkout( $order_id, $posted_data, $order ) {
		// Only generate an invoice if they used a B2B method
		$method = $order->get_payment_method();
		if ( ! in_array( $method, array( 'b2bkit_po', 'b2bkit_credit' ) ) ) {
			return;
		}

		$company_id = get_user_meta( $order->get_customer_id(), 'b2bkit_company_id', true );
		if ( ! $company_id ) return;

		global $wpdb;
		
		// Get Payment Terms
		$terms = $wpdb->get_var( $wpdb->prepare( "SELECT payment_terms FROM {$wpdb->prefix}b2bkit_companies WHERE id = %d", $company_id ) );
		$days = (int) str_replace( 'net_', '', $terms ?: 'net_30' );
		$due_date = date( 'Y-m-d H:i:s', strtotime( "+{$days} days" ) );

		// Insert Invoice Record
		$wpdb->insert(
			"{$wpdb->prefix}b2bkit_invoices",
			array(
				'company_id' => $company_id,
				'order_id'   => $order_id,
				'amount'     => $order->get_total(),
				'status'     => 'unpaid',
				'due_date'   => $due_date
			)
		);

		$invoice_id = $wpdb->insert_id;
		$order->add_order_note( sprintf( __( 'B2B Invoice #%d automatically generated. Due: %s', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), $invoice_id, $due_date ) );
		
		// Trigger automation
		do_action( 'b2bkit_invoice_generated', $invoice_id );
	}
}
