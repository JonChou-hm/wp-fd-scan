<?php
/**
 * Approval Workflow
 *
 * @package B2BKit\Procurement
 */

namespace B2BKit\Procurement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Approval_Workflow {

	public function init() {
		// Register custom order status for pending approval
		add_action( 'init', array( $this, 'register_pending_approval_status' ) );
		add_filter( 'wc_order_statuses', array( $this, 'add_approval_status_to_list' ) );

		// Hook into order processing to enforce budget/approval rules
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'intercept_for_approval' ), 10, 3 );
	}

	public function register_pending_approval_status() {
		register_post_status( 'wc-pending-approval', array(
			'label'                     => _x( 'Pending Approval', 'Order status', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'public'                    => true,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Pending Approval <span class="count">(%s)</span>', 'Pending Approval <span class="count">(%s)</span>', 'b2bkit-advanced-wholesale-suite-by-dominopress' )
		) );
	}

	public function add_approval_status_to_list( $order_statuses ) {
		$order_statuses['wc-pending-approval'] = _x( 'Pending Approval', 'Order status', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
		return $order_statuses;
	}

	public function intercept_for_approval( $order_id, $posted_data, $order ) {
		// Check budget or rule engine directives
		$requires_approval = apply_filters( 'b2bkit_order_requires_approval', false, $order );

		if ( $requires_approval ) {
			$order->update_status( 'wc-pending-approval', __( 'Order placed on hold pending manager approval.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
			// Trigger automation workflow
			do_action( 'b2bkit_order_awaiting_approval', $order_id );
		}
	}
}
