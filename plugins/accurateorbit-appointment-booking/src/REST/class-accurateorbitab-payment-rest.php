<?php
/**
 * Payment settings routes and the public card payment route.
 *
 * @package accurateorbitab
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The retried-request check needs a fresh read.
defined( 'ABSPATH' ) || exit;

/** Payments settings (admin) and the PaymentIntent route (booking form). */
final class accurateorbitab_Payment_REST {
	/** Hook the routes. */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) );
	}

	/** Register the routes. */
	public function accurateorbitab_routes(): void {
		register_rest_route(
			'accurateorbitab/v1',
			'/payments',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'callback'            => array( $this, 'accurateorbitab_get' ),
				),
				array(
					'methods'             => 'PUT',
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'callback'            => array( $this, 'accurateorbitab_put' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/payments/stripe-check',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_check' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/stripe-intent',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_intent_permission' ),
				'callback'            => array( $this, 'accurateorbitab_intent' ),
				'args'                => array(
					'accurateorbitab_service_id'     => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_staff_id'       => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'accurateorbitab_start'          => array(
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$',
						'required' => true,
					),
					'accurateorbitab_request_key'    => array(
						'type'     => 'string',
						'pattern'  => '^[a-f0-9-]{36}$',
						'required' => true,
					),
					'accurateorbitab_customer_email' => array(
						'type'      => 'string',
						'maxLength' => 190,
						'default'   => '',
					),
					'accurateorbitab_extensions'     => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Admin check: the plugin management capability and a valid wp_rest nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return true|WP_Error
	 */
	public function accurateorbitab_permission( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_REST::accurateorbitab_can_manage( $accurateorbitab_request );
	}

	/**
	 * Public check for starting a card payment: a booking form nonce and a small budget per visitor.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return true|WP_Error
	 */
	public function accurateorbitab_intent_permission( WP_REST_Request $accurateorbitab_request ) {
		if ( ! wp_verify_nonce( $accurateorbitab_request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'accurateorbitab_nonce', __( 'Refresh the form and try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
		}
		$accurateorbitab_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$accurateorbitab_key     = 'accurateorbitab_pay_' . hash_hmac( 'sha256', $accurateorbitab_address, wp_salt() );
		$accurateorbitab_count   = (int) get_transient( $accurateorbitab_key );
		if ( $accurateorbitab_count >= 15 ) {
			return new WP_Error( 'accurateorbitab_rate', __( 'Too many payment attempts. Please try again later.', 'accurateorbit-appointment-booking' ), array( 'status' => 429 ) );
		}
		set_transient( $accurateorbitab_key, $accurateorbitab_count + 1, 10 * MINUTE_IN_SECONDS );
		return accurateorbitab_Frontend::accurateorbitab_public_permission( $accurateorbitab_request );
	}

	/** Payment settings without secret keys. */
	public function accurateorbitab_get(): array {
		return accurateorbitab_Stripe::accurateorbitab_admin_view();
	}

	/**
	 * Save payment settings.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_put( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $accurateorbitab_request->get_json_params();
		return accurateorbitab_Stripe::accurateorbitab_save( is_array( $accurateorbitab_body ) ? $accurateorbitab_body : array() );
	}

	/**
	 * Check the Stripe keys on the form (only when the admin asks).
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_check( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $accurateorbitab_request->get_json_params();
		return accurateorbitab_Stripe::accurateorbitab_check( is_array( $accurateorbitab_body ) ? $accurateorbitab_body : array() );
	}

	/**
	 * Hashed booking request key, the same one the booking route stores.
	 *
	 * @param string $accurateorbitab_email   Customer email (guests).
	 * @param string $accurateorbitab_request Request key from the form.
	 * @return string
	 */
	public static function accurateorbitab_request_hash( string $accurateorbitab_email, string $accurateorbitab_request ): string {
		$accurateorbitab_identity = is_user_logged_in() ? (string) get_current_user_id() : 'guest:' . strtolower( sanitize_email( $accurateorbitab_email ) );
		return hash( 'sha256', $accurateorbitab_identity . ':' . $accurateorbitab_request );
	}

	/**
	 * Start the card payment for a booking: the amount comes from the server, never the browser.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error Client secret and amount, or no payment needed.
	 */
	public function accurateorbitab_intent( WP_REST_Request $accurateorbitab_request ) {
		global $wpdb;
		if ( ! accurateorbitab_Stripe::accurateorbitab_ready() ) {
			return new WP_Error( 'accurateorbitab_stripe_off', __( 'Card payments are not available. Choose another payment option.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) );
		}
		$accurateorbitab_email = is_user_logged_in() ? wp_get_current_user()->user_email : sanitize_email( (string) $accurateorbitab_request['accurateorbitab_customer_email'] );
		if ( ! is_email( $accurateorbitab_email ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a valid email address.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_hash = self::accurateorbitab_request_hash( $accurateorbitab_email, (string) $accurateorbitab_request['accurateorbitab_request_key'] );
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_request_key = %s', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_hash ) ) ) {
			return new WP_Error( 'accurateorbitab_already_booked', __( 'This booking is already saved.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		$accurateorbitab_service = accurateorbitab_Service_Repository::accurateorbitab_service( (int) $accurateorbitab_request['accurateorbitab_service_id'] );
		if ( is_wp_error( $accurateorbitab_service ) || 'active' !== $accurateorbitab_service['accurateorbitab_status'] ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose an active service.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_start = (string) $accurateorbitab_request['accurateorbitab_start'];
		$accurateorbitab_slots = accurateorbitab_Appointment_Repository::accurateorbitab_slots( (int) $accurateorbitab_service['accurateorbitab_id'], substr( $accurateorbitab_start, 0, 10 ), (int) $accurateorbitab_request['accurateorbitab_staff_id'] );
		if ( is_wp_error( $accurateorbitab_slots ) ) {
			return $accurateorbitab_slots;
		}
		// Take no money for a time that is no longer free; the booking save checks again under its lock.
		$accurateorbitab_slot = null;
		foreach ( $accurateorbitab_slots['accurateorbitab_slots'] as $accurateorbitab_item ) {
			if ( isset( $accurateorbitab_item['accurateorbitab_start'] ) && $accurateorbitab_start === $accurateorbitab_item['accurateorbitab_start'] ) {
				$accurateorbitab_slot = $accurateorbitab_item;
				break;
			}
		}
		if ( null === $accurateorbitab_slot ) {
			return new WP_Error( 'accurateorbitab_slot_taken', __( 'This time is no longer available. Choose another time.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		// "Any available" gets the member the booking save would pick now: the first free one in round-robin order.
		$accurateorbitab_assigned = (int) $accurateorbitab_request['accurateorbitab_staff_id'];
		if ( $accurateorbitab_assigned <= 0 && ! empty( $accurateorbitab_slot['accurateorbitab_staff_ids'] ) ) {
			$accurateorbitab_assigned = (int) reset( $accurateorbitab_slot['accurateorbitab_staff_ids'] );
		}
		$accurateorbitab_input = array(
			'accurateorbitab_service_id'        => (int) $accurateorbitab_service['accurateorbitab_id'],
			'accurateorbitab_assigned_staff_id' => max( 0, $accurateorbitab_assigned ),
			'accurateorbitab_staff_id'          => (int) $accurateorbitab_request['accurateorbitab_staff_id'],
			'accurateorbitab_start'             => $accurateorbitab_start,
			'accurateorbitab_customer_email'    => $accurateorbitab_email,
			'accurateorbitab_extensions'        => is_array( $accurateorbitab_request['accurateorbitab_extensions'] ) ? $accurateorbitab_request['accurateorbitab_extensions'] : array(),
		);
		/** This filter is documented in src/Modules/Appointment/class-accurateorbitab-appointment-repository.php */
		$accurateorbitab_price = apply_filters( 'accurateorbitab_booking_price', $accurateorbitab_service['accurateorbitab_price'], $accurateorbitab_input, $accurateorbitab_service, true );
		if ( is_wp_error( $accurateorbitab_price ) ) {
			return $accurateorbitab_price;
		}
		/**
		 * Filters the amount a card payment is started for, after the booking's own price.
		 *
		 * For example, the total of several appointments paid together. Return a WP_Error to refuse.
		 *
		 * @param string|float    $accurateorbitab_price   Price of this booking.
		 * @param array           $accurateorbitab_input   Booking being paid (with accurateorbitab_assigned_staff_id).
		 * @param WP_REST_Request $accurateorbitab_request The payment request.
		 */
		$accurateorbitab_price = apply_filters( 'accurateorbitab_payment_amount', $accurateorbitab_price, $accurateorbitab_input, $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_price ) ) {
			return $accurateorbitab_price;
		}
		$accurateorbitab_price = number_format( max( 0, round( (float) $accurateorbitab_price, 2 ) ), 2, '.', '' );
		if ( accurateorbitab_Stripe::accurateorbitab_minor( $accurateorbitab_price, accurateorbitab_Stripe::accurateorbitab_currency() ) <= 0 ) {
			// Nothing to pay: the form books straight away.
			return array(
				'accurateorbitab_amount' => '0.00',
				'accurateorbitab_intent' => '',
			);
		}
		return accurateorbitab_Stripe::accurateorbitab_create_intent(
			array(
				'request'      => $accurateorbitab_hash,
				'service_id'   => (int) $accurateorbitab_service['accurateorbitab_id'],
				'service_name' => (string) $accurateorbitab_service['accurateorbitab_name'],
				'start'        => $accurateorbitab_start,
				'price'        => $accurateorbitab_price,
			)
		);
	}
}
