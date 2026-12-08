<?php
/**
 * LLM-based row analyzer (BYOK).
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Agent {
	/**
	 * Read a shared app option with legacy fallback.
	 *
	 * @param string $shared_key Shared option key.
	 * @param string $legacy_key Legacy option key.
	 * @param string $default Default value.
	 * @return string
	 */
	private static function shared_option( $shared_key, $local_key = '', $default = '' ) {
		$shared = trim( (string) get_option( (string) $shared_key, '' ) );
		if ( '' !== $shared ) {
			return $shared;
		}
		if ( '' !== $local_key ) {
			$local = trim( (string) MyObserver_Network_Identifiers::get_option( (string) $local_key, '' ) );
			if ( '' !== $local ) {
				return $local;
			}
		}

		return (string) $default;
	}

	/**
	 * Whether shared Woo-RAG keys exist on this site.
	 *
	 * @return bool
	 */
	public static function has_shared_app_llm_keys() {
		$openai = self::shared_option( 'rag_bot_openai_api_key', 'openai_api_key', '' );
		$claude = self::shared_option( 'rag_bot_claude_api_key', 'claude_api_key', '' );
		return '' !== $openai || '' !== $claude;
	}

	/**
	 * Whether this plugin should use separate local LLM keys.
	 *
	 * @return bool
	 */
	public static function use_separate_llm_keys() {
		return false;
	}

	/**
	 * Resolve chat provider from local/shared settings.
	 *
	 * @return string
	 */
	public static function chat_provider() {
		$shared = sanitize_key( self::shared_option( 'rag_bot_chat_provider', 'chat_provider', 'openai' ) );
		return in_array( $shared, array( 'openai', 'claude' ), true ) ? $shared : 'openai';
	}

	/**
	 * Resolve embeddings provider from local/shared settings.
	 *
	 * @return string
	 */
	public static function embeddings_provider() {
		$shared = sanitize_key( self::shared_option( 'rag_bot_embeddings_provider', 'embeddings_provider', 'openai' ) );
		return in_array( $shared, array( 'openai', 'claude' ), true ) ? $shared : 'openai';
	}

	/**
	 * Resolve provider key from local/shared settings.
	 *
	 * @param string $provider Provider key.
	 * @return string
	 */
	public static function provider_api_key( $provider ) {
		$provider = sanitize_key( (string) $provider );
		if ( ! in_array( $provider, array( 'openai', 'claude' ), true ) ) {
			$provider = 'openai';
		}

		if ( 'claude' === $provider ) {
			return self::shared_option( 'rag_bot_claude_api_key', 'claude_api_key', '' );
		}
		return self::shared_option( 'rag_bot_openai_api_key', 'openai_api_key', '' );
	}

	/**
	 * Resolve Claude embeddings URL from local/shared settings.
	 *
	 * @return string
	 */
	public static function claude_embeddings_url() {
		return self::shared_option(
			'rag_bot_claude_embeddings_url',
			'claude_embeddings_url',
			'https://api.anthropic.com/v1/embeddings'
		);
	}

	/**
	 * Resolve chat model from shared app settings with legacy fallback.
	 *
	 * @param string $provider Provider key.
	 * @return string
	 */
	public static function chat_model( $provider ) {
		$provider = sanitize_key( (string) $provider );
		if ( 'claude' === $provider ) {
			return sanitize_text_field(
				self::shared_option( 'rag_bot_claude_chat_model', 'claude_chat_model', 'claude-3-5-sonnet-latest' )
			);
		}

		return sanitize_text_field(
			self::shared_option( 'rag_bot_openai_chat_model', 'llm_chat_model', 'gpt-4o-mini' )
		);
	}

	/**
	 * Resolve embedding model from shared app settings with legacy fallback.
	 *
	 * @param string $provider Provider key.
	 * @return string
	 */
	public static function embedding_model( $provider ) {
		$provider = sanitize_key( (string) $provider );
		if ( 'claude' === $provider ) {
			return sanitize_text_field(
				self::shared_option( 'rag_bot_claude_embedding_model', 'claude_embedding_model', 'claude-3-5-haiku-latest' )
			);
		}

		return sanitize_text_field(
			self::shared_option( 'rag_bot_openai_embedding_model', 'openai_embedding_model', 'text-embedding-3-small' )
		);
	}

	/**
	 * Default LLM settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'provider' => 'openai',
			'base_url' => 'https://api.openai.com/v1',
			'model'    => 'gpt-4o-mini',
			'timeout'  => 20,
		);
	}

	/**
	 * Resolve merged LLM settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored       = MyObserver_Network_Identifiers::get_option( 'agent_settings', array() );
		$settings     = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		$ui_provider  = self::chat_provider();
		$provider = in_array( $ui_provider, array( 'openai', 'claude' ), true )
			? $ui_provider
			: sanitize_text_field( (string) ( $settings['provider'] ?? 'openai' ) );
		$ui_model = self::chat_model( $provider );
		$model    = '' !== $ui_model ? $ui_model : sanitize_text_field( (string) ( $settings['model'] ?? 'gpt-4o-mini' ) );

		$base_url = '';
		if ( 'claude' === $provider ) {
			$base_url = 'https://api.anthropic.com/v1';
		} else {
			$base_url = 'https://api.openai.com/v1';
		}

		return array(
			'provider' => $provider,
			'base_url' => $base_url,
			'model'    => $model,
			'timeout'  => max( 5, min( 60, intval( $settings['timeout'] ?? 20 ) ) ),
		);
	}

	/**
	 * Get BYOK LLM API key.
	 *
	 * Priority:
	 * 1) MYOBSERVER_NETWORK_LLM_API_KEY constant
	 * 2) MYOBSERVER_NETWORK_LLM_API_KEY env var
	 * 3) myobserver_network_llm_api_key filter
	 *
	 * @return string
	 */
	public static function api_key( $provider = '' ) {
		if ( defined( 'MYOBSERVER_NETWORK_LLM_API_KEY' ) ) {
			return trim( (string) constant( 'MYOBSERVER_NETWORK_LLM_API_KEY' ) );
		}

		$env_key = getenv( 'MYOBSERVER_NETWORK_LLM_API_KEY' );
		if ( is_string( $env_key ) && '' !== trim( $env_key ) ) {
			return trim( $env_key );
		}

		$provider = sanitize_key( (string) $provider );
		if ( '' === $provider ) {
			$provider = self::chat_provider();
		}

		$option_key = self::provider_api_key( $provider );
		if ( '' !== $option_key ) {
			return $option_key;
		}

		return trim( (string) apply_filters( 'myobserver_network_llm_api_key', '' ) );
	}

	/**
	 * Whether LLM analyzer is configured and ready.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = self::settings();
		return '' !== self::api_key( (string) ( $settings['provider'] ?? '' ) ) && '' !== (string) $settings['base_url'];
	}

	/**
	 * Analyze one log row with LLM and return normalized result.
	 *
	 * @param array $row Log row.
	 * @return array
	 */
	public static function analyze_log( $row ) {
		if ( ! self::is_enabled() ) {
			return array(
				'ok' => false,
			);
		}

		$settings = self::settings();
		$prompt   = self::build_prompt( $row );
		$response = wp_remote_post(
			(string) $settings['base_url'] . ( 'claude' === (string) $settings['provider'] ? '/messages' : '/chat/completions' ),
			self::request_args( $settings, $prompt )
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok' => false,
			);
		}

		$status = intval( wp_remote_retrieve_response_code( $response ) );
		if ( $status < 200 || $status > 299 ) {
			return array(
				'ok' => false,
			);
		}

		$raw     = (string) wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );
		$content = self::extract_response_text( $decoded, (string) $settings['provider'] );

		$parsed = json_decode( $content, true );
		if ( ! is_array( $parsed ) ) {
			$parsed = array();
		}

		$summary  = sanitize_text_field( (string) ( $parsed['summary'] ?? '' ) );
		$severity = sanitize_key( (string) ( $parsed['severity'] ?? 'info' ) );
		$reason   = sanitize_text_field( (string) ( $parsed['reason'] ?? '' ) );
		if ( '' === $summary ) {
			$summary = 'Analyzed by AI agent.';
		}
		if ( '' === $severity ) {
			$severity = 'info';
		}

		return array(
			'ok'       => true,
			'agent'    => 'myobserver-llm-agent',
			'model'    => (string) $settings['model'],
			'summary'  => $summary,
			'severity' => $severity,
			'reason'   => $reason,
		);
	}

	/**
	 * Analyze one runtime error signature with LLM and return normalized result.
	 *
	 * @param array $error Runtime error (message/file/line/level/request_uri).
	 * @return array
	 */
	public static function analyze_runtime_error( $error ) {
		if ( ! self::is_enabled() ) {
			return array(
				'ok' => false,
			);
		}

		$error = is_array( $error ) ? $error : array();

		$payload = array(
			'message'     => (string) ( $error['message'] ?? '' ),
			'file'        => (string) ( $error['file'] ?? '' ),
			'line'        => (int) ( $error['line'] ?? 0 ),
			'level'       => (string) ( $error['level'] ?? '' ),
			'request_uri' => (string) ( $error['request_uri'] ?? '' ),
			'code_frame'  => (string) ( $error['code_frame'] ?? '' ),
		);

		$settings = self::settings();
		$prompt = 'Analyze this WordPress/PHP runtime error signature. ' .
			'Return JSON keys summary,severity,reason. Error: ' . wp_json_encode( $payload );

		$response = wp_remote_post(
			(string) $settings['base_url'] . ( 'claude' === (string) $settings['provider'] ? '/messages' : '/chat/completions' ),
			self::request_args(
				$settings,
				$prompt,
				'You are a WordPress runtime error triage agent. Return only JSON with keys: summary, severity, reason.'
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok' => false,
			);
		}

		$status = intval( wp_remote_retrieve_response_code( $response ) );
		if ( $status < 200 || $status > 299 ) {
			return array(
				'ok' => false,
			);
		}

		$raw     = (string) wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );
		$content = self::extract_response_text( $decoded, (string) $settings['provider'] );

		$parsed = json_decode( $content, true );
		if ( ! is_array( $parsed ) ) {
			$parsed = array();
		}

		$summary  = sanitize_text_field( (string) ( $parsed['summary'] ?? '' ) );
		$severity = sanitize_key( (string) ( $parsed['severity'] ?? 'info' ) );
		$reason   = sanitize_text_field( (string) ( $parsed['reason'] ?? '' ) );
		if ( '' === $summary ) {
			$summary = 'Analyzed by AI agent.';
		}
		if ( '' === $severity ) {
			$severity = 'info';
		}

		return array(
			'ok'       => true,
			'agent'    => 'myobserver-llm-agent',
			'model'    => (string) $settings['model'],
			'summary'  => $summary,
			'severity' => $severity,
			'reason'   => $reason,
		);
	}

	/**
	 * Build a compact analysis prompt from one log row.
	 *
	 * @param array $row Log row.
	 * @return string
	 */
	private static function build_prompt( $row ) {
		$trace_id = sanitize_text_field( (string) ( $row['trace_id'] ?? '' ) );
		$runtime_errors = array();
		if ( '' !== $trace_id && class_exists( 'MyObserver_Network_Runtime_Bridge' ) ) {
			$runtime_errors = MyObserver_Network_Runtime_Bridge::errors_for_trace( $trace_id, 2 );
		}

		$payload = array(
			'time'        => (string) ( $row['time'] ?? '' ),
			'direction'   => (string) ( $row['direction'] ?? '' ),
			'method'      => (string) ( $row['method'] ?? '' ),
			'status_code' => (string) ( $row['status_code'] ?? '' ),
			'endpoint'    => (string) ( $row['endpoint_path'] ?? '' ),
			'ip_address'  => (string) ( $row['ip_address'] ?? '' ),
			'duration_ms' => (float) ( $row['duration_ms'] ?? 0 ),
			'error'       => (string) ( $row['error_message'] ?? '' ),
			'trace_id'    => $trace_id,
			'runtime_errors' => $runtime_errors,
		);

		return 'Analyze this network log row for anomalies and risk. ' .
			'Return JSON keys summary,severity,reason. Row: ' . wp_json_encode( $payload );
	}

	/**
	 * Build provider-specific request args.
	 *
	 * @param array  $settings Resolved settings.
	 * @param string $prompt   User prompt.
	 * @return array
	 */
	private static function request_args( $settings, $prompt, $system = '' ) {
		$provider = (string) ( $settings['provider'] ?? 'openai' );
		$model    = (string) ( $settings['model'] ?? 'gpt-4o-mini' );
		$timeout  = intval( $settings['timeout'] ?? 20 );
		$key      = self::api_key( $provider );
		$system   = (string) $system;
		if ( '' === $system ) {
			$system = 'You are a network telemetry analysis agent. Return only JSON with keys: summary, severity, reason.';
		}

		if ( 'claude' === $provider ) {
			return array(
				'timeout' => $timeout,
				'headers' => array(
					'Content-Type'      => 'application/json',
					'x-api-key'         => $key,
					'anthropic-version' => '2023-06-01',
				),
				'body'    => wp_json_encode(
					array(
						'model'       => $model,
						'max_tokens'  => 400,
						'temperature' => 0,
						'system'      => $system,
						'messages'    => array(
							array(
								'role'    => 'user',
								'content' => $prompt,
							),
						),
					)
				),
			);
		}

		return array(
			'timeout' => $timeout,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $key,
			),
			'body'    => wp_json_encode(
				array(
					'model'       => $model,
					'temperature' => 0,
					'messages'    => array(
						array(
							'role'    => 'system',
							'content' => $system,
						),
						array(
							'role'    => 'user',
							'content' => $prompt,
						),
					),
					'response_format' => array(
						'type' => 'json_object',
					),
				)
			),
		);
	}

	/**
	 * Extract text content from provider response.
	 *
	 * @param mixed  $decoded  Decoded response body.
	 * @param string $provider Provider key.
	 * @return string
	 */
	private static function extract_response_text( $decoded, $provider ) {
		if ( ! is_array( $decoded ) ) {
			return '';
		}

		if ( 'claude' === $provider ) {
			if ( isset( $decoded['content'][0]['text'] ) ) {
				return (string) $decoded['content'][0]['text'];
			}
			return '';
		}

		if ( isset( $decoded['choices'][0]['message']['content'] ) ) {
			return (string) $decoded['choices'][0]['message']['content'];
		}

		return '';
	}
}
