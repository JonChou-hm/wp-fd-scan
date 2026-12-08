<?php
/**
 * Plugin settings.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Settings {

	public const OPTION_KEY = 'boorsuc_seo_settings';

	/** Bump when shipping settings migrations that rewrite stored values. */
	public const SCHEMA_VERSION = 5;

	/** Keys owned by Boorsuc SEO Pro (migrated out of free settings). */
	private const PRO_OWNED_KEYS = array(
		'schedule_enabled',
		'schedule_frequency',
		'alert_enabled',
		'alert_email',
		'alert_on_new_issues',
		'alert_on_score_drop',
		'alert_score_drop_min',
		'history_retention_days',
	);

	/** Built-in Boorsuc AI Proxy — included AI works with no wp-config. Override via Settings or constants. */
	private const DEFAULT_AI_PROXY_URL = 'https://boorsuc-ai-proxy.boorsuc.com/public';

	/**
	 * Fake password value shown when a secret is already stored (browser masks as dots).
	 * Not the real key — sanitize treats this as “keep existing”.
	 */
	public const SECRET_UNCHANGED_MASK = '************************';

	/**
	 * Value for a type=password input: mask when stored, empty when not.
	 */
	public static function secret_input_value( string $stored ): string {
		return '' !== trim( $stored ) ? self::SECRET_UNCHANGED_MASK : '';
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'stale_days'           => 365,
			'thin_content_words'   => 300,
			'title_min_length'     => 30,
			'title_max_length'     => 60,
			'title_min_words'      => 4,
			'meta_min_length'      => 50,
			'meta_max_length'      => 160,
			'check_broken_links'   => true,
			'max_links_per_post'   => 15,
			'post_types'           => array( 'post', 'page' ),
			'auto_meta_description' => false,
			'auto_jsonld'           => false,
			'faq_audit_enabled'     => true,
			'faq_min_words'         => 400,
			'ai_enabled'            => false,
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Optional BYOK default; documented in readme External services. WP AI Client needs WP 7.0+; this plugin supports 6.4+.
			'ai_api_base_url'       => 'https://openrouter.ai/api/v1/chat/completions',
			'ai_model'              => Ai_Client::DEFAULT_FREE_MODELS[0],
			'ai_api_key'            => '',
			'ai_proxy_url'          => '',
			'ai_proxy_secret'       => '',
			'settings_schema'       => self::SCHEMA_VERSION,
		);
	}

	/**
	 * Persist the current preferred free model when an older default is still stored.
	 */
	public static function maybe_migrate(): void {
		static $ran = false;
		if ( $ran ) {
			return;
		}
		$ran = true;

		$stored = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$schema  = (int) ( $stored['settings_schema'] ?? 0 );
		$default = (string) self::defaults()['ai_model'];
		$current = trim( (string) ( $stored['ai_model'] ?? '' ) );
		$changed = false;

		if ( '' === $current || Ai_Client::is_retired_free_model( $current ) ) {
			$stored['ai_model'] = $default;
			$changed            = true;
		}

		if ( $schema < self::SCHEMA_VERSION ) {
			$stored['settings_schema'] = self::SCHEMA_VERSION;
			$changed                   = true;
		}

		// Remove legacy WP_DEBUG Pro unlock flag (no longer used).
		if ( array_key_exists( 'pro_dev_unlock', $stored ) ) {
			unset( $stored['pro_dev_unlock'] );
			$changed = true;
		}

		// Move schedule/alert/retention into Pro's option; strip from free settings.
		$extracted = array();
		foreach ( self::PRO_OWNED_KEYS as $key ) {
			if ( array_key_exists( $key, $stored ) ) {
				$extracted[ $key ] = $stored[ $key ];
				unset( $stored[ $key ] );
				$changed = true;
			}
		}
		if ( ! empty( $extracted ) ) {
			$pro_existing = get_option( 'boorsuc_seo_pro_settings', null );
			if ( ! is_array( $pro_existing ) || empty( $pro_existing ) ) {
				update_option( 'boorsuc_seo_pro_settings', $extracted, false );
			}
		}

		if ( ! $changed ) {
			return;
		}

		$stored = wp_parse_args( $stored, self::defaults() );
		unset( $stored['pro_dev_unlock'] );
		foreach ( self::PRO_OWNED_KEYS as $key ) {
			unset( $stored[ $key ] );
		}
		update_option( self::OPTION_KEY, $stored, false );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		self::maybe_migrate();

		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Preferred AI model (Settings), falling back to the built-in free default.
	 */
	public static function get_preferred_ai_model(): string {
		$settings = self::get();
		$model    = trim( (string) ( $settings['ai_model'] ?? '' ) );
		if ( '' === $model || Ai_Client::is_retired_free_model( $model ) ) {
			return (string) self::defaults()['ai_model'];
		}
		return $model;
	}

	private static function sanitize_ai_model( string $model, string $fallback ): string {
		$model = trim( sanitize_text_field( $model ) );
		if ( '' === $model || Ai_Client::is_retired_free_model( $model ) ) {
			return $fallback;
		}
		return $model;
	}

	/**
	 * Non-empty string from a defined PHP constant, or empty.
	 */
	private static function constant_string( string $name ): string {
		if ( ! defined( $name ) ) {
			return '';
		}
		$value = constant( $name );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * OpenRouter / AI key from wp-config.
	 * Prefers BOORSUC_SEO_AI_API_KEY, then shared BOORSUC_OPENROUTER_API_KEY.
	 */
	public static function get_ai_api_key_from_constant(): string {
		$specific = self::constant_string( 'BOORSUC_SEO_AI_API_KEY' );
		if ( '' !== $specific ) {
			return $specific;
		}

		return self::constant_string( 'BOORSUC_OPENROUTER_API_KEY' );
	}

	/**
	 * Custom AI key saved in Settings.
	 */
	public static function get_stored_ai_api_key(): string {
		$settings = self::get();
		return trim( (string) ( $settings['ai_api_key'] ?? '' ) );
	}

	/**
	 * Effective AI key: plugin/shared constant → Settings → empty.
	 */
	public static function get_ai_api_key(): string {
		$from_constant = self::get_ai_api_key_from_constant();
		if ( '' !== $from_constant ) {
			return $from_constant;
		}

		return self::get_stored_ai_api_key();
	}

	public static function uses_constant_ai_api_key(): bool {
		return '' !== self::get_ai_api_key_from_constant();
	}

	public static function has_ai_api_key(): bool {
		return '' !== self::get_ai_api_key();
	}

	public static function has_ai_configured(): bool {
		return Ai_Proxy::is_configured() || self::has_ai_api_key();
	}

	/**
	 * Use the Boorsuc AI Proxy only when no site-owned OpenRouter key is set.
	 * A custom key (Settings or wp-config) always wins so users can use paid models.
	 */
	public static function should_use_ai_proxy(): bool {
		return Ai_Proxy::is_configured() && ! self::has_ai_api_key();
	}

	public static function get_ai_proxy_url(): string {
		$from_constant = self::constant_string( 'BOORSUC_AI_PROXY_URL' );
		if ( '' !== $from_constant ) {
			return untrailingslashit( esc_url_raw( $from_constant ) );
		}
		$settings = self::get();
		$url      = trim( (string) ( $settings['ai_proxy_url'] ?? '' ) );
		if ( '' !== $url ) {
			return untrailingslashit( esc_url_raw( $url ) );
		}
		return untrailingslashit( esc_url_raw( self::DEFAULT_AI_PROXY_URL ) );
	}

	/**
	 * Optional proxy secret for self-hosted proxies (wp-config or Settings).
	 * The public Boorsuc AI proxy does not require a secret in the free plugin —
	 * do not ship shared secrets in WordPress.org SVN.
	 */
	public static function get_ai_proxy_secret(): string {
		$from_constant = self::constant_string( 'BOORSUC_AI_PROXY_SECRET' );
		if ( '' !== $from_constant ) {
			return $from_constant;
		}
		$settings = self::get();
		return trim( (string) ( $settings['ai_proxy_secret'] ?? '' ) );
	}

	/**
	 * Whether the effective proxy URL is the built-in public Boorsuc endpoint.
	 */
	public static function is_default_public_proxy(): bool {
		$default = untrailingslashit( esc_url_raw( self::DEFAULT_AI_PROXY_URL ) );
		$current = untrailingslashit( self::get_ai_proxy_url() );
		return '' !== $default && $default === $current;
	}

	/**
	 * Capability required for admin UI / AJAX (filterable for agencies).
	 */
	public static function manage_capability(): string {
		$cap = apply_filters( 'boorsuc_seo_manage_capability', 'manage_options' );
		return is_string( $cap ) && '' !== $cap ? $cap : 'manage_options';
	}

	public static function current_user_can_manage(): bool {
		return current_user_can( self::manage_capability() );
	}

	/**
	 * Preserve existing secret unless a new value is pasted or clear is checked.
	 *
	 * @param array<string, mixed> $input
	 */
	private static function sanitize_secret_field( array $input, string $field, string $existing ): string {
		$clear = ! empty( $input[ $field . '_clear' ] );
		if ( $clear ) {
			return '';
		}

		$raw = array_key_exists( $field, $input ) ? trim( (string) $input[ $field ] ) : '';
		if ( '' === $raw || self::SECRET_UNCHANGED_MASK === $raw ) {
			return $existing;
		}

		return sanitize_text_field( $raw );
	}

	/**
	 * @param array<string, mixed> $input Raw POST/settings input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$defaults = self::defaults();
		$existing = self::get();

		$post_types = array();
		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $type ) {
				$type = sanitize_key( (string) $type );
				if ( '' !== $type && post_type_exists( $type ) ) {
					$post_types[] = $type;
				}
			}
		}

		if ( empty( $post_types ) ) {
			$post_types = $defaults['post_types'];
		}

		$title_min = max( 10, min( 100, (int) ( $input['title_min_length'] ?? $defaults['title_min_length'] ) ) );
		$title_max = max( 30, min( 120, (int) ( $input['title_max_length'] ?? $defaults['title_max_length'] ) ) );
		if ( $title_max < $title_min ) {
			$title_max = $title_min;
		}

		$ai_key = self::sanitize_secret_field( $input, 'ai_api_key', (string) ( $existing['ai_api_key'] ?? '' ) );
		$proxy_secret = self::sanitize_secret_field( $input, 'ai_proxy_secret', (string) ( $existing['ai_proxy_secret'] ?? '' ) );
		$proxy_url = isset( $input['ai_proxy_url'] )
			? untrailingslashit( esc_url_raw( (string) $input['ai_proxy_url'] ) )
			: (string) ( $existing['ai_proxy_url'] ?? '' );

		$sanitized = array(
			'stale_days'           => max( 30, min( 3650, (int) ( $input['stale_days'] ?? $defaults['stale_days'] ) ) ),
			'thin_content_words'   => max( 50, min( 5000, (int) ( $input['thin_content_words'] ?? $defaults['thin_content_words'] ) ) ),
			'title_min_length'     => $title_min,
			'title_max_length'     => $title_max,
			'title_min_words'      => max( 2, min( 12, (int) ( $input['title_min_words'] ?? $defaults['title_min_words'] ) ) ),
			'meta_min_length'      => max( 0, min( 320, (int) ( $input['meta_min_length'] ?? $defaults['meta_min_length'] ) ) ),
			'meta_max_length'      => max( 50, min( 320, (int) ( $input['meta_max_length'] ?? $defaults['meta_max_length'] ) ) ),
			'check_broken_links'   => ! empty( $input['check_broken_links'] ),
			'max_links_per_post'   => max( 1, min( 50, (int) ( $input['max_links_per_post'] ?? $defaults['max_links_per_post'] ) ) ),
			'post_types'           => $post_types,
			'auto_meta_description' => ! empty( $input['auto_meta_description'] ),
			'auto_jsonld'           => ! empty( $input['auto_jsonld'] ),
			'faq_audit_enabled'     => array_key_exists( 'faq_audit_enabled', $input )
				? ! empty( $input['faq_audit_enabled'] )
				: ! empty( $existing['faq_audit_enabled'] ?? $defaults['faq_audit_enabled'] ),
			'faq_min_words'         => max( 100, min( 5000, (int) ( $input['faq_min_words'] ?? $existing['faq_min_words'] ?? $defaults['faq_min_words'] ) ) ),
			'ai_enabled'            => ! empty( $input['ai_enabled'] ),
			'ai_api_base_url'       => Http_Guard::sanitize_ai_base_url(
				(string) ( $input['ai_api_base_url'] ?? $existing['ai_api_base_url'] ?? $defaults['ai_api_base_url'] )
			),
			'ai_model'              => self::sanitize_ai_model( (string) ( $input['ai_model'] ?? $defaults['ai_model'] ), (string) $defaults['ai_model'] ),
			'ai_api_key'            => $ai_key,
			'ai_proxy_url'          => $proxy_url,
			'ai_proxy_secret'       => $proxy_secret,
			'settings_schema'       => self::SCHEMA_VERSION,
		);

		foreach ( self::PRO_OWNED_KEYS as $key ) {
			unset( $sanitized[ $key ] );
		}

		return $sanitized;
	}

	public static function save( array $input ): void {
		$sanitized = self::sanitize( $input );
		update_option( self::OPTION_KEY, $sanitized );
	}
}
