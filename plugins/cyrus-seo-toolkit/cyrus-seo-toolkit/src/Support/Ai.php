<?php
/**
 * One entry point for every AI request the plugin makes.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Support;

/**
 * Hands a prompt (optionally with one image) to WordPress' own AI client
 * (wp_ai_client_prompt(), WordPress 7.0+) and returns its text reply. The
 * provider is whichever one the site owner has connected in WordPress itself;
 * this plugin stores no API key and makes no HTTP request to an AI service of
 * its own.
 *
 * Nothing here runs by itself: every caller is an explicit, capability-gated
 * admin action (a "Suggest" or "Translate" click).
 */
final class Ai {

	public const PROVIDER_CORE = 'core';

	/**
	 * Providers that can be used right now: provider slug => label. Only
	 * WordPress' own AI client exists, and only when WordPress has a usable
	 * AI provider connected; otherwise the list is empty.
	 *
	 * @return array<string,string>
	 */
	public static function providers(): array {
		return self::core_available()
			? array( self::PROVIDER_CORE => __( 'WordPress AI', 'cyrus-seo-toolkit' ) )
			: array();
	}

	/**
	 * Whether WordPress' built-in AI client exists and has a provider that
	 * can generate text.
	 */
	public static function core_available(): bool {
		static $available = null;

		if ( null !== $available ) {
			return $available;
		}

		$available = false;

		if ( function_exists( 'wp_ai_client_prompt' ) && ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() ) ) {
			try {
				$available = (bool) wp_ai_client_prompt( 'ping' )->is_supported_for_text_generation();
			} catch ( \Throwable $e ) {
				$available = false;
			}
		}

		return $available;
	}

	/**
	 * Picks the provider to use when the caller doesn't care: WordPress AI
	 * when it is available, otherwise none.
	 */
	public static function default_provider(): string {
		$providers = self::providers();

		return array() === $providers ? '' : (string) array_key_first( $providers );
	}

	/**
	 * Sends a prompt and returns the reply text.
	 *
	 * @param string                              $provider Provider slug (see providers()), or '' for the default.
	 * @param string                              $prompt   User prompt.
	 * @param array{mime:string,data:string}|null $image    Optional image: MIME type and base64-encoded bytes.
	 * @param int                                 $max_tokens Upper bound for the reply length.
	 * @return string|\WP_Error Reply text, or a WP_Error.
	 */
	public static function generate( string $provider, string $prompt, ?array $image = null, int $max_tokens = 300 ) {
		$provider = '' === $provider ? self::default_provider() : $provider;

		if ( self::PROVIDER_CORE === $provider ) {
			return self::core( $prompt, $image, $max_tokens );
		}

		return new \WP_Error( 'seo_wp_ai_no_provider', __( 'No AI provider available — connect one in WordPress under Settings → Connectors (WordPress 7.0 or later).', 'cyrus-seo-toolkit' ) );
	}

	/**
	 * Translates a short text (a title or meta description) into another
	 * language through WordPress' AI client.
	 *
	 * @param string $text      Text to translate.
	 * @param string $lang_code Target language code (e.g. "de", "pt-br").
	 * @return string|\WP_Error Translated text, or a WP_Error.
	 */
	public static function translate( string $text, string $lang_code ) {
		$prompt = 'Translate the following text into the language with the code "' . $lang_code . "\". Keep the meaning, the tone and any brand names. Respond with ONLY the translated text, no quotes, no explanation.\n\n" . $text;

		return self::generate( self::PROVIDER_CORE, $prompt, null, 400 );
	}

	/**
	 * Extracts a {"title": ..., "description": ...} object from a model
	 * reply, tolerating a reply wrapped in a markdown code fence (models
	 * do this even when explicitly told not to). Pure string logic,
	 * independent of WordPress, for easy unit testing.
	 *
	 * @param string $reply Raw model reply text.
	 * @return array{title: string, description: string}|null
	 */
	public static function parse_title_description_reply( string $reply ): ?array {
		$reply = trim( $reply );
		$reply = (string) preg_replace( '/^```(?:json)?/i', '', $reply );
		$reply = (string) preg_replace( '/```$/', '', $reply );
		$reply = trim( $reply );

		$decoded = json_decode( $reply, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['title'], $decoded['description'] ) ) {
			return null;
		}

		$title       = trim( (string) $decoded['title'] );
		$description = trim( (string) $decoded['description'] );

		if ( '' === $title || '' === $description ) {
			return null;
		}

		return array(
			'title'       => $title,
			'description' => $description,
		);
	}

	/**
	 * Runs the prompt through WordPress' own AI client.
	 *
	 * @param string                              $prompt     User prompt.
	 * @param array{mime:string,data:string}|null $image      Optional image.
	 * @param int                                 $max_tokens Upper bound for the reply length.
	 * @return string|\WP_Error
	 */
	private static function core( string $prompt, ?array $image, int $max_tokens ) {
		if ( ! self::core_available() ) {
			return new \WP_Error( 'seo_wp_ai_core_unavailable', __( 'WordPress has no AI provider connected.', 'cyrus-seo-toolkit' ) );
		}

		try {
			$builder = wp_ai_client_prompt( $prompt )->using_max_tokens( $max_tokens );

			if ( null !== $image ) {
				$builder = $builder->with_file( 'data:' . $image['mime'] . ';base64,' . $image['data'], $image['mime'] );
			}

			$text = $builder->generate_text();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'seo_wp_ai_core_error', $e->getMessage() );
		}

		if ( is_wp_error( $text ) ) {
			return $text;
		}

		return is_string( $text ) && '' !== trim( $text )
			? trim( $text )
			: new \WP_Error( 'seo_wp_ai_core_error', __( 'WordPress AI returned no text.', 'cyrus-seo-toolkit' ) );
	}
}
