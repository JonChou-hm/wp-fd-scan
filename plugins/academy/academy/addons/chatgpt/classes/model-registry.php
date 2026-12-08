<?php
namespace AcademyChatgpt\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Turns the saved model settings into model IDs the OpenAI API still accepts.
 *
 * The models offered in the settings dropdown are listed in the React settings
 * page. Admins can also type any other model ID, so this class does not keep
 * an allow-list. It only replaces models OpenAI has shut down and strips
 * characters a model ID can't contain.
 */
class ModelRegistry {
	public const DEFAULT_TEXT_MODEL  = 'gpt-6-luna';
	public const DEFAULT_IMAGE_MODEL = 'gpt-image-2.6-flare';

	/**
	 * Text models OpenAI has shut down. A site still set to one of these gets
	 * the default model instead of an API error. When OpenAI shuts down another
	 * model, add it here: Migration moves saved settings off it on the next admin load.
	 */
	public const RETIRED_TEXT_MODELS = [
		'gpt-3.5-turbo',
		'gpt-3.5-turbo-16k',
		'gpt-4',
		'gpt-4-turbo',
		'gpt-4-32k',
	];

	public const RETIRED_IMAGE_MODELS = [
		'dall-e-2',
		'dall-e-3',
		'gpt-image-1',
	];

	public static function text_model( $saved ): string {
		$model = self::sanitize_model_id( $saved );
		if ( '' === $model || in_array( $model, self::RETIRED_TEXT_MODELS, true ) ) {
			return self::DEFAULT_TEXT_MODEL;
		}
		return $model;
	}

	public static function image_model( $saved ): string {
		$model = self::sanitize_model_id( $saved );
		if ( '' === $model || in_array( $model, self::RETIRED_IMAGE_MODELS, true ) ) {
			return self::DEFAULT_IMAGE_MODEL;
		}
		return $model;
	}

	/**
	 * Keeps the characters OpenAI model IDs use, including fine-tuned IDs
	 * such as `ft:gpt-4o-mini-2024-07-18:my-org:suffix:abc123`.
	 */
	public static function sanitize_model_id( $model ): string {
		return (string) preg_replace( '/[^A-Za-z0-9._:\-]/', '', trim( (string) $model ) );
	}

	/**
	 * Extra Chat Completions fields for the given model.
	 *
	 * GPT-5 and later reason before answering and default to `medium` effort.
	 * Academy's prompts (rewrite, translate, outline a course) don't need deep
	 * reasoning, so `low` answers noticeably faster and uses fewer tokens.
	 * Older models reject the field, and Pro models only accept `high`, so
	 * they get nothing extra.
	 */
	public static function chat_request_options( string $model ): array {
		$is_reasoning_model = (bool) preg_match( '/^(gpt-([5-9]|[1-9]\d)|o[1-9])/', $model );
		$is_excluded        = false !== strpos( $model, '-pro' ) || false !== strpos( $model, 'chat' );

		if ( $is_reasoning_model && ! $is_excluded ) {
			return [ 'reasoning_effort' => 'low' ];
		}
		return [];
	}
}
