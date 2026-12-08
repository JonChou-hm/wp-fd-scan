<?php
/**
 * Structured turn logs (WooCommerce logger + fallback).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Turn_Logger
 */
class Kinedio_Turn_Logger {

	/**
	 * Source string for WooCommerce → Status → Logs.
	 */
	const SOURCE = 'kinedio-personal-shopper';

	/**
	 * Log a successfully completed turn.
	 *
	 * @param array $data Turn data.
	 * @return void
	 */
	public static function log_success( array $data ) {
		if ( ! self::is_enabled() ) {
			return;
		}
		$line = self::format_line(
			'success',
			array_merge(
				$data,
				array(
					'user_id' => get_current_user_id(),
				)
			)
		);
		self::write( 'info', $line );
	}

	/**
	 * Log a turn error.
	 *
	 * @param array     $context Context (turn_id, duration_ms, ...); never the shopper message.
	 * @param \WP_Error $error   Error.
	 * @return void
	 */
	public static function log_error( array $context, WP_Error $error ) {
		if ( ! self::is_enabled() ) {
			return;
		}
		$context['wp_error_code']    = $error->get_error_code();
		$context['wp_error_message'] = $error->get_error_message();
		$edata                       = $error->get_error_data();
		if ( is_array( $edata ) ) {
			if ( isset( $edata['status'] ) ) {
				$context['api_http_status'] = (int) $edata['status'];
			}
			if ( isset( $edata['error_type'] ) && is_string( $edata['error_type'] ) ) {
				$context['api_error_type'] = $edata['error_type'];
			}
			if ( isset( $edata['body_preview'] ) && is_string( $edata['body_preview'] ) ) {
				$context['api_body_preview'] = self::truncate( $edata['body_preview'], 1200 );
			}
		}
		$line = self::format_line( 'error', $context );
		self::write( 'error', $line );
	}

	/**
	 * Log a rate-limited event (non-fatal, useful for abuse/debug).
	 *
	 * @param array $context Compact context (action, user_id, retry_after, ...).
	 * @return void
	 */
	public static function log_rate_limited( array $context ) {
		if ( ! self::is_enabled() ) {
			return;
		}
		// Privacy: the visitor IP is intentionally not logged (personal data); the rate limiter still uses it in memory only.
		$payload = array(
			'event'       => 'rate_limited',
			'action'      => isset( $context['action'] ) ? (string) $context['action'] : 'chat',
			'user_id'     => isset( $context['user_id'] ) ? (int) $context['user_id'] : get_current_user_id(),
			'retry_after' => isset( $context['retry_after'] ) ? (int) $context['retry_after'] : 0,
		);
		$line    = 'event ' . wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		self::write( 'warning', $line );
	}

	/**
	 * Log a cart mutation blocked by the server-side guardrail.
	 *
	 * @param array $context Context (tool, reason, user_message, input_snapshot).
	 * @return void
	 */
	public static function log_cart_auth_denied( array $context ) {
		if ( ! self::is_enabled() ) {
			return;
		}
		$payload = array(
			'event'          => 'cart_auth_denied',
			'tool'           => isset( $context['tool'] ) ? (string) $context['tool'] : '',
			'reason'         => isset( $context['reason'] ) ? (string) $context['reason'] : 'requires_user_intent',
			'user_id'        => get_current_user_id(),
			'input_snapshot' => isset( $context['input_snapshot'] ) ? self::sanitize_tool_input_for_log( (array) $context['input_snapshot'] ) : array(),
		);
		$line    = 'event ' . wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		self::write( 'warning', $line );
	}

	/**
	 * Log chat availability gate events (credit block, manual pause rejections, reactivation).
	 *
	 * @param string $event   Event slug (credit_blocked, credit_cleared, chat_unavailable, ...).
	 * @param array  $context Optional structured context.
	 * @return void
	 */
	public static function log_availability_event( $event, array $context = array() ) {
		if ( ! self::is_enabled() ) {
			return;
		}
		$payload = array_merge(
			array(
				'event'   => sanitize_key( (string) $event ),
				'user_id' => get_current_user_id(),
			),
			$context
		);
		$line    = 'event ' . wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		self::write( 'warning', $line );
	}

	/**
	 * Filterable: disable logging (e.g. staging).
	 *
	 * @return bool
	 */
	private static function is_enabled() {
		$on = (bool) get_option( 'kinedio_turn_logging', false );
		return (bool) apply_filters( 'kinedio_log_turns', $on );
	}

