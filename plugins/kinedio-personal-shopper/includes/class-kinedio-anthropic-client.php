<?php
/**
 * HTTP client for the Anthropic Messages API (tool_use / tool_result loop on the caller side).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Anthropic_Client
 */
class Kinedio_Anthropic_Client {

	/**
	 * Messages endpoint.
	 */
	const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * Build the `system` array with prompt-caching breakpoints on the stable blocks.
	 *
	 * Rules + taxonomy snapshot: `cache_control` ephemeral (reused across iterations of the same turn).
	 * Per-request locale: final block without cache (otherwise it would invalidate often).
	 *
	 * Note: cache write/read is effective only when the cacheable prefix reaches the model minimum
	 * threshold (e.g. Claude Sonnet/Haiku ~1024 tokens; Opus often 2048). Check the up-to-date
	 * documentation. In turn logs you can see cumulative `usage` (summed across iterations).
	 *
	 * @param string $rules           Rules text (system prompt file).
	 * @param string $taxonomy        Taxonomy snapshot block (can be large).
	 * @param string $session_context E.g. USER_LOCALE / STORE (per-request).
	 * @return array List of blocks {type,text[,cache_control]}.
	 */
	public static function build_system_blocks( $rules, $taxonomy, $session_context ) {
		$enable = (bool) apply_filters( 'kinedio_enable_prompt_caching', true );

		$rules    = trim( (string) $rules );
		$taxonomy = trim( (string) $taxonomy );
		$session  = trim( (string) $session_context );

		$blocks = array();

		if ( '' !== $rules ) {
			$b = array(
				'type' => 'text',
				'text' => $rules,
			);
			if ( $enable ) {
				$b['cache_control'] = array( 'type' => 'ephemeral' );
			}
			$blocks[] = $b;
		}

		if ( '' !== $taxonomy ) {
			$b = array(
				'type' => 'text',
				'text' => $taxonomy,
			);
			if ( $enable ) {
				$b['cache_control'] = array( 'type' => 'ephemeral' );
			}
			$blocks[] = $b;
		}

		if ( '' !== $session ) {
			$blocks[] = array(
				'type' => 'text',
				'text' => $session,
			);
		}

		if ( empty( $blocks ) ) {
			$blocks[] = array(
				'type' => 'text',
				'text' => '',
			);
		}

		/**
		 * Final system blocks (before sending to Anthropic).
		 *
		 * Heads up for extenders: do not add `cache_control` to unstable blocks before the rules,
		 * and do not place cart or volatile data inside cache-marked blocks — both reduce the hit rate.
		 *
		 * @param array  $blocks   Built blocks.
		 * @param string $rules    Trimmed rules.
		 * @param string $taxonomy Trimmed taxonomy.
		 * @param string $session  Trimmed session context.
		 */
		$filtered = apply_filters( 'kinedio_anthropic_system_blocks', $blocks, $rules, $taxonomy, $session );
		if ( is_array( $filtered ) && ! empty( $filtered ) ) {
			return $filtered;
		}

		return $blocks;
	}

