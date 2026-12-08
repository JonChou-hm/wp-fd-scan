<?php
/**
 * Frontend REST API Controller
 * Provides endpoints for Customer Portal actions (e.g. Subaccount Approvals)
 *
 * @package B2BKit\REST
 */

namespace B2BKit\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Frontend_API_Controller {

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route( 'b2bkit/v1', '/portal/approvals', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_company_approvals' ),
				'permission_callback' => array( $this, 'check_company_admin_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/portal/approvals/(?P<id>[\d]+)/action', array(
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'process_company_approval_action' ),
				'permission_callback' => array( $this, 'check_company_admin_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/portal/quotes', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_portal_quotes' ),
				'permission_callback' => array( $this, 'check_customer_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/portal/quotes/(?P<id>[\d]+)/messages', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_portal_quote_messages' ),
				'permission_callback' => array( $this, 'check_customer_permissions' ),
			),
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_portal_quote_message' ),
				'permission_callback' => array( $this, 'check_customer_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/portal/invoices', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_portal_invoices' ),
				'permission_callback' => array( $this, 'check_customer_permissions' ),
			),
		) );
	}

	public function check_customer_permissions() {
		return is_user_logged_in();
	}

	public function check_company_admin_permissions() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$user = wp_get_current_user();
		// Allow if they are a company owner or admin
		return in_array( 'b2bkit_company_owner', (array) $user->roles ) || in_array( 'b2bkit_company_admin', (array) $user->roles );
	}

	public function get_company_approvals( $request ) {
		$user_id = get_current_user_id();
		$company_id = get_user_meta( $user_id, 'b2bkit_company_id', true );

		if ( ! $company_id ) {
			return new \WP_Error( 'no_company', 'User is not assigned to a company', array( 'status' => 403 ) );
		}

		$args = array(
			'limit'  => -1,
			'status' => 'pending-approval',
			'meta_key'   => '_b2bkit_company_id',
			'meta_value' => $company_id,
		);
		
		// In a real scenario we'd query by the company ID. For this demonstration, we query all pending 
		// and filter by the buyer's company ID.
		$orders = wc_get_orders( array(
			'limit'  => -1,
			'status' => 'pending-approval',
		) );

		$results = array();
		foreach ( $orders as $order ) {
			$order_company_id = get_user_meta( $order->get_customer_id(), 'b2bkit_company_id', true );
			
			if ( $order_company_id == $company_id ) {
				$results[] = array(
					'id'          => $order->get_id(),
					'buyer'       => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
					'total'       => $order->get_total(),
					'currency'    => $order->get_currency(),
					'date'        => $order->get_date_created()->date( 'Y-m-d H:i:s' ),
				);
			}
		}

		return rest_ensure_response( $results );
	}

	public function process_company_approval_action( $request ) {
		$order_id = $request->get_param( 'id' );
		$action   = $request->get_param( 'action' );

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'invalid_order', 'Invalid Order ID', array( 'status' => 404 ) );
		}

		// Security Check: Make sure the order actually belongs to this company
		$user_id = get_current_user_id();
		$company_id = get_user_meta( $user_id, 'b2bkit_company_id', true );
		$order_company_id = get_user_meta( $order->get_customer_id(), 'b2bkit_company_id', true );

		if ( $company_id != $order_company_id ) {
			return new \WP_Error( 'forbidden', 'You do not have permission to approve this order', array( 'status' => 403 ) );
		}

		if ( 'approve' === $action ) {
			$order->update_status( 'processing', __( 'Order approved by Company Administrator.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		} elseif ( 'reject' === $action ) {
			$order->update_status( 'cancelled', __( 'Order rejected by Company Administrator.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		} else {
			return new \WP_Error( 'invalid_action', 'Invalid Action', array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'success' => true ) );
	}

	public function get_portal_quotes( $request ) {
		$user_id = get_current_user_id();
		global $wpdb;
		$quotes = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}b2bkit_quotes WHERE user_id = %d ORDER BY created_at DESC", $user_id ) );
		return rest_ensure_response( $quotes );
	}

	public function get_portal_quote_messages( $request ) {
		$quote_id = $request->get_param( 'id' );
		$user_id = get_current_user_id();

		global $wpdb;
		$quote = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}b2bkit_quotes WHERE id = %d AND user_id = %d", $quote_id, $user_id ) );
		
		if ( ! $quote ) {
			return new \WP_Error( 'forbidden', 'You do not have permission to view this quote', array( 'status' => 403 ) );
		}

		$messages = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}b2bkit_messages WHERE quote_id = %d ORDER BY created_at ASC", $quote_id ) );
		return rest_ensure_response( $messages );
	}

	public function add_portal_quote_message( $request ) {
		$quote_id = $request->get_param( 'id' );
		$user_id = get_current_user_id();
		$message  = sanitize_textarea_field( $request->get_param( 'message' ) );

		if ( empty( $message ) ) {
			return new \WP_Error( 'empty_message', 'Message cannot be empty', array( 'status' => 400 ) );
		}

		global $wpdb;
		$quote = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}b2bkit_quotes WHERE id = %d AND user_id = %d", $quote_id, $user_id ) );
		
		if ( ! $quote ) {
			return new \WP_Error( 'forbidden', 'You do not have permission to view this quote', array( 'status' => 403 ) );
		}

		$wpdb->insert(
			$wpdb->prefix . 'b2bkit_messages',
			array(
				'quote_id'   => $quote_id,
				'sender_id'  => $user_id,
				'message'    => $message,
			),
			array( '%d', '%d', '%s' )
		);

		return rest_ensure_response( array( 'success' => true ) );
	}

	public function get_portal_invoices( $request ) {
		$user_id = get_current_user_id();
		$company_id = get_user_meta( $user_id, 'b2bkit_company_id', true );

		if ( ! $company_id ) {
			return rest_ensure_response( array() );
		}

		global $wpdb;
		$invoices = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}b2bkit_invoices WHERE company_id = %d ORDER BY due_date DESC", $company_id ) );
		return rest_ensure_response( $invoices );
	}
}