	/**
	 * Write to the WC logger and optionally to PHP error_log.
	 *
	 * @param string $level   WC level.
	 * @param string $message Text line.
	 * @return void
	 */
	private static function write( $level, $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			if ( is_object( $logger ) && method_exists( $logger, 'log' ) ) {
				$logger->log( $level, $message, array( 'source' => self::SOURCE ) );
			}
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only diagnostics, gated by WP_DEBUG && WP_DEBUG_LOG (see the condition above).
			error_log( '[' . self::SOURCE . '] ' . $message );
		}
	}

	/**
	 * Log text laid out vertically (more readable) + indented context JSON when allowed.
	 *
	 * @param string $outcome success|error.
	 * @param array  $data    Data.
	 * @return string
	 */
	private static function format_line( $outcome, array $data ) {
		$turn_id = isset( $data['turn_id'] ) ? (string) $data['turn_id'] : '';
		$ms      = isset( $data['duration_ms'] ) ? (int) $data['duration_ms'] : 0;

		// Privacy: the raw shopper message (and its preview) is never written to logs.
		$trace_raw = isset( $data['tool_trace'] ) && is_array( $data['tool_trace'] ) ? $data['tool_trace'] : array();
		$trace_raw = array_slice( $trace_raw, 0, 40 );

		$tools_used = array();
		$trace_out  = array();
		foreach ( $trace_raw as $step ) {
			if ( empty( $step['tool'] ) ) {
				continue;
			}
			$tools_used[] = (string) $step['tool'];
			$row          = array( 'tool' => (string) $step['tool'] );
			if ( isset( $step['duration_ms'] ) ) {
				$row['duration_ms'] = (int) $step['duration_ms'];
			}
			if ( ! empty( $step['error'] ) ) {
				$row['error'] = (string) $step['error'];
			}
			if ( isset( $step['input'] ) && is_array( $step['input'] ) ) {
				$row['input'] = self::sanitize_tool_input_for_log( $step['input'] );
			}
			if ( isset( $step['result'] ) ) {
				$row['result'] = self::sanitize_tool_result_for_log( $step['result'] );
			}
			$trace_out[] = $row;
		}

		$tools_summary = self::build_tools_summary_line( $trace_out );
		$terminated_by = isset( $data['terminated_by'] ) ? (string) $data['terminated_by'] : null;

		$usage_log = null;
		if ( isset( $data['usage'] ) && is_array( $data['usage'] ) ) {
			$usage_log = array(
				'input_tokens'                => (int) ( $data['usage']['input_tokens'] ?? 0 ),
				'output_tokens'               => (int) ( $data['usage']['output_tokens'] ?? 0 ),
				'cache_read_input_tokens'     => (int) ( $data['usage']['cache_read_input_tokens'] ?? 0 ),
				'cache_creation_input_tokens' => (int) ( $data['usage']['cache_creation_input_tokens'] ?? 0 ),
			);
		}

		$cards_log = array();
		if ( isset( $data['cards'] ) && is_array( $data['cards'] ) ) {
			foreach ( array_slice( $data['cards'], 0, 24 ) as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$cards_log[] = array(
					'id'    => isset( $c['id'] ) ? (int) $c['id'] : 0,
					'title' => isset( $c['title'] ) ? self::truncate( (string) $c['title'], 240 ) : '',
					'link'  => isset( $c['link'] ) ? self::truncate( (string) $c['link'], 512 ) : '',
				);
			}
		}

		$api_calls_ms = array();
		if ( isset( $data['api_calls_ms'] ) && is_array( $data['api_calls_ms'] ) ) {
			$api_calls_ms = array_map( 'intval', array_slice( $data['api_calls_ms'], 0, 40 ) );
		}
		$tools_total_ms = 0;
		foreach ( $trace_out as $row ) {
			if ( isset( $row['duration_ms'] ) ) {
				$tools_total_ms += (int) $row['duration_ms'];
			}
		}

		$payload = array(
			'outcome'          => $outcome,
			'turn_id'          => $turn_id,
			'duration_ms'      => $ms,
			'api_calls_ms'     => $api_calls_ms,
			'api_total_ms'     => array_sum( $api_calls_ms ),
			'tools_total_ms'   => $tools_total_ms,
			'tools_used'       => $tools_used,
			'iterations'       => isset( $data['iterations'] ) ? (int) $data['iterations'] : null,
			'terminated_by'    => $terminated_by,
			'tools_summary'    => $tools_summary,
			'tool_trace'       => $trace_out,
			'usage'            => $usage_log,
			'cards_count'      => isset( $data['cards_count'] ) ? (int) $data['cards_count'] : null,
			'cards'            => $cards_log,
			'hydration_source' => isset( $data['hydration_source'] ) ? (string) $data['hydration_source'] : null,
			'user_id'          => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
			'wp_error_code'    => isset( $data['wp_error_code'] ) ? (string) $data['wp_error_code'] : null,
			'wp_error_message' => isset( $data['wp_error_message'] ) ? self::truncate( (string) $data['wp_error_message'], 400 ) : null,
			'api_http_status'  => isset( $data['api_http_status'] ) ? (int) $data['api_http_status'] : null,
			'api_error_type'   => isset( $data['api_error_type'] ) ? (string) $data['api_error_type'] : null,
			'api_body_preview' => isset( $data['api_body_preview'] ) ? (string) $data['api_body_preview'] : null,
		);

		$json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		if ( (bool) apply_filters( 'kinedio_log_json_pretty', true ) ) {
			$json_flags |= JSON_PRETTY_PRINT;
		}
		$json = wp_json_encode( $payload, $json_flags );

		$header = self::build_vertical_log_header(
			$outcome,
			$turn_id,
			$ms,
			$tools_used,
			$cards_log,
			$tools_summary,
			$terminated_by,
			$api_calls_ms,
			$tools_total_ms
		);

		return $header . "turn (json):\n" . $json;
	}

	/**
	 * Multi-line header for vertical-friendly log reads.
	 *
	 * @param string      $outcome        Outcome.
	 * @param string      $turn_id        Turn ID.
	 * @param int         $duration_ms    Duration.
	 * @param array       $tools_used     Tool names in order.
	 * @param array       $cards_log      Simplified cards.
	 * @param string      $tools_summary  Compact horizontal summary (only with the dedicated filter).
	 * @param string|null $terminated_by  Agent loop outcome (e.g. finalize_shop_reply, wall_clock, max_iterations).
	 * @param array       $api_calls_ms   Per-iteration Anthropic call durations (ms).
	 * @param int         $tools_total_ms Sum of tool execution durations (ms).
	 * @return string
	 */
	private static function build_vertical_log_header( $outcome, $turn_id, $duration_ms, array $tools_used, array $cards_log, $tools_summary, $terminated_by, array $api_calls_ms = array(), $tools_total_ms = 0 ) {
		$sep = "--- kinedio turn ---\n";

		$block  = $sep;
		$block .= 'outcome: ' . (string) $outcome . "\n";
		if ( '' !== (string) $turn_id ) {
			$block .= 'turn_id: ' . (string) $turn_id . "\n";
		}
		$block .= 'duration_ms: ' . (int) $duration_ms . "\n";
		if ( ! empty( $api_calls_ms ) ) {
			$block .= 'api_calls_ms: [' . implode( ', ', array_map( 'intval', $api_calls_ms ) ) . '] (total: ' . (int) array_sum( $api_calls_ms ) . ")\n";
		}
		$block .= 'tools_total_ms: ' . (int) $tools_total_ms . "\n";
		$tb     = ( null !== $terminated_by && '' !== (string) $terminated_by ) ? (string) $terminated_by : 'n/a';
		$block .= 'terminated_by: ' . $tb . "\n";

		$block .= "tools_used:\n";
		if ( empty( $tools_used ) ) {
			$block .= "  (none)\n";
		} else {
			foreach ( $tools_used as $t ) {
				$block .= '  - ' . (string) $t . "\n";
			}
		}

		if ( ! empty( $cards_log ) ) {
			$block .= "cards:\n";
			foreach ( $cards_log as $c ) {
				$block .= '  - id: ' . (int) ( $c['id'] ?? 0 ) . "\n";
				$block .= '    title: ' . ( isset( $c['title'] ) ? (string) $c['title'] : '' ) . "\n";
				$block .= '    link: ' . ( isset( $c['link'] ) ? (string) $c['link'] : '' ) . "\n";
			}
		}

		if ( (bool) apply_filters( 'kinedio_log_include_tools_summary_line', false ) && '' !== (string) $tools_summary ) {
			$block .= "tools_summary (compact):\n  " . str_replace( "\n", "\n  ", (string) $tools_summary ) . "\n";
		}

		return $block;
	}

	/**
	 * A single readable line: tool name + shortened input JSON.
	 *
	 * @param array $trace_sanitized Already-sanitized trace.
	 * @return string
	 */
	private static function build_tools_summary_line( array $trace_sanitized ) {
		$max_seg = (int) apply_filters( 'kinedio_log_tools_summary_segment_max', 360 );
		$max_seg = max( 80, min( 800, $max_seg ) );
		$parts   = array();
		foreach ( $trace_sanitized as $step ) {
			$name = isset( $step['tool'] ) ? (string) $step['tool'] : '';
			if ( '' === $name ) {
				continue;
			}
			$seg = $name;
			if ( isset( $step['input'] ) && is_array( $step['input'] ) && ! empty( $step['input'] ) ) {
				$j    = wp_json_encode( $step['input'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				$seg .= ' ' . self::truncate( (string) $j, $max_seg );
			}
			if ( ! empty( $step['error'] ) ) {
				$seg .= ' [!' . $step['error'] . ']';
			}
			$parts[] = $seg;
		}
		$line = implode( ' → ', $parts );
		return self::truncate( $line, (int) apply_filters( 'kinedio_log_tools_summary_max', 2000 ) );
	}

	/**
	 * Reduce tool result size in the log (same criteria as input, with more permissive limits).
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Depth.
	 * @return mixed
	 */
	private static function sanitize_tool_result_for_log( $value, $depth = 0 ) {
		$max_depth = (int) apply_filters( 'kinedio_log_tool_result_max_depth', 8 );
		$max_keys  = (int) apply_filters( 'kinedio_log_tool_result_max_keys', 60 );

		if ( $depth > $max_depth ) {
			return '…';
		}
		if ( is_string( $value ) ) {
			// Privacy: free-text tool results may contain catalog or reply text; log a redaction marker, never the content.
			return self::redact_string( $value );
		}
		if ( is_bool( $value ) || null === $value ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			$n   = 0;
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( $n >= $max_keys ) {
					$out['…'] = 'truncated';
					break;
				}
				$key         = is_string( $k ) ? $k : (string) $k;
				$out[ $key ] = self::sanitize_tool_result_for_log( $v, $depth + 1 );
				++$n;
			}
			return $out;
		}
		return null;
	}

	/**
	 * Reduce tool input size in the log (long strings, deep nesting).
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Current depth.
	 * @return mixed
	 */
	private static function sanitize_tool_input_for_log( $value, $depth = 0 ) {
		$max_depth = (int) apply_filters( 'kinedio_log_tool_input_max_depth', 6 );
		$max_keys  = (int) apply_filters( 'kinedio_log_tool_input_max_keys', 40 );

		if ( $depth > $max_depth ) {
			return '…';
		}
		if ( is_string( $value ) ) {
			// Privacy: free-text tool arguments may echo the shopper's request; log a redaction marker, never the content.
			return self::redact_string( $value );
		}
		if ( is_bool( $value ) || null === $value ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			$n   = 0;
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( $n >= $max_keys ) {
					$out['…'] = 'truncated';
					break;
				}
				$key         = is_string( $k ) ? $k : (string) $k;
				$out[ $key ] = self::sanitize_tool_input_for_log( $v, $depth + 1 );
				++$n;
			}
			return $out;
		}
		return null;
	}

	/**
	 * Replace a free-text string with a non-revealing redaction marker.
	 *
	 * Keeps only the character length for debugging; the content itself is never written to logs.
	 *
	 * @param string $value String.
	 * @return string
	 */
	private static function redact_string( $value ) {
		$value = (string) $value;
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		return '[redacted:' . (int) $len . ']';
	}

	/**
	 * Truncate a string.
	 *
	 * @param string $s   String.
	 * @param int    $max Maximum length.
	 * @return string
	 */
	private static function truncate( $s, $max ) {
		$s = (string) $s;
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $s, 'UTF-8' ) > $max ) {
			return mb_substr( $s, 0, $max, 'UTF-8' ) . '…';
		}
		if ( strlen( $s ) > $max ) {
			return substr( $s, 0, $max ) . '…';
		}
		return $s;
	}
}
