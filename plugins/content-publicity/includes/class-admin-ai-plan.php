<?php
/**
 * Admin AJAX handler for AI Improvement Plan generation.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles deliberate admin requests to generate an AI Improvement Plan.
 */
final class Content_Visibility_Admin_AI_Plan {

	public static function init(): void {
		add_action( 'wp_ajax_content_visibility_generate_ai_plan', array( self::class, 'handle_ajax_generate' ) );
	}

	public static function handle_ajax_generate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to perform this action.', 'content-publicity' ),
					'code'    => 'forbidden',
				),
				403
			);
		}

		check_ajax_referer( 'content_visibility_ai_plan', 'nonce' );

		$result = Content_Visibility_AI_Improvement_Plan::generate();

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success(
				array(
					'message' => (string) ( $result['message'] ?? '' ),
					'code'    => (string) ( $result['code'] ?? 'ok' ),
				)
			);
		}

		wp_send_json_error(
			array(
				'message' => (string) ( $result['message'] ?? __( 'Could not generate an AI Improvement Plan.', 'content-publicity' ) ),
				'code'    => (string) ( $result['code'] ?? 'api_error' ),
			)
		);
	}
}