	/**
	 * Apply a moving prompt-cache breakpoint on the last stable message (API payload copy only).
	 *
	 * Marks the last consolidated tool_result (in-loop iterations) or the message before a new
	 * user question (multi-turn history) so the next API call can cache-read the prefix.
	 * Skipped when the estimated cacheable prefix is below the model minimum token threshold.
	 *
	 * @param array  $messages Conversation messages (not mutated).
	 * @param array  $system   System blocks (for prefix token estimate).
	 * @param array  $tools    Tool definitions (for prefix token estimate).
	 * @param string $model    Claude model id.
	 * @return array Messages copy, optionally with one ephemeral cache_control breakpoint.
	 */
	public static function prepare_messages_for_api( array $messages, array $system, array $tools, $model ) {
		$enable = (bool) apply_filters( 'kinedio_enable_prompt_caching', true );
		if ( ! $enable ) {
			return $messages;
		}
		$messages_enable = (bool) apply_filters( 'kinedio_enable_messages_prompt_caching', true );
		if ( ! $messages_enable || empty( $messages ) ) {
			return $messages;
		}

		$copy = self::copy_messages( $messages );
		self::strip_messages_cache_control( $copy );

		$breakpoint_idx = self::find_messages_cache_breakpoint_index( $copy );
		if ( null === $breakpoint_idx ) {
			return $copy;
		}

		$min_tokens = self::get_prompt_cache_min_tokens( (string) $model );
		$estimated  = self::estimate_cacheable_prefix_tokens( $system, $tools, $copy, $breakpoint_idx + 1 );
		if ( $estimated < $min_tokens ) {
			return $copy;
		}

		self::set_message_cache_breakpoint( $copy, $breakpoint_idx );

		/**
		 * Messages after optional incremental cache breakpoint (API payload only).
		 *
		 * @param array  $copy            Prepared messages.
		 * @param int    $breakpoint_idx  Index of the message marked with cache_control.
		 * @param int    $estimated_tokens Estimated prefix tokens through the breakpoint.
		 * @param string $model           Model id.
		 */
		return apply_filters( 'kinedio_prepared_messages_for_api', $copy, $breakpoint_idx, $estimated, (string) $model );
	}

	/**
	 * Minimum cacheable prefix length (tokens) for a Claude model id.
	 *
	 * @param string $model Model id.
	 * @return int
	 */
	public static function get_prompt_cache_min_tokens( $model ) {
		$model = (string) $model;
		$min   = 1024;
		if ( preg_match( '/opus/i', $model ) ) {
			$min = 2048;
		}
		/**
		 * Minimum tokens required before an ephemeral cache breakpoint is applied.
		 *
		 * @param int    $min   Default minimum for the model family.
		 * @param string $model Full model id.
		 */
		return (int) apply_filters( 'kinedio_prompt_cache_min_tokens', $min, $model );
	}

	/**
	 * Deep-copy messages for API preparation without mutating loop state.
	 *
	 * @param array $messages Messages.
	 * @return array
	 */
	private static function copy_messages( array $messages ) {
		$json = wp_json_encode( $messages );
		if ( false === $json ) {
			return $messages;
		}
		$copy = json_decode( $json, true );
		return is_array( $copy ) ? $copy : $messages;
	}

	/**
	 * Remove any cache_control keys from message content blocks.
	 *
	 * @param array $messages Messages (by reference).
	 * @return void
	 */
	private static function strip_messages_cache_control( array &$messages ) {
		foreach ( $messages as $mi => $msg ) {
			if ( ! is_array( $msg ) || empty( $msg['content'] ) || ! is_array( $msg['content'] ) ) {
				continue;
			}
			foreach ( $msg['content'] as $bi => $block ) {
				if ( is_array( $block ) && isset( $block['cache_control'] ) ) {
					unset( $messages[ $mi ]['content'][ $bi ]['cache_control'] );
				}
			}
		}
	}

	/**
	 * Index of the last stable message eligible for an incremental cache breakpoint.
	 *
	 * @param array $messages Messages.
	 * @return int|null Message index or null when none applies.
	 */
	private static function find_messages_cache_breakpoint_index( array $messages ) {
		$n = count( $messages );
		if ( $n < 1 ) {
			return null;
		}

		$last = $messages[ $n - 1 ];
		if ( is_array( $last ) && 'user' === ( $last['role'] ?? '' ) && is_array( $last['content'] ?? null ) ) {
			foreach ( $last['content'] as $block ) {
				if ( is_array( $block ) && 'tool_result' === ( $block['type'] ?? '' ) ) {
					return $n - 1;
				}
			}
		}

		// Multi-turn: cache prior history before the new user question in this HTTP request.
		if ( $n >= 2 && is_array( $last ) && 'user' === ( $last['role'] ?? '' ) && is_string( $last['content'] ?? null ) ) {
			return $n - 2;
		}

		return null;
	}

