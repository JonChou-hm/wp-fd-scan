<?php
/**
 * REST route that searches users for the Access setting.
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * GET tagduck/v1/access/users?search=. Administrators only (cookie auth + the
 * standard REST nonce). Returns only id, display_name and login of users who
 * have upload_files on the current site: never an email address or any other
 * field, and never a full user list.
 */
class AccessController {

	public const MIN_SEARCH  = 2;
	public const MAX_RESULTS = 20;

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
			'/access/users',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Searches users by login or display name.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function search( $request ) {
		$raw  = $request->get_param( 'search' );
		$term = is_string( $raw ) ? trim( str_replace( '*', '', sanitize_text_field( $raw ) ) ) : '';
		if ( mb_strlen( $term ) < self::MIN_SEARCH ) {
			return rest_ensure_response( array() );
		}

		$found = get_users(
			array(
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'display_name' ),
				'capability__in' => array( 'upload_files' ),
				'blog_id'        => get_current_blog_id(),
				'number'         => self::MAX_RESULTS,
				'orderby'        => 'display_name',
				'order'          => 'ASC',
				'fields'         => array( 'ID', 'display_name', 'user_login' ),
			)
		);

		$out = array();
		foreach ( $found as $user ) {
			if ( ! is_object( $user ) ) {
				continue;
			}
			$out[] = array(
				'id'           => (int) $user->ID,
				'display_name' => (string) $user->display_name,
				'login'        => (string) $user->user_login,
			);
			if ( count( $out ) >= self::MAX_RESULTS ) {
				break;
			}
		}

		return rest_ensure_response( $out );
	}
}
