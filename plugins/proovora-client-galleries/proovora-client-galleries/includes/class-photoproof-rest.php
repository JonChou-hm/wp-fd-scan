<?php
/**
 * REST route that feeds the block's gallery picker. It never returns the API token.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * GET /wp-json/photoproof/v1/galleries
 */
final class Photoproof_Rest {

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			'photoproof/v1',
			'/galleries',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'galleries' ),
				'permission_callback' => array( __CLASS__, 'can_pick' ),
			)
		);
	}

	/**
	 * Only people who can edit content may list the account's galleries.
	 *
	 * @return bool
	 */
	public static function can_pick() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * The gallery list, or the reason there is none.
	 *
	 * @return WP_REST_Response
	 */
	public static function galleries() {
		$data = array(
			'configured' => Photoproof_API::has_token(),
			'galleries'  => array(),
			'error'      => '',
		);
		if ( $data['configured'] ) {
			$list = Photoproof_API::galleries();
			if ( is_wp_error( $list ) ) {
				$data['error'] = $list->get_error_message();
			} else {
				$data['galleries'] = $list;
			}
		}
		return rest_ensure_response( $data );
	}
}
