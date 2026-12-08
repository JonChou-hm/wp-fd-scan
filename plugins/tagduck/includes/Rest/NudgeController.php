<?php
/**
 * REST route that stores the dismissal of an "Add images with TagDuck" nudge.
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

use TagDuck\Access;
use TagDuck\Admin\UploadNudges;

defined( 'ABSPATH' ) || exit;

/**
 * POST tagduck/v1/nudges/dismiss {key}. Needs `tagduck_use`; cookie authentication makes WordPress
 * require the REST nonce. Stored in the current user's meta; only known keys are accepted.
 */
class NudgeController {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'tagduck/v1',
			'/nudges/dismiss',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss' ),
				'permission_callback' => array( $this, 'can_use' ),
				'args'                => array(
					'key' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => UploadNudges::keys(),
					),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_use(): bool {
		return current_user_can( Access::CAP );
	}

	/**
	 * Stores the dismissal.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dismiss( $request ) {
		$key = $request->get_param( 'key' );
		if ( ! is_string( $key ) || ! in_array( $key, UploadNudges::keys(), true ) ) {
			return new \WP_Error( 'tagduck_bad_nudge', __( 'Unknown notice.', 'tagduck' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'dismissed' => UploadNudges::dismiss( get_current_user_id(), $key ) ) );
	}
}
