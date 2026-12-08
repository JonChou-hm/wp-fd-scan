<?php
/**
 * Gemini provider.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gemini implementation.
 */
class Gemini_Provider extends MKAION_CCB_Abstract_AI_Provider {
	/**
	 * Shared analysis schema.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_analysis_schema() {
		return array(
			'type'       => 'OBJECT',
			'properties' => array(
				'score'                => array( 'type' => 'NUMBER' ),
				'citation_probability' => array( 'type' => 'NUMBER' ),
				'issues'               => array(
					'type'  => 'ARRAY',
					'items' => array( 'type' => 'STRING' ),
				),
				'suggestions'          => array(
					'type'  => 'ARRAY',
					'items' => array( 'type' => 'STRING' ),
				),
				'missing_questions'    => array(
					'type'  => 'ARRAY',
					'items' => array( 'type' => 'STRING' ),
				),
				'actions'              => array(
					'type'  => 'ARRAY',
					'items' => array(
						'type'       => 'OBJECT',
						'properties' => array(
							'type'           => array( 'type' => 'STRING' ),
							'label'          => array( 'type' => 'STRING' ),
							'mode'           => array( 'type' => 'STRING' ),
							'instruction'    => array( 'type' => 'STRING' ),
							'target_excerpt' => array( 'type' => 'STRING' ),
						),
						'required'   => array( 'type', 'label', 'mode', 'instruction', 'target_excerpt' ),
					),
				),
			),
			'required'   => array( 'score', 'citation_probability', 'issues', 'suggestions', 'missing_questions', 'actions' ),
		);
	}

	/**
	 * Shared FAQ schema.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_faq_schema() {
		return array(
			'type'       => 'OBJECT',
			'properties' => array(
				'items' => array(
					'type'  => 'ARRAY',
					'items' => array(
						'type'       => 'OBJECT',
						'properties' => array(
							'question' => array( 'type' => 'STRING' ),
							'answer'   => array( 'type' => 'STRING' ),
						),
						'required'   => array( 'question', 'answer' ),
					),
				),
			),
			'required'   => array( 'items' ),
		);
	}

	/**
	 * Send a request to Gemini.
	 *
	 * @param string $prompt User prompt.
	 * @param array  $schema Response schema.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function request_json( $prompt, $schema = array() ) {
		$config   = $this->get_generation_config();
		$endpoint = add_query_arg(
			'key',
			rawurlencode( $this->settings['api_key'] ),
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $this->get_model( 'gemini-1.5-flash' ) ) . ':generateContent'
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'generationConfig' => array(
							'temperature'      => $config['temperature'],
							'maxOutputTokens'  => $config['max_tokens'],
							'responseMimeType' => 'application/json',
							'responseSchema'   => $schema,
						),
						'contents'         => array(
							array(
								'parts' => array(
									array(
										'text' => 'Return JSON only. ' . $prompt,
									),
								),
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
			$message = __( 'Gemini request failed.', 'conditional-content-block' );

			if ( is_array( $body ) && ! empty( $body['error']['message'] ) ) {
				$raw_message = (string) $body['error']['message'];

				if ( false !== stripos( $raw_message, 'quota exceeded' ) ) {
					$message = __( 'Gemini free-tier quota is temporarily exhausted. Wait about a minute and try again, or switch providers.', 'conditional-content-block' );
				} else {
					$message = sprintf(
						/* translators: %s: API error message */
						__( 'Gemini request failed: %s', 'conditional-content-block' ),
						$raw_message
					);
				}
			}

			return new WP_Error( 'mkaion_ccb_gemini_http_error', $message );
		}

		if ( ! empty( $body['promptFeedback']['blockReason'] ) ) {
			return new WP_Error(
				'mkaion_ccb_gemini_blocked',
				sprintf(
					/* translators: %s: block reason */
					__( 'Gemini blocked the request: %s', 'conditional-content-block' ),
					$body['promptFeedback']['blockReason']
				)
			);
		}

		if ( empty( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
			return new WP_Error(
				'mkaion_ccb_gemini_empty',
				__( 'Gemini returned no text content. Check the selected model, API key permissions, and whether the free-tier account can access the Generative Language API.', 'conditional-content-block' )
			);
		}

		return $this->decode_json_payload( $body['candidates'][0]['content']['parts'][0]['text'] );
	}

	/**
	 * Retry once with a more compact prompt when the first response looks truncated.
	 *
	 * @param string $prompt         Primary prompt.
	 * @param array  $schema         Response schema.
	 * @param string $fallback_prompt Compact retry prompt.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function request_json_with_retry( $prompt, $schema, $fallback_prompt ) {
		$result = $this->request_json( $prompt, $schema );

		if ( $this->is_likely_truncated_json_error( $result ) ) {
			return $this->request_json( $fallback_prompt, $schema );
		}

		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function analyze_content( $content, $context ) {
		return $this->request_json_with_retry(
			"Analyze this article for AI citation readiness. Return JSON only with this exact shape: {\"score\":0,\"citation_probability\":0,\"issues\":[],\"suggestions\":[],\"missing_questions\":[],\"actions\":[{\"type\":\"\",\"label\":\"\",\"mode\":\"ai\",\"instruction\":\"\",\"target_excerpt\":\"\"}]}. Make the output specific to the article. Limit output to at most 3 issues, 3 suggestions, 3 missing questions, and 3 actions. Keep every string concise.\nRule context: " . wp_json_encode( $context ) . "\nArticle:\n" . $content,
			$this->get_analysis_schema(),
			"Analyze this article for AI citation readiness. Return JSON only: {\"score\":0,\"citation_probability\":0,\"issues\":[],\"suggestions\":[],\"missing_questions\":[],\"actions\":[]}. Limit output to 2 issues, 2 suggestions, 2 missing questions, and 2 actions. Keep each string under 120 characters.\nArticle:\n" . $content
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_quick_answer( $content, $question = '' ) {
		return $this->request_json(
			"Write a concise answer block for the article below. Return JSON only with this exact shape: {\"question\":\"\",\"answer\":\"\"}. Use the provided question if present.\nQuestion: " . $question . "\nArticle:\n" . $content,
			array(
				'type'       => 'OBJECT',
				'properties' => array(
					'question' => array( 'type' => 'STRING' ),
					'answer'   => array( 'type' => 'STRING' ),
				),
				'required'   => array( 'question', 'answer' ),
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_faq( $content ) {
		$result = $this->request_json_with_retry(
			"Generate 3 to 4 FAQ items for the article below. Return JSON only with this exact shape: {\"items\":[{\"question\":\"\",\"answer\":\"\"}]}. Keep each answer concise and extractable.\nArticle:\n" . $content,
			$this->get_faq_schema(),
			"Generate 3 short FAQ items. Return JSON only: {\"items\":[{\"question\":\"\",\"answer\":\"\"}]}. Keep answers under 45 words.\nArticle:\n" . $content
		);

		return is_wp_error( $result ) ? $result : ( isset( $result['items'] ) ? $result['items'] : array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply_content_fix( $content, $action ) {
		return $this->request_json_with_retry(
			"Apply this content optimization action to the article. Return JSON only with this exact shape: {\"operation\":\"replace_excerpt\",\"replacement\":\"\",\"explanation\":\"\",\"table\":{\"headers\":[],\"rows\":[[]]}}. Allowed operations: replace_excerpt, insert_top, insert_bottom, insert_table. If the action requests a table, prefer operation insert_table and fill table.headers and table.rows with real article-specific facts. Do not use placeholder labels. Do not repeat the target excerpt in your response. Replacement must be valid HTML suitable for WordPress post content when used. Keep the explanation short. Action: " . wp_json_encode( $action ) . "\nArticle:\n" . $content,
			array(
				'type'       => 'OBJECT',
				'properties' => array(
					'operation'   => array( 'type' => 'STRING' ),
					'replacement' => array( 'type' => 'STRING' ),
					'explanation' => array( 'type' => 'STRING' ),
					'table'       => array(
						'type'       => 'OBJECT',
						'properties' => array(
							'headers' => array(
								'type'  => 'ARRAY',
								'items' => array( 'type' => 'STRING' ),
							),
							'rows'    => array(
								'type'  => 'ARRAY',
								'items' => array(
									'type'  => 'ARRAY',
									'items' => array( 'type' => 'STRING' ),
								),
							),
						),
						'required'   => array( 'headers', 'rows' ),
					),
				),
				'required'   => array( 'operation', 'explanation' ),
			),
			"Apply this optimization action. Return only JSON: {\"operation\":\"replace_excerpt\",\"replacement\":\"\",\"explanation\":\"\",\"table\":{\"headers\":[],\"rows\":[[]]}}. If the action requests a table, use operation insert_table and return concise real headers and rows from the article. Keep explanation under 80 characters. Action: " . wp_json_encode( $action ) . "\nArticle:\n" . $content
		);
	}
}
