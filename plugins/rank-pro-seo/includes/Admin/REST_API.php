<?php
/**
 * REST API.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

use RankProSEO\Frontend\Meta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secure Rank Pro SEO REST endpoints.
 */
final class REST_API {
	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'rank-pro-seo/v1',
			'/post/(?P<id>\d+)/analysis',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'analysis' ),
				'permission_callback' => array( self::class, 'can_edit_post' ),
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_edit_post( \WP_REST_Request $request ): bool {
		return current_user_can( 'edit_post', absint( $request['id'] ) );
	}

	/**
	 * Get analysis response.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function analysis( \WP_REST_Request $request ): \WP_REST_Response {
		$post = get_post( absint( $request['id'] ) );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_REST_Response( array( 'message' => __( 'Post not found.', 'rank-pro-seo' ) ), 404 );
		}

		return new \WP_REST_Response( Analyzer::score_post( $post, Meta::get_post_meta( $post->ID ) ) );
	}
}
