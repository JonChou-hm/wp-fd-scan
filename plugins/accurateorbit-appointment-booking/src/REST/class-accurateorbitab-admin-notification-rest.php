<?php
/**
 * Admin endpoints for the header notifications bell.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Admin_Notification_REST {
	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) );
	}

	/**
	 * Plugin capability and a valid wp_rest nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return true|WP_Error
	 */
	public function accurateorbitab_permission( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_REST::accurateorbitab_can_manage( $accurateorbitab_request );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function accurateorbitab_routes(): void {
		register_rest_route(
			'accurateorbitab/v1',
			'/admin-notifications',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'accurateorbitab_list' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_page'     => array(
						'type'              => 'integer',
						'minimum'           => 1,
						'maximum'           => 1000,
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'accurateorbitab_per_page' => array(
						'type'              => 'integer',
						'minimum'           => 1,
						'maximum'           => 50,
						'default'           => 10,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/admin-notifications/read',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'accurateorbitab_read' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'args'                => array(
					'accurateorbitab_ids' => array(
						'type'     => 'array',
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'maxItems' => 100,
						'default'  => array(),
					),
					'accurateorbitab_all' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * One page of notifications with the unread count.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return WP_REST_Response
	 */
	public function accurateorbitab_list( WP_REST_Request $accurateorbitab_request ): WP_REST_Response {
		return rest_ensure_response(
			accurateorbitab_Admin_Notifications::accurateorbitab_list(
				(int) $accurateorbitab_request->get_param( 'accurateorbitab_page' ),
				(int) $accurateorbitab_request->get_param( 'accurateorbitab_per_page' )
			)
		);
	}

	/**
	 * Mark notifications read for the current user.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Current request.
	 * @return WP_REST_Response
	 */
	public function accurateorbitab_read( WP_REST_Request $accurateorbitab_request ): WP_REST_Response {
		$accurateorbitab_unread = accurateorbitab_Admin_Notifications::accurateorbitab_mark_read(
			array_map( 'absint', (array) $accurateorbitab_request->get_param( 'accurateorbitab_ids' ) ),
			(bool) $accurateorbitab_request->get_param( 'accurateorbitab_all' )
		);
		return rest_ensure_response( array( 'accurateorbitab_unread' => $accurateorbitab_unread ) );
	}
}
