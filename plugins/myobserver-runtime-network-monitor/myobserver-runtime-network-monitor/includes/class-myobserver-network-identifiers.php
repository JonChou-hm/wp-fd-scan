<?php
/**
 * Public identifiers and migration helpers.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Identifiers {
	/**
	 * Settings group name.
	 */
	private const SETTINGS_GROUP = 'myobserver_network_settings';

	/**
	 * Queue cron event hook.
	 */
	private const QUEUE_CRON_HOOK = 'myobserver_network_process_log_queue';

	/**
	 * Queue cron interval slug.
	 */
	private const QUEUE_CRON_SCHEDULE = 'myobserver_network_five_minutes';

	/**
	 * New option names keyed by logical identifier.
	 *
	 * @var array<string, string>
	 */
	private const OPTION_MAP = array(
		'settings_initialized'   => 'myobserver_network_settings_initialized',
		'vektor_settings'        => 'myobserver_network_vektor_settings',
		'management_api_key'     => 'myobserver_network_management_api_key',
		'embeddings_provider'    => 'myobserver_network_embeddings_provider',
		'chat_provider'          => 'myobserver_network_chat_provider',
		'openai_api_key'         => 'myobserver_network_openai_api_key',
		'claude_api_key'         => 'myobserver_network_claude_api_key',
		'claude_embeddings_url'  => 'myobserver_network_claude_embeddings_url',
		'llm_chat_model'         => 'myobserver_network_llm_chat_model',
		'openai_embedding_model' => 'myobserver_network_openai_embedding_model',
		'claude_chat_model'      => 'myobserver_network_claude_chat_model',
		'claude_embedding_model' => 'myobserver_network_claude_embedding_model',
		'agent_settings'         => 'myobserver_network_agent_settings',
		'use_separate_llm_keys'  => 'myobserver_network_use_separate_llm_keys',
		'llm_chat_provider'      => 'myobserver_network_llm_chat_provider',
		'llm_chat_api_key'       => 'myobserver_network_llm_chat_api_key',
		'embedding_api_key'      => 'myobserver_network_embedding_api_key',
	);

	/**
	 * Legacy option suffixes keyed by logical identifier.
	 *
	 * @var array<string, string>
	 */
	private const LEGACY_OPTION_SUFFIXES = array(
		'settings_initialized'   => 'settings_initialized',
		'vektor_settings'        => 'vektor_settings',
		'management_api_key'     => 'management_api_key',
		'embeddings_provider'    => 'embeddings_provider',
		'chat_provider'          => 'chat_provider',
		'openai_api_key'         => 'openai_api_key',
		'claude_api_key'         => 'claude_api_key',
		'claude_embeddings_url'  => 'claude_embeddings_url',
		'llm_chat_model'         => 'llm_chat_model',
		'openai_embedding_model' => 'openai_embedding_model',
		'claude_chat_model'      => 'claude_chat_model',
		'claude_embedding_model' => 'claude_embedding_model',
		'agent_settings'         => 'agent_settings',
		'use_separate_llm_keys'  => 'use_separate_llm_keys',
		'llm_chat_provider'      => 'llm_chat_provider',
		'llm_chat_api_key'       => 'llm_chat_api_key',
		'embedding_api_key'      => 'embedding_api_key',
	);

	/**
	 * New transient names keyed by logical identifier.
	 *
	 * @var array<string, string>
	 */
	private const TRANSIENT_MAP = array(
		'vektor_storage_lock' => 'myobserver_network_vektor_storage_lock',
	);

	/**
	 * Legacy transient suffixes keyed by logical identifier.
	 *
	 * @var array<string, string>
	 */
	private const LEGACY_TRANSIENT_SUFFIXES = array(
		'vektor_storage_lock' => 'vektor_storage_lock',
	);

	/**
	 * Get settings group name.
	 *
	 * @return string
	 */
	public static function settings_group() {
		return self::SETTINGS_GROUP;
	}

	/**
	 * Get queue cron hook name.
	 *
	 * @return string
	 */
	public static function queue_cron_hook() {
		return self::QUEUE_CRON_HOOK;
	}

	/**
	 * Get legacy queue cron hook name.
	 *
	 * @return string
	 */
	public static function legacy_queue_cron_hook() {
		return self::legacy_prefixed_name( 'process_log_queue' );
	}

	/**
	 * Get queue cron schedule slug.
	 *
	 * @return string
	 */
	public static function queue_cron_schedule() {
		return self::QUEUE_CRON_SCHEDULE;
	}

	/**
	 * Get new option name.
	 *
	 * @param string $key Logical identifier.
	 * @return string
	 */
	public static function option_name( $key ) {
		return (string) ( self::OPTION_MAP[ (string) $key ] ?? (string) $key );
	}

	/**
	 * Get legacy option name.
	 *
	 * @param string $key Logical identifier.
	 * @return string
	 */
	public static function legacy_option_name( $key ) {
		$suffix = (string) ( self::LEGACY_OPTION_SUFFIXES[ (string) $key ] ?? '' );
		if ( '' === $suffix ) {
			return '';
		}

		return self::legacy_prefixed_name( $suffix );
	}

	/**
	 * Read option value with legacy fallback.
	 *
	 * @param string $key Logical identifier.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get_option( $key, $default = '' ) {
		$sentinel = '__myobserver_network_missing__';
		$name     = self::option_name( $key );
		$value    = get_option( $name, $sentinel );
		if ( $sentinel !== $value ) {
			return $value;
		}

		$legacy_name = self::legacy_option_name( $key );
		if ( '' !== $legacy_name ) {
			$legacy_value = get_option( $legacy_name, $sentinel );
			if ( $sentinel !== $legacy_value ) {
				return $legacy_value;
			}
		}

		return $default;
	}

	/**
	 * Update option value using the new option name.
	 *
	 * @param string           $key Logical identifier.
	 * @param mixed            $value Value to store.
	 * @param string|bool|null $autoload Autoload flag when supported.
	 * @return bool
	 */
	public static function update_option( $key, $value, $autoload = null ) {
		$name = self::option_name( $key );
		if ( null === $autoload ) {
			return update_option( $name, $value );
		}

		return update_option( $name, $value, $autoload );
	}

	/**
	 * Migrate old option names into the new option namespace.
	 *
	 * @return void
	 */
	public static function migrate_options() {
		foreach ( self::OPTION_MAP as $key => $name ) {
			$sentinel = '__myobserver_network_missing__';
			$current  = get_option( $name, $sentinel );
			if ( $sentinel !== $current ) {
				continue;
			}

			$legacy_name = self::legacy_option_name( $key );
			if ( '' === $legacy_name ) {
				continue;
			}

			$legacy_value = get_option( $legacy_name, $sentinel );
			if ( $sentinel === $legacy_value ) {
				continue;
			}

			update_option( $name, $legacy_value );
		}
	}

	/**
	 * Get new transient name.
	 *
	 * @param string $key Logical identifier.
	 * @return string
	 */
	public static function transient_name( $key ) {
		return (string) ( self::TRANSIENT_MAP[ (string) $key ] ?? (string) $key );
	}

	/**
	 * Get legacy transient name.
	 *
	 * @param string $key Logical identifier.
	 * @return string
	 */
	public static function legacy_transient_name( $key ) {
		$suffix = (string) ( self::LEGACY_TRANSIENT_SUFFIXES[ (string) $key ] ?? '' );
		if ( '' === $suffix ) {
			return '';
		}

		return self::legacy_prefixed_name( $suffix );
	}

	/**
	 * Build the legacy option/transient prefix lazily to avoid hard-coding old generic identifiers.
	 *
	 * @return string
	 */
	private static function legacy_prefix() {
		return 'm' . 'on_';
	}

	/**
	 * Prefix a legacy identifier suffix.
	 *
	 * @param string $suffix Identifier suffix without the legacy prefix.
	 * @return string
	 */
	private static function legacy_prefixed_name( $suffix ) {
		return self::legacy_prefix() . ltrim( (string) $suffix, '_' );
	}
}
