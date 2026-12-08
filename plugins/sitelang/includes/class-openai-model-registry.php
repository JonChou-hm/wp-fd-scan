<?php
/**
 * Vetted OpenAI model capabilities for SiteLang text translation.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Central source of truth for selectable OpenAI models and request parameters.
 */
final class OpenAI_Model_Registry {
	/**
	 * Get compatible general-purpose text models in deliberate admin order.
	 *
	 * Pricing is informational only and expressed in USD per one million tokens.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function get_models() {
		$gpt_5_legacy_efforts = array( 'minimal', 'low', 'medium', 'high' );
		$gpt_5_efforts        = array( 'none', 'low', 'medium', 'high', 'xhigh' );
		$gpt_56_efforts       = array( 'none', 'low', 'medium', 'high', 'xhigh', 'max' );

		return array(
			'gpt-5-nano' => self::model( 'GPT-5 Nano', 'Cheapest', 'Lowest-cost option for simple, repetitive, or high-volume copy. Test quality before a full-site run.', 0.05, 0.005, 0.40, $gpt_5_legacy_efforts, 'minimal', false, 128000 ),
			'gpt-4o-mini' => self::model( 'GPT-4o Mini', 'Very Cheap', 'Fast, economical translation for straightforward website and product copy.', 0.15, 0.075, 0.60, array(), '', true, 16384 ),
			'gpt-5.6-luna' => self::model( 'GPT-5.6 Luna', 'Recommended Best Value', 'Recommended production balance for natural WooCommerce and website localization.', 0.20, 0.02, 1.20, $gpt_56_efforts, 'none', false, 128000 ),
			'gpt-5.4-nano' => self::model( 'GPT-5.4 Nano', 'Cheap', 'Economical GPT-5.4 option for short and uncomplicated content.', 0.20, 0.02, 1.25, $gpt_5_efforts, 'none', false, 128000 ),
			'gpt-5-mini' => self::model( 'GPT-5 Mini', 'Economy', 'Legacy economical GPT-5 option for well-defined translation tasks.', 0.25, 0.025, 2.00, $gpt_5_legacy_efforts, 'minimal', false, 128000 ),
			'gpt-4.1-mini' => self::model( 'GPT-4.1 Mini', 'Economy', 'Stable non-reasoning model with strong instruction following.', 0.40, 0.10, 1.60, array(), '', true, 32768 ),
			'gpt-5.4-mini' => self::model( 'GPT-5.4 Mini', 'Balanced', 'Stronger high-volume model when more quality is needed than nano tiers provide.', 0.75, 0.075, 4.50, $gpt_5_efforts, 'none', false, 128000 ),
			'gpt-5.1' => self::model( 'GPT-5.1', 'Higher Quality', 'Previous-generation flagship with configurable reasoning.', 1.25, 0.125, 10.00, array( 'none', 'low', 'medium', 'high' ), 'none', false, 128000 ),
			'gpt-5' => self::model( 'GPT-5', 'Higher Quality', 'Original GPT-5 flagship; retained as an active compatibility option.', 1.25, 0.125, 10.00, $gpt_5_legacy_efforts, 'minimal', false, 128000 ),
			'gpt-5.2' => self::model( 'GPT-5.2', 'Higher Quality', 'Previous flagship for difficult professional content.', 1.75, 0.175, 14.00, $gpt_5_efforts, 'none', false, 128000 ),
			'gpt-4.1' => self::model( 'GPT-4.1', 'Higher Quality', 'Strong non-reasoning instruction-following model.', 2.00, 0.50, 8.00, array(), '', true, 32768 ),
			'gpt-5.6-terra' => self::model( 'GPT-5.6 Terra', 'High Quality', 'Use when translation quality matters more than minimum cost.', 2.00, 0.20, 12.00, $gpt_56_efforts, 'none', false, 128000 ),
			'gpt-5.4' => self::model( 'GPT-5.4', 'High Quality', 'Flagship-class model for complex professional content.', 2.50, 0.25, 15.00, $gpt_5_efforts, 'none', false, 128000 ),
			'gpt-4o' => self::model( 'GPT-4o', 'High Quality', 'General-purpose non-reasoning model retained for compatibility.', 2.50, 1.25, 10.00, array(), '', true, 16384 ),
			'gpt-5.6-sol' => self::model( 'GPT-5.6 Sol', 'Premium', 'Maximum-quality GPT-5.6 option for difficult or brand-critical copy.', 4.00, 0.40, 20.00, $gpt_56_efforts, 'none', false, 128000 ),
			'gpt-5.6' => self::model( 'GPT-5.6', 'Premium Alias', 'Alias currently routed by OpenAI to GPT-5.6 Sol.', 4.00, 0.40, 20.00, $gpt_56_efforts, 'none', false, 128000 ),
			'gpt-5.5' => self::model( 'GPT-5.5', 'Premium', 'Expensive previous flagship; available for demanding copy, not required for normal translation.', 5.00, 0.50, 30.00, $gpt_5_efforts, 'none', false, 128000 ),
		);
	}

	/**
	 * Get metadata for one model.
	 *
	 * @param string $model_id Model ID.
	 * @return array<string,mixed>|null
	 */
	public static function get_model( $model_id ) {
		$models   = self::get_models();
		$model_id = sanitize_text_field( (string) $model_id );

		return isset( $models[ $model_id ] ) ? $models[ $model_id ] : null;
	}

	/**
	 * Build one registry row.
	 *
	 * @param string            $label Human-readable label.
	 * @param string            $tier Cost/quality hint.
	 * @param string            $description Short guidance.
	 * @param float             $input_price Input price.
	 * @param float             $cached_input_price Cached input price.
	 * @param float             $output_price Output price.
	 * @param array<int,string> $reasoning_efforts Supported reasoning effort values.
	 * @param string            $default_reasoning Default effort used when a saved value is incompatible.
	 * @param bool              $temperature Whether Responses API temperature is supported.
	 * @param int               $max_output_tokens Model output limit.
	 * @return array<string,mixed>
	 */
	private static function model( $label, $tier, $description, $input_price, $cached_input_price, $output_price, array $reasoning_efforts, $default_reasoning, $temperature, $max_output_tokens ) {
		return array(
			'label'                => $label,
			'tier'                 => $tier,
			'description'          => $description,
			'active'               => true,
			'endpoint'             => 'responses',
			'structured_outputs'   => true,
			'translation_suitable' => true,
			'input_price'          => (float) $input_price,
			'cached_input_price'   => (float) $cached_input_price,
			'output_price'         => (float) $output_price,
			'reasoning_efforts'    => $reasoning_efforts,
			'default_reasoning'    => $default_reasoning,
			'temperature'          => (bool) $temperature,
			'max_output_tokens'    => absint( $max_output_tokens ),
		);
	}
}
