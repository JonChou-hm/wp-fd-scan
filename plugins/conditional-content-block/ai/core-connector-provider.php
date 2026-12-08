<?php
/**
 * WordPress core AI connector provider bridge.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core connector bridge implementation.
 */
class MKAION_CCB_Core_Connector_Provider extends MKAION_CCB_Abstract_AI_Provider {
	/**
	 * Build a core AI prompt instance when available.
	 *
	 * @param string $prompt Prompt text.
	 * @return object|WP_Error
	 */
	protected function build_prompt( $prompt ) {
		if ( ! mkaion_ccb_is_core_ai_connector_available() ) {
			return new WP_Error( 'mkaion_ccb_core_ai_unavailable', __( 'WordPress core AI connectors are not available on this site.', 'conditional-content-block' ) );
		}

		$client_class = 'WordPress\\AI_Client\\AI_Client';
		$builder      = call_user_func( array( $client_class, 'prompt' ), $prompt );

		if ( ! is_object( $builder ) ) {
			return new WP_Error( 'mkaion_ccb_core_ai_invalid', __( 'WordPress core AI connectors did not return a prompt builder.', 'conditional-content-block' ) );
		}

		if ( method_exists( $builder, 'using_temperature' ) ) {
			$builder = $builder->using_temperature( isset( $this->settings['temperature'] ) ? (float) $this->settings['temperature'] : 0.2 );
		}

		if ( ! empty( $this->settings['model_name'] ) && method_exists( $builder, 'using_model_preference' ) ) {
			$builder = $builder->using_model_preference( (string) $this->settings['model_name'] );
		}

		return $builder;
	}

	/**
	 * Whether the core connector appears ready for text generation.
	 *
	 * @return bool
	 */
	public function is_available_for_generation() {
		$builder = $this->build_prompt( 'Availability check.' );

		if ( is_wp_error( $builder ) ) {
			return false;
		}

		if ( method_exists( $builder, 'is_supported_for_text_generation' ) ) {
			return (bool) $builder->is_supported_for_text_generation();
		}

		return method_exists( $builder, 'generate_text' );
	}

	/**
	 * Generate text with the core connector.
	 *
	 * @param string $prompt Prompt text.
	 * @return string|WP_Error
	 */
	protected function generate_text( $prompt ) {
		$builder = $this->build_prompt( $prompt );

		if ( is_wp_error( $builder ) ) {
			return $builder;
		}

		if ( method_exists( $builder, 'is_supported_for_text_generation' ) && ! $builder->is_supported_for_text_generation() ) {
			return new WP_Error( 'mkaion_ccb_core_ai_unsupported', __( 'No configured WordPress core connector can satisfy this AI request yet.', 'conditional-content-block' ) );
		}

		if ( ! method_exists( $builder, 'generate_text' ) ) {
			return new WP_Error( 'mkaion_ccb_core_ai_missing_method', __( 'WordPress core AI connectors do not expose text generation on this site.', 'conditional-content-block' ) );
		}

		$result = $builder->generate_text();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( is_string( $result ) ) {
			return $result;
		}

		if ( is_scalar( $result ) ) {
			return (string) $result;
		}

		if ( is_object( $result ) && method_exists( $result, '__toString' ) ) {
			return (string) $result;
		}

		if ( is_array( $result ) && isset( $result['text'] ) && is_string( $result['text'] ) ) {
			return $result['text'];
		}

		return new WP_Error( 'mkaion_ccb_core_ai_response', __( 'WordPress core AI connectors returned an unexpected response format.', 'conditional-content-block' ) );
	}

