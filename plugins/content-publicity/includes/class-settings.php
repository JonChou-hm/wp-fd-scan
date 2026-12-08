<?php
/**
 * Plugin settings.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Content Visibility settings.
 */
final class Content_Visibility_Settings {

	public const OPTION_KEY = 'content_visibility_settings';

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'post_types'                   => array( 'post', 'page' ),
			'scan_batch_size'              => 50,
			'max_posts_per_scan'           => 50,
			'max_media_per_scan'           => 50,
			'scan_media'                   => true,
			'scan_comments'                => true,
			'max_comments_inspected'       => 100,
			'large_media_threshold_kb'     => 500,
			'heavy_page_word_threshold'    => 2500,
			'weak_support_word_threshold'  => 100,
			'thin_product_word_threshold'  => 50,
			'openai_api_key'               => '',
			'ai_readable_llms_enabled'     => false,
			'ai_readable_summaries_enabled' => false,
			'ai_readable_include_posts'    => true,
			'ai_readable_include_pages'    => true,
			'ai_readable_include_products' => true,
			'ai_readable_include_media_alt' => true,
			'ai_readable_include_full_content' => false,
			'ai_readable_use_openai_enhance' => false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return self::sanitize( array_merge( self::defaults(), $stored ) );
	}

	/**
	 * @param array<string, mixed> $settings Settings payload.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $settings ): array {
		$defaults  = self::defaults();
		$sanitized = $defaults;

		if ( isset( $settings['post_types'] ) && is_array( $settings['post_types'] ) ) {
			$allowed_types = array_keys( get_post_types( array( 'public' => true ) ) );
			$post_types    = array();

			foreach ( $settings['post_types'] as $post_type ) {
				if ( is_string( $post_type ) && in_array( $post_type, $allowed_types, true ) ) {
					$post_types[] = $post_type;
				}
			}

			$sanitized['post_types'] = ! empty( $post_types ) ? array_values( array_unique( $post_types ) ) : $defaults['post_types'];
		}

		$int_fields = array(
			'scan_batch_size',
			'max_posts_per_scan',
			'max_media_per_scan',
			'max_comments_inspected',
			'large_media_threshold_kb',
			'heavy_page_word_threshold',
			'weak_support_word_threshold',
			'thin_product_word_threshold',
		);

		foreach ( $int_fields as $field ) {
			if ( ! isset( $settings[ $field ] ) ) {
				continue;
			}

			$value                   = absint( $settings[ $field ] );
			$sanitized[ $field ] = max( 1, min( 1000, $value ) );
		}

		$sanitized['scan_media']    = ! empty( $settings['scan_media'] );
		$sanitized['scan_comments'] = ! empty( $settings['scan_comments'] );

		$existing_key = '';
		$stored       = get_option( self::OPTION_KEY, array() );
		if ( is_array( $stored ) && isset( $stored['openai_api_key'] ) ) {
			$existing_key = trim( (string) $stored['openai_api_key'] );
		}

		$bool_fields = array(
			'ai_readable_llms_enabled',
			'ai_readable_summaries_enabled',
			'ai_readable_include_posts',
			'ai_readable_include_pages',
			'ai_readable_include_products',
			'ai_readable_include_media_alt',
			'ai_readable_include_full_content',
			'ai_readable_use_openai_enhance',
		);

		foreach ( $bool_fields as $field ) {
			$sanitized[ $field ] = ! empty( $settings[ $field ] );
		}

		if ( ! Content_Visibility_Scan_Signals::is_woocommerce_active() ) {
			$sanitized['ai_readable_include_products'] = false;
		}

		if ( $sanitized['ai_readable_use_openai_enhance'] && '' === $existing_key ) {
			$sanitized['ai_readable_use_openai_enhance'] = false;
		}

		if ( array_key_exists( 'openai_api_key', $settings ) ) {
			$key = trim( sanitize_text_field( (string) $settings['openai_api_key'] ) );
			$sanitized['openai_api_key'] = ( '' === $key ) ? $existing_key : $key;
		} else {
			$sanitized['openai_api_key'] = $existing_key;
		}

		return $sanitized;
	}

	/**
	 * @param array<string, mixed> $settings Settings payload.
	 */
	public static function update( array $settings ): void {
		update_option( self::OPTION_KEY, self::sanitize( array_merge( self::get(), $settings ) ), false );
		Content_Visibility_AI_Readable_Files::invalidate_llms_cache();
	}

	public static function delete(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * @return list<string>
	 */
	public static function get_post_types(): array {
		$settings = self::get();
		$types    = $settings['post_types'];

		return is_array( $types ) ? array_values( $types ) : self::defaults()['post_types'];
	}

	public static function scan_media_enabled(): bool {
		return ! empty( self::get()['scan_media'] );
	}

	public static function scan_comments_enabled(): bool {
		return ! empty( self::get()['scan_comments'] );
	}

	public static function get_max_comments_inspected(): int {
		return max( 1, min( 1000, absint( self::get()['max_comments_inspected'] ?? 100 ) ) );
	}

	public static function get_batch_size(): int {
		$settings = self::get();
		return max( 1, min( 1000, absint( $settings['scan_batch_size'] ?? 50 ) ) );
	}

	public static function get_openai_api_key(): string {
		$key = self::get()['openai_api_key'] ?? '';
		return is_string( $key ) ? trim( $key ) : '';
	}

	public static function has_openai_api_key(): bool {
		return '' !== self::get_openai_api_key();
	}

	public static function ai_readable_llms_enabled(): bool {
		return ! empty( self::get()['ai_readable_llms_enabled'] );
	}

	public static function ai_readable_summaries_enabled(): bool {
		return ! empty( self::get()['ai_readable_summaries_enabled'] );
	}

	public static function ai_readable_include_media_alt_enabled(): bool {
		return ! empty( self::get()['ai_readable_include_media_alt'] );
	}

	public static function ai_readable_include_full_content_enabled(): bool {
		return ! empty( self::get()['ai_readable_include_full_content'] );
	}

	public static function ai_readable_openai_enhance_enabled(): bool {
		return ! empty( self::get()['ai_readable_use_openai_enhance'] ) && self::has_openai_api_key();
	}
}
