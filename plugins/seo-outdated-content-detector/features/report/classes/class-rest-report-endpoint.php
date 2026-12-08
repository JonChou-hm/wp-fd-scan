<?php

namespace SEO_OCD\features\report;

defined( 'ABSPATH' ) || exit;

class Rest_Report_Endpoint {
	public static function register(): void {
		\add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		\register_rest_route(
			'seo-ocd/v1',
			'/report',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_decay_data' ),
				'permission_callback' => function () {
					return \current_user_can( 'manage_options' );
				},
			)
		);
	}

	public static function get_decay_data( \WP_REST_Request $request ): \WP_REST_Response {
		$posts = \get_posts(
			array(
				'post_type'   => array( 'post', 'page' ),
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
			)
		);

		$data = array_map(function( $post ) {
			$modified = \strtotime( $post->post_modified );

			$age_days = (int) \floor( ( \time() - $modified ) / DAY_IN_SECONDS );
			$score = \max( 0, 100 - $age_days / 7 );

			return array(
				'title'        => \get_the_title( $post ),
				'type'         => \ucfirst( \get_post_type( $post ) ),
				'status'       => \ucfirst( $post->post_status ),
				'lastModified' => \get_the_modified_date( 'Y-m-d', $post ),
				'views'        => \wp_rand( 50, 300 ),
				'ageDays'      => $age_days,
				'score'        => $score,
			);
		}, $posts );

		return \rest_ensure_response( $data );
	}
}