	/**
	 * Set ephemeral cache_control on the last content block of a message.
	 *
	 * @param array $messages Messages (by reference).
	 * @param int   $index    Message index.
	 * @return void
	 */
	private static function set_message_cache_breakpoint( array &$messages, $index ) {
		$index = (int) $index;
		if ( $index < 0 || ! isset( $messages[ $index ] ) || ! is_array( $messages[ $index ] ) ) {
			return;
		}

		if ( is_string( $messages[ $index ]['content'] ?? null ) ) {
			$messages[ $index ]['content'] = array(
				array(
					'type'          => 'text',
					'text'          => (string) $messages[ $index ]['content'],
					'cache_control' => array( 'type' => 'ephemeral' ),
				),
			);
			return;
		}

		if ( ! is_array( $messages[ $index ]['content'] ?? null ) || empty( $messages[ $index ]['content'] ) ) {
			return;
		}

		$last = count( $messages[ $index ]['content'] ) - 1;
		if ( $last >= 0 && is_array( $messages[ $index ]['content'][ $last ] ) ) {
			$messages[ $index ]['content'][ $last ]['cache_control'] = array( 'type' => 'ephemeral' );
		}
	}

	/**
	 * Rough token estimate for the cacheable prefix (system + tools + messages through breakpoint).
	 *
	 * Uses ~4 characters per token; sufficient for minimum-threshold guardrails only.
	 *
	 * @param array $system          System blocks.
	 * @param array $tools           Tool definitions.
	 * @param array $messages        Messages.
	 * @param int   $message_through Include messages[0..message_through-1].
	 * @return int Estimated tokens.
	 */
	private static function estimate_cacheable_prefix_tokens( array $system, array $tools, array $messages, $message_through ) {
		$chars = 0;

		foreach ( $system as $block ) {
			if ( is_array( $block ) && isset( $block['text'] ) && is_string( $block['text'] ) ) {
				$chars += strlen( $block['text'] );
			} elseif ( is_string( $block ) ) {
				$chars += strlen( $block );
			}
		}

		if ( ! empty( $tools ) ) {
			$tools_json = wp_json_encode( $tools );
			if ( is_string( $tools_json ) ) {
				$chars += strlen( $tools_json );
			}
		}

		$through = max( 0, min( (int) $message_through, count( $messages ) ) );
		for ( $i = 0; $i < $through; $i++ ) {
			$chars += self::estimate_message_chars( $messages[ $i ] );
		}

		$tokens = (int) ceil( $chars / 4 );

		/**
		 * Adjust the estimated cacheable prefix token count (minimum-threshold guard).
		 *
		 * @param int   $tokens          Estimated tokens.
		 * @param array $system          System blocks.
		 * @param array $tools           Tools.
		 * @param array $messages        Messages.
		 * @param int   $message_through Messages included in the estimate.
		 */
		return (int) apply_filters( 'kinedio_estimated_cacheable_prefix_tokens', $tokens, $system, $tools, $messages, $through );
	}

	/**
	 * Character length estimate for one message (for token guard).
	 *
	 * @param mixed $message Message row.
	 * @return int
	 */
	private static function estimate_message_chars( $message ) {
		if ( ! is_array( $message ) || ! isset( $message['content'] ) ) {
			return 0;
		}
		$content = $message['content'];
		if ( is_string( $content ) ) {
			return strlen( $content );
		}
		if ( ! is_array( $content ) ) {
			return 0;
		}
		$json = wp_json_encode( $content );
		return is_string( $json ) ? strlen( $json ) : 0;
	}

