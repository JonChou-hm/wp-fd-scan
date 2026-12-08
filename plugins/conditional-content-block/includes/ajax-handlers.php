<?php
/**
 * AJAX handlers.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check editor permissions and nonce.
 */
function mkaion_ccb_validate_ajax_request() {
	check_ajax_referer( 'mkaion_ccb_nonce', 'nonce' );

	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'You do not have permission to do that.', 'conditional-content-block' ),
			),
			403
		);
	}
}

/**
 * Merge rule-based and AI results.
 *
 * @param array<string, mixed> $rules Rule-based results.
 * @param array<string, mixed> $ai    AI results.
 * @return array<string, mixed>
 */
function mkaion_ccb_merge_analysis_results( $rules, $ai ) {
	$merged = $rules;

	if ( isset( $ai['score'] ) ) {
		$merged['score'] = min( 100, max( 0, (int) round( ( (int) $rules['score'] + (int) $ai['score'] ) / 2 ) ) );
	}

	if ( isset( $ai['citation_probability'] ) ) {
		$merged['citation_probability'] = min( 100, max( 0, (int) $ai['citation_probability'] ) );
	}

	foreach ( array( 'issues', 'suggestions', 'missing_questions' ) as $key ) {
		if ( ! empty( $ai[ $key ] ) && is_array( $ai[ $key ] ) ) {
			$merged[ $key ] = array_values( array_unique( array_merge( $rules[ $key ], $ai[ $key ] ) ) );
		}
	}

	if ( ! empty( $ai['actions'] ) && is_array( $ai['actions'] ) ) {
		$merged['actions'] = array_values(
			mkaion_ccb_deduplicate_actions(
				array_merge( $rules['actions'], mkaion_ccb_normalize_ai_actions( $ai['actions'] ) )
			)
		);
	}

	$merged['ai_enhanced'] = true;

	return $merged;
}

/**
 * Build a cache signature that changes when content or provider configuration changes.
 *
 * @param string $content Content being analyzed.
 * @return string
 */
function mkaion_ccb_get_analysis_cache_signature( $content ) {
	$settings = mkaion_ccb_get_settings();

	$signature = array(
		'content_hash' => md5( (string) $content ),
		'ai_source'    => mkaion_ccb_get_ai_source_mode(),
		'provider'     => mkaion_ccb_get_active_ai_provider_slug(),
		'model_name'   => isset( $settings['model_name'] ) ? (string) $settings['model_name'] : '',
	);

	return md5( wp_json_encode( $signature ) );
}

/**
 * Analyze content.
 */
function mkaion_ccb_ajax_analyze_content() {
	mkaion_ccb_validate_ajax_request();

	$post_id = isset( $_POST['postId'] ) ? absint( $_POST['postId'] ) : 0;
	$content = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';

	if ( ! $post_id && empty( $content ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'No content was provided for analysis.', 'conditional-content-block' ),
			),
			400
		);
	}

	if ( empty( $content ) && $post_id ) {
		$post = get_post( $post_id );
		if ( $post ) {
			$content = $post->post_content;
		}
	}

	$cache_key = mkaion_ccb_get_analysis_cache_signature( $content );
	$cached    = $post_id ? get_post_meta( $post_id, '_mkaion_ccb_analysis_cache', true ) : array();

	if ( is_array( $cached ) && isset( $cached['hash'], $cached['results'] ) && $cache_key === $cached['hash'] ) {
		wp_send_json_success( $cached['results'] );
	}

	$results  = mkaion_ccb_analyze_content_rules( $content );
	$provider = mkaion_ccb_get_ai_provider();

	if ( $provider ) {
		$ai_results = $provider->analyze_content( $content, $results );
		if ( ! is_wp_error( $ai_results ) ) {
			$results = mkaion_ccb_merge_analysis_results( $results, $ai_results );
		} else {
			$results['ai_error'] = $ai_results->get_error_message();
		}
	}

	if ( $post_id ) {
		update_post_meta(
			$post_id,
			'_mkaion_ccb_analysis_cache',
			array(
				'hash'    => $cache_key,
				'results' => $results,
			)
		);
	}

	wp_send_json_success( $results );
}
add_action( 'wp_ajax_mkaion_ccb_analyze_content', 'mkaion_ccb_ajax_analyze_content' );

/**
 * Generate a quick answer.
 */
function mkaion_ccb_ajax_generate_quick_answer() {
	mkaion_ccb_validate_ajax_request();

	$content  = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
	$question = isset( $_POST['question'] ) ? sanitize_text_field( wp_unslash( $_POST['question'] ) ) : '';
	$provider = mkaion_ccb_get_ai_provider();

	if ( ! $provider ) {
		wp_send_json_error(
			array(
				'message' => __( 'An AI provider is not configured.', 'conditional-content-block' ),
			),
			400
		);
	}

	$result = $provider->generate_quick_answer( $content, $question );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			500
		);
	}

	wp_send_json_success( $result );
}
add_action( 'wp_ajax_mkaion_ccb_generate_quick_answer', 'mkaion_ccb_ajax_generate_quick_answer' );

/**
 * Generate FAQ items.
 */
function mkaion_ccb_ajax_generate_faq() {
	mkaion_ccb_validate_ajax_request();

	$content  = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
	$provider = mkaion_ccb_get_ai_provider();

	if ( ! $provider ) {
		wp_send_json_error(
			array(
				'message' => __( 'An AI provider is not configured.', 'conditional-content-block' ),
			),
			400
		);
	}

	$result = $provider->generate_faq( $content );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			500
		);
	}

	wp_send_json_success(
		array(
			'items' => array_values( $result ),
		)
	);
}
add_action( 'wp_ajax_mkaion_ccb_generate_faq', 'mkaion_ccb_ajax_generate_faq' );

/**
 * Apply an AI content fix.
 */
function mkaion_ccb_ajax_apply_ai_fix() {
	mkaion_ccb_validate_ajax_request();

	$content       = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
	$action_payload = isset( $_POST['actionPayload'] ) ? json_decode( wp_unslash( $_POST['actionPayload'] ), true ) : array();
	$provider      = mkaion_ccb_get_ai_provider();

	if ( ! $provider ) {
		wp_send_json_error(
			array(
				'message' => __( 'An AI provider is not configured.', 'conditional-content-block' ),
			),
			400
		);
	}

	if ( empty( $action_payload ) || ! is_array( $action_payload ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'No AI action payload was provided.', 'conditional-content-block' ),
			),
			400
		);
	}

	$result = $provider->apply_content_fix( $content, $action_payload );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			500
		);
	}

	if ( ! empty( $action_payload['target_excerpt'] ) && empty( $result['target_excerpt'] ) ) {
		$result['target_excerpt'] = $action_payload['target_excerpt'];
	}

	wp_send_json_success( $result );
}
add_action( 'wp_ajax_mkaion_ccb_apply_ai_fix', 'mkaion_ccb_ajax_apply_ai_fix' );

/**
 * Deduplicate action payloads.
 *
 * @param array<int, array<string, mixed>> $actions Action list.
 * @return array<int, array<string, mixed>>
 */
function mkaion_ccb_deduplicate_actions( $actions ) {
	$unique = array();

	foreach ( $actions as $action ) {
		$key = (string) ( isset( $action['type'] ) ? $action['type'] : md5( wp_json_encode( $action ) ) );

		$unique[ $key ] = $action;
	}

	return array_values( $unique );
}
