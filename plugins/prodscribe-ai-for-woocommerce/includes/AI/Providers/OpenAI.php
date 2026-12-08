<?php
namespace ProdScribe_AI\AI\Providers;

use ProdScribe_AI\AI\ProviderInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OpenAI
 *
 * OpenAI Provider implementation.
 */
class OpenAI implements ProviderInterface {

	/**
	 * API Key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Constructor.
	 *
	 * @param string $api_key API Key.
	 */
	public function __construct( $api_key ) {
		$this->api_key = $api_key;
	}

	/**
	 * Generate text based on prompt.
	 *
	 * @param string $prompt    The prompt.
	 * @param string $model     Optional model override.
	 * @param string $image_url Optional image URL.
	 * @param int    $max_tokens Optional max tokens.
	 * @return string|\WP_Error Generated text or error.
	 */
	public function generate( $prompt, $model = '', $image_url = '', $max_tokens = 500 ) {
		if ( empty( $this->api_key ) ) {
			return new \WP_Error( 'missing_api_key', 'API Key is missing.' );
		}

		$url = 'https://api.openai.com/v1/chat/completions';
		$use_model = ! empty( $model ) ? $model : 'gpt-4o'; // Default to a vision-capable model if not set.
		
		$messages = [];

		if ( ! empty( $image_url ) ) {
			// Vision payload
			$messages[] = [
				'role'    => 'user',
				'content' => [
					[
						'type' => 'text',
						'text' => $prompt,
					],
					[
						'type' => 'image_url',
						'image_url' => [
							'url' => $image_url,
						],
					],
				],
			];
		} else {
			// Standard text payload
			$messages[] = [
				'role'    => 'user',
				'content' => $prompt,
			];
		}

		$body = [
			'model'      => $use_model,
			'messages'   => $messages,
			'max_tokens' => $max_tokens,
		];

		$response = wp_remote_post( $url, [
			'headers' => [
				'Authorization' => 'Bearer ' . $this->api_key,
				'Content-Type'  => 'application/json',
			],
			'body'    => json_encode( $body ),
			'timeout' => 60, // Increase timeout for image processing.
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( isset( $data['choices'][0]['message']['content'] ) ) {
			return $data['choices'][0]['message']['content'];
		}

		return new \WP_Error( 'api_error', 'Invalid response from OpenAI API.' );
	}
}
