<?php
namespace B2BKit\Companies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Budgets {

	public function init() {
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_budget' ) );
		// Future: Admin UI to set budgets on User/Department level
	}

	public function validate_budget() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		
		$user_id = get_current_user_id();
		$budget  = get_user_meta( $user_id, '_b2bkit_budget_limit', true );
		
		if ( empty( $budget ) ) {
			return; // No budget set
		}

		$spent = $this->get_spent_budget( $user_id );
		$cart_total = WC()->cart->get_total( 'edit' ); // Get raw total

		if ( ( $spent + $cart_total ) > $budget ) {
			// This relies on the Approval Workflow catching the order, 
			// but we can also hard-block it if strict rules apply.
			// For now, we will add a notice that it requires approval.
			wc_add_notice( __( 'Your order exceeds your remaining budget and will require manager approval.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 'notice' );
			
			// We set a transient or session variable so Approval_Workflow knows to intercept
			WC()->session->set( 'b2bkit_budget_exceeded', true );
		} else {
			WC()->session->set( 'b2bkit_budget_exceeded', false );
		}
	}

	private function get_spent_budget( $user_id ) {
		// Calculate total spent by user in current month/year
		global $wpdb;
		$start_date = date( 'Y-m-01 00:00:00' );
		$end_date   = date( 'Y-m-t 23:59:59' );
		
		$query = $wpdb->prepare( "
			SELECT SUM(meta_value) 
			FROM {$wpdb->postmeta} pm
			JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			JOIN {$wpdb->postmeta} pm_customer ON p.ID = pm_customer.post_id
			WHERE p.post_type = 'shop_order'
			AND p.post_status IN ('wc-completed', 'wc-processing')
			AND p.post_date >= %s
			AND p.post_date <= %s
			AND pm.meta_key = '_order_total'
			AND pm_customer.meta_key = '_customer_user'
			AND pm_customer.meta_value = %d
		", $start_date, $end_date, $user_id );
		
		return (float) $wpdb->get_var( $query );
	}
}
