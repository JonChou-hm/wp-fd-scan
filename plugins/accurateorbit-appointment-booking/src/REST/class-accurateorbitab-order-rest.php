<?php
/**
 * Admin-only order endpoints.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;
/** Registers protected financial administration endpoints. */
final class accurateorbitab_Order_REST {
	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) ); }
	/**
	 * Register routes.
	 */
	public function accurateorbitab_routes(): void {
		register_rest_route(
			'accurateorbitab/v1',
			'/orders',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( 'accurateorbitab_Order_Repository', 'accurateorbitab_list' ),
				'args'                => array(
					'accurateorbitab_page'           => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 10000,
						'default' => 1,
					),
					'accurateorbitab_search'         => array(
						'type'      => 'string',
						'maxLength' => 160,
					),
					'accurateorbitab_status'         => array(
						'type' => 'string',
						'enum' => array( '', 'pending', 'processing', 'completed', 'cancelled' ),
					),
					'accurateorbitab_payment_status' => array(
						'type' => 'string',
						'enum' => array( '', 'pending', 'partial', 'paid', 'refunded', 'failed' ),
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/orders/(?P<accurateorbitab_id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'callback'            => array( $this, 'accurateorbitab_get' ),
				),
				array(
					'methods'             => 'PUT',
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'callback'            => array( $this, 'accurateorbitab_update' ),
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'callback'            => array( $this, 'accurateorbitab_delete' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/orders/bulk-update',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_bulk_update' ),
				'args'                => array(
					'accurateorbitab_ids'            => array(
						'type'     => 'array',
						'required' => true,
						'minItems' => 1,
						'maxItems' => 100,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'accurateorbitab_status'         => array(
						'type' => 'string',
						'enum' => array( 'pending', 'processing', 'completed', 'cancelled' ),
					),
					'accurateorbitab_payment_status' => array(
						'type' => 'string',
						'enum' => array( 'pending', 'partial', 'paid', 'refunded', 'failed' ),
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/orders/bulk-delete',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_bulk_delete' ),
				'args'                => array(
					'accurateorbitab_ids' => array(
						'type'     => 'array',
						'required' => true,
						'minItems' => 1,
						'maxItems' => 100,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
			)
		);
		// Payment box: history, refunds and payment links of one order.
		register_rest_route(
			'accurateorbitab/v1',
			'/orders/(?P<accurateorbitab_id>\d+)/payments',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_payments' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/orders/(?P<accurateorbitab_id>\d+)/payments/refund',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_refund' ),
				'args'                => array(
					'accurateorbitab_payment_id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'accurateorbitab_amount'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'accurateorbitab_note'       => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 200,
					),
					'accurateorbitab_cancel_ids' => array(
						'type'     => 'array',
						'default'  => array(),
						'maxItems' => 100,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/orders/(?P<accurateorbitab_id>\d+)/payments/link',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_link' ),
				'args'                => array(
					'accurateorbitab_amount' => array(
						'type'     => 'string',
						'required' => true,
					),
					'accurateorbitab_send'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/orders/(?P<accurateorbitab_id>\d+)/payments/link/(?P<accurateorbitab_payment_id>\d+)/(?P<accurateorbitab_action>send|cancel)',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_link_action' ),
			)
		);
	}

	/**
	 * Money, history and the order's appointments for the Payment box.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_payments( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Order_Payments::accurateorbitab_view( (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Refund a card payment and cancel the chosen appointments.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_refund( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Order_Payments::accurateorbitab_refund(
			(int) $accurateorbitab_request['accurateorbitab_id'],
			(int) $accurateorbitab_request['accurateorbitab_payment_id'],
			(string) $accurateorbitab_request['accurateorbitab_amount'],
			(string) $accurateorbitab_request['accurateorbitab_note'],
			array_map( 'absint', (array) $accurateorbitab_request['accurateorbitab_cancel_ids'] )
		);
	}

	/**
	 * Create a Stripe payment link for the balance, and email it when asked.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_link( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Order_Payments::accurateorbitab_create_link(
			(int) $accurateorbitab_request['accurateorbitab_id'],
			(string) $accurateorbitab_request['accurateorbitab_amount'],
			(bool) $accurateorbitab_request['accurateorbitab_send']
		);
	}

	/**
	 * Email an open payment link again, or close it.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_link_action( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_order   = (int) $accurateorbitab_request['accurateorbitab_id'];
		$accurateorbitab_payment = (int) $accurateorbitab_request['accurateorbitab_payment_id'];
		return 'send' === $accurateorbitab_request['accurateorbitab_action']
			? accurateorbitab_Order_Payments::accurateorbitab_send_link( $accurateorbitab_order, $accurateorbitab_payment )
			: accurateorbitab_Order_Payments::accurateorbitab_cancel_link( $accurateorbitab_order, $accurateorbitab_payment );
	}

	/**
	 * Delete one order and its appointments.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_delete( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_result = accurateorbitab_Order_Repository::accurateorbitab_delete( (int) $accurateorbitab_request['accurateorbitab_id'] );
		return true === $accurateorbitab_result ? array( 'accurateorbitab_deleted' => true ) : $accurateorbitab_result;
	}

	/**
	 * Delete several orders and their appointments. One failure does not stop the rest.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return array IDs deleted and the ones that failed, with a reason.
	 */
	public function accurateorbitab_bulk_delete( WP_REST_Request $accurateorbitab_request ): array {
		$accurateorbitab_done   = array();
		$accurateorbitab_failed = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'absint', (array) $accurateorbitab_request['accurateorbitab_ids'] ) ) ) ) as $accurateorbitab_id ) {
			$accurateorbitab_result = accurateorbitab_Order_Repository::accurateorbitab_delete( $accurateorbitab_id );
			if ( true === $accurateorbitab_result ) {
				$accurateorbitab_done[] = $accurateorbitab_id;
			} else {
				$accurateorbitab_failed[] = array(
					'accurateorbitab_id'      => $accurateorbitab_id,
					'accurateorbitab_message' => is_wp_error( $accurateorbitab_result ) ? $accurateorbitab_result->get_error_message() : __( 'The order could not be deleted.', 'accurateorbit-appointment-booking' ),
				);
			}
		}
		return array(
			'accurateorbitab_done'   => $accurateorbitab_done,
			'accurateorbitab_failed' => $accurateorbitab_failed,
		);
	}
	/**
	 * Change the order status or the payment status of several orders. One failure does not stop the rest.
	 *
	 * Each order is saved as a single order edit would be: a payment change without an order status
	 * also moves the order status (Paid: Processing, Pending: Pending) and approves pending appointments.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return array|WP_Error IDs updated and the ones that failed, with a reason.
	 */
	public function accurateorbitab_bulk_update( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_changes = array();
		foreach ( array( 'accurateorbitab_status', 'accurateorbitab_payment_status' ) as $accurateorbitab_key ) {
			if ( null !== $accurateorbitab_request->get_param( $accurateorbitab_key ) ) {
				$accurateorbitab_changes[ $accurateorbitab_key ] = (string) $accurateorbitab_request->get_param( $accurateorbitab_key );
			}
		}
		if ( 1 !== count( $accurateorbitab_changes ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose one order status or one payment status.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_done   = array();
		$accurateorbitab_failed = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'absint', (array) $accurateorbitab_request['accurateorbitab_ids'] ) ) ) ) as $accurateorbitab_id ) {
			$accurateorbitab_result = accurateorbitab_Order_Repository::accurateorbitab_update( $accurateorbitab_id, $accurateorbitab_changes );
			if ( is_wp_error( $accurateorbitab_result ) ) {
				$accurateorbitab_failed[] = array(
					'accurateorbitab_id'      => $accurateorbitab_id,
					'accurateorbitab_message' => $accurateorbitab_result->get_error_message(),
				);
			} else {
				$accurateorbitab_done[] = $accurateorbitab_id;
			}
		}
		return array(
			'accurateorbitab_done'   => $accurateorbitab_done,
			'accurateorbitab_failed' => $accurateorbitab_failed,
		);
	}

	/**
	 * Require management capability and REST nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 */
	public function accurateorbitab_permission( WP_REST_Request $accurateorbitab_request ) {
		if ( ! current_user_can( 'accurateorbitab_manage_services' ) || ! wp_verify_nonce( $accurateorbitab_request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'accurateorbitab_forbidden', __( 'You cannot manage orders or your session has expired.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) ); }
		return true;
	}

	/**
	 * Read order details.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 */
	public function accurateorbitab_get( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Order_Repository::accurateorbitab_get( (int) $accurateorbitab_request['accurateorbitab_id'] ); }
	/**
	 * Update order metadata.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 */
	public function accurateorbitab_update( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $accurateorbitab_request->get_json_params();
		if ( ! is_array( $accurateorbitab_body ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send valid order settings.', 'accurateorbit-appointment-booking' ) ); }
		return accurateorbitab_Order_Repository::accurateorbitab_update( (int) $accurateorbitab_request['accurateorbitab_id'], $accurateorbitab_body );
	}
}
