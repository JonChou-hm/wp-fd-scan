<?php
namespace ProdScribe_AI\AI;

/**
 * Class PromptBuilder
 *
 * Builds prompts for the AI service.
 */
class PromptBuilder {

	/**
	 * Build prompt from product data.
	 *
	 * @param array  $product_data       Product data (title, category, etc.).
	 * @param string $template           Optional template string.
	 * @param array  $collection_context Optional collection intent.
	 * @param string $extra_points       Optional extra admin instructions.
	 * @return string The generated prompt.
	 */
	public function build_prompt( $product_data, $template = '', $collection_context = [], $extra_points = '' ) {
		$title      = isset( $product_data['title'] ) ? $product_data['title'] : '';
		$category   = isset( $product_data['category'] ) ? $product_data['category'] : '';
		$attributes = isset( $product_data['attributes'] ) ? $product_data['attributes'] : '';

		// Default Template if none provided.
		if ( empty( $template ) ) {
			$template = "You are an expert eCommerce copywriter.\n\nWrite a product description using the following context:\n\nProduct Name:\n{{product_name}}\n\nCategory:\n{{category_path}}\n\nProduct Attributes:\n{{attributes}}";
		}

		// Replace placeholders.
		$prompt = str_replace( '{{product_name}}', $title, $template );
		$prompt = str_replace( '{{category_path}}', $category, $prompt );
		$prompt = str_replace( '{{attributes}}', $attributes, $prompt );

		// Collection / Campaign Intent.
		if ( ! empty( $collection_context ) ) {
			$prompt .= "\n\nCollection Intent:";
			if ( ! empty( $collection_context['collection_name'] ) ) {
				$prompt .= "\nCollection: " . $collection_context['collection_name'];
			}
			if ( ! empty( $collection_context['climate'] ) ) {
				$prompt .= "\nClimate: " . $collection_context['climate'];
			}
			if ( ! empty( $collection_context['use_case'] ) ) {
				$prompt .= "\nUse-case: " . $collection_context['use_case'];
			}
		}

		// Admin Extra Points.
		if ( ! empty( $extra_points ) ) {
			$prompt .= "\n\nAdmin Extra Instructions:\n" . $extra_points;
		}

		// System Writing Rules.
		$prompt .= "\n\nWriting Rules:\n- Write in simple, conversational English\n- 80–120 words\n- No emojis\n- Avoid repetition\n- No markdown\n- Do not mention price or discounts\n\nWrite a compelling, human-sounding product description.";

		return $prompt;
	}
}