	/**
	 * Send a request and return the decoded body or WP_Error.
	 *
	 * @param array $payload JSON payload (model, max_tokens, system, messages, tools, tool_choice).
	 * @return array|\WP_Error
	 */
	public function messages( array $payload ) {
		$key = Kinedio_Secrets::get_anthropic_api_key();
		if ( '' === trim( $key ) ) {
			return new WP_Error( 'kinedio_no_key', __( 'Anthropic API key is not configured.', 'kinedio-personal-shopper' ) );
		}

		$headers = array(
			'Content-Type'      => 'application/json',
			'x-api-key'         => $key,
			'anthropic-version' => '2023-06-01',
		);

		/**
		 * Extra headers (e.g. Anthropic beta). Filter: array name => value.
		 *
		 * @param array $headers Headers after defaults.
		 */
		$headers = apply_filters( 'kinedio_anthropic_headers', $headers );

		if ( ! empty( $payload['messages'] ) && is_array( $payload['messages'] ) ) {
			$system_for_cache = isset( $payload['system'] ) ? $payload['system'] : array();
			if ( is_string( $system_for_cache ) ) {
				$system_for_cache = array(
					array(
						'type' => 'text',
						'text' => $system_for_cache,
					),
				);
			}
			$tools_for_cache     = isset( $payload['tools'] ) && is_array( $payload['tools'] ) ? $payload['tools'] : array();
			$model_for_cache     = isset( $payload['model'] ) ? (string) $payload['model'] : '';
			$payload['messages'] = self::prepare_messages_for_api(
				$payload['messages'],
				is_array( $system_for_cache ) ? $system_for_cache : array(),
				$tools_for_cache,
				$model_for_cache
			);
			self::normalize_tool_use_inputs_for_json( $payload['messages'] );
		}

		if ( self::should_log_anthropic_messages_debug() && self::should_log_anthropic_messages_before_post() ) {
			self::log_anthropic_request_snapshot( $payload, 'before_post' );
		}

		$body = wp_json_encode( $payload );
		if ( false === $body ) {
			if ( self::should_log_anthropic_messages_debug() ) {
				self::log_anthropic_request_snapshot( $payload, 'json_encode_failed' );
			}
			return new WP_Error(
				'kinedio_json_encode',
				__( 'Unable to encode the JSON request.', 'kinedio-personal-shopper' ),
				array( 'json_error' => function_exists( 'json_last_error_msg' ) ? json_last_error_msg() : '' )
			);
		}

		if ( Kinedio_Turn_Time_Budget::is_exhausted_for_http() ) {
			return Kinedio_Turn_Time_Budget::exhausted_error();
		}

		$timeout = Kinedio_Turn_Time_Budget::resolve_http_timeout( $payload );
		$args    = array(
			'headers' => $headers,
			'timeout' => $timeout,
			'body'    => $body,
		);

		$response = $this->post_with_timeout_retry( $args );
		if ( is_wp_error( $response ) ) {
			return Kinedio_Turn_Time_Budget::wrap_http_timeout_error( $response );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( 200 !== $code ) {
			$api_msg  = __( 'Anthropic API error.', 'kinedio-personal-shopper' );
			$err_type = null;
			if ( is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ) {
				if ( ! empty( $data['error']['message'] ) ) {
					$api_msg = (string) $data['error']['message'];
				}
				if ( ! empty( $data['error']['type'] ) ) {
					$err_type = (string) $data['error']['type'];
				}
			} elseif ( is_string( $raw ) && '' !== trim( $raw ) ) {
				$api_msg = self::truncate_text( $raw, 500 );
			}

			$preview = is_string( $raw ) ? self::truncate_text( $raw, 2000 ) : '';

			if ( self::should_log_anthropic_messages_debug() && self::should_log_anthropic_messages_on_api_error() ) {
				self::log_anthropic_request_snapshot( $payload, 'api_error', (int) $code, $api_msg );
			}

			$error = new WP_Error(
				'kinedio_api',
				$api_msg,
				array(
					'status'       => $code,
					'body_preview' => $preview,
					'error_type'   => $err_type,
				)
			);
			if ( class_exists( 'Kinedio_Availability' ) ) {
				Kinedio_Availability::maybe_mark_credit_blocked_from_error( $error );
			}
			return $error;
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'kinedio_invalid',
				__( 'Invalid API response.', 'kinedio-personal-shopper' ),
				array( 'body_preview' => is_string( $raw ) ? self::truncate_text( $raw, 500 ) : '' )
			);
		}
		return $data;
	}

