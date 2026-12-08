<?php
/**
 * Appointment, customer, form, and notification administration routes.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Booking_REST {
	/**
	 * Shared permission checks.
	 *
	 * @var accurateorbitab_REST
	 */
	private accurateorbitab_REST $accurateorbitab_rest;

	/**
	 * Register this component with WordPress.
	 *
	 * @param accurateorbitab_REST $accurateorbitab_rest  rest value.
	 */
	public function __construct( accurateorbitab_REST $accurateorbitab_rest ) {
		$this->accurateorbitab_rest = $accurateorbitab_rest;
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) );
	}

	/**
	 * Admin check for this class's routes: the plugin management capability and a valid wp_rest nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return true|WP_Error True when allowed.
	 */
	public function accurateorbitab_permission( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_REST::accurateorbitab_can_manage( $accurateorbitab_request );
	}

	/**
	 * Register bounded booking routes.
	 *
	 * @return void Operation result.
	 */
	public function accurateorbitab_routes(): void {
		$accurateorbitab_page = array(
			'accurateorbitab_page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'accurateorbitab_per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 20,
			),
			'accurateorbitab_search'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/dashboard',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'accurateorbitab_dashboard' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_range' => array(
						'type'    => 'string',
						'enum'    => array( 'today', 'this_month', 'last_3_months', 'last_6_months', 'this_year', 'last_year', 'all_time', 'custom' ),
						'default' => 'all_time',
					),
					'accurateorbitab_start' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'accurateorbitab_end'   => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/appointments',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_appointments' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => $accurateorbitab_page,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'accurateorbitab_appointment_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/appointments/bulk',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'accurateorbitab_appointments_bulk' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_ids'    => array(
						'type'     => 'array',
						'required' => true,
						'minItems' => 1,
						'maxItems' => 100,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'accurateorbitab_status' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => accurateorbitab_Appointment_Repository::accurateorbitab_statuses(),
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/appointments/(?P<accurateorbitab_id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_appointment' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_appointment_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		// What an edit would do to the price (edit drawer), without saving it.
		register_rest_route(
			'accurateorbitab/v1',
			'/appointments/(?P<accurateorbitab_id>\d+)/price',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'accurateorbitab_appointment_price' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_service_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_staff_id'   => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'accurateorbitab_start'      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					// Extension data as on the save (each extension validates its own keys).
					'accurateorbitab_extensions' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/availability',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'accurateorbitab_availability' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_service_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_date'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'accurateorbitab_staff_id'   => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/customers',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_customers' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => array_merge(
						$accurateorbitab_page,
						array(
							'accurateorbitab_orderby' => array(
								'type'    => 'string',
								'enum'    => array( 'id', 'spent', 'due' ),
								'default' => 'id',
							),
							'accurateorbitab_order'   => array(
								'type'    => 'string',
								'enum'    => array( 'asc', 'desc' ),
								'default' => 'desc',
							),
						)
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'accurateorbitab_customer_create' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/customers/(?P<accurateorbitab_id>\d+)',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_customer_update' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'accurateorbitab_customer_delete' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/time-locks',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_locks' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'accurateorbitab_lock' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/time-locks/(?P<accurateorbitab_id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'accurateorbitab_unlock' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/form-fields',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'accurateorbitab_fields' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/form-fields/(?P<accurateorbitab_id>\d+)/label',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_field_label' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_id'    => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_label' => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 160,
						'required'  => true,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/form-fields/order',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_field_order' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/form-fields/(?P<accurateorbitab_id>\d+)',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_field_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'accurateorbitab_field_delete' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/notification-templates',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_templates' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_template_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/notifications',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_notifications' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_notifications_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/notification-log',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'accurateorbitab_log' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => $accurateorbitab_page,
			)
		);
	}

	/**
	 * Return aggregate dashboard counts.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return array|WP_Error Operation result.
	 */
	public function accurateorbitab_dashboard( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_range = (string) $accurateorbitab_request->get_param( 'accurateorbitab_range' );
		return accurateorbitab_Appointment_Repository::accurateorbitab_summary(
			$accurateorbitab_range ? $accurateorbitab_range : 'all_time',
			(string) $accurateorbitab_request->get_param( 'accurateorbitab_start' ),
			(string) $accurateorbitab_request->get_param( 'accurateorbitab_end' )
		);
	}

	/**
	 * Return one appointment page.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return array Operation result.
	 */
	public function accurateorbitab_appointments( WP_REST_Request $accurateorbitab_request ): array {
		return accurateorbitab_Appointment_Repository::accurateorbitab_list( $accurateorbitab_request->get_params() );
	}

	/**
	 * Read one appointment.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_appointment( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Appointment_Repository::accurateorbitab_get( (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Change the status of several appointments.
	 *
	 * Appointments are deleted only through their order (see the Orders endpoints). Each appointment
	 * goes through the same save as a single change, so availability checks, transactions and customer
	 * notifications still apply. One failure does not stop the rest.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error IDs that were changed and the ones that failed, with a reason.
	 */
	public function accurateorbitab_appointments_bulk( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_status = (string) $accurateorbitab_request->get_param( 'accurateorbitab_status' );
		if ( ! in_array( $accurateorbitab_status, accurateorbitab_Appointment_Repository::accurateorbitab_statuses(), true ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a status to apply.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_ids    = array_values( array_unique( array_filter( array_map( 'absint', (array) $accurateorbitab_request['accurateorbitab_ids'] ) ) ) );
		$accurateorbitab_done   = array();
		$accurateorbitab_failed = array();
		foreach ( $accurateorbitab_ids as $accurateorbitab_id ) {
			$accurateorbitab_result = $this->accurateorbitab_bulk_status( $accurateorbitab_id, $accurateorbitab_status );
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
	 * Save one appointment with a new status and everything else unchanged.
	 *
	 * @param int    $accurateorbitab_id     Appointment ID.
	 * @param string $accurateorbitab_status New status.
	 * @return mixed Saved row, true when already in that status, or WP_Error.
	 */
	private function accurateorbitab_bulk_status( int $accurateorbitab_id, string $accurateorbitab_status ) {
		$accurateorbitab_row = accurateorbitab_Appointment_Repository::accurateorbitab_get( $accurateorbitab_id );
		if ( is_wp_error( $accurateorbitab_row ) || ! is_array( $accurateorbitab_row ) ) {
			return is_wp_error( $accurateorbitab_row ) ? $accurateorbitab_row : new WP_Error( 'accurateorbitab_not_found', __( 'Appointment not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		if ( $accurateorbitab_status === (string) $accurateorbitab_row['accurateorbitab_status'] ) {
			return true;
		}
		return accurateorbitab_Appointment_Repository::accurateorbitab_save(
			array(
				'accurateorbitab_service_id'      => (int) $accurateorbitab_row['accurateorbitab_service_id'],
				'accurateorbitab_start'           => (string) $accurateorbitab_row['accurateorbitab_start_local'],
				'accurateorbitab_customer_name'   => (string) $accurateorbitab_row['accurateorbitab_customer_name'],
				'accurateorbitab_customer_email'  => (string) $accurateorbitab_row['accurateorbitab_email'],
				'accurateorbitab_customer_phone'  => (string) ( $accurateorbitab_row['accurateorbitab_phone'] ?? '' ),
				'accurateorbitab_status'          => $accurateorbitab_status,
				'accurateorbitab_payment_gateway' => (string) $accurateorbitab_row['accurateorbitab_payment_gateway'],
				'accurateorbitab_payment_status'  => (string) $accurateorbitab_row['accurateorbitab_payment_status'],
				'accurateorbitab_note'            => (string) ( $accurateorbitab_row['accurateorbitab_note'] ?? '' ),
				'accurateorbitab_fields'          => array_map(
					static function ( $accurateorbitab_answer ) {
						return array(
							'accurateorbitab_field_id' => (int) $accurateorbitab_answer['accurateorbitab_field_id'],
							'accurateorbitab_value'    => (string) $accurateorbitab_answer['accurateorbitab_value'],
						);
					},
					(array) ( $accurateorbitab_row['accurateorbitab_fields'] ?? array() )
				),
			),
			$accurateorbitab_id
		);
	}

	/**
	 * Create or update an appointment.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_appointment_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		$accurateorbitab_json = $accurateorbitab_request->get_json_params();
		// Extension data (for example a coupon code); each extension validates its own keys.
		$accurateorbitab_body['accurateorbitab_extensions'] = is_array( $accurateorbitab_json['accurateorbitab_extensions'] ?? null ) ? $accurateorbitab_json['accurateorbitab_extensions'] : array();
		return accurateorbitab_Appointment_Repository::accurateorbitab_save( $accurateorbitab_body, (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Price an edit without saving it: the price before and after and the order's totals.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error
	 */
	public function accurateorbitab_appointment_price( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Appointment_Repository::accurateorbitab_price_preview(
			(int) $accurateorbitab_request['accurateorbitab_id'],
			array(
				'accurateorbitab_service_id' => (int) $accurateorbitab_request['accurateorbitab_service_id'],
				'accurateorbitab_staff_id'   => (int) $accurateorbitab_request['accurateorbitab_staff_id'],
				'accurateorbitab_start'      => (string) $accurateorbitab_request['accurateorbitab_start'],
				'accurateorbitab_extensions' => is_array( $accurateorbitab_request['accurateorbitab_extensions'] ) ? $accurateorbitab_request['accurateorbitab_extensions'] : array(),
			)
		);
	}

	/**
	 * Return open times for one service date.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_availability( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Appointment_Repository::accurateorbitab_slots( (int) $accurateorbitab_request['accurateorbitab_service_id'], (string) $accurateorbitab_request['accurateorbitab_date'], (int) $accurateorbitab_request->get_param( 'accurateorbitab_staff_id' ) );
	}

	/**
	 * Return one customer page.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return array Operation result.
	 */
	public function accurateorbitab_customers( WP_REST_Request $accurateorbitab_request ): array {
		$accurateorbitab_page                                = accurateorbitab_Customer_Repository::accurateorbitab_list(
			(int) $accurateorbitab_request['accurateorbitab_page'],
			(int) $accurateorbitab_request['accurateorbitab_per_page'],
			sanitize_text_field( (string) $accurateorbitab_request->get_param( 'accurateorbitab_search' ) ),
			(string) $accurateorbitab_request['accurateorbitab_orderby'],
			(string) $accurateorbitab_request['accurateorbitab_order']
		);
		$accurateorbitab_page['accurateorbitab_phone_codes'] = accurateorbitab_Validation::accurateorbitab_phone_codes();
		// Site currency, so Total Spent and Due Amount show its symbol.
		$accurateorbitab_settings                         = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_page['accurateorbitab_currency'] = is_array( $accurateorbitab_settings ) ? sanitize_text_field( (string) ( $accurateorbitab_settings['accurateorbitab_currency'] ?? 'USD' ) ) : 'USD';
		return $accurateorbitab_page;
	}

	/**
	 * Save a customer that can be selected on an appointment.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_customer_create( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		return accurateorbitab_Customer_Repository::accurateorbitab_create( $accurateorbitab_body );
	}

	/**
	 * Update one customer.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_customer_update( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		return accurateorbitab_Customer_Repository::accurateorbitab_update( (int) $accurateorbitab_request['accurateorbitab_id'], $accurateorbitab_body );
	}

	/**
	 * Remove a customer who has no appointments.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_customer_delete( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_result = accurateorbitab_Customer_Repository::accurateorbitab_delete( (int) $accurateorbitab_request['accurateorbitab_id'] );
		return true === $accurateorbitab_result ? array( 'accurateorbitab_deleted' => true ) : $accurateorbitab_result;
	}

	/**
	 * List locked times for the calendar range.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return array Operation result.
	 */
	public function accurateorbitab_locks( WP_REST_Request $accurateorbitab_request ): array {
		return accurateorbitab_Appointment_Repository::accurateorbitab_locks( sanitize_text_field( (string) $accurateorbitab_request->get_param( 'accurateorbitab_from' ) ), sanitize_text_field( (string) $accurateorbitab_request->get_param( 'accurateorbitab_to' ) ) );
	}

	/**
	 * Lock one staff range.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_lock( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		return accurateorbitab_Appointment_Repository::accurateorbitab_lock( (string) ( $accurateorbitab_body['accurateorbitab_start'] ?? '' ), (string) ( $accurateorbitab_body['accurateorbitab_end'] ?? '' ) );
	}

	/**
	 * Unlock one staff range.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_unlock( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Appointment_Repository::accurateorbitab_unlock( (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Return form fields.
	 *
	 * @return array Operation result.
	 */
	public function accurateorbitab_fields(): array {
		return accurateorbitab_Form_Repository::accurateorbitab_fields();
	}

	/**
	 * Change only a form field's label (the pencil on the Booking Form preview).
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_field_label( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Form_Repository::accurateorbitab_rename( (int) $accurateorbitab_request['accurateorbitab_id'], (string) $accurateorbitab_request['accurateorbitab_label'] );
	}

	/**
	 * Create or update a form field.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_field_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		return accurateorbitab_Form_Repository::accurateorbitab_save( $accurateorbitab_body, (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Delete a custom form field.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_field_delete( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Form_Repository::accurateorbitab_delete( (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Save form field order.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_field_order( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) || ! isset( $accurateorbitab_body['accurateorbitab_ids'] ) || ! is_array( $accurateorbitab_body['accurateorbitab_ids'] ) ) {
			return is_wp_error( $accurateorbitab_body ) ? $accurateorbitab_body : accurateorbitab_Validation::accurateorbitab_error( __( 'Send the field order as a list of identifiers.', 'accurateorbit-appointment-booking' ) );
		}
		return accurateorbitab_Form_Repository::accurateorbitab_reorder( $accurateorbitab_body['accurateorbitab_ids'] );
	}

	/**
	 * Return notification templates.
	 *
	 * @return array Operation result.
	 */
	public function accurateorbitab_templates(): array {
		return accurateorbitab_Notification_Repository::accurateorbitab_templates();
	}

	/**
	 * Return customer and staff notification messages.
	 *
	 * @return array Operation result.
	 */
	public function accurateorbitab_notifications(): array {
		return array( 'accurateorbitab_items' => accurateorbitab_Notification_Repository::accurateorbitab_items() );
	}

	/**
	 * Save the notification list.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_notifications_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		if ( ! isset( $accurateorbitab_body['accurateorbitab_items'] ) || ! is_array( $accurateorbitab_body['accurateorbitab_items'] ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send the notification list.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_saved = accurateorbitab_Notification_Repository::accurateorbitab_replace( $accurateorbitab_body['accurateorbitab_items'] );
		if ( is_wp_error( $accurateorbitab_saved ) ) {
			return $accurateorbitab_saved;
		}
		return array( 'accurateorbitab_items' => $accurateorbitab_saved );
	}

	/**
	 * Save one notification template.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_template_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_rest->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		return accurateorbitab_Notification_Repository::accurateorbitab_save( $accurateorbitab_body );
	}

	/**
	 * Return one page of notification history.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return array Operation result.
	 */
	public function accurateorbitab_log( WP_REST_Request $accurateorbitab_request ): array {
		return accurateorbitab_Notification_Repository::accurateorbitab_log( (int) $accurateorbitab_request['accurateorbitab_page'], (int) $accurateorbitab_request['accurateorbitab_per_page'] );
	}
}
