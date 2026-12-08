<?php
/**
 * OpenAI provider.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI implementation.
 */
class OpenAI_Provider extends MKAION_CCB_Abstract_AI_Provider {
	/**
	 * Perform a chat completion.
	 *
	 * @param string $prompt User prompt.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function request_json( $prompt ) {
		$config = $this->get_generation_config();

		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->settings['api_key'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'       => $this->get_model( 'gpt-4o-mini' ),
						'temperature' => $config['temperature'],
						'max_tokens'  => $config['max_tokens'],
						'response_format' => array(
							'type' => 'json_object',
						),
						'messages'    => array(
							array(
								'role'    => 'system',
								'content' => 'Return JSON only.',
							),
							array(
								'role'    => 'user',
								'content' => $prompt,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status_code >= 400 ) {
			$message = __( 'OpenAI request failed.', 'conditional-content-block' );

			if ( is_array( $body ) && ! empty( $body['error']['message'] ) ) {
				$message = sprintf(
					/* translators: %s: API error message */
					__( 'OpenAI request failed: %s', 'conditional-content-block' ),
					$body['error']['message']
				);
			}

			return new WP_Error( 'mkaion_ccb_openai_http_error', $message );
		}

		if ( ! empty( $body['choices'][0]['message']['refusal'] ) ) {
			return new WP_Error(
				'mkaion_ccb_openai_refusal',
				sprintf(
					/* translators: %s: refusal message */
					__( 'OpenAI refused the request: %s', 'conditional-content-block' ),
					$body['choices'][0]['message']['refusal']
				)
			);
		}

		if ( empty( $body['choices'][0]['message']['content'] ) ) {
			return new WP_Error(
				'mkaion_ccb_openai_empty',
				__( 'OpenAI returned no message content. Check the selected model and ensure it supports Chat Completions with JSON output.', 'conditional-content-block' )
			);
		}

		return $this->decode_json_payload( $body['choices'][0]['message']['content'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function analyze_content( $content, $context ) {
		return $this->request_json_with_retry(
			array( $this, 'request_json' ),
			"Analyze this article for AI citation readiness. Return JSON only with this exact shape: {\"score\":0,\"citation_probability\":0,\"issues\":[],\"suggestions\":[],\"missing_questions\":[],\"actions\":[{\"type\":\"\",\"label\":\"\",\"mode\":\"ai\",\"instruction\":\"\",\"target_excerpt\":\"\"}]}. Make the issues, suggestions, missing questions, and actions specific to the actual article content. Limit output to at most 3 issues, 3 suggestions, 3 missing questions, and 3 actions. Keep every string concise.\nRule context: " . wp_json_encode( $context ) . "\nArticle:\n" . $content,
			"Analyze this article for AI citation readiness. Return JSON only: {\"score\":0,\"citation_probability\":0,\"issues\":[],\"suggestions\":[],\"missing_questions\":[],\"actions\":[]}. Limit output to 2 issues, 2 suggestions, 2 missing questions, and 2 actions. Keep each string under 120 characters.\nArticle:\n" . $content
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_quick_answer( $content, $question = '' ) {
		return $this->request_json(
			"Write a concise answer block for the article below. Return JSON only with this exact shape: {\"question\":\"\",\"answer\":\"\"}. Use the provided question if present.\nQuestion: " . $question . "\nArticle:\n" . $content
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_faq( $content ) {
		$result = $this->request_json_with_retry(
			array( $this, 'request_json' ),
			"Generate 3 to 4 FAQ items for the article below. Return JSON only with this exact shape: {\"items\":[{\"question\":\"\",\"answer\":\"\"}]}. Keep each answer concise and extractable.\nArticle:\n" . $content,
			"Generate 3 short FAQ items. Return JSON only: {\"items\":[{\"question\":\"\",\"answer\":\"\"}]}. Keep answers under 45 words.\nArticle:\n" . $content
		);

		return is_wp_error( $result ) ? $result : ( isset( $result['items'] ) ? $result['items'] : array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply_content_fix( $content, $action ) {
		return $this->request_json_with_retry(
			array( $this, 'request_json' ),
			"Apply this content optimization action to the article. Return JSON only with this exact shape: {\"operation\":\"replace_excerpt\",\"replacement\":\"\",\"explanation\":\"\",\"table\":{\"headers\":[],\"rows\":[[]]}}. Allowed operations: replace_excerpt, insert_top, insert_bottom, insert_table. If the action requests a table, prefer operation insert_table and fill table.headers and table.rows with real article-specific facts. Do not use placeholder labels. Do not repeat the target excerpt in your response. Replacement must be valid HTML suitable for WordPress post content when used. Keep the explanation short. Action: " . wp_json_encode( $action ) . "\nArticle:\n" . $content,
			"Apply this optimization action. Return only JSON: {\"operation\":\"replace_excerpt\",\"replacement\":\"\",\"explanation\":\"\",\"table\":{\"headers\":[],\"rows\":[[]]}}. If the action requests a table, use operation insert_table and return concise real headers and rows from the article. Keep explanation under 80 characters. Action: " . wp_json_encode( $action ) . "\nArticle:\n" . $content
		);
	}
}
