<?php
namespace ProdScribe_AI\AI;

/**
 * Interface ProviderInterface
 *
 * Interface for AI providers.
 */
interface ProviderInterface {

	/**
	 * Generate text based on prompt.
	 *
	 * @param string $prompt   The prompt.
	 * @param string $model    Optional model override.
	 * @param string $image_url Optional image URL for multimodal.
	 * @param int    $max_tokens Optional max tokens.
	 * @return string|\WP_Error Generated text or error.
	 */
	public function generate( $prompt, $model = '', $image_url = '', $max_tokens = 500 );
}
