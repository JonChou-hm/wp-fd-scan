<?php
namespace ProdScribe_AI\AI\Providers;

use ProdScribe_AI\AI\ProviderInterface;
use ProdScribe_AI\Helpers\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OpenRouter
 *
 * OpenRouter API Provider implementation.
 */
class OpenRouter implements ProviderInterface {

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

		// OpenRouter API endpoint.
		$url = 'https://openrouter.ai/api/v1/chat/completions'; 
		$use_model = ! empty( $model ) ? $model : 'openai/gpt-5.2';

		// If OpenRouter supports images, we would add it here.
		// For now, if an image is present, we append it to the prompt as a URL as a fallback.
		if ( ! empty( $image_url ) ) {
			$prompt .= "\n\nProduct Image URL: " . $image_url;
		}

		$body = [
			'model'      => $use_model,
			'messages'   => [
				[
					'role'    => 'user',
					'content' => $prompt,
				],
			],
			'max_tokens' => $max_tokens,
		];

		$response = wp_remote_post( $url, [
			'headers' => [
				'Authorization' => 'Bearer ' . $this->api_key,
				'Content-Type'  => 'application/json',
				'HTTP-Referer'  => get_site_url(), // Required by OpenRouter
				'X-Title'       => get_bloginfo( 'name' ), // Optional by OpenRouter
			],
			'body'    => json_encode( $body ),
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		// Adjust based on actual response structure
		if ( isset( $data['choices'][0]['message']['content'] ) ) {
			return $data['choices'][0]['message']['content'];
		} elseif ( isset( $data['output'] ) ) {
			return $data['output'];
		}
		
		// Log detailed error if available
		if ( isset( $data['error'] ) ) {
			return new \WP_Error( 'api_error', 'OpenRouter Error: ' . json_encode( $data['error'] ) );
		}

		return new \WP_Error( 'api_error', 'Invalid response from OpenRouter API.' );
	}
}
