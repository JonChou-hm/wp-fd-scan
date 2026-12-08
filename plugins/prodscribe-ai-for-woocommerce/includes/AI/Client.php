<?php
namespace ProdScribe_AI\AI;

use ProdScribe_AI\AI\Providers\OpenAI;
use ProdScribe_AI\AI\Providers\OpenRouter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Client
 *
 * Client for interacting with AI API.
 */
class Client {

	/**
	 * Generate text based on prompt.
	 *
	 * @param string $prompt    The prompt.
	 * @param string $image_url Optional image URL.
	 * @return string|WP_Error Generated text or error.
	 */
	public function generate( $prompt, $image_url = '' ) {
		$provider_name = get_option( 'prodscribe_ai_provider', 'openai' );
		$api_key       = get_option( 'prodscribe_ai_api_key', '' );
		$model         = get_option( 'prodscribe_ai_model', '' );
		$use_image     = get_option( 'prodscribe_ai_include_image', 'yes' );
		$max_tokens    = (int) get_option( 'prodscribe_ai_max_tokens', 500 );

		// Check if we should ignore the image.
		if ( 'yes' !== $use_image ) {
			$image_url = '';
		}

		$is_trial = empty( $api_key );
		if ( $is_trial ) {
			// Trial Mode Logic.
			$trial_count = (int) get_option( 'prodscribe_ai_trial_count', 0 );
			if ( $trial_count >= 10 ) {
				return new \WP_Error(
					'trial_exhausted',
					__( 'You have exhausted your 10 free trial prompts. Please add your own OpenRouter API key in settings to continue.', 'prodscribe-ai-for-woocommerce' )
				);
			}

			// Use Demo OpenRouter Key.
			$provider_name = 'openrouter';
			// @todo Replace with actual demo key provided by user.
			$api_key = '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'; 
			if ( empty( $model ) ) {
				$model = 'openai/gpt-5.2'; // Using a free model for trial.
			}
		}

		$provider = null;

		switch ( $provider_name ) {
			case 'openrouter':
				$provider = new OpenRouter( $api_key );
				break;
			case 'openai':
			default:
				$provider = new OpenAI( $api_key );
				break;
		}

		if ( $provider ) {
			return $provider->generate( $prompt, $model, $image_url, $max_tokens );
		}

		return new \WP_Error( 'invalid_provider', __( 'Invalid AI Provider selected.', 'prodscribe-ai-for-woocommerce' ) );
	}
}
