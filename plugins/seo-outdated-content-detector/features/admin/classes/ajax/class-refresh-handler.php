<?php
namespace SEO_OCD\features\admin\ajax;

defined( 'ABSPATH' ) || exit;

class Refresh_Handler {

	public static function register(): void {
		\add_action( 'wp_ajax_seo_ocd_refresh_batch', array( self::class, 'handle' ) );
	}

	public static function handle(): void {
		\check_ajax_referer( 'seo_ocd_refresh_nonce' );

		// Capability check for privileged action
		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error( array( 'message' => \__( 'Unauthorized', 'seo-outdated-content-detector' ) ), 403 );
		}

		$offset = intval( $_POST['offset'] ?? 0 );
		$limit  = intval( $_POST['limit'] ?? 25 );

		$posts = \get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'posts_per_page' => $limit,
				'offset'         => $offset,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		if ( empty( $posts ) ) {
			\wp_send_json_success(
				array(
					'done'    => true,
					'message' => \__( 'Scan complete.', 'seo-outdated-content-detector' ),
				)
			);
		}

		$scanned = count( $posts );

		\wp_send_json_success(
			array(
				'done'        => false,
				'next_offset' => $offset + $limit,
				'scanned'     => $scanned,
			)
		);
	}
}

// Registration is invoked from plugin bootstrap when needed.