	/**
	 * Retry a core connector text request with a compact fallback prompt.
	 *
	 * @param string $prompt Primary prompt.
	 * @param string $fallback_prompt Compact fallback prompt.
	 * @return string|WP_Error
	 */
	protected function generate_text_with_retry( $prompt, $fallback_prompt ) {
		$result = $this->generate_text( $prompt );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$decoded = $this->decode_json_payload( $result );

		if ( $this->is_likely_truncated_json_error( $decoded ) ) {
			return $this->generate_text( $fallback_prompt );
		}

		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function analyze_content( $content, $context ) {
		$result = $this->generate_text_with_retry(
			"Analyze this article for AI citation readiness. Return JSON only with this exact shape: {\"score\":0,\"citation_probability\":0,\"issues\":[],\"suggestions\":[],\"missing_questions\":[],\"actions\":[{\"type\":\"\",\"label\":\"\",\"mode\":\"ai\",\"instruction\":\"\",\"target_excerpt\":\"\"}]}. Make the issues, suggestions, missing questions, and actions specific to the actual article content. Limit output to at most 3 issues, 3 suggestions, 3 missing questions, and 3 actions. Keep every string concise.\nRule context: " . wp_json_encode( $context ) . "\nArticle:\n" . $content,
			"Analyze this article for AI citation readiness. Return JSON only: {\"score\":0,\"citation_probability\":0,\"issues\":[],\"suggestions\":[],\"missing_questions\":[],\"actions\":[]}. Limit output to 2 issues, 2 suggestions, 2 missing questions, and 2 actions. Keep each string under 120 characters.\nArticle:\n" . $content
		);

		return is_wp_error( $result ) ? $result : $this->decode_json_payload( $result );
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_quick_answer( $content, $question = '' ) {
		$result = $this->generate_text(
			"Write a concise answer block for the article below. Return JSON only with this exact shape: {\"question\":\"\",\"answer\":\"\"}. Use the provided question if present.\nQuestion: " . $question . "\nArticle:\n" . $content
		);

		return is_wp_error( $result ) ? $result : $this->decode_json_payload( $result );
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_faq( $content ) {
		$result = $this->generate_text_with_retry(
			"Generate 3 to 4 FAQ items for the article below. Return JSON only with this exact shape: {\"items\":[{\"question\":\"\",\"answer\":\"\"}]}. Keep each answer concise and extractable.\nArticle:\n" . $content,
			"Generate 3 short FAQ items. Return JSON only: {\"items\":[{\"question\":\"\",\"answer\":\"\"}]}. Keep answers under 45 words.\nArticle:\n" . $content
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$decoded = $this->decode_json_payload( $result );

		return is_wp_error( $decoded ) ? $decoded : ( isset( $decoded['items'] ) ? $decoded['items'] : array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply_content_fix( $content, $action ) {
		$result = $this->generate_text_with_retry(
			"Apply this content optimization action to the article. Return JSON only with this exact shape: {\"operation\":\"replace_excerpt\",\"replacement\":\"\",\"explanation\":\"\",\"table\":{\"headers\":[],\"rows\":[[]]}}. Allowed operations: replace_excerpt, insert_top, insert_bottom, insert_table. If the action requests a table, prefer operation insert_table and fill table.headers and table.rows with real article-specific facts. Do not use placeholder labels. Do not repeat the target excerpt in your response. Replacement must be valid HTML suitable for WordPress post content when used. Keep the explanation short. Action: " . wp_json_encode( $action ) . "\nArticle:\n" . $content,
			"Apply this optimization action. Return only JSON: {\"operation\":\"replace_excerpt\",\"replacement\":\"\",\"explanation\":\"\",\"table\":{\"headers\":[],\"rows\":[[]]}}. If the action requests a table, use operation insert_table and return concise real headers and rows from the article. Keep explanation under 80 characters. Action: " . wp_json_encode( $action ) . "\nArticle:\n" . $content
		);

		return is_wp_error( $result ) ? $result : $this->decode_json_payload( $result );
	}
}

/**
 * Whether the WordPress core AI connector API is available.
 *
 * @return bool
 */
function mkaion_ccb_is_core_ai_connector_available() {
	return class_exists( 'WordPress\\AI_Client\\AI_Client' );
}

/**
 * Whether a configured AI path exists.
 *
 * @return bool
 */
function mkaion_ccb_has_any_ai_provider_available() {
	if ( mkaion_ccb_is_core_ai_connector_available() ) {
		$core_provider = new MKAION_CCB_Core_Connector_Provider( mkaion_ccb_get_settings() );
		if ( $core_provider->is_available_for_generation() ) {
			return true;
		}
	}

	$settings = mkaion_ccb_get_settings();

	return ! empty( $settings['ai_provider'] ) && ! empty( $settings['api_key'] );
}

/**
 * Return the active AI source mode.
 *
 * @return string
 */
function mkaion_ccb_get_ai_source_mode() {
	$settings = mkaion_ccb_get_settings();

	return ! empty( $settings['ai_source'] ) ? (string) $settings['ai_source'] : 'auto';
}

/**
 * Return a label-friendly provider slug.
 *
 * @return string
 */
function mkaion_ccb_get_active_ai_provider_slug() {
	$mode = mkaion_ccb_get_ai_source_mode();

	if ( 'core' === $mode && mkaion_ccb_is_core_ai_connector_available() ) {
		return 'wordpress-core';
	}

	if ( 'auto' === $mode && mkaion_ccb_is_core_ai_connector_available() ) {
		$core_provider = new MKAION_CCB_Core_Connector_Provider( mkaion_ccb_get_settings() );
		if ( $core_provider->is_available_for_generation() ) {
			return 'wordpress-core';
		}
	}

	$settings = mkaion_ccb_get_settings();

	return ! empty( $settings['ai_provider'] ) ? (string) $settings['ai_provider'] : '';
}
