<?php
/**
 * Access state and optional companion connectivity helpers.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Access {
	/**
	 * Option key for optional companion API key.
	 */
	private const OPTION_API_KEY = 'management_api_key';

	/**
	 * Get stored management API key.
	 *
	 * @return string
	 */
	public static function api_key() {
		return trim( (string) MyObserver_Network_Identifiers::get_option( self::OPTION_API_KEY, '' ) );
	}

	/**
	 * Persist management API key.
	 *
	 * @param string $value Raw key.
	 * @return void
	 */
	public static function set_api_key( $value ) {
		MyObserver_Network_Identifiers::update_option( self::OPTION_API_KEY, sanitize_text_field( (string) $value ) );
	}

	/**
	 * Clear cached verification result.
	 *
	 * @param mixed $old_value Old option value.
	 * @param mixed $new_value New option value.
	 * @return void
	 */
	public static function flush_verification_cache( $old_value = null, $new_value = null ) {
		unset( $old_value, $new_value );
	}

	/**
	 * Get configured management API URL.
	 *
	 * @return string
	 */
	public static function api_url() {
		$default = 'http://127.0.0.1:4000';
		$url     = apply_filters( 'myobserver_network_management_api_url', $default );
		$clean   = untrailingslashit( esc_url_raw( (string) $url ) );
		return '' !== $clean ? $clean : $default;
	}

	/**
	 * Get configured API timeout.
	 *
	 * @return int
	 */
	public static function api_timeout() {
		$value = intval( apply_filters( 'myobserver_network_management_api_timeout', 8 ) );
		if ( $value < 1 ) {
			return 1;
		}
		if ( $value > 60 ) {
			return 60;
		}

		return $value;
	}

	/**
	 * Core plugin features are always enabled in WP.org build.
	 *
	 * @return bool
	 */
	public static function pro_enabled() {
		return true;
	}

	/**
	 * Backend data collection is always enabled in this monetization model.
	 *
	 * @return bool
	 */
	public static function backend_enabled() {
		return true;
	}

	/**
	 * Return access state for admin UI.
	 *
	 * @return array
	 */
	public static function state() {
		$key = self::api_key();

		return array(
			'has_api_key'     => '' !== $key,
			'verify_attempted'=> false,
			'backend_enabled' => self::backend_enabled(),
			'pro_enabled'     => true,
			'mode'            => 'standard',
			'message'         => __( 'Core features are active.', 'myobserver-runtime-network-monitor' ),
			'llm_byok_configured' => class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::is_enabled() : false,
		);
	}

	/**
	 * Whether LLM token-using calls are allowed for this site.
	 * Requires provider key and enabled LLM runtime.
	 *
	 * @param string $provider Optional provider key; defaults to embeddings provider.
	 * @return bool
	 */
	public static function llm_calls_allowed( $provider = '' ) {
		if ( ! class_exists( 'MyObserver_Network_Agent' ) ) {
			return false;
		}

		$provider = sanitize_key( (string) $provider );
		if ( '' === $provider ) {
			$provider = MyObserver_Network_Agent::embeddings_provider();
		}

		return '' !== MyObserver_Network_Agent::provider_api_key( $provider );
	}

	/**
	 * Build outbound API headers including optional site-specific auth header.
	 *
	 * @return array
	 */
	public static function management_api_headers() {
		return self::build_api_headers();
	}

	/**
	 * Build outbound API headers including optional site-specific auth header.
	 *
	 * @return array
	 */
	private static function build_api_headers() {
		$headers = array(
			'Content-Type' => 'application/json',
		);

		$custom = apply_filters( 'myobserver_network_management_api_headers', array() );
		if ( is_array( $custom ) ) {
			foreach ( $custom as $name => $value ) {
				$clean_name = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $name );
				if ( is_string( $clean_name ) && '' !== $clean_name && '' !== (string) $value ) {
					$headers[ $clean_name ] = (string) $value;
				}
			}
		}

		return $headers;
	}
}
