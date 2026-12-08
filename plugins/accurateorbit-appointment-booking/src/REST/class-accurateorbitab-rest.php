<?php
/**
 * Capability-protected service administration API.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dedicated tables need fresh administrative reads and transactional writes; no persistent query cache is used.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_REST {
	/**
	 * Register this component with WordPress.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'accurateorbitab_private_response' ), 10, 3 );
		new accurateorbitab_Booking_REST( $this );
	}

	/**
	 * Prevent shared caching of plugin administration API responses.
	 *
	 * @param mixed           $accurateorbitab_response  response value.
	 * @param mixed           $accurateorbitab_server  server value.
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_private_response( $accurateorbitab_response, $accurateorbitab_server, WP_REST_Request $accurateorbitab_request ) {
		if ( str_starts_with( $accurateorbitab_request->get_route(), '/accurateorbitab/v1/' ) && $accurateorbitab_response instanceof WP_HTTP_Response ) {
			// Availability and bookings change all the time: no browser, proxy, CDN or caching plugin may keep them.
			foreach ( wp_get_nocache_headers() as $accurateorbitab_name => $accurateorbitab_value ) {
				if ( 'Last-Modified' !== $accurateorbitab_name && '' !== $accurateorbitab_value ) {
					$accurateorbitab_response->header( $accurateorbitab_name, $accurateorbitab_value );
				}
			}
			$accurateorbitab_response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
			// Caching plugins that also store REST responses (for example LiteSpeed Cache, WP Rocket, W3 Total
			// Cache, WP Super Cache) skip a request that defines DONOTCACHEPAGE: a shared constant those plugins
			// read, so its unprefixed name is required.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared caching-plugin contract.
			}
		}
		return $accurateorbitab_response;
	}

	/**
	 * Require the service capability and a valid WordPress REST nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_permission( WP_REST_Request $accurateorbitab_request ) {
		return self::accurateorbitab_can_manage( $accurateorbitab_request );
	}

	/**
	 * Shared admin check for every plugin management route: the user must have the
	 * accurateorbitab_manage_services capability and send a valid wp_rest nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return true|WP_Error True when allowed.
	 */
	public static function accurateorbitab_can_manage( WP_REST_Request $accurateorbitab_request ) {
		if ( ! current_user_can( 'accurateorbitab_manage_services' ) ) {
			return new WP_Error( 'accurateorbitab_forbidden', __( 'You cannot manage services.', 'accurateorbit-appointment-booking' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( ! wp_verify_nonce( $accurateorbitab_request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'accurateorbitab_invalid_nonce', __( 'Your session has expired. Reload this page.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Allow staff management only while the Staff addon is on.
	 *
	 * Existing bookings keep their staff names in appointment and order responses,
	 * so history stays readable without these endpoints.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return true|WP_Error Permission result.
	 */
	public function accurateorbitab_staff_permission( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_allowed = $this->accurateorbitab_permission( $accurateorbitab_request );
		if ( true !== $accurateorbitab_allowed ) {
			return $accurateorbitab_allowed;
		}
		if ( ! accurateorbitab_Addons::accurateorbitab_staff_enabled() ) {
			return new WP_Error( 'accurateorbitab_addon_inactive', __( 'Turn on the Staff addon to manage staff members.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Register the versioned, capability-protected module endpoints.
	 *
	 * @return void Operation result.
	 */
	public function accurateorbitab_routes(): void {
		register_rest_route(
			'accurateorbitab/v1',
			'/setup',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_setup_get' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_setup_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => accurateorbitab_Validation::accurateorbitab_settings_schema(),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/mail-test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'accurateorbitab_mail_test' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/services',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_list' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => array(
						'accurateorbitab_page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100000,
							'default' => 1,
						),
						'accurateorbitab_per_page'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
						'accurateorbitab_search'      => array(
							'type'              => 'string',
							'maxLength'         => 160,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'accurateorbitab_category_id' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'accurateorbitab_status'      => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'active', 'inactive', 'archived' ),
							'default' => 'all',
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'accurateorbitab_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => accurateorbitab_Validation::accurateorbitab_service_schema(),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/services/(?P<accurateorbitab_id>\d+)',
			array(
				'args' => array(
					'accurateorbitab_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_get' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => accurateorbitab_Validation::accurateorbitab_service_schema(),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'accurateorbitab_archive' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/services/(?P<accurateorbitab_id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'accurateorbitab_duplicate' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/staff',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_staff_get' ),
					'permission_callback' => array( $this, 'accurateorbitab_staff_permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'accurateorbitab_staff_create' ),
					'permission_callback' => array( $this, 'accurateorbitab_staff_permission' ),
					'args'                => accurateorbitab_Validation::accurateorbitab_staff_schema(),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/staff/(?P<accurateorbitab_id>\d+)',
			array(
				'args' => array(
					'accurateorbitab_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_staff_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_staff_permission' ),
					'args'                => accurateorbitab_Validation::accurateorbitab_staff_schema(),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'accurateorbitab_staff_delete' ),
					'permission_callback' => array( $this, 'accurateorbitab_staff_permission' ),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/schedule',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'accurateorbitab_schedule_get' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/staff/special-days',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_staff_special_save' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/staff/shifts',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_staff_shifts_save' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/staff/order',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_staff_reorder' ),
				'permission_callback' => array( $this, 'accurateorbitab_staff_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/categories/order',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_category_reorder' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/services/order',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_service_reorder' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/categories',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accurateorbitab_categories' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'accurateorbitab_category_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => accurateorbitab_Validation::accurateorbitab_category_schema(),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/categories/(?P<accurateorbitab_id>\d+)',
			array(
				'args' => array(
					'accurateorbitab_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'accurateorbitab_category_save' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
					'args'                => accurateorbitab_Validation::accurateorbitab_category_schema(),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'accurateorbitab_category_delete' ),
					'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				),
			)
		);
	}

	/**
	 * Read and check the extension data sent with a service or staff profile save.
	 *
	 * Extensions add their own settings to the edit screens and send them in an
	 * "accurateorbitab_extensions" object, which the plugin never reads itself.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @param string          $accurateorbitab_kind    "service" or "staff".
	 * @param int             $accurateorbitab_id      Record ID, 0 when creating.
	 * @return array|WP_Error Extension data, or the error that stops the save.
	 */
	private function accurateorbitab_extensions( WP_REST_Request $accurateorbitab_request, string $accurateorbitab_kind, int $accurateorbitab_id ) {
		$accurateorbitab_body       = $accurateorbitab_request->get_json_params();
		$accurateorbitab_extensions = is_array( $accurateorbitab_body ) && isset( $accurateorbitab_body['accurateorbitab_extensions'] ) && is_array( $accurateorbitab_body['accurateorbitab_extensions'] ) ? $accurateorbitab_body['accurateorbitab_extensions'] : array();
		if ( array() === $accurateorbitab_extensions ) {
			return array();
		}
		/**
		 * Filters whether the extension data sent with a service or staff profile save is valid.
		 *
		 * Runs before anything is saved. Return a WP_Error to stop the save with that message.
		 *
		 * @param true|WP_Error $accurateorbitab_valid      True, or an error.
		 * @param string        $accurateorbitab_kind       "service" or "staff".
		 * @param array         $accurateorbitab_extensions Extension data.
		 * @param int           $accurateorbitab_id         Record ID, 0 when creating.
		 */
		$accurateorbitab_valid = apply_filters( 'accurateorbitab_validate_extensions', true, $accurateorbitab_kind, $accurateorbitab_extensions, $accurateorbitab_id );
		return is_wp_error( $accurateorbitab_valid ) ? $accurateorbitab_valid : $accurateorbitab_extensions;
	}

	/**
	 * Hand saved extension data to the extensions.
	 *
	 * @param string $accurateorbitab_kind       "service" or "staff".
	 * @param int    $accurateorbitab_id         Saved record ID.
	 * @param array  $accurateorbitab_extensions Extension data.
	 * @return void
	 */
	private function accurateorbitab_extensions_saved( string $accurateorbitab_kind, int $accurateorbitab_id, array $accurateorbitab_extensions ): void {
		if ( array() === $accurateorbitab_extensions || $accurateorbitab_id <= 0 ) {
			return;
		}
		/**
		 * Fires after a service or staff profile is saved with extension data.
		 *
		 * @param string $accurateorbitab_kind       "service" or "staff".
		 * @param int    $accurateorbitab_id         Saved record ID.
		 * @param array  $accurateorbitab_extensions Extension data (already checked).
		 */
		do_action( 'accurateorbitab_extensions_saved', $accurateorbitab_kind, $accurateorbitab_id, $accurateorbitab_extensions );
	}

	/**
	 * Require an object-shaped JSON request body.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_body( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $accurateorbitab_request->get_json_params();
		// Extension data travels beside the plugin's own fields; see accurateorbitab_extensions().
		if ( is_array( $accurateorbitab_body ) ) {
			unset( $accurateorbitab_body['accurateorbitab_extensions'] );
		}
		return is_array( $accurateorbitab_body ) && ! empty( $accurateorbitab_body ) && array_keys( $accurateorbitab_body ) !== range( 0, count( $accurateorbitab_body ) - 1 ) ? $accurateorbitab_body : accurateorbitab_Validation::accurateorbitab_error( __( 'Send a JSON object with the fields to save.', 'accurateorbit-appointment-booking' ) );
	}

	/**
	 * List services using bounded pagination and prepared search filters.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return WP_REST_Response Operation result.
	 */
	public function accurateorbitab_list( WP_REST_Request $accurateorbitab_request ): WP_REST_Response {
		$accurateorbitab_result   = accurateorbitab_Service_Repository::accurateorbitab_list( $accurateorbitab_request->get_params() );
		$accurateorbitab_response = new WP_REST_Response( $accurateorbitab_result );
		$accurateorbitab_response->header( 'Cache-Control', 'no-store, private' );
		return $accurateorbitab_response;
	}

	/**
	 * Read a service requested through the REST API.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_get( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Service_Repository::accurateorbitab_service( (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Validate a service and persist its single staff assignment atomically.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		$accurateorbitab_id         = (int) ( $accurateorbitab_request->get_url_params()['accurateorbitab_id'] ?? 0 );
		$accurateorbitab_staff_ids  = null;
		$accurateorbitab_extensions = $this->accurateorbitab_extensions( $accurateorbitab_request, 'service', $accurateorbitab_id );
		if ( is_wp_error( $accurateorbitab_extensions ) ) {
			return $accurateorbitab_extensions;
		}
		if ( array_key_exists( 'accurateorbitab_staff_ids', $accurateorbitab_body ) ) {
			if ( ! accurateorbitab_Addons::accurateorbitab_staff_enabled() ) {
				return new WP_Error( 'accurateorbitab_addon_inactive', __( 'Turn on the Staff addon to assign staff members.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
			}
			if ( ! is_array( $accurateorbitab_body['accurateorbitab_staff_ids'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose existing staff members.', 'accurateorbit-appointment-booking' ) );
			}
			foreach ( $accurateorbitab_body['accurateorbitab_staff_ids'] as $accurateorbitab_staff_id ) {
				if ( ! is_int( $accurateorbitab_staff_id ) || $accurateorbitab_staff_id < 1 ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose existing staff members.', 'accurateorbit-appointment-booking' ) );
				}
			}
			$accurateorbitab_staff_ids = $accurateorbitab_body['accurateorbitab_staff_ids'];
			unset( $accurateorbitab_body['accurateorbitab_staff_ids'] );
		}
		$accurateorbitab_result = accurateorbitab_Service_Repository::accurateorbitab_save( $accurateorbitab_body, $accurateorbitab_id );
		if ( is_wp_error( $accurateorbitab_result ) ) {
			return $accurateorbitab_result;
		}
		if ( null !== $accurateorbitab_staff_ids ) {
			$accurateorbitab_assigned = accurateorbitab_Staff_Repository::accurateorbitab_assign( (int) $accurateorbitab_result['accurateorbitab_id'], $accurateorbitab_staff_ids );
			if ( is_wp_error( $accurateorbitab_assigned ) ) {
				return $accurateorbitab_assigned;
			}
		}
		$this->accurateorbitab_extensions_saved( 'service', (int) $accurateorbitab_result['accurateorbitab_id'], $accurateorbitab_extensions );
		return new WP_REST_Response( $accurateorbitab_result, $accurateorbitab_id ? 200 : 201 );
	}

	/**
	 * Soft archive a service while retaining its relationships.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_archive( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Service_Repository::accurateorbitab_save( array( 'accurateorbitab_status' => 'archived' ), (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Create an inactive copy while sharing the existing media attachment.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_duplicate( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_result = accurateorbitab_Service_Repository::accurateorbitab_duplicate( (int) $accurateorbitab_request['accurateorbitab_id'] );
		return is_wp_error( $accurateorbitab_result ) ? $accurateorbitab_result : new WP_REST_Response( $accurateorbitab_result, 201 );
	}

	/**
	 * List bounded categories with unarchived service counts.
	 *
	 * @return array Operation result.
	 */
	public function accurateorbitab_categories(): array {
		return accurateorbitab_Service_Repository::accurateorbitab_categories();
	}

	/**
	 * Create or edit a category while protecting the system category.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_category_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		$accurateorbitab_id     = (int) ( $accurateorbitab_request->get_url_params()['accurateorbitab_id'] ?? 0 );
		$accurateorbitab_result = accurateorbitab_Service_Repository::accurateorbitab_category_save( $accurateorbitab_body, $accurateorbitab_id );
		return is_wp_error( $accurateorbitab_result ) ? $accurateorbitab_result : new WP_REST_Response( $accurateorbitab_result, $accurateorbitab_id ? 200 : 201 );
	}

	/**
	 * Reassign services before removing a category in one transaction.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_category_delete( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Service_Repository::accurateorbitab_category_delete( (int) $accurateorbitab_request['accurateorbitab_id'] );
	}

	/**
	 * Save a dragged category order and keep Uncategorized last.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_category_reorder( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_ids = $this->accurateorbitab_order_ids( $accurateorbitab_request );
		return is_wp_error( $accurateorbitab_ids ) ? $accurateorbitab_ids : accurateorbitab_Service_Repository::accurateorbitab_reorder( 'categories', $accurateorbitab_ids );
	}

	/**
	 * Save a dragged service order for one uninterrupted page.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_service_reorder( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_ids = $this->accurateorbitab_order_ids( $accurateorbitab_request );
		return is_wp_error( $accurateorbitab_ids ) ? $accurateorbitab_ids : accurateorbitab_Service_Repository::accurateorbitab_reorder( 'services', $accurateorbitab_ids );
	}

	/**
	 * Save a dragged staff order.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_staff_reorder( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_ids = $this->accurateorbitab_order_ids( $accurateorbitab_request );
		return is_wp_error( $accurateorbitab_ids ) ? $accurateorbitab_ids : accurateorbitab_Database::accurateorbitab_save_staff_order( $accurateorbitab_ids );
	}

	/**
	 * Read the ordered id list from a JSON object.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return array|WP_Error Operation result.
	 */
	private function accurateorbitab_order_ids( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		if ( array( 'accurateorbitab_ids' ) !== array_keys( $accurateorbitab_body ) || ! is_array( $accurateorbitab_body['accurateorbitab_ids'] ) || array() === $accurateorbitab_body['accurateorbitab_ids'] || array_keys( $accurateorbitab_body['accurateorbitab_ids'] ) !== range( 0, count( $accurateorbitab_body['accurateorbitab_ids'] ) - 1 ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send the rows in their new order.', 'accurateorbit-appointment-booking' ) );
		}
		return $accurateorbitab_body['accurateorbitab_ids'];
	}

	/**
	 * Read the shared business schedule, which applies with or without the Staff addon.
	 *
	 * @return array Weekly shifts and special days.
	 */
	public function accurateorbitab_schedule_get(): array {
		return array(
			'accurateorbitab_shifts'       => accurateorbitab_Shifts::accurateorbitab_read(),
			'accurateorbitab_special_days' => accurateorbitab_Shifts::accurateorbitab_special_read(),
		);
	}

	/**
	 * Read every staff profile and the shared schedule.
	 *
	 * @return array|WP_Error Operation result.
	 */
	public function accurateorbitab_staff_get() {
		$accurateorbitab_items = $this->accurateorbitab_staff_items();
		if ( is_wp_error( $accurateorbitab_items ) ) {
			return $accurateorbitab_items;
		}
		return array(
			'accurateorbitab_items'        => $accurateorbitab_items,
			'accurateorbitab_phone_codes'  => accurateorbitab_Validation::accurateorbitab_phone_codes(),
			'accurateorbitab_shifts'       => accurateorbitab_Shifts::accurateorbitab_read(),
			'accurateorbitab_special_days' => accurateorbitab_Shifts::accurateorbitab_special_read(),
		);
	}

	/**
	 * Read staff profiles with their assigned services.
	 *
	 * @return array|WP_Error Operation result.
	 */
	private function accurateorbitab_staff_items() {
		global $wpdb;
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_name, accurateorbitab_email, accurateorbitab_phone_code, accurateorbitab_phone, accurateorbitab_position, accurateorbitab_bio, accurateorbitab_image_id, accurateorbitab_status FROM %i ORDER BY accurateorbitab_id ASC', accurateorbitab_Database::accurateorbitab_table( 'staff' ) ), ARRAY_A );
		if ( ! is_array( $accurateorbitab_rows ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		// No staff yet is a normal state: the Staff page still needs the list (empty) and its services.
		if ( array() === $accurateorbitab_rows ) {
			return array();
		}
		$accurateorbitab_links = $wpdb->get_results( $wpdb->prepare( 'SELECT l.accurateorbitab_staff_id, l.accurateorbitab_service_id, s.accurateorbitab_name FROM %i l INNER JOIN %i s ON s.accurateorbitab_id = l.accurateorbitab_service_id WHERE s.accurateorbitab_status != %s ORDER BY s.accurateorbitab_name ASC', accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), accurateorbitab_Database::accurateorbitab_table( 'services' ), 'archived' ), ARRAY_A );
		$accurateorbitab_names = array();
		$accurateorbitab_ids   = array();
		foreach ( is_array( $accurateorbitab_links ) ? $accurateorbitab_links : array() as $accurateorbitab_link ) {
			$accurateorbitab_staff_id                             = (int) $accurateorbitab_link['accurateorbitab_staff_id'];
			$accurateorbitab_names[ $accurateorbitab_staff_id ][] = $accurateorbitab_link['accurateorbitab_name'];
			$accurateorbitab_ids[ $accurateorbitab_staff_id ][]   = (int) $accurateorbitab_link['accurateorbitab_service_id'];
		}
		$accurateorbitab_items = array();
		foreach ( accurateorbitab_Database::accurateorbitab_sort_staff( $accurateorbitab_rows ) as $accurateorbitab_row ) {
			$accurateorbitab_id        = (int) $accurateorbitab_row['accurateorbitab_id'];
			$accurateorbitab_image_id  = (int) $accurateorbitab_row['accurateorbitab_image_id'];
			$accurateorbitab_image_url = $accurateorbitab_image_id ? wp_get_attachment_image_url( $accurateorbitab_image_id, 'thumbnail' ) : '';
			$accurateorbitab_items[]   = array(
				'accurateorbitab_id'          => $accurateorbitab_id,
				'accurateorbitab_name'        => $accurateorbitab_row['accurateorbitab_name'],
				'accurateorbitab_email'       => $accurateorbitab_row['accurateorbitab_email'],
				'accurateorbitab_phone_code'  => $accurateorbitab_row['accurateorbitab_phone_code'],
				'accurateorbitab_phone'       => $accurateorbitab_row['accurateorbitab_phone'],
				'accurateorbitab_position'    => $accurateorbitab_row['accurateorbitab_position'],
				'accurateorbitab_bio'         => $accurateorbitab_row['accurateorbitab_bio'],
				'accurateorbitab_image_id'    => $accurateorbitab_image_id,
				'accurateorbitab_image_url'   => $accurateorbitab_image_url ? $accurateorbitab_image_url : '',
				'accurateorbitab_status'      => $accurateorbitab_row['accurateorbitab_status'],
				'accurateorbitab_service_ids' => $accurateorbitab_ids[ $accurateorbitab_id ] ?? array(),
				'accurateorbitab_services'    => $accurateorbitab_names[ $accurateorbitab_id ] ?? array(),
			);
		}
		return $accurateorbitab_items;
	}

	/**
	 * Accept staff profile fields. Name and email are always required.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return array|WP_Error Operation result.
	 */
	private function accurateorbitab_staff_fields( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		return accurateorbitab_Validation::accurateorbitab_staff( $accurateorbitab_body );
	}

	/**
	 * Replace one staff member's service assignments inside an open transaction.
	 *
	 * @param int   $accurateorbitab_staff_id staff id.
	 * @param array $accurateorbitab_service_ids service ids.
	 * @return true|WP_Error Operation result.
	 */
	private function accurateorbitab_assign_services( int $accurateorbitab_staff_id, array $accurateorbitab_service_ids ) {
		global $wpdb;
		foreach ( $accurateorbitab_service_ids as $accurateorbitab_service_id ) {
			$accurateorbitab_found = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d AND accurateorbitab_status != %s FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'services' ), $accurateorbitab_service_id, 'archived' ) );
			if ( ! $accurateorbitab_found ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose services that still exist.', 'accurateorbit-appointment-booking' ) );
			}
		}
		$accurateorbitab_deleted = $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), array( 'accurateorbitab_staff_id' => $accurateorbitab_staff_id ), array( '%d' ) );
		if ( false === $accurateorbitab_deleted ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		foreach ( $accurateorbitab_service_ids as $accurateorbitab_service_id ) {
			$accurateorbitab_inserted = $wpdb->insert(
				accurateorbitab_Database::accurateorbitab_table( 'service_staff' ),
				array(
					'accurateorbitab_service_id' => $accurateorbitab_service_id,
					'accurateorbitab_staff_id'   => $accurateorbitab_staff_id,
				),
				array( '%d', '%d' )
			);
			if ( false === $accurateorbitab_inserted ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		return true;
	}

	/**
	 * Return one saved staff profile.
	 *
	 * @param int $accurateorbitab_id staff id.
	 * @return array|WP_Error Operation result.
	 */
	private function accurateorbitab_staff_saved( int $accurateorbitab_id ) {
		$accurateorbitab_items = $this->accurateorbitab_staff_items();
		if ( is_wp_error( $accurateorbitab_items ) ) {
			return $accurateorbitab_items;
		}
		foreach ( $accurateorbitab_items as $accurateorbitab_item ) {
			if ( (int) $accurateorbitab_item['accurateorbitab_id'] === $accurateorbitab_id ) {
				return $accurateorbitab_item;
			}
		}
		return new WP_Error( 'accurateorbitab_not_found', __( 'Staff profile not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
	}

	/**
	 * Save the weekly hours and breaks for the single staff profile.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_staff_shifts_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		if ( array( 'accurateorbitab_shifts' ) !== array_keys( $accurateorbitab_body ) || ! is_array( $accurateorbitab_body['accurateorbitab_shifts'] ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send the weekly shifts to save.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_saved = accurateorbitab_Shifts::accurateorbitab_save( $accurateorbitab_body['accurateorbitab_shifts'] );
		return is_wp_error( $accurateorbitab_saved ) ? $accurateorbitab_saved : array( 'accurateorbitab_shifts' => $accurateorbitab_saved );
	}

	/**
	 * Replace special and holiday ranges for the single staff profile.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_staff_special_save( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		if ( array( 'accurateorbitab_special_days' ) !== array_keys( $accurateorbitab_body ) || ! is_array( $accurateorbitab_body['accurateorbitab_special_days'] ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send the special days to save.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_saved = accurateorbitab_Shifts::accurateorbitab_special_save( $accurateorbitab_body['accurateorbitab_special_days'] );
		return is_wp_error( $accurateorbitab_saved ) ? $accurateorbitab_saved : array( 'accurateorbitab_special_days' => $accurateorbitab_saved );
	}

	/**
	 * Add a staff profile. The shared schedule is not stored on the person.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_staff_create( WP_REST_Request $accurateorbitab_request ) {
		global $wpdb;
		$accurateorbitab_clean = $this->accurateorbitab_staff_fields( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		$accurateorbitab_extensions = $this->accurateorbitab_extensions( $accurateorbitab_request, 'staff', 0 );
		if ( is_wp_error( $accurateorbitab_extensions ) ) {
			return $accurateorbitab_extensions;
		}
		$wpdb->query( 'START TRANSACTION' );
		$accurateorbitab_next = $this->accurateorbitab_staff_insert( $accurateorbitab_clean );
		if ( is_wp_error( $accurateorbitab_next ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $accurateorbitab_next;
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$accurateorbitab_saved = $this->accurateorbitab_staff_saved( $accurateorbitab_next );
		if ( is_wp_error( $accurateorbitab_saved ) ) {
			return $accurateorbitab_saved;
		}
		$this->accurateorbitab_extensions_saved( 'staff', (int) $accurateorbitab_next, $accurateorbitab_extensions );
		return new WP_REST_Response( $accurateorbitab_saved, 201 );
	}

	/**
	 * Create the staff member entered in the setup wizard and assign the wizard's services.
	 *
	 * Runs inside the setup transaction, so it opens none of its own.
	 *
	 * @param array $accurateorbitab_staff       Staff fields.
	 * @param int[] $accurateorbitab_service_ids Services created by the wizard.
	 * @return int|WP_Error New staff ID.
	 */
	public function accurateorbitab_setup_staff( array $accurateorbitab_staff, array $accurateorbitab_service_ids ) {
		$accurateorbitab_request = new WP_REST_Request( 'POST' );
		$accurateorbitab_request->set_header( 'Content-Type', 'application/json' );
		$accurateorbitab_request->set_body( wp_json_encode( array_merge( $accurateorbitab_staff, array( 'accurateorbitab_service_ids' => array_values( array_map( 'intval', $accurateorbitab_service_ids ) ) ) ) ) );
		$accurateorbitab_clean = $this->accurateorbitab_staff_fields( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		return $this->accurateorbitab_staff_insert( $accurateorbitab_clean );
	}

	/**
	 * Insert one validated staff profile and its service assignments. The caller owns the transaction.
	 *
	 * @param array $accurateorbitab_clean Validated staff fields.
	 * @return int|WP_Error New staff ID.
	 */
	private function accurateorbitab_staff_insert( array $accurateorbitab_clean ) {
		global $wpdb;
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'staff' );
		$accurateorbitab_rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_email FROM %i FOR UPDATE', $accurateorbitab_table ), ARRAY_A );
		if ( ! is_array( $accurateorbitab_rows ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		if ( count( $accurateorbitab_rows ) >= 50 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'You can add up to 50 staff members.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_next = 1;
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			$accurateorbitab_next = max( $accurateorbitab_next, (int) $accurateorbitab_row['accurateorbitab_id'] + 1 );
			if ( strtolower( (string) $accurateorbitab_row['accurateorbitab_email'] ) === strtolower( $accurateorbitab_clean['accurateorbitab_email'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'That email is already used by a staff member.', 'accurateorbit-appointment-booking' ) );
			}
		}
		$accurateorbitab_now      = current_time( 'mysql', true );
		$accurateorbitab_inserted = $wpdb->insert(
			$accurateorbitab_table,
			array(
				'accurateorbitab_id'         => $accurateorbitab_next,
				'accurateorbitab_name'       => $accurateorbitab_clean['accurateorbitab_name'],
				'accurateorbitab_email'      => $accurateorbitab_clean['accurateorbitab_email'],
				'accurateorbitab_phone_code' => $accurateorbitab_clean['accurateorbitab_phone_code'] ?? '',
				'accurateorbitab_phone'      => $accurateorbitab_clean['accurateorbitab_phone'] ?? '',
				'accurateorbitab_position'   => $accurateorbitab_clean['accurateorbitab_position'] ?? '',
				'accurateorbitab_bio'        => $accurateorbitab_clean['accurateorbitab_bio'] ?? '',
				'accurateorbitab_image_id'   => (int) ( $accurateorbitab_clean['accurateorbitab_image_id'] ?? 0 ),
				'accurateorbitab_status'     => $accurateorbitab_clean['accurateorbitab_status'] ?? 'active',
				'accurateorbitab_created_at' => $accurateorbitab_now,
				'accurateorbitab_updated_at' => $accurateorbitab_now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		if ( false === $accurateorbitab_inserted ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		if ( isset( $accurateorbitab_clean['accurateorbitab_service_ids'] ) ) {
			$accurateorbitab_assigned = $this->accurateorbitab_assign_services( $accurateorbitab_next, $accurateorbitab_clean['accurateorbitab_service_ids'] );
			if ( is_wp_error( $accurateorbitab_assigned ) ) {
				return $accurateorbitab_assigned;
			}
		}
		return $accurateorbitab_next;
	}

	/**
	 * Update one staff profile without changing the shared schedule.
	 *
	 * @param WP_REST_Request $accurateorbitab_request     Request.
	 * @param bool            $accurateorbitab_transaction Whether to open and commit its own database transaction.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_staff_save( WP_REST_Request $accurateorbitab_request, bool $accurateorbitab_transaction = true ) {
		global $wpdb;
		$accurateorbitab_id    = (int) $accurateorbitab_request['accurateorbitab_id'];
		$accurateorbitab_clean = $this->accurateorbitab_staff_fields( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		$accurateorbitab_extensions = $this->accurateorbitab_extensions( $accurateorbitab_request, 'staff', $accurateorbitab_id );
		if ( is_wp_error( $accurateorbitab_extensions ) ) {
			return $accurateorbitab_extensions;
		}
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'staff' );
		if ( $accurateorbitab_transaction ) {
			$wpdb->query( 'START TRANSACTION' ); }
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_email FROM %i FOR UPDATE', $accurateorbitab_table ), ARRAY_A );
		if ( ! is_array( $accurateorbitab_rows ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$accurateorbitab_found = false;
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			if ( (int) $accurateorbitab_row['accurateorbitab_id'] === $accurateorbitab_id ) {
				$accurateorbitab_found = true;
			} elseif ( strtolower( (string) $accurateorbitab_row['accurateorbitab_email'] ) === strtolower( $accurateorbitab_clean['accurateorbitab_email'] ) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Validation::accurateorbitab_error( __( 'That email is already used by a staff member.', 'accurateorbit-appointment-booking' ) );
			}
		}
		if ( ! $accurateorbitab_found ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'accurateorbitab_not_found', __( 'Staff profile not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		$accurateorbitab_columns = array(
			'accurateorbitab_name'       => '%s',
			'accurateorbitab_email'      => '%s',
			'accurateorbitab_phone_code' => '%s',
			'accurateorbitab_phone'      => '%s',
			'accurateorbitab_position'   => '%s',
			'accurateorbitab_bio'        => '%s',
			'accurateorbitab_image_id'   => '%d',
			'accurateorbitab_status'     => '%s',
		);
		$accurateorbitab_update  = array( 'accurateorbitab_updated_at' => current_time( 'mysql', true ) );
		$accurateorbitab_formats = array( '%s' );
		foreach ( $accurateorbitab_columns as $accurateorbitab_column => $accurateorbitab_format ) {
			if ( array_key_exists( $accurateorbitab_column, $accurateorbitab_clean ) ) {
				$accurateorbitab_update[ $accurateorbitab_column ] = $accurateorbitab_clean[ $accurateorbitab_column ];
				$accurateorbitab_formats[]                         = $accurateorbitab_format;
			}
		}
		$accurateorbitab_updated = $wpdb->update( $accurateorbitab_table, $accurateorbitab_update, array( 'accurateorbitab_id' => $accurateorbitab_id ), $accurateorbitab_formats, array( '%d' ) );
		if ( false === $accurateorbitab_updated ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		if ( isset( $accurateorbitab_clean['accurateorbitab_service_ids'] ) ) {
			$accurateorbitab_assigned = $this->accurateorbitab_assign_services( $accurateorbitab_id, $accurateorbitab_clean['accurateorbitab_service_ids'] );
			if ( is_wp_error( $accurateorbitab_assigned ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $accurateorbitab_assigned;
			}
		}
		if ( $accurateorbitab_transaction && false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$this->accurateorbitab_extensions_saved( 'staff', $accurateorbitab_id, $accurateorbitab_extensions );
		return $this->accurateorbitab_staff_saved( $accurateorbitab_id );
	}

	/**
	 * Remove a staff profile, or disable it when it has appointments so history keeps its name.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_staff_delete( WP_REST_Request $accurateorbitab_request ) {
		global $wpdb;
		$accurateorbitab_id    = (int) $accurateorbitab_request['accurateorbitab_id'];
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'staff' );
		$wpdb->query( 'START TRANSACTION' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', $accurateorbitab_table, $accurateorbitab_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'accurateorbitab_not_found', __( 'Staff profile not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		$accurateorbitab_booked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_staff_id = %d', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_id ) );
		if ( $accurateorbitab_booked > 0 ) {
			$accurateorbitab_disabled = $wpdb->update(
				$accurateorbitab_table,
				array(
					'accurateorbitab_status'     => 'inactive',
					'accurateorbitab_updated_at' => current_time( 'mysql', true ),
				),
				array( 'accurateorbitab_id' => $accurateorbitab_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			if ( false === $accurateorbitab_disabled || false === $wpdb->query( 'COMMIT' ) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
			return array(
				'accurateorbitab_deleted'  => false,
				'accurateorbitab_disabled' => true,
				'accurateorbitab_message'  => __( 'This staff member has appointments, so they were disabled instead of deleted.', 'accurateorbit-appointment-booking' ),
			);
		}
		$wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), array( 'accurateorbitab_staff_id' => $accurateorbitab_id ), array( '%d' ) );
		$accurateorbitab_deleted = $wpdb->delete( $accurateorbitab_table, array( 'accurateorbitab_id' => $accurateorbitab_id ), array( '%d' ) );
		if ( ! $accurateorbitab_deleted || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return array( 'accurateorbitab_deleted' => true );
	}

	/**
	 * Whether a page can be chosen as the booking, My Bookings or reschedule page.
	 *
	 * Published pages and private pages (shown only to signed-in editors, useful while a site is
	 * being set up or for a demo) are accepted. Drafts, pending pages, trashed and deleted pages are not.
	 *
	 * @param int $accurateorbitab_page_id Page ID.
	 * @return bool True when the page exists and is published or private.
	 */
	public static function accurateorbitab_usable_page( int $accurateorbitab_page_id ): bool {
		return $accurateorbitab_page_id > 0
			&& 'page' === get_post_type( $accurateorbitab_page_id )
			&& in_array( get_post_status( $accurateorbitab_page_id ), array( 'publish', 'private' ), true );
	}

	/**
	 * Read business settings and the sole staff profile.
	 *
	 * @return array Operation result.
	 */
	public function accurateorbitab_setup_get(): array {
		global $wpdb;
		$accurateorbitab_settings = $this->accurateorbitab_without_retired_labels( array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), accurateorbitab_Validation::accurateorbitab_booking_form_defaults(), (array) get_option( 'ACCURATEORBITAB_settings', array() ) ) );
		// A chosen page that was later trashed, set to draft or deleted would block every save of the
		// general settings, so it is shown as "Select a page" with a warning until the owner picks
		// another page and saves. Private pages stay selectable (see accurateorbitab_usable_page()).
		$accurateorbitab_unpublished = array();
		foreach ( array( 'accurateorbitab_booking_page_id', 'accurateorbitab_account_page_id', 'accurateorbitab_reschedule_page_id' ) as $accurateorbitab_page_key ) {
			$accurateorbitab_page_id = (int) ( $accurateorbitab_settings[ $accurateorbitab_page_key ] ?? 0 );
			if ( $accurateorbitab_page_id && ! self::accurateorbitab_usable_page( $accurateorbitab_page_id ) ) {
				$accurateorbitab_settings[ $accurateorbitab_page_key ] = 0;
				$accurateorbitab_unpublished[]                        = $accurateorbitab_page_key;
			}
		}
		return array(
			'accurateorbitab_settings'          => $accurateorbitab_settings,
			'accurateorbitab_unpublished_pages' => $accurateorbitab_unpublished,
			'accurateorbitab_pages'             => array_map(
				static function ( $accurateorbitab_page ) {
					return array(
						'accurateorbitab_id'     => (int) $accurateorbitab_page->ID,
						'accurateorbitab_title'  => $accurateorbitab_page->post_title,
						'accurateorbitab_status' => $accurateorbitab_page->post_status,
					); },
				get_posts(
					array(
						'post_type'   => 'page',
						'post_status' => array( 'publish', 'private' ),
						'numberposts' => 500,
						'orderby'     => 'title',
						'order'       => 'ASC',
					)
				)
			),
			'accurateorbitab_phone_codes'       => accurateorbitab_Validation::accurateorbitab_phone_codes(),
			'accurateorbitab_staff'             => $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_name, accurateorbitab_email FROM %i ORDER BY accurateorbitab_id ASC LIMIT 1', accurateorbitab_Database::accurateorbitab_table( 'staff' ) ), ARRAY_A ),
			'accurateorbitab_staff_limit'       => 1,
			'accurateorbitab_currencies'        => accurateorbitab_Validation::accurateorbitab_currencies(),
		);
	}

	/**
	 * Drop settings that earlier plugin versions saved but this version no longer defines.
	 *
	 * Covers booking label keys missing from booking-labels.json and explicitly retired options.
	 * Sending them back would make the strict settings validator reject the whole save. Other
	 * unknown fields are still rejected.
	 *
	 * @param array $accurateorbitab_values Settings values.
	 * @return array Values without retired keys.
	 */
	private function accurateorbitab_without_retired_labels( array $accurateorbitab_values ): array {
		$accurateorbitab_labels  = accurateorbitab_Validation::accurateorbitab_booking_label_defaults();
		$accurateorbitab_retired = array(
			'accurateorbitab_service_gateways',
			'accurateorbitab_hide_customer_cancel',
			'accurateorbitab_panel_join_zoom_meeting',
			// Name, Email, Phone and Notes labels are form field labels now (Form Fields page).
			'accurateorbitab_booking_label_name',
			'accurateorbitab_booking_label_email',
			'accurateorbitab_booking_label_phone',
			'accurateorbitab_booking_label_notes',
		);
		// The retired "Hide Cancel Button" switch meant the same as turning customer cancellation off.
		if ( ! empty( $accurateorbitab_values['accurateorbitab_hide_customer_cancel'] ) ) {
			$accurateorbitab_values['accurateorbitab_allow_cancel'] = false;
		}
		$accurateorbitab_schema = accurateorbitab_Validation::accurateorbitab_settings_schema();
		foreach ( array_keys( $accurateorbitab_values ) as $accurateorbitab_key ) {
			if ( in_array( $accurateorbitab_key, $accurateorbitab_retired, true ) || self::accurateorbitab_dormant_label( (string) $accurateorbitab_key, $accurateorbitab_labels, $accurateorbitab_schema ) ) {
				unset( $accurateorbitab_values[ $accurateorbitab_key ] );
			}
		}
		return $accurateorbitab_values;
	}

	/**
	 * Whether a settings key is a label that no active code defines now.
	 *
	 * Add-ons register their own booking form and My Bookings labels (for example
	 * accurateorbitab_panel_pro_extras) through the accurateorbitab_extension_labels filter.
	 * While such an add-on is inactive its saved texts stay in the option, but they must not
	 * reach the strict settings validator, which would refuse the whole save.
	 *
	 * @param string $accurateorbitab_key    Settings key.
	 * @param array  $accurateorbitab_labels Booking label keys defined now.
	 * @param array  $accurateorbitab_schema Settings schema.
	 * @return bool Whether the key is an unknown label key.
	 */
	private static function accurateorbitab_dormant_label( string $accurateorbitab_key, array $accurateorbitab_labels, array $accurateorbitab_schema ): bool {
		if ( str_starts_with( $accurateorbitab_key, 'accurateorbitab_booking_label_' ) ) {
			return ! array_key_exists( $accurateorbitab_key, $accurateorbitab_labels );
		}
		return str_starts_with( $accurateorbitab_key, 'accurateorbitab_panel_' ) && ! array_key_exists( $accurateorbitab_key, $accurateorbitab_schema );
	}

	/**
	 * Saved label texts of inactive add-ons, kept so they come back when the add-on is turned on again.
	 *
	 * @param mixed $accurateorbitab_stored Stored settings option.
	 * @return array Label keys and texts that no active code defines now.
	 */
	private static function accurateorbitab_dormant_labels( $accurateorbitab_stored ): array {
		$accurateorbitab_kept = array();
		if ( ! is_array( $accurateorbitab_stored ) ) {
			return $accurateorbitab_kept;
		}
		$accurateorbitab_labels  = accurateorbitab_Validation::accurateorbitab_booking_label_defaults();
		$accurateorbitab_schema  = accurateorbitab_Validation::accurateorbitab_settings_schema();
		$accurateorbitab_retired = array( 'accurateorbitab_panel_join_zoom_meeting' );
		foreach ( $accurateorbitab_stored as $accurateorbitab_key => $accurateorbitab_value ) {
			$accurateorbitab_key = (string) $accurateorbitab_key;
			if ( is_string( $accurateorbitab_value ) && ! in_array( $accurateorbitab_key, $accurateorbitab_retired, true ) && self::accurateorbitab_dormant_label( $accurateorbitab_key, $accurateorbitab_labels, $accurateorbitab_schema ) ) {
				$accurateorbitab_kept[ $accurateorbitab_key ] = sanitize_text_field( $accurateorbitab_value );
			}
		}
		return $accurateorbitab_kept;
	}

	/**
	 * Validate and atomically save business setup. Staff profiles are edited separately.
	 *
	 * @param WP_REST_Request $accurateorbitab_request     Request.
	 * @param bool            $accurateorbitab_transaction Whether to open and commit its own database transaction.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_setup_save( WP_REST_Request $accurateorbitab_request, bool $accurateorbitab_transaction = true ) {
		global $wpdb;
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		$accurateorbitab_complete = $accurateorbitab_body['accurateorbitab_setup_complete'] ?? true;
		if ( ! is_bool( $accurateorbitab_complete ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Invalid setup completion value.', 'accurateorbit-appointment-booking' ) );
		}
		unset( $accurateorbitab_body['accurateorbitab_setup_complete'] );
		$accurateorbitab_body   = $this->accurateorbitab_without_retired_labels( $accurateorbitab_body );
		$accurateorbitab_stored = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_fill   = array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), accurateorbitab_Validation::accurateorbitab_booking_form_defaults(), accurateorbitab_Validation::accurateorbitab_mail_defaults() );
		if ( is_array( $accurateorbitab_stored ) ) {
			$accurateorbitab_fill = array_merge( $accurateorbitab_fill, array_intersect_key( $accurateorbitab_stored, accurateorbitab_Validation::accurateorbitab_settings_schema() ) );
		}
		$accurateorbitab_sent  = $accurateorbitab_body;
		$accurateorbitab_body  = array_merge( $accurateorbitab_fill, $accurateorbitab_body );
		$accurateorbitab_clean = accurateorbitab_Validation::accurateorbitab_clean( $accurateorbitab_body, accurateorbitab_Validation::accurateorbitab_settings_schema() );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		if ( count( $accurateorbitab_clean ) !== count( accurateorbitab_Validation::accurateorbitab_settings_schema() ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Complete all business fields.', 'accurateorbit-appointment-booking' ) );
		}
		foreach ( array( 'accurateorbitab_booking_page_id', 'accurateorbitab_account_page_id', 'accurateorbitab_reschedule_page_id' ) as $accurateorbitab_page_key ) {
			$accurateorbitab_page_id = (int) $accurateorbitab_clean[ $accurateorbitab_page_key ];
			if ( $accurateorbitab_page_id && ! self::accurateorbitab_usable_page( $accurateorbitab_page_id ) ) {
				// Refuse only a page this request chose. A stored page that was trashed, drafted or
				// deleted since must not block saves of other settings (Booking Form, notifications): clear it.
				if ( array_key_exists( $accurateorbitab_page_key, $accurateorbitab_sent ) ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose an existing published or private WordPress page.', 'accurateorbit-appointment-booking' ) );
				}
				$accurateorbitab_clean[ $accurateorbitab_page_key ] = 0;
			}
		}
		$accurateorbitab_mail = accurateorbitab_Validation::accurateorbitab_mail_check( $accurateorbitab_clean );
		if ( is_wp_error( $accurateorbitab_mail ) ) {
			return $accurateorbitab_mail;
		}
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( $accurateorbitab_transaction ) {
			$wpdb->query( 'START TRANSACTION' ); }
		// The currency can change at any time; existing prices keep their amounts (they are not converted).
		$accurateorbitab_clean['accurateorbitab_setup_complete'] = $accurateorbitab_complete;
		// Label texts of an inactive add-on stay saved for when it is turned on again.
		$accurateorbitab_clean += self::accurateorbitab_dormant_labels( $accurateorbitab_settings );
		if ( $accurateorbitab_clean !== $accurateorbitab_settings && ! update_option( 'ACCURATEORBITAB_settings', $accurateorbitab_clean ) ) {
			$wpdb->query( 'ROLLBACK' );
			wp_cache_delete( 'ACCURATEORBITAB_settings', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		if ( $accurateorbitab_transaction && false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			wp_cache_delete( 'ACCURATEORBITAB_settings', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return $this->accurateorbitab_setup_get();
	}

	/**
	 * Send one test message with the sender details currently in the form.
	 *
	 * @param WP_REST_Request $accurateorbitab_request  request value.
	 * @return mixed Operation result.
	 */
	public function accurateorbitab_mail_test( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_body = $this->accurateorbitab_body( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_body ) ) {
			return $accurateorbitab_body;
		}
		$accurateorbitab_email = sanitize_email( (string) ( $accurateorbitab_body['accurateorbitab_email'] ?? '' ) );
		if ( ! is_email( $accurateorbitab_email ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a valid email address.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_stored = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_stored = is_array( $accurateorbitab_stored ) ? $accurateorbitab_stored : array();
		$accurateorbitab_seed   = array_merge( accurateorbitab_Validation::accurateorbitab_mail_defaults(), array_intersect_key( $accurateorbitab_stored, accurateorbitab_Validation::accurateorbitab_mail_defaults() ) );
		foreach ( accurateorbitab_Validation::accurateorbitab_mail_defaults() as $accurateorbitab_key => $accurateorbitab_value ) {
			if ( array_key_exists( $accurateorbitab_key, $accurateorbitab_body ) ) {
				$accurateorbitab_seed[ $accurateorbitab_key ] = $accurateorbitab_body[ $accurateorbitab_key ];
			}
		}
		$accurateorbitab_from = array();
		if ( 'smtp' === ( $accurateorbitab_seed['accurateorbitab_mail_method'] ?? 'wp_mail' ) ) {
			$accurateorbitab_from = accurateorbitab_Validation::accurateorbitab_clean(
				array(
					'accurateorbitab_from_name'  => $accurateorbitab_body['accurateorbitab_from_name'] ?? ( $accurateorbitab_stored['accurateorbitab_from_name'] ?? '' ),
					'accurateorbitab_from_email' => $accurateorbitab_body['accurateorbitab_from_email'] ?? ( $accurateorbitab_stored['accurateorbitab_from_email'] ?? '' ),
				),
				array(
					'accurateorbitab_from_name'  => accurateorbitab_Validation::accurateorbitab_settings_schema()['accurateorbitab_from_name'],
					'accurateorbitab_from_email' => accurateorbitab_Validation::accurateorbitab_settings_schema()['accurateorbitab_from_email'],
				)
			);
			if ( is_wp_error( $accurateorbitab_from ) ) {
				return $accurateorbitab_from;
			}
		}
		$accurateorbitab_schema = accurateorbitab_Validation::accurateorbitab_settings_schema();
		$accurateorbitab_mail   = accurateorbitab_Validation::accurateorbitab_clean( $accurateorbitab_seed, array_intersect_key( $accurateorbitab_schema, accurateorbitab_Validation::accurateorbitab_mail_defaults() ) );
		if ( is_wp_error( $accurateorbitab_mail ) ) {
			return $accurateorbitab_mail;
		}
		$accurateorbitab_mail = accurateorbitab_Validation::accurateorbitab_mail_check( $accurateorbitab_mail );
		if ( is_wp_error( $accurateorbitab_mail ) ) {
			return $accurateorbitab_mail;
		}
		$accurateorbitab_limit = 'accurateorbitab_mail_test_' . get_current_user_id();
		$accurateorbitab_tries = (int) get_transient( $accurateorbitab_limit );
		if ( $accurateorbitab_tries >= 5 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Wait a few minutes before sending another test email.', 'accurateorbit-appointment-booking' ) );
		}
		set_transient( $accurateorbitab_limit, $accurateorbitab_tries + 1, 10 * MINUTE_IN_SECONDS );
		$accurateorbitab_result = accurateorbitab_Notification_Repository::accurateorbitab_send_test( $accurateorbitab_email, array_merge( $accurateorbitab_mail, $accurateorbitab_from ) );
		if ( empty( $accurateorbitab_result['accurateorbitab_sent'] ) ) {
			$accurateorbitab_reason = (string) ( $accurateorbitab_result['accurateorbitab_error'] ?? '' );
			return accurateorbitab_Validation::accurateorbitab_error( '' !== $accurateorbitab_reason ? $accurateorbitab_reason : __( 'The test email could not be sent.', 'accurateorbit-appointment-booking' ) );
		}
		return array( 'accurateorbitab_sent' => true );
	}
}