	/**
	 * Execute the POST with a single retry on network timeout (cURL 28 / operation timed out).
	 *
	 * @param array $args wp_remote_post arguments.
	 * @return array|\WP_Error
	 */
	private function post_with_timeout_retry( array $args ) {
		$response = wp_remote_post( self::ENDPOINT, $args );
		if ( ! is_wp_error( $response ) || ! Kinedio_Turn_Time_Budget::is_timeout_error( $response ) ) {
			return $response;
		}

		$retry_timeout = Kinedio_Turn_Time_Budget::resolve_retry_http_timeout( (float) $args['timeout'] );
		if ( null === $retry_timeout ) {
			return $response;
		}

		$retry_args            = $args;
		$retry_args['timeout'] = $retry_timeout;
		usleep( 250000 ); // Short backoff before retry.

		return wp_remote_post( self::ENDPOINT, $retry_args );
	}

	/**
	 * Truncate diagnostic text.
	 *
	 * @param string $s   Text.
	 * @param int    $max Length.
	 * @return string
	 */
	private static function truncate_text( $s, $max ) {
		$s = (string) $s;
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $s, 'UTF-8' ) > $max ) {
			return mb_substr( $s, 0, $max, 'UTF-8' ) . '…';
		}
		if ( strlen( $s ) > $max ) {
			return substr( $s, 0, $max ) . '…';
		}
		return $s;
	}

	/**
	 * Ensures tool_use.input remains a JSON object when json_decode coerces {} to [].
	 *
	 * Json_decode(..., true) converts {} into an empty PHP array; wp_json_encode([]) produces [] and Anthropic
	 * rejects tool_use.input that is not a JSON object. Force {} when input is missing/null/empty array.
	 *
	 * @param array $messages Reference to payload.messages (mutated in place).
	 * @return void
	 */
	private static function normalize_tool_use_inputs_for_json( array &$messages ) {
		foreach ( $messages as $mi => $msg ) {
			if ( ! is_array( $msg ) || empty( $msg['content'] ) || ! is_array( $msg['content'] ) ) {
				continue;
			}
			foreach ( $msg['content'] as $bi => $block ) {
				if ( ! is_array( $block ) || empty( $block['type'] ) || 'tool_use' !== $block['type'] ) {
					continue;
				}
				if ( ! array_key_exists( 'input', $block ) ) {
					$messages[ $mi ]['content'][ $bi ]['input'] = new stdClass();
					continue;
				}
				$input = $block['input'];
				if ( null === $input ) {
					$messages[ $mi ]['content'][ $bi ]['input'] = new stdClass();
					continue;
				}
				if ( is_array( $input ) && array() === $input ) {
					$messages[ $mi ]['content'][ $bi ]['input'] = new stdClass();
				}
			}
		}
	}

	/**
	 * Enable diagnostic logging to wp-content/debug.log (requires WP_DEBUG + WP_DEBUG_LOG).
	 * Force with: add_filter( 'kinedio_debug_log_anthropic_messages', '__return_true' );
	 *
	 * @return bool
	 */
	private static function should_log_anthropic_messages_debug() {
		$default = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		return (bool) apply_filters( 'kinedio_debug_log_anthropic_messages', $default );
	}

	/**
	 * Log messages structure before each POST (can be noisy: disable via filter).
	 *
	 * @return bool
	 */
	private static function should_log_anthropic_messages_before_post() {
		return (bool) apply_filters( 'kinedio_debug_log_anthropic_messages_before_post', true );
	}

	/**
	 * After a non-200 HTTP response, log the snapshot again (same payload) + status and API message.
	 *
	 * @return bool
	 */
	private static function should_log_anthropic_messages_on_api_error() {
		return (bool) apply_filters( 'kinedio_debug_log_anthropic_messages_on_api_error', true );
	}

	/**
	 * Write a safe payload summary to debug.log (no API key, no full system prompt).
	 *
	 * @param array       $payload   Payload sent to /v1/messages.
	 * @param string      $phase     before_post|api_error|json_encode_failed.
	 * @param int|null    $http_code HTTP status code when known.
	 * @param string|null $api_msg   API error message when known.
	 * @return void
	 */
	private static function log_anthropic_request_snapshot( array $payload, $phase, $http_code = null, $api_msg = null ) {
		$model    = isset( $payload['model'] ) ? (string) $payload['model'] : '';
		$messages = isset( $payload['messages'] ) && is_array( $payload['messages'] ) ? $payload['messages'] : array();
		$snapshot = array(
			'phase'          => (string) $phase,
			'model'          => $model,
			'message_count'  => count( $messages ),
			'messages_shape' => self::summarize_messages_for_debug( $messages ),
			'tool_names'     => self::summarize_tool_names_for_debug( isset( $payload['tools'] ) ? $payload['tools'] : array() ),
			'system_blocks'  => self::summarize_system_blocks_for_debug( isset( $payload['system'] ) ? $payload['system'] : null ),
		);
		if ( null !== $http_code ) {
			$snapshot['http_status'] = (int) $http_code;
		}
		if ( null !== $api_msg && '' !== trim( (string) $api_msg ) ) {
			$snapshot['api_error_message'] = self::truncate_text( (string) $api_msg, 500 );
		}

		$json = wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			$json = '{"phase":"kinedio_snapshot_json_failed"}';
		}
		$max = (int) apply_filters( 'kinedio_debug_anthropic_log_max_bytes', 65536 );
		$max = max( 4096, min( 131072, $max ) );
		if ( strlen( $json ) > $max ) {
			$json = substr( $json, 0, $max ) . '…';
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG_LOG / explicit filter.
		error_log( '[kinedio-personal-shopper] anthropic_request_debug ' . $json );
	}

	/**
	 * List of tool names (Anthropic schema).
	 *
	 * @param array $tools Payload tools key.
	 * @return array<int,string>
	 */
	private static function summarize_tool_names_for_debug( array $tools ) {
		$names = array();
		foreach ( $tools as $t ) {
			if ( is_array( $t ) && ! empty( $t['name'] ) ) {
				$names[] = (string) $t['name'];
			}
		}
		return $names;
	}

	/**
	 * Lengths of system blocks (no full text in logs).
	 *
	 * @param mixed $system Payload `system` (string|array of blocks).
	 * @return array<string,mixed>
	 */
	private static function summarize_system_blocks_for_debug( $system ) {
		if ( is_string( $system ) ) {
			return array(
				'format' => 'string',
				'length' => strlen( $system ),
			);
		}
		if ( ! is_array( $system ) ) {
			return array( 'format' => gettype( $system ) );
		}
		$blocks = array();
		foreach ( $system as $i => $b ) {
			if ( ! is_array( $b ) ) {
				$blocks[] = array(
					'i'    => (int) $i,
					'type' => '?',
				);
				continue;
			}
			$type = isset( $b['type'] ) ? (string) $b['type'] : '?';
			$len  = 0;
			if ( isset( $b['text'] ) && is_string( $b['text'] ) ) {
				$len = strlen( $b['text'] );
			}
			$blocks[] = array(
				'i'             => (int) $i,
				'type'          => $type,
				'text_length'   => $len,
				'has_ephemeral' => ! empty( $b['cache_control'] ),
			);
		}
		return array(
			'format'      => 'blocks',
			'block_count' => count( $system ),
			'blocks'      => $blocks,
		);
	}

	/**
	 * For each message: role, content type, and for every tool_use block the PHP type of `input` (must be an array to encode as JSON object).
	 *
	 * @param array $messages payload messages[].
	 * @return array<int,array<string,mixed>>
	 */
	private static function summarize_messages_for_debug( array $messages ) {
		// Privacy: this diagnostic logs only message structure (role, content type, lengths, tool names);
		// the actual shopper/assistant text is never written, so the debug snapshot carries no chat content.
		$out = array();
		foreach ( $messages as $i => $msg ) {
			if ( ! is_array( $msg ) ) {
				$out[] = array(
					'i'     => (int) $i,
					'error' => 'message_not_array',
				);
				continue;
			}
			$role    = isset( $msg['role'] ) ? (string) $msg['role'] : '?';
			$content = isset( $msg['content'] ) ? $msg['content'] : null;
			if ( is_string( $content ) ) {
				$out[] = array(
					'i'       => (int) $i,
					'role'    => $role,
					'content' => 'string',
					'length'  => strlen( $content ),
				);
				continue;
			}
			if ( ! is_array( $content ) ) {
				$out[] = array(
					'i'            => (int) $i,
					'role'         => $role,
					'content_type' => is_object( $content ) ? 'object:' . get_class( $content ) : gettype( $content ),
				);
				continue;
			}
			$blocks = array();
			foreach ( $content as $bi => $block ) {
				if ( ! is_array( $block ) ) {
					$blocks[] = array(
						'bi'    => (int) $bi,
						'error' => 'block_not_array',
					);
					continue;
				}
				$btype = isset( $block['type'] ) ? (string) $block['type'] : '?';
				if ( 'text' === $btype ) {
					$txt      = isset( $block['text'] ) && is_string( $block['text'] ) ? $block['text'] : '';
					$blocks[] = array(
						'type'          => 'text',
						'text_len'      => strlen( $txt ),
						'has_ephemeral' => ! empty( $block['cache_control'] ),
					);
					continue;
				}
				if ( 'tool_use' === $btype ) {
					$name     = isset( $block['name'] ) ? (string) $block['name'] : '';
					$input    = isset( $block['input'] ) ? $block['input'] : null;
					$row      = array(
						'type'      => 'tool_use',
						'name'      => $name,
						'id'        => isset( $block['id'] ) ? (string) $block['id'] : '',
						'input_php' => self::describe_tool_use_input_for_debug( $input ),
					);
					$blocks[] = $row;
					continue;
				}
				if ( 'tool_result' === $btype ) {
					$c        = isset( $block['content'] ) ? $block['content'] : '';
					$blocks[] = array(
						'type'          => 'tool_result',
						'tool_use_id'   => isset( $block['tool_use_id'] ) ? (string) $block['tool_use_id'] : '',
						'content_len'   => is_string( $c ) ? strlen( $c ) : ( is_array( $c ) ? count( $c ) : 0 ),
						'has_ephemeral' => ! empty( $block['cache_control'] ),
					);
					continue;
				}
				$blocks[] = array(
					'type' => $btype,
					'keys' => array_slice( array_keys( $block ), 0, 12 ),
				);
			}
			$out[] = array(
				'i'           => (int) $i,
				'role'        => $role,
				'content'     => 'blocks',
				'block_count' => count( $content ),
				'blocks'      => $blocks,
			);
		}
		return $out;
	}

	/**
	 * Describe the tool_use.input type to debug "Input should be an object" errors.
	 *
	 * @param mixed $input Input value of the tool_use block.
	 * @return array<string,mixed>
	 */
	private static function describe_tool_use_input_for_debug( $input ) {
		if ( null === $input ) {
			return array(
				'php'  => 'NULL',
				'note' => 'Anthropic requires a JSON object, not null',
			);
		}
		if ( is_array( $input ) ) {
			return array(
				'php'   => 'array',
				'count' => count( $input ),
				'keys'  => array_slice( array_keys( $input ), 0, 20 ),
			);
		}
		if ( is_object( $input ) ) {
			return array(
				'php'   => 'object',
				'class' => get_class( $input ),
			);
		}
		if ( is_string( $input ) ) {
			return array(
				'php'    => 'string',
				'length' => strlen( $input ),
			);
		}
		return array(
			'php' => gettype( $input ),
		);
	}
}
