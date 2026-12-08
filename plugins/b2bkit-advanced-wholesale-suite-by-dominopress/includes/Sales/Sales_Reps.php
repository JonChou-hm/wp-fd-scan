<?php
/**
 * Sales Representatives
 *
 * @package B2BKit\Sales
 */

namespace B2BKit\Sales;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sales_Reps {

	public function init() {
		add_action( 'init', array( $this, 'register_role' ) );
		// Attribute order to sales rep
		add_action( 'woocommerce_checkout_create_order', array( $this, 'attribute_order' ), 10, 2 );
	}

	public function register_role() {
		add_role( 'b2bkit_sales_rep', __( 'B2B Sales Rep', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), array(
			'read' => true,
		) );
	}

	public function attribute_order( $order, $data ) {
		$company_id = get_user_meta( $order->get_customer_id(), 'b2bkit_company_id', true );
		if ( ! $company_id ) return;

		global $wpdb;
		$rep_id = $wpdb->get_var( $wpdb->prepare( "SELECT sales_rep_id FROM {$wpdb->prefix}b2bkit_companies WHERE id = %d", $company_id ) );

		if ( $rep_id ) {
			$order->update_meta_data( '_b2bkit_sales_rep_id', $rep_id );
		}
	}
}
