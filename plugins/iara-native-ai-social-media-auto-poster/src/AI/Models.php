<?php
/** Curated model preferences verified against official provider catalogs. @package IaraNativeAISocialMediaAutoPoster */
namespace IaraNativeAISocialMediaAutoPoster\AI;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Models {
	public static function text_groups() {
		return array(
			'OpenAI' => array(
				'gpt-6-astra'   => 'GPT-6 Astra',
				'gpt-6.1-sol'  => 'GPT-6.1 Sol',
				'gpt-6-sol'     => 'GPT-6 Sol',
				'gpt-6-luna'    => 'GPT-6 Luna',
				'gpt-5.6-sol'   => 'GPT-5.6 Sol',
				'gpt-5.6-terra' => 'GPT-5.6 Terra',
				'gpt-5.6-luna'  => 'GPT-5.6 Luna',
			),
			'Google' => array(
				'gemini-3.7-flash'       => 'Gemini 3.7 Flash',
				'gemini-3.6-flash'       => 'Gemini 3.6 Flash',
				'gemini-3.5-flash'       => 'Gemini 3.5 Flash',
				'gemini-3.5-flash-lite'  => 'Gemini 3.5 Flash-Lite',
				'gemini-3.1-flash-lite'  => 'Gemini 3.1 Flash-Lite',
				'gemini-3.1-pro-preview' => 'Gemini 3.1 Pro Preview',
			),
			'Anthropic' => array(
				'claude-fable-5-1'            => 'Claude Fable 5.1',
				'claude-opus-5-5'             => 'Claude Opus 5.5',
				'claude-sonnet-5-5'           => 'Claude Sonnet 5.5',
				'claude-haiku-5-5'            => 'Claude Haiku 5.5',
				'claude-fable-5'              => 'Claude Fable 5',
				'claude-opus-5'             => 'Claude Opus 5',
				'claude-sonnet-5'           => 'Claude Sonnet 5',
				'claude-haiku-4-5-20251001' => 'Claude Haiku 4.5',
			),
		);
	}
	public static function image_groups() {
		return array(
			'OpenAI' => array(
				'gpt-image-2.5-sunburst' => 'GPT-Image-2.5 Sunburst',
				'gpt-image-2.5-flare' => 'GPT-Image-2.5 Flare',
				'gpt-image-2' => 'GPT-Image-2',
			),
			'Google' => array(
				'gemini-nano-banana-2.1'    => 'Nano Banana 2.1',
				'gemini-3.1-flash-image'      => 'Nano Banana 2',
				'gemini-3.1-flash-lite-image' => 'Nano Banana 2 Lite',
				'gemini-3-pro-image'           => 'Nano Banana Pro',
			),
		);
	}
	public static function is_allowed_text( $model ) { return self::in_groups( $model, self::text_groups() ); }
	public static function is_allowed_image( $model ) { return self::in_groups( $model, self::image_groups() ); }
	private static function in_groups( $model, $groups ) { if ( '' === $model ) { return true; } foreach ( $groups as $models ) { if ( isset( $models[ $model ] ) ) { return true; } } return false; }
}
