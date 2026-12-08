<?php
/**
 * REST endpoints for bundled addons.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Addon_REST {

	/**
	 * Register routes when the REST API starts.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) );
	}

	/**
	 * Register the addon routes.
	 *
	 * @return void
	 */
	public function accurateorbitab_routes(): void {
		register_rest_route(
			'accurateorbitab/v1',
			'/addons',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'accurateorbitab_list' ),
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/addons/(?P<accurateorbitab_key>[a-z_]+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'accurateorbitab_update' ),
				'permission_callback' => array( $this, 'accurateorbitab_change_permission' ),
				'args'                => array(
					'accurateorbitab_key'    => array(
						'type' => 'string',
						'enum' => accurateorbitab_Addons::accurateorbitab_keys(),
					),
					'accurateorbitab_active' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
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
	 * Only site administrators may turn addons on or off.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return true|WP_Error Permission result.
	 */
	public function accurateorbitab_change_permission( WP_REST_Request $accurateorbitab_request ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'accurateorbitab_manage_services' ) ) {
			return new WP_Error( 'accurateorbitab_forbidden', __( 'Only administrators can change addons.', 'accurateorbit-appointment-booking' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( ! wp_verify_nonce( $accurateorbitab_request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'accurateorbitab_invalid_nonce', __( 'Your session has expired. Reload this page.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Report addon states and staff setup readiness.
	 *
	 * @return array Summary.
	 */
	public function accurateorbitab_list(): array {
		return accurateorbitab_Addons::accurateorbitab_summary();
	}

	/**
	 * Turn one addon on or off.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error Updated summary.
	 */
	public function accurateorbitab_update( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Addons::accurateorbitab_set( (string) $accurateorbitab_request['accurateorbitab_key'], (bool) $accurateorbitab_request['accurateorbitab_active'] );
	}
}
